<?php
/**
 * Server render fallback for forwp/variable (build copy).
 *
 * @package ForWP\SmartLink
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\ForWP\SmartLink\Variable_Block' ) ) {
	return '';
}

echo \ForWP\SmartLink\Variable_Block::render( is_array( $attributes ) ? $attributes : array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
