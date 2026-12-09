<?php
/**
 * Single course / lesson: the lesson player inside the theme's page.
 * The site-wide AMK header and footer are added by AMK_Layout.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="content" class="amk-lms-main">
	<?php
	echo AMK_Hub::lesson_player( AMK_Hub::current_lesson() ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
	?>
</main>
<?php
get_footer();
