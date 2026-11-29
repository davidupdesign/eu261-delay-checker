/**
 * EU261 Delay Checker frontend.
 *
 * Vanilla JS, no build step. Talks only to the plugin's own REST routes;
 * eligibility is always decided on the server.
 */
( ( root ) => {
	'use strict';

	/**
	 * The airport code from a field: a bare code ("tbs") or a label picked from
	 * the list ("TBS – Tbilisi…"). Anything else, such as a city name like
	 * "Las Palmas", is null rather than a guess ("LAS" is Las Vegas).
	 */
	const extractIata = ( value ) => {
		const match = /^\s*([a-z]{3})\s*(?:[–-].*)?$/i.exec( value || '' );
		return match ? match[ 1 ].toUpperCase() : null;
	};

	/** The server accepts delays up to 72 hours. */
	const MAX_DELAY_MINUTES = 72 * 60;

	/**
	 * Total delay in minutes from the hours and minutes fields, or null when a
	 * field isn't a whole number or the total is over 72 hours. Minutes over 59
	 * are kept: "0 h 200 min" is 200 minutes.
	 */
	const delayMinutes = ( hours, minutes ) => {
		const whole = ( value ) => ( /^\s*\d*\s*$/.test( String( value ) ) ? parseInt( value, 10 ) || 0 : NaN );
		const total = whole( hours ) * 60 + whole( minutes );
		return Number.isNaN( total ) || total > MAX_DELAY_MINUTES ? null : total;
	};

	// Pure helpers are exported when this file is loaded by Node's test runner.
	if ( typeof module === 'object' && module.exports ) {
		module.exports = { extractIata, delayMinutes };
		return;
	}

	const config = root.eu261dcChecker;
	if ( ! config ) {
		return;
	}

	const t = config.i18n;
	const locale = document.documentElement.lang || undefined;
	const money = new Intl.NumberFormat( locale, { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 } );
	const number = new Intl.NumberFormat( locale );
	const reducedMotion = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	/** An error response from the REST API, keeping WordPress's error code. */
	class ApiError extends Error {
		constructor( message, code, status, data ) {
			super( message );
			this.code = code;
			this.status = status;
			this.data = data;
		}
	}

	/** "%s" / "%1$s" placeholders, as in PHP's sprintf. */
	const format = ( text, ...values ) => {
		let i = 0;
		return text.replace( /%(\d+\$)?s/g, ( _, position ) => String( position ? values[ parseInt( position, 10 ) - 1 ] : values[ i++ ] ) );
	};

	/**
	 * Builds a URL for one of our routes. Works with pretty permalinks
	 * (/wp-json/eu261dc/v1/) and plain ones (?rest_route=/eu261dc/v1/).
	 */
	const endpoint = ( path, params = {} ) => {
		const url = new URL( config.restUrl, window.location.href );
		if ( url.searchParams.has( 'rest_route' ) ) {
			url.searchParams.set( 'rest_route', url.searchParams.get( 'rest_route' ) + path );
		} else {
			url.pathname += path;
		}
		Object.entries( params ).forEach( ( [ key, value ] ) => url.searchParams.set( key, value ) );
		return url.toString();
	};

	/**
	 * Calls one of our routes. The nonce goes only to routes that need it:
	 * WordPress rejects any request carrying an expired nonce, even on a public
	 * route, so sending it to /airports would break search on a cached page.
	 */
	const api = async ( path, { method = 'GET', params, body, signal, nonce = true } = {} ) => {
		const response = await fetch( endpoint( path, params ), {
			method,
			signal,
			credentials: 'same-origin',
			headers: {
				...( nonce ? { 'X-WP-Nonce': config.nonce } : {} ),
				...( body ? { 'Content-Type': 'application/json' } : {} ),
			},
			body: body ? JSON.stringify( body ) : undefined,
		} );

		let data = null;
		try {
			data = await response.json();
		} catch {
			// Not JSON: handled below as a generic failure.
		}

		if ( ! response.ok ) {
			throw new ApiError( data?.message || t.network, data?.code || 'http_error', response.status, data?.data );
		}
		return data;
	};

	/** A message a visitor can act on, for any failure. */
	const errorMessage = ( error ) => {
		if ( ! ( error instanceof ApiError ) ) {
			return t.network;
		}
		if ( 'eu261dc_rate_limited' === error.code || 429 === error.status ) {
			return 'eu261dc_lookup_busy' === error.code ? error.message : t.rateLimited;
		}
		if ( 'eu261dc_bad_nonce' === error.code || 'rest_cookie_invalid_nonce' === error.code ) {
			return t.expired;
		}
		if ( 'rest_invalid_param' === error.code && error.data?.params ) {
			return Object.values( error.data.params )[ 0 ];
		}
		return error.message;
	};

	const airportLabel = ( airport ) => `${ airport.iata } – ${ airport.name }, ${ airport.city } (${ airport.country })`;

	const debounce = ( fn, wait ) => {
		let timer;
		return ( ...args ) => {
			clearTimeout( timer );
			timer = setTimeout( () => fn( ...args ), wait );
		};
	};

	/** Creates an element with text content only, so API data is never parsed as HTML. */
	const el = ( tag, attrs = {}, ...children ) => {
		const node = document.createElement( tag );
		Object.entries( attrs ).forEach( ( [ key, value ] ) => node.setAttribute( key, value ) );
		children.flat().forEach( ( child ) => node.append( child ) );
		return node;
	};

	const setBusy = ( button, busy, busyText ) => {
		if ( busy ) {
			button.dataset.label = button.textContent;
			button.textContent = busyText;
		} else if ( button.dataset.label ) {
			button.textContent = button.dataset.label;
		}
		button.disabled = busy;
		button.setAttribute( 'aria-busy', String( busy ) );
	};

	const renderResult = ( container, data, delay ) => {
		const amount = money.format( data.amount_eur );
		const verdict = {
			yes: format( t.verdictYes, amount ),
			depends: format( t.verdictDepends, amount ),
			no: t.verdictNo,
		}[ data.eligible ];
		const stubLabel = { yes: t.stubYes, depends: t.stubDepends, no: t.stubNo }[ data.eligible ];

		const pass = el(
			'div',
			{ class: 'eu261dc-pass', 'data-eligible': data.eligible },
			el(
				'div',
				{ class: 'eu261dc-pass__main' },
				el(
					'p',
					{ class: 'eu261dc-pass__route' },
					el( 'span', {}, data.departure.iata ),
					el( 'span', { class: 'eu261dc-pass__path', 'aria-hidden': 'true' } ),
					el( 'span', {}, data.arrival.iata )
				),
				el( 'p', { class: 'eu261dc-pass__cities' }, el( 'span', {}, data.departure.city ), el( 'span', {}, data.arrival.city ) ),
				el(
					'dl',
					{ class: 'eu261dc-pass__facts' },
					el( 'div', {}, el( 'dt', {}, t.distance ), el( 'dd', {}, format( t.km, number.format( data.distance_km ) ) ) ),
					el( 'div', {}, el( 'dt', {}, t.delay ), el( 'dd', {}, format( t.hoursMinutes, Math.floor( delay / 60 ), delay % 60 ) ) )
				)
			),
			el(
				'div',
				{ class: 'eu261dc-pass__stub' },
				el( 'p', { class: 'eu261dc-pass__amount' }, 'no' === data.eligible ? money.format( 0 ) : amount ),
				el( 'p', { class: 'eu261dc-pass__label' }, stubLabel )
			)
		);

		container.replaceChildren(
			el( 'p', { class: 'eu261dc-verdict', tabindex: '-1' }, verdict ),
			pass,
			el( 'h3', { class: 'eu261dc-why' }, t.why ),
			el( 'ul', { class: 'eu261dc-reasons' }, data.reasons.map( ( reason ) => el( 'li', {}, reason.message ) ) ),
			...data.notes.map( ( note ) => el( 'p', { class: 'eu261dc-note' }, note.message ) ),
			el( 'p', { class: 'eu261dc-disclaimer' }, data.disclaimer )
		);

		container.scrollIntoView( { behavior: reducedMotion ? 'auto' : 'smooth', block: 'nearest' } );
	};

	const init = ( root ) => {
		const form = root.querySelector( 'form' );
		const list = root.querySelector( 'datalist' );
		const error = root.querySelector( '[data-eu261dc-error]' );
		const result = root.querySelector( '[data-eu261dc-result]' );
		const submit = form.querySelector( 'button[type="submit"]' );
		const lookup = form.querySelector( '[data-eu261dc-lookup]' );
		const lookupStatus = form.querySelector( '[data-eu261dc-lookup-status]' );
		const fields = form.elements;
		let searchController = null;
		let checking = false;

		const showError = ( message, field ) => {
			error.textContent = message;
			form.querySelectorAll( '[aria-invalid]' ).forEach( ( input ) => input.removeAttribute( 'aria-invalid' ) );
			if ( field ) {
				field.setAttribute( 'aria-invalid', 'true' );
				field.focus();
			}
		};

		// Airport search fills the shared <datalist> for whichever input is being typed in.
		const searchAirports = debounce( async ( value ) => {
			searchController?.abort();
			searchController = new AbortController();
			try {
				const data = await api( 'airports', { params: { search: value }, signal: searchController.signal, nonce: false } );
				list.replaceChildren( ...data.airports.map( ( airport ) => el( 'option', { value: airportLabel( airport ) } ) ) );
			} catch ( e ) {
				// Search is a convenience: a failed or aborted search just leaves the list as it was.
			}
		}, 250 );

		form.querySelectorAll( '[data-eu261dc-airport]' ).forEach( ( input ) => {
			input.addEventListener( 'input', () => {
				const value = input.value.trim();
				input.removeAttribute( 'aria-invalid' );
				// Skip searching once a full option from the list has been picked.
				if ( value.length >= 2 && ! value.includes( ' – ' ) ) {
					searchAirports( value );
				}
			} );
		} );

		// Typing a delay by hand means it no longer came from the lookup.
		[ fields.delay_hours, fields.delay_mins ].forEach( ( input ) =>
			input.addEventListener( 'input', () => {
				fields.source.value = 'manual';
			} )
		);

		lookup?.addEventListener( 'click', async () => {
			const flightNumber = fields.flight_number.value.trim().toUpperCase();
			const date = fields.flight_date.value;
			if ( ! flightNumber || ! date ) {
				lookupStatus.textContent = t.enterFlight;
				return;
			}

			setBusy( lookup, true, t.finding );
			lookupStatus.textContent = '';
			try {
				const flight = await api( 'flight', { params: { number: flightNumber, date } } );
				fields.departure.value = flight.departure ? airportLabel( flight.departure ) : flight.departure_iata;
				fields.arrival.value = flight.arrival ? airportLabel( flight.arrival ) : flight.arrival_iata;
				if ( null !== flight.delay_minutes ) {
					fields.delay_hours.value = Math.floor( flight.delay_minutes / 60 );
					fields.delay_mins.value = flight.delay_minutes % 60;
					fields.source.value = 'api';
					lookupStatus.textContent = format( t.found, flight.flight_iata );
				} else {
					lookupStatus.textContent = format( t.foundNoDelay, flight.flight_iata );
				}
			} catch ( e ) {
				lookupStatus.textContent = errorMessage( e );
			} finally {
				setBusy( lookup, false );
			}
		} );

		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			if ( checking ) {
				return; // A check is already on its way.
			}

			const departure = extractIata( fields.departure.value );
			const arrival = extractIata( fields.arrival.value );
			if ( ! departure ) {
				return showError( t.pickAirport, fields.departure );
			}
			if ( ! arrival ) {
				return showError( t.pickAirport, fields.arrival );
			}

			const delay = delayMinutes( fields.delay_hours.value, fields.delay_mins.value );
			if ( null === delay ) {
				return showError( t.badDelay, fields.delay_hours );
			}

			const body = {
				departure,
				arrival,
				delay_minutes: delay,
				airline_eu: fields.airline_eu.value,
				source: fields.source.value,
			};
			if ( fields.flight_number?.value.trim() ) {
				body.flight_number = fields.flight_number.value.trim().toUpperCase();
			}
			if ( fields.flight_date?.value ) {
				body.flight_date = fields.flight_date.value;
			}

			checking = true;
			showError( '' );
			setBusy( submit, true, t.checking );
			try {
				const data = await api( 'check', { method: 'POST', body } );
				renderResult( result, data, delay );
			} catch ( e ) {
				const field = 'arrival' === e.data?.field ? fields.arrival : 'departure' === e.data?.field ? fields.departure : null;
				showError( errorMessage( e ), field );
			} finally {
				checking = false;
				setBusy( submit, false );
			}
		} );
	};

	document.querySelectorAll( '[data-eu261dc-checker]' ).forEach( init );
} )( typeof window !== 'undefined' ? window : globalThis );
