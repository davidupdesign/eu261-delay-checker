<?php
/**
 * REST API.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's REST routes under /wp-json/eu261dc/v1.
 *
 * Each route declares its arguments as a schema (type, pattern, enum, limits)
 * and WordPress validates and sanitizes them before the callback runs, much
 * like a DTO with class-validator in NestJS.
 */
final class Rest_Controller {

	public const NAMESPACE = 'eu261dc/v1';

	/**
	 * Airports table access.
	 *
	 * @var Airport_Repository
	 */
	private Airport_Repository $airports;

	/**
	 * Checks table access.
	 *
	 * @var Check_Repository
	 */
	private Check_Repository $checks;

	/**
	 * The EU261 rules engine.
	 *
	 * @var Rules_Engine
	 */
	private Rules_Engine $engine;

	/**
	 * Per-visitor rate limits.
	 *
	 * @var Rate_Limiter
	 */
	private Rate_Limiter $limiter;

	/**
	 * AviationStack client.
	 *
	 * @var Flight_Api_Client
	 */
	private Flight_Api_Client $flights;

	/**
	 * Creates the controller.
	 *
	 * @param Airport_Repository $airports Airports table access.
	 * @param Check_Repository   $checks   Checks table access.
	 * @param Rules_Engine       $engine   The EU261 rules engine.
	 * @param Rate_Limiter       $limiter  Per-visitor rate limits.
	 * @param Flight_Api_Client  $flights  AviationStack client.
	 */
	public function __construct( Airport_Repository $airports, Check_Repository $checks, Rules_Engine $engine, Rate_Limiter $limiter, Flight_Api_Client $flights ) {
		$this->airports = $airports;
		$this->checks   = $checks;
		$this->engine   = $engine;
		$this->limiter  = $limiter;
		$this->flights  = $flights;
	}

	/**
	 * Registers the routes. Runs on `rest_api_init`.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/airports',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_airports' ),
				// Public on purpose: anonymous visitors need airport search, and
				// airport names are public data. The rate limiter caps abuse.
				'permission_callback' => '__return_true',
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'required'          => true,
						'minLength'         => 2,
						'maxLength'         => 40,
						// A custom sanitize_callback switches off WordPress's automatic schema
						// check, so it is asked for explicitly.
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/flight',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_flight' ),
				// Each lookup spends paid API quota, so it needs the page's nonce too.
				'permission_callback' => array( $this, 'verify_nonce' ),
				'args'                => array(
					'number' => self::flight_number_arg( true ),
					'date'   => self::flight_date_arg( true ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/check',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'post_check' ),
				// Anyone may check, but only from a page this site rendered: see verify_nonce().
				'permission_callback' => array( $this, 'verify_nonce' ),
				'args'                => $this->check_args(),
			)
		);
	}

	/**
	 * GET /airports?search=tbi
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public function get_airports( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->limiter->hit( 'airports' ) ) {
			return $this->rate_limited();
		}

		$airports = $this->airports->search( (string) $request['search'] );

		return rest_ensure_response(
			array( 'airports' => array_map( static fn( Airport $a ) => $a->to_array(), $airports ) )
		);
	}

	/**
	 * GET /flight?number=LH2557&date=2026-11-29
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public function get_flight( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->flights->is_configured() ) {
			return new WP_Error(
				'eu261dc_lookup_disabled',
				Messages::lookup_error( 'eu261dc_lookup_disabled' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $this->limiter->hit( 'flight' ) ) {
			return $this->rate_limited();
		}

		$flight = $this->flights->lookup( (string) $request['number'], (string) $request['date'] );
		if ( is_wp_error( $flight ) ) {
			return $flight;
		}

		$departure = '' !== $flight['departure_iata'] ? $this->airports->find( $flight['departure_iata'] ) : null;
		$arrival   = '' !== $flight['arrival_iata'] ? $this->airports->find( $flight['arrival_iata'] ) : null;

		return rest_ensure_response(
			array_merge(
				$flight,
				array(
					'departure' => $departure?->to_array(),
					'arrival'   => $arrival?->to_array(),
				)
			)
		);
	}

	/**
	 * POST /check: runs the rules engine, logs the check and fires `eu261dc_check_completed`.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public function post_check( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->limiter->hit( 'check' ) ) {
			return $this->rate_limited();
		}

		$departure = $this->airports->find( (string) $request['departure'] );
		$arrival   = $this->airports->find( (string) $request['arrival'] );

		if ( null === $departure || null === $arrival ) {
			return new WP_Error(
				'eu261dc_unknown_airport',
				__( 'We could not find one of those airports. Choose one from the list.', 'eu261-delay-checker' ),
				array(
					'status' => 400,
					'field'  => null === $departure ? 'departure' : 'arrival',
				)
			);
		}

		if ( $departure->iata === $arrival->iata ) {
			return new WP_Error(
				'eu261dc_same_airport',
				__( 'Departure and arrival must be different airports.', 'eu261-delay-checker' ),
				array( 'status' => 400 )
			);
		}

		$input = new Check_Input( $departure, $arrival, (int) $request['delay_minutes'], (string) $request['airline_eu'] );

		/**
		 * Filters a check result before it is logged and returned.
		 *
		 * @param array       $result Result from Check_Result::to_array().
		 * @param Check_Input $input  What was checked.
		 */
		$result = apply_filters( 'eu261dc_compensation_result', $this->engine->evaluate( $input )->to_array(), $input );

		$check_id = $this->checks->insert(
			array(
				'flight_number'  => $request['flight_number'] ? $request['flight_number'] : null,
				'flight_date'    => $request['flight_date'] ? $request['flight_date'] : null,
				'departure_iata' => $departure->iata,
				'arrival_iata'   => $arrival->iata,
				'airline_eu'     => $input->airline_eu,
				'delay_minutes'  => $input->delay_minutes,
				'distance_km'    => $result['distance_km'],
				'eligible'       => $result['eligible'],
				'amount_eur'     => $result['amount_eur'],
				'source'         => $request['source'],
			)
		);

		/**
		 * Fires after a check has been evaluated and logged.
		 *
		 * The webhook dispatcher listens here; the controller doesn't know it exists.
		 *
		 * @param int   $check_id Row ID in the checks table.
		 * @param array $result   The (filtered) result.
		 */
		do_action( 'eu261dc_check_completed', $check_id, $result );

		return rest_ensure_response( $this->present( $result, $departure, $arrival ) );
	}

	/**
	 * Permission callback for routes that do work: requires the REST nonce
	 * printed into the page, so another site can't drive them through a
	 * visitor's browser (CSRF). Works for logged-out visitors too.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public function verify_nonce( WP_REST_Request $request ): bool|WP_Error {
		if ( wp_verify_nonce( (string) $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return true;
		}

		return new WP_Error(
			'eu261dc_bad_nonce',
			__( 'This page has expired. Please reload it and try again.', 'eu261-delay-checker' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Argument schema for POST /check.
	 */
	private function check_args(): array {
		return array(
			'departure'     => $this->iata_arg(),
			'arrival'       => $this->iata_arg(),
			'delay_minutes' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 0,
				'maximum'  => 4320,
			),
			'airline_eu'    => array(
				'type'     => 'string',
				'required' => true,
				'enum'     => array( Check_Input::AIRLINE_YES, Check_Input::AIRLINE_NO, Check_Input::AIRLINE_UNKNOWN ),
			),
			'flight_number' => self::flight_number_arg( false ),
			'flight_date'   => self::flight_date_arg( false ),
			'source'        => array(
				'type'    => 'string',
				'enum'    => array( 'manual', 'api' ),
				'default' => 'manual',
			),
		);
	}

	/**
	 * Schema for an IATA code argument. Accepts any case; stored uppercase.
	 */
	private function iata_arg(): array {
		return array(
			'type'              => 'string',
			'required'          => true,
			'pattern'           => '^\s*[A-Za-z]{3}\s*$',
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => static fn( $value ) => strtoupper( trim( (string) $value ) ),
		);
	}

	/**
	 * Schema for a flight number argument, e.g. "LH2557". Shared with the flight lookup route.
	 *
	 * @param bool $required Whether the argument is required.
	 */
	public static function flight_number_arg( bool $required ): array {
		return array(
			'type'              => 'string',
			'required'          => $required,
			'validate_callback' => static function ( $value ) use ( $required ) {
				$value = strtoupper( trim( (string) $value ) );
				if ( '' === $value && ! $required ) {
					return true;
				}
				return 1 === preg_match( '/^[A-Z0-9]{2}[0-9]{1,4}[A-Z]?$/', $value )
					? true
					: new WP_Error( 'rest_invalid_param', __( 'Enter a flight number like LH2557.', 'eu261-delay-checker' ) );
			},
			'sanitize_callback' => static fn( $value ) => strtoupper( trim( (string) $value ) ),
		);
	}

	/**
	 * Schema for a flight date argument (Y-m-d, not in the future). Shared with the flight lookup route.
	 *
	 * @param bool $required Whether the argument is required.
	 */
	public static function flight_date_arg( bool $required ): array {
		return array(
			'type'              => 'string',
			'required'          => $required,
			'validate_callback' => static function ( $value ) use ( $required ) {
				$value = trim( (string) $value );
				if ( '' === $value && ! $required ) {
					return true;
				}
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
				if ( false === $date || $date->format( 'Y-m-d' ) !== $value ) {
					return new WP_Error( 'rest_invalid_param', __( 'Enter the date as YYYY-MM-DD.', 'eu261-delay-checker' ) );
				}
				// Compared in the site's timezone, which is what visitors see.
				if ( $value > wp_date( 'Y-m-d' ) ) {
					return new WP_Error( 'rest_invalid_param', __( 'The flight date cannot be in the future.', 'eu261-delay-checker' ) );
				}
				return true;
			},
			'sanitize_callback' => static fn( $value ) => trim( (string) $value ),
		);
	}

	/**
	 * The 429 error returned when a visitor is over a rate limit.
	 */
	private function rate_limited(): WP_Error {
		return new WP_Error(
			'eu261dc_rate_limited',
			__( 'Too many requests. Please wait a minute and try again.', 'eu261-delay-checker' ),
			array( 'status' => 429 )
		);
	}

	/**
	 * Response body for a check: codes plus sentences, and both airports.
	 *
	 * @param array   $result    Result array.
	 * @param Airport $departure Departure airport.
	 * @param Airport $arrival   Arrival airport.
	 */
	private function present( array $result, Airport $departure, Airport $arrival ): array {
		return array(
			'eligible'    => $result['eligible'],
			'amount_eur'  => $result['amount_eur'],
			'distance_km' => $result['distance_km'],
			'band'        => $result['band'],
			'reasons'     => array_map(
				static fn( string $code ) => array(
					'code'    => $code,
					'message' => Messages::reason( $code ),
				),
				$result['reasons']
			),
			'notes'       => array_map(
				static fn( string $code ) => array(
					'code'    => $code,
					'message' => Messages::note( $code ),
				),
				$result['notes']
			),
			'disclaimer'  => Messages::disclaimer(),
			'departure'   => $departure->to_array(),
			'arrival'     => $arrival->to_array(),
		);
	}
}
