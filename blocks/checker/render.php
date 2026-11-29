<?php
/**
 * Server render for the eu261dc/checker block.
 *
 * WordPress includes this file each time the block is shown, with
 * $attributes, $content and $block in scope.
 *
 * @var array $attributes Block attributes.
 *
 * @package EU261_Delay_Checker
 */

defined( 'ABSPATH' ) || exit;

$eu261dc_title = isset( $attributes['title'] ) ? trim( (string) $attributes['title'] ) : '';
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes the wrapper attributes. ?>>
	<?php
	// An empty title falls back to the default heading.
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() escapes everything it outputs.
	echo EU261_Delay_Checker\Plugin::instance()->frontend()->render( array_filter( array( 'title' => $eu261dc_title ) ) );
	?>
</div>
