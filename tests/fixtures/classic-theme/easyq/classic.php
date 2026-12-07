<?php
/**
 * Stands for the `easyq/classic.php` a classic theme may ship: the theme prints the rendered
 * Q&A page itself (`Frontend_Page_Paths_Test`).
 *
 * @package easyQ
 */

defined( 'ABSPATH' ) || exit;
?>
<main id="fixture-theme-page">
	<?php echo EasyQ\Frontend\Templates::classic_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered blocks, escaped by each block. ?>
</main>
