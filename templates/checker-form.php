<?php
/**
 * Checker form markup.
 *
 * Included by Frontend::render() with these variables in scope:
 *
 * @var string $title          Heading text.
 * @var bool   $lookup_enabled Whether flight lookup is configured.
 * @var string $id             Unique prefix for element IDs on this page.
 *
 * @package EU261_Delay_Checker
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="eu261dc-checker" data-eu261dc-checker aria-labelledby="<?php echo esc_attr( $id ); ?>-title">
	<?php if ( '' !== $title ) : ?>
		<h2 class="eu261dc-title" id="<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $title ); ?></h2>
	<?php endif; ?>

	<form class="eu261dc-form" novalidate>
		<?php if ( $lookup_enabled ) : ?>
			<fieldset class="eu261dc-group eu261dc-lookup">
				<legend><?php esc_html_e( 'Find your flight (optional)', 'eu261-delay-checker' ); ?></legend>
				<div class="eu261dc-row">
					<p class="eu261dc-field">
						<label for="<?php echo esc_attr( $id ); ?>-number"><?php esc_html_e( 'Flight number', 'eu261-delay-checker' ); ?></label>
						<input id="<?php echo esc_attr( $id ); ?>-number" name="flight_number" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="7" placeholder="LH2557">
					</p>
					<p class="eu261dc-field">
						<label for="<?php echo esc_attr( $id ); ?>-date"><?php esc_html_e( 'Flight date', 'eu261-delay-checker' ); ?></label>
						<input id="<?php echo esc_attr( $id ); ?>-date" name="flight_date" type="date" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
					</p>
				</div>
				<button type="button" class="eu261dc-button eu261dc-button--quiet" data-eu261dc-lookup><?php esc_html_e( 'Find flight', 'eu261-delay-checker' ); ?></button>
				<p class="eu261dc-hint" data-eu261dc-lookup-status aria-live="polite"></p>
			</fieldset>
		<?php endif; ?>

		<div class="eu261dc-row">
			<p class="eu261dc-field">
				<label for="<?php echo esc_attr( $id ); ?>-departure"><?php esc_html_e( 'From', 'eu261-delay-checker' ); ?></label>
				<input id="<?php echo esc_attr( $id ); ?>-departure" name="departure" type="text" list="<?php echo esc_attr( $id ); ?>-airports" autocomplete="off" spellcheck="false" required placeholder="<?php esc_attr_e( 'City or airport code', 'eu261-delay-checker' ); ?>" data-eu261dc-airport>
			</p>
			<p class="eu261dc-field">
				<label for="<?php echo esc_attr( $id ); ?>-arrival"><?php esc_html_e( 'To', 'eu261-delay-checker' ); ?></label>
				<input id="<?php echo esc_attr( $id ); ?>-arrival" name="arrival" type="text" list="<?php echo esc_attr( $id ); ?>-airports" autocomplete="off" spellcheck="false" required placeholder="<?php esc_attr_e( 'City or airport code', 'eu261-delay-checker' ); ?>" data-eu261dc-airport>
			</p>
		</div>
		<datalist id="<?php echo esc_attr( $id ); ?>-airports"></datalist>

		<fieldset class="eu261dc-group">
			<legend><?php esc_html_e( 'How late did you arrive?', 'eu261-delay-checker' ); ?></legend>
			<div class="eu261dc-row eu261dc-row--tight">
				<p class="eu261dc-field eu261dc-field--unit">
					<input id="<?php echo esc_attr( $id ); ?>-hours" name="delay_hours" type="number" inputmode="numeric" min="0" max="72" step="1" value="0" required>
					<label for="<?php echo esc_attr( $id ); ?>-hours"><?php esc_html_e( 'hours', 'eu261-delay-checker' ); ?></label>
				</p>
				<p class="eu261dc-field eu261dc-field--unit">
					<input id="<?php echo esc_attr( $id ); ?>-mins" name="delay_mins" type="number" inputmode="numeric" min="0" max="59" step="1" value="0" required>
					<label for="<?php echo esc_attr( $id ); ?>-mins"><?php esc_html_e( 'minutes', 'eu261-delay-checker' ); ?></label>
				</p>
			</div>
		</fieldset>

		<fieldset class="eu261dc-group">
			<legend><?php esc_html_e( 'Is the airline based in the EU, Iceland, Norway, Liechtenstein or Switzerland?', 'eu261-delay-checker' ); ?></legend>
			<div class="eu261dc-choices">
				<label><input type="radio" name="airline_eu" value="yes"> <?php esc_html_e( 'Yes', 'eu261-delay-checker' ); ?></label>
				<label><input type="radio" name="airline_eu" value="no"> <?php esc_html_e( 'No', 'eu261-delay-checker' ); ?></label>
				<label><input type="radio" name="airline_eu" value="unknown" checked> <?php esc_html_e( 'Not sure', 'eu261-delay-checker' ); ?></label>
			</div>
		</fieldset>

		<input type="hidden" name="source" value="manual">

		<p class="eu261dc-error" data-eu261dc-error role="alert"></p>

		<button type="submit" class="eu261dc-button"><?php esc_html_e( 'Check compensation', 'eu261-delay-checker' ); ?></button>
	</form>

	<div class="eu261dc-result" data-eu261dc-result aria-live="polite"></div>

	<noscript>
		<p class="eu261dc-error"><?php esc_html_e( 'The compensation checker needs JavaScript. Please turn it on and reload the page.', 'eu261-delay-checker' ); ?></p>
	</noscript>
</section>
