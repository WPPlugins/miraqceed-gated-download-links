<?php defined( 'ABSPATH' ) || exit; ?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $args['lang'] ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( $args['site_name'] ); ?></title>
<?php wp_print_styles( 'gdlinks-download-page' ); ?>
</head>
<body>
<main>
<p class="site"><?php echo esc_html( $args['site_name'] ); ?></p>
<h1><?php esc_html_e( 'This document is not available', 'miraqceed-gated-download-links' ); ?></h1>
<p><?php esc_html_e( 'Please contact the site owner.', 'miraqceed-gated-download-links' ); ?></p>
</main>
</body>
</html>
