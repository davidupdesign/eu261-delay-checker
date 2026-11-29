<?php
/**
 * Tools screen.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker\Admin;

use EU261_Delay_Checker\Airport_Importer;
use EU261_Delay_Checker\Airport_Repository;
use EU261_Delay_Checker\Check_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Tools → EU261 Checker: airport data status, a manual import, and the
 * recent checks log.
 */
final class Tools_Page {

	public const SLUG          = 'eu261dc-tools';
	public const IMPORT_ACTION = 'eu261dc_import_now';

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
	 * Airport importer.
	 *
	 * @var Airport_Importer
	 */
	private Airport_Importer $importer;

	/**
	 * Creates the page.
	 *
	 * @param Airport_Repository $airports Airports table access.
	 * @param Check_Repository   $checks   Checks table access.
	 * @param Airport_Importer   $importer Airport importer.
	 */
	public function __construct( Airport_Repository $airports, Check_Repository $checks, Airport_Importer $importer ) {
		$this->airports = $airports;
		$this->checks   = $checks;
		$this->importer = $importer;
	}

	/**
	 * Adds the page under Tools. Runs on `admin_menu`.
	 */
	public function register_menu(): void {
		add_management_page(
			__( 'EU261 Delay Checker', 'eu261-delay-checker' ),
			__( 'EU261 Checker', 'eu261-delay-checker' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Handles the "Import airports now" form. Runs on `admin_post_eu261dc_import_now`.
	 */
	public function handle_import_now(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import airport data.', 'eu261-delay-checker' ), '', array( 'response' => 403 ) );
		}

		// Dies with "The link you followed has expired." if the nonce is missing or wrong.
		check_admin_referer( self::IMPORT_ACTION );

		$status = $this->importer->run();

		// Post/Redirect/Get: reloading the result page won't re-run the import.
		wp_safe_redirect( add_query_arg( 'eu261dc_import', $status['status'], admin_url( 'tools.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Renders the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$status = get_option( Airport_Importer::STATUS_OPTION, array() );
		$status = is_array( $status ) ? $status : array();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php $this->render_import_notice(); ?>

			<h2><?php esc_html_e( 'Airport data', 'eu261-delay-checker' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: number of airports. */
					esc_html__( '%s airports with scheduled flights, from the public-domain OurAirports dataset. The data refreshes weekly.', 'eu261-delay-checker' ),
					esc_html( number_format_i18n( $this->airports->count() ) )
				);
				?>
			</p>
			<?php if ( ! empty( $status['finished_at'] ) ) : ?>
				<p>
					<?php
					printf(
						/* translators: 1: date and time, 2: status, 3: number of airports. */
						esc_html__( 'Last import: %1$s, %2$s, %3$s airports.', 'eu261-delay-checker' ),
						esc_html( get_date_from_gmt( $status['finished_at'], 'Y-m-d H:i' ) ),
						esc_html( $status['status'] ?? '' ),
						esc_html( number_format_i18n( (int) ( $status['imported'] ?? 0 ) ) )
					);
					?>
					<?php if ( ! empty( $status['error'] ) ) : ?>
						<br><strong><?php echo esc_html( $status['error'] ); ?></strong>
					<?php endif; ?>
				</p>
			<?php endif; ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>">
				<?php wp_nonce_field( self::IMPORT_ACTION ); ?>
				<?php submit_button( __( 'Import airports now', 'eu261-delay-checker' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Recent checks', 'eu261-delay-checker' ); ?></h2>
			<?php $this->render_checks_table(); ?>
		</div>
		<?php
	}

	/**
	 * Shows the result of a manual import after the redirect.
	 */
	private function render_import_notice(): void {
		// Read-only display of a redirect flag; nothing is changed, so no nonce is needed.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$result = isset( $_GET['eu261dc_import'] ) ? sanitize_key( wp_unslash( $_GET['eu261dc_import'] ) ) : '';

		$messages = array(
			'ok'     => array( 'success', __( 'Airport data imported.', 'eu261-delay-checker' ) ),
			'error'  => array( 'error', __( 'The import failed. See the details below.', 'eu261-delay-checker' ) ),
			'locked' => array( 'warning', __( 'An import is already running. Try again in a few minutes.', 'eu261-delay-checker' ) ),
		);

		if ( isset( $messages[ $result ] ) ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $messages[ $result ][0] ),
				esc_html( $messages[ $result ][1] )
			);
		}
	}

	/**
	 * The last 50 checks.
	 */
	private function render_checks_table(): void {
		$rows = $this->checks->recent( 50 );

		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No checks yet. They appear here once visitors use the checker.', 'eu261-delay-checker' ) . '</p>';
			return;
		}

		$columns = array(
			__( 'Time', 'eu261-delay-checker' ),
			__( 'Flight', 'eu261-delay-checker' ),
			__( 'Route', 'eu261-delay-checker' ),
			__( 'Delay', 'eu261-delay-checker' ),
			__( 'Distance', 'eu261-delay-checker' ),
			__( 'Result', 'eu261-delay-checker' ),
			__( 'Amount', 'eu261-delay-checker' ),
			__( 'Source', 'eu261-delay-checker' ),
			__( 'Webhook', 'eu261-delay-checker' ),
		);
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<?php foreach ( $columns as $column ) : ?>
						<th scope="col"><?php echo esc_html( $column ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( get_date_from_gmt( $row['created_at'], 'Y-m-d H:i' ) ); ?></td>
						<td><?php echo esc_html( trim( ( $row['flight_number'] ?? '' ) . ' ' . ( $row['flight_date'] ?? '' ) ) ); ?></td>
						<td><?php echo esc_html( $row['departure_iata'] . ' → ' . $row['arrival_iata'] ); ?></td>
						<td><?php echo esc_html( sprintf( '%d:%02d', intdiv( (int) $row['delay_minutes'], 60 ), (int) $row['delay_minutes'] % 60 ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( (int) $row['distance_km'] ) . ' km' ); ?></td>
						<td><?php echo esc_html( $row['eligible'] ); ?></td>
						<td><?php echo esc_html( '€' . (int) $row['amount_eur'] ); ?></td>
						<td><?php echo esc_html( $row['source'] ); ?></td>
						<td><?php echo esc_html( $row['webhook_status'] ?? '' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
