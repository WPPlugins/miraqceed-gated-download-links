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
<h1><?php esc_html_e( 'This download link has expired', 'miraqceed-gated-download-links' ); ?></h1>
<?php if ( '' !== $args['title'] ) : ?>
<p><?php echo esc_html( $args['title'] ); ?></p>
<?php endif; ?>
<?php if ( '' !== $args['back_url'] ) : ?>
<p><a class="btn" href="<?php echo esc_url( $args['back_url'] ); ?>"><?php esc_html_e( 'Request the document again', 'miraqceed-gated-download-links' ); ?></a></p>
<?php endif; ?>
</main>
</body>
</html>
