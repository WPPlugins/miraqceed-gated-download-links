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
<?php if ( '' !== $args['title'] ) : ?>
<h1><?php echo esc_html( $args['title'] ); ?></h1>
<?php endif; ?>
<?php if ( ! empty( $args['notice'] ) ) : ?>
<p role="alert"><?php echo esc_html( $args['notice'] ); ?></p>
<?php endif; ?>
<form method="post" action="">
<input type="hidden" name="gdlinks_nonce" value="<?php echo esc_attr( $args['nonce'] ); ?>">
<button type="submit"><?php esc_html_e( 'Download', 'miraqceed-gated-download-links' ); ?></button>
</form>
</main>
</body>
</html>
