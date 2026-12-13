<?php
/**
 * Leafy child theme functions.
 */

define( 'LEAFY_GA4_MEASUREMENT_ID', '' ); // e.g. 'G-XXXXXXXXXX' - fill in once you create a GA4 property.

/* -------------------------------------------------------------------
 * Assets
 * ---------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'leafy-google-fonts', 'https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Jost:wght@400;500;600;700&display=swap', array(), null );
	wp_enqueue_style( 'storefront-style', get_template_directory_uri() . '/style.css' );
}, 20 );

// Storefront auto-enqueues the child theme's style.css itself as
// 'storefront-child-style' - loading it a second time under our own
// handle ('leafy-style') just duplicated the download AND, since it was
// queued before 'storefront-woocommerce-style', let WooCommerce's CSS
// override ours on every matching selector (cart count, footer links,
// etc). Make the one Storefront already loads depend on WooCommerce's
// stylesheet instead, so it's always the last word in the cascade.
add_action( 'wp_enqueue_scripts', function () {
	global $wp_styles;
	if ( isset( $wp_styles->registered['storefront-child-style'] ) ) {
		$wp_styles->registered['storefront-child-style']->deps[] = 'storefront-woocommerce-style';
	}
}, 99 );

/* -------------------------------------------------------------------
 * Performance: trim default WP/WooCommerce overhead that loads on
 * every page regardless of whether it's used.
 * ---------------------------------------------------------------- */
// Emoji detection script + styles (saves 2 requests + ~15KB on every page).
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
remove_action( 'admin_print_styles', 'print_emoji_styles' );
remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

// WooCommerce order-attribution tracking (sourcebuster.js) - marketing
// attribution analytics, not needed for this build; ~190KB on every page.
add_filter( 'woocommerce_order_attribution_hooked_fields', '__return_false' );
remove_action( 'wp_enqueue_scripts', array( 'Automattic\WooCommerce\Internal\Orders\OrderAttributionController', 'enqueue_scripts' ) );
add_action( 'wp_enqueue_scripts', function () {
	wp_dequeue_script( 'sourcebuster-js' );
	wp_dequeue_script( 'wc-order-attribution' );
}, 100 );

// Product gallery: every product now has two images (Leafy packshot +
// a lifestyle photo of the tea), so keep FlexSlider for the clickable
// thumbnail strip. Zoom + the PhotoSwipe lightbox stay off (~50KB that
// adds little at these image sizes).
add_action( 'wp_loaded', function () {
	remove_theme_support( 'wc-product-gallery-zoom' );
	remove_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );
} );

/* -------------------------------------------------------------------
 * Tiny EN/DA helper for theme-owned UI text. Polylang switches the
 * locale per page, so WooCommerce's own strings already come from the
 * Danish language pack - this covers the strings the theme prints.
 * ---------------------------------------------------------------- */
function leafy_is_da() {
	return function_exists( 'pll_current_language' ) && 'da' === pll_current_language();
}
function leafy_t( $en, $da ) {
	return leafy_is_da() ? $da : $en;
}

// Stripe's JS (~1.2MB) otherwise preloads on every product/cart page "just
// in case" a payment button is shown there, even with express checkout off.
// Payment still works fully on the checkout page itself.
add_filter( 'wc_stripe_load_scripts_on_product_page_when_prbs_disabled', '__return_false' );
add_filter( 'wc_stripe_load_scripts_on_cart_page_when_prbs_disabled', '__return_false' );

// The filters above only cover the classic cart. The Cart *block* loads
// Stripe through its blocks integration (stripe.js ~1.2MB + upe-blocks.js
// ~260KB) even though no payment or express button is shown on the cart
// (Link/express buttons are limited to the checkout in Stripe settings).
// The block adds them as *dependencies* of its own script while rendering,
// so take them out of that dependency list right before the footer
// scripts are printed (cart page only - the checkout keeps Stripe).
add_action( 'wp_footer', function () {
	if ( ! function_exists( 'is_cart' ) || ! is_cart() ) {
		return;
	}
	global $wp_scripts;
	$stripe = array( 'wc-stripe-blocks-integration', 'stripe', 'wc_stripe_express_checkout' );
	foreach ( $wp_scripts->registered as $script ) {
		if ( ! empty( $script->deps ) && array_intersect( $script->deps, $stripe ) ) {
			$script->deps = array_values( array_diff( $script->deps, $stripe ) );
		}
	}
	foreach ( $stripe as $handle ) {
		wp_dequeue_script( $handle );
	}
}, 1 );

// Real product/lifestyle photography compresses much better than the
// WordPress default (82%) without a visible quality difference at the
// sizes these actually render at - this alone saves ~25% per thumbnail.
add_filter( 'wp_editor_set_quality', function ( $quality, $context ) {
	return 60;
}, 10, 2 );

// Dashicons only needed in wp-admin, not on the public site.
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_admin_bar_showing() ) {
		wp_dequeue_style( 'dashicons' );
	}
}, 100 );

// Storefront's own default Google Font (Source Sans Pro, ~45KB) is never
// used - Leafy loads its own Playfair Display / Jost instead.
add_action( 'wp_enqueue_scripts', function () {
	wp_dequeue_style( 'storefront-fonts' );
	// 'storefront-woocommerce-style' lists 'storefront-icons' as a hard
	// dependency. Deregistering it outright breaks that dependency chain -
	// WP silently refuses to print storefront-woocommerce-style at all if
	// one of its deps doesn't exist. Re-register it as an empty placeholder
	// (no src) instead: the dependency still resolves, but nothing loads.
	wp_deregister_style( 'storefront-icons' );
	wp_register_style( 'storefront-icons', false );
	// jQuery Migrate patches long-deprecated jQuery APIs our code never
	// calls; safe to drop on a site with no legacy-plugin dependencies.
	// 'jquery' depends on it by default, so re-register without that dep
	// rather than dequeuing it directly (same dependency-chain issue as
	// the icons stylesheet above).
	wp_deregister_script( 'jquery' );
	wp_register_script( 'jquery', includes_url( '/js/jquery/jquery.min.js' ), array(), null, true );
	wp_dequeue_style( 'storefront-gutenberg-blocks' );
}, 100 );

/* -------------------------------------------------------------------
 * Brand mark: a teacup-and-leaf icon, as a "Leafy" wordmark lockup in
 * the header and a circular badge in the footer. Colors match the
 * theme's existing CSS custom properties (--leafy-green-dark/gold/cream).
 * ---------------------------------------------------------------- */
function leafy_mark_icon( $green = '#2f4a3c', $gold = '#c9a86a', $cream = '#faf6ee', $size = 44 ) {
	return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 64 64" aria-hidden="true" focusable="false">
		<path d="M32 31 C21 24 22 9 41 3 C44 17 41 27 32 31 Z" fill="' . esc_attr( $gold ) . '"></path>
		<path d="M32 31 C34 23 37 13 41 3" fill="none" stroke="' . esc_attr( $green ) . '" stroke-width="1.6" stroke-linecap="round"></path>
		<path d="M13 34 H51 A19 19 0 0 1 13 34 Z" fill="' . esc_attr( $green ) . '"></path>
		<path d="M50 38 h3 a5 5 0 0 1 0 10 h-5" fill="none" stroke="' . esc_attr( $green ) . '" stroke-width="3" stroke-linecap="round"></path>
		<path d="M10 59 H54" stroke="' . esc_attr( $green ) . '" stroke-width="3" stroke-linecap="round"></path>
	</svg>';
}

function leafy_badge_svg( $green = '#2f4a3c', $gold = '#c9a86a', $cream = '#faf6ee', $size = 120 ) {
	ob_start();
	?>
	<svg width="<?php echo (int) $size; ?>" height="<?php echo (int) $size; ?>" viewBox="0 0 200 200" role="img" aria-label="Leafy">
		<defs>
			<path id="leafyArcTop" d="M30 100 A70 70 0 0 1 170 100"></path>
			<path id="leafyArcBottom" d="M24 100 A76 76 0 0 0 176 100"></path>
		</defs>
		<circle cx="100" cy="100" r="96" fill="<?php echo esc_attr( $green ); ?>"></circle>
		<circle cx="100" cy="100" r="86" fill="none" stroke="<?php echo esc_attr( $gold ); ?>" stroke-width="1.5"></circle>
		<text font-family="'Playfair Display', serif" font-weight="700" font-size="17" letter-spacing="5" fill="<?php echo esc_attr( $cream ); ?>"><textPath href="#leafyArcTop" startOffset="50%" text-anchor="middle">LEAFY</textPath></text>
		<text font-family="'Jost', sans-serif" font-weight="500" font-size="11" letter-spacing="3" fill="<?php echo esc_attr( $gold ); ?>"><textPath href="#leafyArcBottom" startOffset="50%" text-anchor="middle">LOOSE LEAF TEA</textPath></text>
		<g transform="translate(68 66) scale(1)">
			<path d="M32 31 C21 24 22 9 41 3 C44 17 41 27 32 31 Z" fill="<?php echo esc_attr( $gold ); ?>"></path>
			<path d="M32 31 C34 23 37 13 41 3" fill="none" stroke="<?php echo esc_attr( $green ); ?>" stroke-width="1.6" stroke-linecap="round"></path>
			<path d="M13 34 H51 A19 19 0 0 1 13 34 Z" fill="<?php echo esc_attr( $cream ); ?>"></path>
			<path d="M50 38 h3 a5 5 0 0 1 0 10 h-5" fill="none" stroke="<?php echo esc_attr( $cream ); ?>" stroke-width="3" stroke-linecap="round"></path>
			<path d="M10 59 H54" stroke="<?php echo esc_attr( $cream ); ?>" stroke-width="3" stroke-linecap="round"></path>
		</g>
	</svg>
	<?php
	return ob_get_clean();
}

// Pluggable override: Storefront only defines this if it isn't already
// defined, and the child theme's functions.php loads before the parent's,
// so this definition wins cleanly (no hook-timing workaround needed).
function storefront_site_title_or_logo( $echo = true ) {
	$tag  = is_home() ? 'h1' : 'div';
	$html = '<' . esc_attr( $tag ) . ' class="beta site-title leafy-site-title">';
	$html .= '<a href="' . esc_url( home_url( '/' ) ) . '" rel="home">';
	$html .= leafy_mark_icon();
	$html .= '<span class="leafy-wordmark">' . esc_html( get_bloginfo( 'name' ) ) . '</span>';
	$html .= '</a></' . esc_attr( $tag ) . '>';

	if ( '' !== get_bloginfo( 'description' ) ) {
		$html .= '<p class="site-description">' . esc_html( leafy_t( get_bloginfo( 'description', 'display' ), 'Løs te af høj kvalitet og tilbehør' ) ) . '</p>';
	}

	if ( ! $echo ) {
		return $html;
	}
	echo $html; // phpcs:ignore -- already escaped above.
}

/* -------------------------------------------------------------------
 * Account icon in the header, next to the cart - same spot on every
 * page (hooked just before storefront_header_cart at 60).
 * ---------------------------------------------------------------- */
add_action( 'storefront_header', 'leafy_header_account', 59 );
function leafy_header_account() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	$account_url = get_permalink( wc_get_page_id( 'myaccount' ) );
	if ( ! $account_url ) {
		return;
	}
	$label = is_user_logged_in() ? __( 'My Account', 'leafy' ) : __( 'Log In', 'leafy' );
	echo '<ul id="site-header-account" class="site-header-account menu">';
	echo '<li><a href="' . esc_url( $account_url ) . '" class="header-account-link" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">' . leafy_icon( 'user' ) . '</a></li>';
	echo '</ul>';
}

/* -------------------------------------------------------------------
 * Language switcher in the top bar (Polylang)
 * ---------------------------------------------------------------- */
add_action( 'storefront_header', 'leafy_top_bar', 1 );
function leafy_top_bar() {
	echo '<div class="leafy-top-bar">';
	echo esc_html( leafy_t( 'Free shipping in Denmark over 500 DKK', 'Gratis fragt i Danmark over 500 kr.' ) ) . ' &middot; ';
	echo '<a href="' . esc_url( leafy_shop_url() ) . '">' . esc_html( leafy_t( 'Shop loose leaf tea', 'Køb løs te' ) ) . '</a>';

	if ( function_exists( 'pll_the_languages' ) ) {
		$languages = pll_the_languages( array( 'raw' => 1 ) );
		if ( ! empty( $languages ) ) {
			echo '<span class="leafy-lang-switcher">';
			foreach ( $languages as $lang ) {
				$class = $lang['current_lang'] ? 'active' : '';
				echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $lang['url'] ) . '">' . esc_html( strtoupper( $lang['slug'] ) ) . '</a>';
			}
			echo '</span>';
		}
	}
	echo '</div>';
}

/* -------------------------------------------------------------------
 * GA4 snippet (digital marketing - analytics)
 * ---------------------------------------------------------------- */
add_action( 'wp_head', function () {
	if ( empty( LEAFY_GA4_MEASUREMENT_ID ) ) {
		return;
	}
	$id = esc_js( LEAFY_GA4_MEASUREMENT_ID );
	echo "<script async src=\"https://www.googletagmanager.com/gtag/js?id={$id}\"></script>\n";
	echo "<script>\nwindow.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());\ngtag('config', '{$id}');\n</script>\n";
}, 1 );

/* -------------------------------------------------------------------
 * Avoid a duplicate <title> tag: Yoast SEO renders its own, but the
 * core title-tag output (from Storefront's theme support) can still
 * fire at the same wp_head priority depending on plugin load order.
 * ---------------------------------------------------------------- */
add_action( 'wp_head', function () {
	remove_action( 'wp_head', '_wp_render_title_tag', 1 );
	remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
	remove_action( 'wp_head', 'gutenberg_render_title_tag', 1 );
}, 0 );

/* -------------------------------------------------------------------
 * Open Graph fallback site name (Yoast handles most of this; this is
 * just a safety net for default site meta).
 * ---------------------------------------------------------------- */
add_action( 'wp_head', function () {
	echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";
}, 2 );

/* -------------------------------------------------------------------
 * Testimonials (admin-manageable: name, quote, photo via featured image)
 * ---------------------------------------------------------------- */
add_action( 'init', function () {
	register_post_type( 'leafy_testimonial', array(
		'label'        => 'Testimonials',
		'labels'       => array(
			'name'          => 'Testimonials',
			'singular_name' => 'Testimonial',
			'add_new_item'  => 'Add New Testimonial',
			'edit_item'     => 'Edit Testimonial',
		),
		'public'       => false,
		'show_ui'      => true,
		'show_in_menu' => true,
		'menu_icon'    => 'dashicons-format-quote',
		'supports'     => array( 'title', 'editor', 'thumbnail' ),
		'menu_position' => 25,
	) );
} );

add_filter( 'post_type_labels_leafy_testimonial', function ( $labels ) {
	$labels->title = 'Customer name';
	return $labels;
} );

add_action( 'admin_init', function () {
	add_post_type_support( 'leafy_testimonial', 'thumbnail' );
} );

function leafy_render_testimonials() {
	$testimonials = get_posts( array(
		'post_type'      => 'leafy_testimonial',
		'posts_per_page' => 6,
		'orderby'        => 'menu_order date',
		'order'          => 'ASC',
	) );

	if ( empty( $testimonials ) ) {
		return;
	}
	ob_start();
	?>
	<section class="leafy-section leafy-testimonials">
		<div class="leafy-section-title">
			<h2><?php esc_html_e( 'What Our Customers Say', 'leafy' ); ?></h2>
			<p><?php esc_html_e( 'Real words from real tea drinkers.', 'leafy' ); ?></p>
		</div>
		<div class="leafy-testimonials-grid">
			<?php foreach ( $testimonials as $t ) : ?>
				<figure class="leafy-testimonial-card">
					<?php if ( has_post_thumbnail( $t->ID ) ) : ?>
						<?php echo get_the_post_thumbnail( $t->ID, 'thumbnail', array( 'alt' => esc_attr( get_the_title( $t->ID) ), 'loading' => 'lazy' ) ); ?>
					<?php endif; ?>
					<blockquote>&ldquo;<?php echo esc_html( wp_strip_all_tags( $t->post_content ) ); ?>&rdquo;</blockquote>
					<figcaption><?php echo esc_html( get_the_title( $t->ID ) ); ?></figcaption>
				</figure>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/* -------------------------------------------------------------------
 * Newsletter signup -> custom post type "leafy_subscriber"
 * ---------------------------------------------------------------- */
add_action( 'init', function () {
	register_post_type( 'leafy_subscriber', array(
		'label'        => 'Newsletter Subscribers',
		'public'       => false,
		'show_ui'      => true,
		'show_in_menu' => true,
		'menu_icon'    => 'dashicons-email-alt',
		'supports'     => array( 'title' ),
		'capabilities' => array( 'create_posts' => 'do_not_allow' ),
		'map_meta_cap' => true,
	) );
} );

add_action( 'admin_post_leafy_newsletter_signup', 'leafy_handle_newsletter_signup' );
add_action( 'admin_post_nopriv_leafy_newsletter_signup', 'leafy_handle_newsletter_signup' );
function leafy_handle_newsletter_signup() {
	$redirect = wp_get_referer() ? wp_get_referer() : home_url( '/' );

	if ( ! isset( $_POST['leafy_newsletter_nonce'] ) || ! wp_verify_nonce( $_POST['leafy_newsletter_nonce'], 'leafy_newsletter' ) ) {
		wp_safe_redirect( add_query_arg( 'leafy_newsletter', 'error', $redirect ) );
		exit;
	}

	$email = isset( $_POST['leafy_email'] ) ? sanitize_email( wp_unslash( $_POST['leafy_email'] ) ) : '';

	if ( empty( $email ) || ! is_email( $email ) ) {
		wp_safe_redirect( add_query_arg( 'leafy_newsletter', 'invalid', $redirect ) );
		exit;
	}

	$existing = get_page_by_title( $email, OBJECT, 'leafy_subscriber' );
	if ( ! $existing ) {
		wp_insert_post( array(
			'post_type'   => 'leafy_subscriber',
			'post_title'  => $email,
			'post_status' => 'publish',
		) );
	}

	wp_safe_redirect( add_query_arg( 'leafy_newsletter', 'success', $redirect ) );
	exit;
}

/* -------------------------------------------------------------------
 * Contact page: [leafy_contact_page] renders the whole page (intro,
 * quick-contact cards, form + FAQ) in the visitor's language.
 * [leafy_contact_form] still renders just the form.
 * ---------------------------------------------------------------- */
define( 'LEAFY_CONTACT_EMAIL', 'hello@leafytea.example' );
define( 'LEAFY_CONTACT_ADDRESS', 'Nørrebrogade 45, 2200 København N' );

function leafy_contact_topics() {
	return array(
		'order'     => leafy_t( 'An order I placed', 'En ordre, jeg har afgivet' ),
		'product'   => leafy_t( 'Choosing a tea', 'Hjælp til at vælge te' ),
		'wholesale' => leafy_t( 'Wholesale / cafés', 'Engros / caféer' ),
		'other'     => leafy_t( 'Something else', 'Noget andet' ),
	);
}

add_shortcode( 'leafy_contact_form', 'leafy_render_contact_form' );
function leafy_render_contact_form() {
	$status = isset( $_GET['leafy_contact'] ) ? sanitize_key( $_GET['leafy_contact'] ) : '';
	$topic  = isset( $_GET['topic'] ) ? sanitize_key( $_GET['topic'] ) : '';
	ob_start();

	if ( 'success' === $status ) {
		?>
		<div class="leafy-contact-success" role="status" tabindex="-1" id="leafy-contact-result">
			<span class="icon-badge"><?php echo leafy_icon( 'envelope' ); ?></span>
			<h2><?php echo esc_html( leafy_t( 'Thanks - your message is on its way!', 'Tak - din besked er sendt!' ) ); ?></h2>
			<p><?php echo esc_html( leafy_t( 'We usually reply within one business day. Keep an eye on your inbox (and the spam folder, just in case).', 'Vi svarer normalt inden for én hverdag. Hold øje med din indbakke (og spam-mappen, for en sikkerheds skyld).' ) ); ?></p>
			<a class="button" href="<?php echo esc_url( leafy_shop_url() ); ?>"><?php echo esc_html( leafy_t( 'Back to the shop', 'Tilbage til butikken' ) ); ?></a>
		</div>
		<?php
		return ob_get_clean();
	}

	if ( 'error' === $status ) {
		echo '<p class="leafy-contact-error" role="alert" id="leafy-contact-result">' . esc_html( leafy_t( 'Please fill in your name, a valid email address and a message.', 'Udfyld venligst navn, en gyldig e-mailadresse og en besked.' ) ) . '</p>';
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="leafy-contact-form" novalidate>
		<input type="hidden" name="action" value="leafy_contact_submit">
		<?php wp_nonce_field( 'leafy_contact', 'leafy_contact_nonce' ); ?>

		<fieldset class="leafy-topics">
			<legend><?php echo esc_html( leafy_t( 'What can we help with?', 'Hvad kan vi hjælpe med?' ) ); ?></legend>
			<?php $first = true; foreach ( leafy_contact_topics() as $key => $label ) : ?>
				<label class="leafy-topic">
					<input type="radio" name="leafy_topic" value="<?php echo esc_attr( $key ); ?>" <?php checked( $topic ? $topic === $key : $first ); ?>>
					<span><?php echo esc_html( $label ); ?></span>
				</label>
			<?php $first = false; endforeach; ?>
		</fieldset>

		<div class="leafy-field-row">
			<p class="leafy-field">
				<label for="leafy-name"><?php echo esc_html( leafy_t( 'Your name', 'Dit navn' ) ); ?></label>
				<input type="text" id="leafy-name" name="leafy_name" autocomplete="name" required>
			</p>
			<p class="leafy-field">
				<label for="leafy-email"><?php echo esc_html( leafy_t( 'Email address', 'E-mailadresse' ) ); ?></label>
				<input type="email" id="leafy-email" name="leafy_email" autocomplete="email" required>
			</p>
		</div>
		<p class="leafy-field leafy-field--order">
			<label for="leafy-order"><?php echo esc_html( leafy_t( 'Order number', 'Ordrenummer' ) ); ?> <span class="optional"><?php echo esc_html( leafy_t( '(optional)', '(valgfrit)' ) ); ?></span></label>
			<input type="text" id="leafy-order" name="leafy_order" inputmode="numeric" placeholder="<?php echo esc_attr( leafy_t( 'e.g. 1042', 'fx 1042' ) ); ?>">
		</p>
		<p class="leafy-field">
			<label for="leafy-message"><?php echo esc_html( leafy_t( 'Message', 'Besked' ) ); ?></label>
			<textarea id="leafy-message" name="leafy_message" rows="6" required placeholder="<?php echo esc_attr( leafy_t( 'How can we help?', 'Hvordan kan vi hjælpe?' ) ); ?>"></textarea>
		</p>
		<?php // Honeypot: real visitors never see or fill this field. ?>
		<p class="leafy-hp" aria-hidden="true"><label>Website <input type="text" name="leafy_website" tabindex="-1" autocomplete="off"></label></p>

		<div class="leafy-form-footer">
			<button type="submit" class="button"><?php echo esc_html( leafy_t( 'Send message', 'Send besked' ) ); ?></button>
			<p class="leafy-form-privacy"><?php echo esc_html( leafy_t( 'We only use your details to answer you.', 'Vi bruger kun dine oplysninger til at svare dig.' ) ); ?></p>
		</div>
	</form>
	<script>
	(function () {
		var f = document.currentScript.previousElementSibling;
		f.addEventListener('submit', function (e) {
			var bad = null;
			f.querySelectorAll('[required]').forEach(function (el) {
				var ok = el.value.trim() !== '' && (el.type !== 'email' || /\S+@\S+\.\S+/.test(el.value));
				el.closest('.leafy-field').classList.toggle('has-error', !ok);
				el.setAttribute('aria-invalid', ok ? 'false' : 'true');
				if (!ok && !bad) bad = el;
			});
			if (bad) { e.preventDefault(); bad.focus(); }
		});
		var r = document.getElementById('leafy-contact-result');
		if (r) { r.scrollIntoView({ block: 'center' }); }
	})();
	</script>
	<?php
	return ob_get_clean();
}

add_shortcode( 'leafy_contact_page', function () {
	$email      = LEAFY_CONTACT_EMAIL;
	$maps       = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( LEAFY_CONTACT_ADDRESS . ', Denmark' );
	$account    = wc_get_page_permalink( 'myaccount' );
	$returns    = leafy_page_url( (int) get_option( 'woocommerce_refund_returns_page_id' ) );
	$photo      = wp_get_attachment_image( 147, 'large', false, array( 'class' => 'leafy-contact-hero__img', 'alt' => leafy_t( 'Shelves of loose leaf tea in the Leafy shop', 'Hylder med løs te i Leafys butik' ) ) );
	$faq        = array(
		array(
			leafy_t( 'When will my order arrive?', 'Hvornår kommer min ordre?' ),
			leafy_t( 'We pack orders within 1-2 business days. Delivery in Denmark takes 1-2 days, Europe 3-5 days and the UK, US, Canada, Australia and New Zealand 5-10 days.', 'Vi pakker ordrer inden for 1-2 hverdage. Levering i Danmark tager 1-2 dage, Europa 3-5 dage og Storbritannien, USA, Canada, Australien og New Zealand 5-10 dage.' ),
		),
		array(
			leafy_t( 'Do you offer free shipping?', 'Tilbyder I gratis fragt?' ),
			leafy_t( 'Yes - free delivery on orders over 500 kr. in Denmark and over 800 kr. in the rest of Europe.', 'Ja - gratis levering ved køb over 500 kr. i Danmark og over 800 kr. i resten af Europa.' ),
		),
		array(
			leafy_t( 'Can I return something?', 'Kan jeg returnere en vare?' ),
			sprintf( leafy_t( 'Unopened teas and unused accessories can be returned within 30 days. <a href="%s">Read the returns policy</a>.', 'Uåbnet te og ubrugt tilbehør kan returneres inden for 30 dage. <a href="%s">Læs returpolitikken</a>.' ), esc_url( $returns ) ),
		),
		array(
			leafy_t( 'Which payment methods do you accept?', 'Hvilke betalingsmetoder tager I imod?' ),
			leafy_t( 'All major debit and credit cards, paid securely through Stripe. We never see or store your card details.', 'Alle almindelige debet- og kreditkort, betalt sikkert via Stripe. Vi ser eller gemmer aldrig dine kortoplysninger.' ),
		),
		array(
			leafy_t( 'Do you sell wholesale to cafés?', 'Sælger I engros til caféer?' ),
			leafy_t( 'We do. Choose "Wholesale / cafés" in the form and tell us a little about your place - we will send our wholesale price list.', 'Ja. Vælg "Engros / caféer" i formularen og fortæl lidt om jeres sted - så sender vi vores engrosprisliste.' ),
		),
	);
	ob_start();
	?>
	<section class="leafy-contact-hero">
		<div class="leafy-contact-hero__text">
			<span class="leafy-eyebrow"><?php echo esc_html( leafy_t( 'Contact', 'Kontakt' ) ); ?></span>
			<h1><?php echo esc_html( leafy_t( 'We\'d love to hear from you', 'Vi hører gerne fra dig' ) ); ?></h1>
			<p><?php echo esc_html( leafy_t( 'Questions about an order, help choosing a tea or a wholesale enquiry - a real person from our Copenhagen team will get back to you.', 'Spørgsmål om en ordre, hjælp til at vælge te eller en engrosforespørgsel - en rigtig person fra vores team i København vender tilbage til dig.' ) ); ?></p>
			<p class="leafy-reply-time"><span class="dot" aria-hidden="true"></span><?php echo esc_html( leafy_t( 'We usually reply within 1 business day', 'Vi svarer normalt inden for 1 hverdag' ) ); ?></p>
		</div>
		<?php if ( $photo ) : ?><div class="leafy-contact-hero__media"><?php echo $photo; // phpcs:ignore -- core image markup. ?></div><?php endif; ?>
	</section>

	<div class="leafy-contact-cards">
		<a class="leafy-contact-card" href="mailto:<?php echo esc_attr( $email ); ?>">
			<span class="icon-badge"><?php echo leafy_icon( 'envelope' ); ?></span>
			<strong><?php echo esc_html( leafy_t( 'Email us', 'Skriv til os' ) ); ?></strong>
			<span><?php echo esc_html( $email ); ?></span>
		</a>
		<a class="leafy-contact-card" href="<?php echo esc_url( $maps ); ?>" target="_blank" rel="noopener">
			<span class="icon-badge"><?php echo leafy_icon( 'globe' ); ?></span>
			<strong><?php echo esc_html( leafy_t( 'Find us', 'Find os' ) ); ?></strong>
			<span><?php echo esc_html( LEAFY_CONTACT_ADDRESS ); ?></span>
			<em><?php echo esc_html( leafy_t( 'Open in Google Maps', 'Åbn i Google Maps' ) ); ?> &rarr;</em>
		</a>
		<a class="leafy-contact-card" href="<?php echo esc_url( $account ); ?>">
			<span class="icon-badge"><?php echo leafy_icon( 'cycle' ); ?></span>
			<strong><?php echo esc_html( leafy_t( 'Track an order', 'Følg en ordre' ) ); ?></strong>
			<span><?php echo esc_html( leafy_t( 'See order status and history in your account', 'Se ordrestatus og historik på din konto' ) ); ?></span>
		</a>
	</div>

	<div class="leafy-contact-main">
		<div class="leafy-contact-form-card">
			<h2><?php echo esc_html( leafy_t( 'Send us a message', 'Send os en besked' ) ); ?></h2>
			<?php echo leafy_render_contact_form(); // phpcs:ignore -- escaped inside. ?>
		</div>
		<aside class="leafy-contact-faq">
			<h2><?php echo esc_html( leafy_t( 'Quick answers', 'Hurtige svar' ) ); ?></h2>
			<?php foreach ( $faq as $i => $qa ) : ?>
				<details<?php echo 0 === $i ? ' open' : ''; ?>>
					<summary><?php echo esc_html( $qa[0] ); ?></summary>
					<p><?php echo wp_kses( $qa[1], array( 'a' => array( 'href' => array() ) ) ); ?></p>
				</details>
			<?php endforeach; ?>
			<div class="leafy-contact-note">
				<strong><?php echo esc_html( leafy_t( 'Hand-packed in Copenhagen', 'Pakket i hånden i København' ) ); ?></strong>
				<span><?php echo esc_html( leafy_t( 'Our team answers every message ourselves - no bots, no call centre.', 'Vores team besvarer selv alle beskeder - ingen robotter, intet callcenter.' ) ); ?></span>
			</div>
		</aside>
	</div>
	<?php
	return ob_get_clean();
} );

add_action( 'admin_post_leafy_contact_submit', 'leafy_handle_contact_submit' );
add_action( 'admin_post_nopriv_leafy_contact_submit', 'leafy_handle_contact_submit' );
function leafy_handle_contact_submit() {
	$redirect = remove_query_arg( array( 'leafy_contact', 'topic' ), wp_get_referer() ? wp_get_referer() : home_url( '/' ) );

	if ( ! isset( $_POST['leafy_contact_nonce'] ) || ! wp_verify_nonce( $_POST['leafy_contact_nonce'], 'leafy_contact' ) ) {
		wp_safe_redirect( $redirect );
		exit;
	}

	// Honeypot filled in = bot. Pretend it worked, send nothing.
	if ( ! empty( $_POST['leafy_website'] ) ) {
		wp_safe_redirect( add_query_arg( 'leafy_contact', 'success', $redirect ) );
		exit;
	}

	$topics  = leafy_contact_topics();
	$topic   = sanitize_key( wp_unslash( $_POST['leafy_topic'] ?? 'other' ) );
	$topic   = isset( $topics[ $topic ] ) ? $topic : 'other';
	$name    = sanitize_text_field( wp_unslash( $_POST['leafy_name'] ?? '' ) );
	$email   = sanitize_email( wp_unslash( $_POST['leafy_email'] ?? '' ) );
	$order   = sanitize_text_field( wp_unslash( $_POST['leafy_order'] ?? '' ) );
	$message = sanitize_textarea_field( wp_unslash( $_POST['leafy_message'] ?? '' ) );

	if ( ! $name || ! is_email( $email ) || ! $message ) {
		wp_safe_redirect( add_query_arg( array( 'leafy_contact' => 'error', 'topic' => $topic ), $redirect ) . '#leafy-contact-result' );
		exit;
	}

	$body = $message . "\n\n---\nTopic: {$topics[ $topic ]}\n" . ( $order ? "Order: #{$order}\n" : '' ) . "From: {$name} <{$email}>";
	wp_mail(
		get_option( 'admin_email' ),
		sprintf( '[Leafy] %s - %s', $topics[ $topic ], $name ),
		$body,
		array( 'Reply-To: ' . $name . ' <' . $email . '>' )
	);

	wp_safe_redirect( add_query_arg( 'leafy_contact', 'success', $redirect ) . '#leafy-contact-result' );
	exit;
}

/* -------------------------------------------------------------------
 * Responsive, privacy-friendly YouTube embed shortcode.
 * Usage: [leafy_video id="VIDEO_ID" title="Accessible title"]
 * ---------------------------------------------------------------- */
add_shortcode( 'leafy_video', function ( $atts ) {
	$atts = shortcode_atts( array(
		'id'    => '',
		'title' => 'Video',
	), $atts, 'leafy_video' );

	if ( empty( $atts['id'] ) ) {
		return '';
	}

	// Facade pattern: load only a static thumbnail + play button until clicked,
	// so the YouTube player (several MB of JS/CSS) never loads unless requested.
	return sprintf(
		'<button type="button" class="leafy-video-facade" data-video-id="%1$s" aria-label="%2$s">' .
		'<img src="https://i.ytimg.com/vi/%1$s/maxresdefault.jpg" alt="%2$s" loading="lazy" width="1280" height="720">' .
		'<span class="leafy-video-play" aria-hidden="true">&#9658;</span>' .
		'</button>',
		esc_attr( $atts['id'] ),
		esc_attr( $atts['title'] )
	);
} );

add_action( 'wp_footer', function () {
	?>
	<script>
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.leafy-video-facade');
		if (!btn) return;
		var id = btn.getAttribute('data-video-id');
		var title = btn.getAttribute('aria-label') || 'Video';
		var wrap = document.createElement('div');
		wrap.className = 'leafy-video-wrap';
		var iframe = document.createElement('iframe');
		iframe.src = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1';
		iframe.title = title;
		iframe.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture');
		iframe.setAttribute('allowfullscreen', '');
		iframe.style.border = '0';
		wrap.appendChild(iframe);
		btn.replaceWith(wrap);
	});
	</script>
	<?php
}, 100 );

/* -------------------------------------------------------------------
 * Photo grid shortcode - [leafy_photo_grid ids="12,13,14"]
 * ---------------------------------------------------------------- */
add_shortcode( 'leafy_photo_grid', function ( $atts ) {
	$atts = shortcode_atts( array( 'ids' => '' ), $atts, 'leafy_photo_grid' );
	$ids = array_filter( array_map( 'intval', explode( ',', $atts['ids'] ) ) );
	if ( empty( $ids ) ) {
		return '';
	}
	$out = '<div class="leafy-photo-grid">';
	foreach ( $ids as $id ) {
		$out .= wp_get_attachment_image( $id, 'medium', false, array( 'loading' => 'lazy' ) );
	}
	$out .= '</div>';
	return $out;
} );

/* -------------------------------------------------------------------
 * Hand-drawn line icon set (replaces emoji, which render inconsistently
 * across browsers/OSes and read as a generic/templated choice).
 * ---------------------------------------------------------------- */
function leafy_icon( $name ) {
	$icons = array(
		'leaf'     => '<path d="M4 20c0-9 5-15 15-16-1 10-7 15-16 16z"/><path d="M6.5 17.5c3-4 6-7 10.5-11.5"/>',
		'teacup'   => '<path d="M4 9.5h12v4.5a5.8 5.8 0 0 1-5.8 5.8h-.4A5.8 5.8 0 0 1 4 14V9.5z"/><path d="M16 10.3h1.6a2.3 2.3 0 0 1 0 4.6H16"/><path d="M4 20h12"/><path d="M8.3 4c-.7.8-.7 1.6 0 2.4M11.7 4c-.7.8-.7 1.6 0 2.4"/>',
		'berries'  => '<circle cx="8.6" cy="14.2" r="4"/><circle cx="15.2" cy="10" r="3"/><path d="M13.8 5.3c1 0 1.9.7 2.1 1.9"/><path d="M7.7 9.9c.3-1.5 1.3-2.4 2.8-2.8"/>',
		'sprig'    => '<path d="M12 21V6"/><path d="M12 9.5c0-2.6-2-4.2-5-4.2.2 2.9 2.2 4.4 5 4.2z"/><path d="M12 13.5c0-2.6 2-4.2 5-4.2-.2 2.9-2.2 4.4-5 4.2z"/><path d="M12 17.3c0-2.1-1.6-3.3-3.8-3.3.1 2.3 1.7 3.6 3.8 3.3z"/>',
		'gift'     => '<rect x="4" y="9.5" width="16" height="10.5" rx="1"/><path d="M4 13.3h16"/><path d="M12 9.5V20"/><path d="M12 9.5c-1.3-2.8-3.1-3.8-4.5-3-1 .6-1 1.8 0 2.4.9.5 2.6.7 4.5.6z"/><path d="M12 9.5c1.3-2.8 3.1-3.8 4.5-3 1 .6 1 1.8 0 2.4-.9.5-2.6.7-4.5.6z"/>',
		'mug'      => '<path d="M5 9.5h11v6.3A4.2 4.2 0 0 1 11.8 20H9.2A4.2 4.2 0 0 1 5 15.8V9.5z"/><path d="M16 11.3h1.7a2 2 0 0 1 0 4H16"/><circle cx="10.5" cy="5.8" r="1.3"/><path d="M10.5 3.3v-1"/>',
		'globe'    => '<circle cx="12" cy="12" r="8.2"/><path d="M3.8 12h16.4"/><path d="M12 3.8c2.5 2.2 3.8 5 3.8 8.2s-1.3 6-3.8 8.2c-2.5-2.2-3.8-5-3.8-8.2s1.3-6 3.8-8.2z"/>',
		'cycle'    => '<path d="M4.5 12a7.5 7.5 0 0 1 12.8-5.3"/><path d="M19.5 12a7.5 7.5 0 0 1-12.8 5.3"/><path d="M16.3 3.8l1 2.9-2.9 1"/><path d="M7.7 20.2l-1-2.9 2.9-1"/>',
		'shield'   => '<path d="M12 3.3l6.5 2.8v4.6c0 4.6-2.8 7.9-6.5 9.3-3.7-1.4-6.5-4.7-6.5-9.3V6.1L12 3.3z"/><path d="M8.8 12.1l2.1 2.1 4-4.5"/>',
		'envelope' => '<rect x="3.3" y="6" width="17.4" height="12" rx="1.6"/><path d="M4 7l8 6 8-6"/>',
		'user'     => '<circle cx="12" cy="8.2" r="3.7"/><path d="M4.5 20c.9-4 3.8-6.2 7.5-6.2s6.6 2.2 7.5 6.2"/>',
	);
	if ( ! isset( $icons[ $name ] ) ) { return ''; }
	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[ $name ] . '</svg>';
}

function leafy_social_icon( $name ) {
	$icons = array(
		'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="17.1" cy="6.9" r="1.1" fill="currentColor" stroke="none"/>',
		'facebook'  => '<path d="M14 21v-7.2h2.4l.4-3h-2.8V8.8c0-.9.2-1.5 1.5-1.5h1.4V4.6c-.2 0-1.1-.1-2.1-.1-2.1 0-3.5 1.3-3.5 3.6v2.7H8.8v3H11V21h3z" fill="currentColor" stroke="none"/>',
		'pinterest' => '<path d="M12 3a9 9 0 0 0-3.3 17.4c0-1 0-1.9.3-2.7l1.4-5.9s-.3-.7-.3-1.6c0-1.5.9-2.6 2-2.6.9 0 1.4.7 1.4 1.6 0 1-.6 2.4-1 3.7-.3 1.1.5 2 1.6 2 1.9 0 3.2-2.4 3.2-5.3 0-2.2-1.5-3.8-4.2-3.8-3 0-4.9 2.3-4.9 4.8 0 .9.3 1.5.7 2 .1.2.2.3.1.5l-.2.9c-.1.2-.2.3-.5.2-1.2-.5-1.8-1.9-1.8-3.4 0-2.6 2.2-5.6 6.5-5.6 3.5 0 5.8 2.5 5.8 5.2 0 3.6-1.9 6.2-4.8 6.2-1 0-1.9-.5-2.2-1.1l-.6 2.4c-.2.9-.7 1.9-1.1 2.6.8.2 1.6.4 2.5.4A9 9 0 0 0 12 3z" fill="currentColor" stroke="none"/>',
	);
	if ( ! isset( $icons[ $name ] ) ) { return ''; }
	return '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">' . $icons[ $name ] . '</svg>';
}

/* -------------------------------------------------------------------
 * Homepage shortcode
 * ---------------------------------------------------------------- */
add_shortcode( 'leafy_homepage', 'leafy_render_homepage' );
function leafy_render_homepage() {
	ob_start();
	$shop_url = leafy_shop_url();
	?>

	<section class="leafy-hero">
		<div class="leafy-hero-inner">
			<h1><?php esc_html_e( 'Loose Leaf Tea, Properly Brewed', 'leafy' ); ?></h1>
			<p><?php esc_html_e( 'Whole-leaf green, black, fruit and herbal teas, hand-packed in Copenhagen and shipped across Denmark, Europe and beyond.', 'leafy' ); ?></p>
			<a class="button" href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'Shop the Collection', 'leafy' ); ?></a>
		</div>
	</section>

	<section class="leafy-section leafy-brand-story">
		<div class="leafy-section-title">
			<h2><?php esc_html_e( 'Our Story, in Brief', 'leafy' ); ?></h2>
			<p><?php esc_html_e( 'From sourcing to your cup - a quick look at how Leafy works.', 'leafy' ); ?></p>
		</div>
		<?php echo do_shortcode( '[leafy_video id="ZYc9HyNCr1I" title="How to make loose leaf tea"]' ); ?>
		<?php echo do_shortcode( '[leafy_photo_grid ids="141,142,143"]' ); ?>
	</section>

	<section class="leafy-section leafy-categories">
		<div class="leafy-section-title">
			<h2><?php esc_html_e( 'Shop by Category', 'leafy' ); ?></h2>
			<p><?php esc_html_e( 'Six ways into the Leafy range - from everyday blends to gifting.', 'leafy' ); ?></p>
		</div>
		<div class="leafy-categories-grid">
			<?php
			$cats = array(
				'green-tea'   => array( 'leaf', 'cat-green', __( 'Green Tea', 'leafy' ) ),
				'black-tea'   => array( 'teacup', 'cat-black', __( 'Black Tea', 'leafy' ) ),
				'fruit-tea'   => array( 'berries', 'cat-fruit', __( 'Fruit Tea', 'leafy' ) ),
				'herbal-tea'  => array( 'sprig', 'cat-herbal', __( 'Herbal Tea', 'leafy' ) ),
				'gift-sets'   => array( 'gift', 'cat-gift', __( 'Gift Sets', 'leafy' ) ),
				'accessories' => array( 'mug', 'cat-accessories', __( 'Accessories', 'leafy' ) ),
			);
			foreach ( $cats as $slug => $data ) {
				list( $icon, $accent, $label ) = $data;
				$term = get_term_by( 'slug', $slug, 'product_cat' );
				if ( ! $term ) { continue; }
				$link = get_term_link( $term );
				echo '<a class="leafy-category-card ' . esc_attr( $accent ) . '" href="' . esc_url( $link ) . '">';
				echo '<span class="icon-badge">' . leafy_icon( $icon ) . '</span>';
				echo '<span class="name">' . esc_html( $label ) . '</span>';
				echo '</a>';
			}
			?>
		</div>
	</section>

	<div class="leafy-values-bar">
		<div class="leafy-values-grid">
			<div class="leafy-value-item"><span class="icon-badge"><?php echo leafy_icon( 'globe' ); ?></span><strong><?php esc_html_e( 'Ships to DK, EU & Worldwide', 'leafy' ); ?></strong><span><?php esc_html_e( 'From Copenhagen to your door', 'leafy' ); ?></span></div>
			<div class="leafy-value-item"><span class="icon-badge"><?php echo leafy_icon( 'cycle' ); ?></span><strong><?php esc_html_e( 'Less Plastic', 'leafy' ); ?></strong><span><?php esc_html_e( 'Loose leaf, minimal packaging', 'leafy' ); ?></span></div>
			<div class="leafy-value-item"><span class="icon-badge"><?php echo leafy_icon( 'shield' ); ?></span><strong><?php esc_html_e( 'Secure Checkout', 'leafy' ); ?></strong><span><?php esc_html_e( 'Payments protected by Stripe', 'leafy' ); ?></span></div>
			<div class="leafy-value-item"><span class="icon-badge"><?php echo leafy_icon( 'envelope' ); ?></span><strong><?php esc_html_e( '10% Off First Order', 'leafy' ); ?></strong><span><?php esc_html_e( 'Join the newsletter below', 'leafy' ); ?></span></div>
		</div>
	</div>

	<section class="leafy-section leafy-featured">
		<div class="leafy-section-title">
			<h2><?php esc_html_e( 'Customer Favourites', 'leafy' ); ?></h2>
			<p><?php esc_html_e( 'A few of the blends people keep coming back for.', 'leafy' ); ?></p>
		</div>
		<?php echo do_shortcode( '[products limit="4" columns="4" orderby="date" order="desc"]' ); ?>
	</section>

	<?php echo leafy_render_testimonials(); ?>

	<section class="leafy-section">
		<div class="leafy-newsletter" id="newsletter">
			<?php
			$ns = isset( $_GET['leafy_newsletter'] ) ? sanitize_text_field( $_GET['leafy_newsletter'] ) : '';
			if ( 'success' === $ns ) :
			?>
				<h2><?php esc_html_e( "You're In!", 'leafy' ); ?></h2>
				<p><?php esc_html_e( 'Use code WELCOME10 at checkout for 10% off your first order.', 'leafy' ); ?></p>
			<?php else : ?>
				<h2><?php esc_html_e( 'Get 10% Off Your First Order', 'leafy' ); ?></h2>
				<p><?php esc_html_e( 'Join the Leafy newsletter for brewing tips, new blends and subscriber-only offers.', 'leafy' ); ?></p>
				<form class="leafy-newsletter-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="leafy_newsletter_signup">
					<?php wp_nonce_field( 'leafy_newsletter', 'leafy_newsletter_nonce' ); ?>
					<label for="leafy-newsletter-email" class="sr-only"><?php esc_html_e( 'Email address', 'leafy' ); ?></label>
					<input type="email" id="leafy-newsletter-email" name="leafy_email" placeholder="<?php esc_attr_e( 'you@example.com', 'leafy' ); ?>" required>
					<button type="submit" class="button alt"><?php esc_html_e( 'Subscribe', 'leafy' ); ?></button>
				</form>
				<p class="coupon-note"><?php esc_html_e( 'Coupon code: WELCOME10', 'leafy' ); ?></p>
			<?php endif; ?>
		</div>
	</section>

	<section class="leafy-section leafy-blog-preview">
		<div class="leafy-section-title">
			<h2><?php esc_html_e( 'From the Journal', 'leafy' ); ?></h2>
			<p><?php esc_html_e( 'Brewing guides, tea notes and gifting ideas.', 'leafy' ); ?></p>
		</div>
		<div class="leafy-blog-grid">
			<?php
			$recent = new WP_Query( array( 'post_type' => 'post', 'posts_per_page' => 3 ) );
			while ( $recent->have_posts() ) : $recent->the_post();
				?>
				<article class="leafy-blog-card">
					<div class="blog-card-body">
						<h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
						<p><?php echo esc_html( wp_trim_words( get_the_excerpt(), 20 ) ); ?></p>
						<a class="read-more" href="<?php the_permalink(); ?>"><?php esc_html_e( 'Read More →', 'leafy' ); ?></a>
					</div>
				</article>
				<?php
			endwhile;
			wp_reset_postdata();
			?>
		</div>
	</section>

	<?php
	return ob_get_clean();
}

/* -------------------------------------------------------------------
 * Danish homepage shortcode (translated landing page; product catalog
 * and blog stay English-first for now - see project notes).
 * ---------------------------------------------------------------- */
add_shortcode( 'leafy_homepage_da', 'leafy_render_homepage_da' );
function leafy_render_homepage_da() {
	ob_start();
	$shop_url = leafy_shop_url();
	?>

	<section class="leafy-hero">
		<div class="leafy-hero-inner">
			<h1>Løsvægtte, brygget rigtigt</h1>
			<p>Helbladet grøn, sort, frugt- og urtete, pakket i hånden i København og sendt til Danmark, Europa og videre.</p>
			<a class="button" href="<?php echo esc_url( $shop_url ); ?>">Se sortimentet</a>
		</div>
	</section>

	<section class="leafy-section leafy-brand-story">
		<div class="leafy-section-title">
			<h2>Vores historie kort fortalt</h2>
			<p>Fra indkøb til din kop - et hurtigt kig på, hvordan Leafy arbejder.</p>
		</div>
		<?php echo do_shortcode( '[leafy_video id="ZYc9HyNCr1I" title="How to make loose leaf tea"]' ); ?>
		<?php echo do_shortcode( '[leafy_photo_grid ids="141,142,143"]' ); ?>
	</section>

	<section class="leafy-section leafy-categories">
		<div class="leafy-section-title">
			<h2>Shop efter kategori</h2>
			<p>Seks veje ind i Leafy-sortimentet - fra hverdagsblandinger til gaver.</p>
		</div>
		<div class="leafy-categories-grid">
			<?php
			$cats = array(
				'green-tea'   => array( 'leaf', 'cat-green', 'Grøn te' ),
				'black-tea'   => array( 'teacup', 'cat-black', 'Sort te' ),
				'fruit-tea'   => array( 'berries', 'cat-fruit', 'Frugtte' ),
				'herbal-tea'  => array( 'sprig', 'cat-herbal', 'Urtete' ),
				'gift-sets'   => array( 'gift', 'cat-gift', 'Gavesæt' ),
				'accessories' => array( 'mug', 'cat-accessories', 'Tilbehør' ),
			);
			foreach ( $cats as $slug => $data ) {
				list( $icon, $accent, $label ) = $data;
				$term = get_term_by( 'slug', $slug, 'product_cat' );
				if ( ! $term ) { continue; }
				$link = get_term_link( $term );
				echo '<a class="leafy-category-card ' . esc_attr( $accent ) . '" href="' . esc_url( $link ) . '">';
				echo '<span class="icon-badge">' . leafy_icon( $icon ) . '</span>';
				echo '<span class="name">' . esc_html( $label ) . '</span>';
				echo '</a>';
			}
			?>
		</div>
	</section>

	<div class="leafy-values-bar">
		<div class="leafy-values-grid">
			<div class="leafy-value-item"><span class="icon-badge"><?php echo leafy_icon( 'globe' ); ?></span><strong>Sender til DK, EU og hele verden</strong><span>Fra København til din dør</span></div>
			<div class="leafy-value-item"><span class="icon-badge"><?php echo leafy_icon( 'cycle' ); ?></span><strong>Mindre plastik</strong><span>Løsvægt, minimal emballage</span></div>
			<div class="leafy-value-item"><span class="icon-badge"><?php echo leafy_icon( 'shield' ); ?></span><strong>Sikker betaling</strong><span>Betalinger beskyttet af Stripe</span></div>
			<div class="leafy-value-item"><span class="icon-badge"><?php echo leafy_icon( 'envelope' ); ?></span><strong>10% rabat på din første ordre</strong><span>Tilmeld dig nyhedsbrevet nedenfor</span></div>
		</div>
	</div>

	<section class="leafy-section leafy-featured">
		<div class="leafy-section-title">
			<h2>Kundefavoritter</h2>
			<p>Nogle af de blandinger, folk vender tilbage til igen og igen.</p>
		</div>
		<?php echo do_shortcode( '[products limit="4" columns="4" orderby="date" order="desc"]' ); ?>
	</section>

	<?php echo leafy_render_testimonials(); ?>

	<section class="leafy-section">
		<div class="leafy-newsletter" id="newsletter">
			<?php
			$ns = isset( $_GET['leafy_newsletter'] ) ? sanitize_text_field( $_GET['leafy_newsletter'] ) : '';
			if ( 'success' === $ns ) :
			?>
				<h2>Du er tilmeldt!</h2>
				<p>Brug koden WELCOME10 ved kassen for 10% rabat på din første ordre.</p>
			<?php else : ?>
				<h2>Få 10% rabat på din første ordre</h2>
				<p>Tilmeld dig Leafy-nyhedsbrevet for bryggetips, nye blandinger og eksklusive tilbud.</p>
				<form class="leafy-newsletter-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="leafy_newsletter_signup">
					<?php wp_nonce_field( 'leafy_newsletter', 'leafy_newsletter_nonce' ); ?>
					<label for="leafy-newsletter-email-da" class="sr-only">E-mailadresse</label>
					<input type="email" id="leafy-newsletter-email-da" name="leafy_email" placeholder="dig@eksempel.dk" required>
					<button type="submit" class="button alt">Tilmeld</button>
				</form>
				<p class="coupon-note">Rabatkode: WELCOME10</p>
			<?php endif; ?>
		</div>
	</section>

	<?php
	return ob_get_clean();
}

/* -------------------------------------------------------------------
 * Small helper: find a published page by its exact title (cached).
 * ---------------------------------------------------------------- */
function leafy_find_page( $title ) {
	static $cache = array();
	if ( isset( $cache[ $title ] ) ) {
		return $cache[ $title ];
	}
	$query = new WP_Query( array(
		'post_type'      => 'page',
		'title'          => $title,
		'post_status'    => 'publish',
		'posts_per_page' => 1,
		'no_found_rows'  => true,
		'lang'           => '', // look up by the English title in any language (Polylang)
	) );
	$cache[ $title ] = $query->have_posts() ? $query->posts[0] : null;
	return $cache[ $title ];
}

/* -------------------------------------------------------------------
 * Custom footer (replaces default Storefront footer widgets/credit)
 * ---------------------------------------------------------------- */
add_action( 'storefront_footer', function () {
	remove_action( 'storefront_footer', 'storefront_footer_widgets', 10 );
	remove_action( 'storefront_footer', 'storefront_credit', 20 );
}, 0 );
add_action( 'storefront_footer', 'leafy_custom_footer', 10 );
function leafy_custom_footer() {
	$links_shop = array(
		array( leafy_shop_url(), leafy_t( 'All Teas', 'Al vores te' ) ),
		array( wc_get_cart_url(), leafy_t( 'Cart', 'Kurv' ) ),
		array( wc_get_page_permalink( 'myaccount' ), leafy_t( 'My Account', 'Min konto' ) ),
	);
	$links_company = array(
		array( leafy_page_url( leafy_find_page( 'About Us' ) ), leafy_t( 'About Us', 'Om os' ) ),
		array( leafy_page_url( leafy_find_page( 'Contact' ) ), leafy_t( 'Contact', 'Kontakt' ) ),
		array( leafy_page_url( (int) get_option( 'wp_page_for_privacy_policy' ) ?: leafy_find_page( 'Privacy Policy' ) ), leafy_t( 'Privacy Policy', 'Privatlivspolitik' ) ),
		array( leafy_page_url( (int) get_option( 'woocommerce_refund_returns_page_id' ) ), leafy_t( 'Returns & Refunds', 'Retur og refusion' ) ),
	);
	?>
	<div class="leafy-footer-widgets">
		<div>
			<div class="leafy-footer-badge"><?php echo leafy_badge_svg( '#ffffff', '#c9a86a', '#2f4a3c', 88 ); ?></div>
			<p><?php echo esc_html( leafy_t( 'Whole-leaf tea and brewing accessories, hand-packed in Copenhagen.', 'Helbladet te og tilbehør, pakket i hånden i København.' ) ); ?></p>
			<div class="leafy-footer-social">
				<a href="https://instagram.com" target="_blank" rel="noopener" aria-label="Instagram"><?php echo leafy_social_icon( 'instagram' ); ?></a>
				<a href="https://facebook.com" target="_blank" rel="noopener" aria-label="Facebook"><?php echo leafy_social_icon( 'facebook' ); ?></a>
				<a href="https://pinterest.com" target="_blank" rel="noopener" aria-label="Pinterest"><?php echo leafy_social_icon( 'pinterest' ); ?></a>
			</div>
		</div>
		<?php foreach ( array( array( leafy_t( 'Shop', 'Butik' ), $links_shop ), array( leafy_t( 'Company', 'Om Leafy' ), $links_company ) ) as $col ) : ?>
		<div>
			<h3><?php echo esc_html( $col[0] ); ?></h3>
			<p>
				<?php foreach ( $col[1] as $link ) : if ( empty( $link[0] ) ) { continue; } ?>
					<a href="<?php echo esc_url( $link[0] ); ?>"><?php echo esc_html( $link[1] ); ?></a><br>
				<?php endforeach; ?>
			</p>
		</div>
		<?php endforeach; ?>
		<div>
			<h3><?php echo esc_html( leafy_t( 'Newsletter', 'Nyhedsbrev' ) ); ?></h3>
			<p><?php echo esc_html( leafy_t( '10% off your first order when you subscribe.', '10% rabat på din første ordre, når du tilmelder dig.' ) ); ?></p>
			<a class="button alt" href="<?php echo esc_url( leafy_page_url( (int) get_option( 'page_on_front' ) ) . '#newsletter' ); ?>"><?php echo esc_html( leafy_t( 'Subscribe', 'Tilmeld' ) ); ?></a>
			<p class="leafy-payment-icons"><?php echo esc_html( leafy_t( 'Secure payment via Stripe', 'Sikker betaling via Stripe' ) ); ?></p>
		</div>
	</div>
	<div class="leafy-footer-bottom">
		&copy; <?php echo esc_html( date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?> &middot; <?php echo esc_html( leafy_t( 'All rights reserved.', 'Alle rettigheder forbeholdes.' ) ); ?>
	</div>
	<?php
}

/* -------------------------------------------------------------------
 * Homepage: hide the default page title + sidebar (the hero section
 * in the [leafy_homepage] shortcode already serves that purpose).
 * ---------------------------------------------------------------- */
add_action( 'storefront_page', function () {
	if ( is_front_page() ) {
		remove_action( 'storefront_page', 'storefront_page_header', 10 );
	}
}, 0 );

// No sidebar anywhere - keeps every page content centered in a single
// column instead of pushed left with an empty-looking gap on the right.
add_action( 'storefront_sidebar', function () {
	remove_action( 'storefront_sidebar', 'storefront_get_sidebar', 10 );
}, 0 );
add_filter( 'storefront_sidebar_layout', '__return_false' );
add_filter( 'storefront_is_full_width', '__return_true' );

/* -------------------------------------------------------------------
 * Shop archive header banner
 * ---------------------------------------------------------------- */
add_action( 'woocommerce_before_main_content', 'leafy_shop_header_banner', 5 );

// Storefront shows the sort/filter bar AND pagination both above and
// below the product grid by default. Keep sorting only at the top and
// pagination only at the bottom (centered via CSS below).
add_action( 'woocommerce_before_shop_loop', function () {
	remove_action( 'woocommerce_before_shop_loop', 'storefront_woocommerce_pagination', 30 );
}, 0 );
add_action( 'woocommerce_after_shop_loop', function () {
	remove_action( 'woocommerce_after_shop_loop', 'woocommerce_catalog_ordering', 10 );
	remove_action( 'woocommerce_after_shop_loop', 'woocommerce_result_count', 20 );
}, 0 );
add_action( 'woocommerce_shop_loop_header', function () {
	remove_action( 'woocommerce_shop_loop_header', 'woocommerce_product_taxonomy_archive_header', 10 );
}, 0 );
function leafy_shop_header_banner() {
	if ( ! is_shop() && ! is_product_category() && ! is_product_tag() ) {
		return;
	}
	echo '<div class="leafy-shop-header"><h1>';
	woocommerce_page_title();
	$sub = leafy_t( 'Whole-leaf tea and brewing accessories, hand-packed in Copenhagen.', 'Helbladet te og tilbehør, pakket i hånden i København.' );
	if ( is_product_category() ) {
		$term = get_queried_object();
		if ( $term && ! empty( $term->description ) ) {
			$sub = wp_strip_all_tags( $term->description );
		}
	}
	echo '</h1><p>' . esc_html( $sub ) . '</p>';
	leafy_category_pills();
	echo '</div>';
}
// Breadcrumbs removed site-wide (WooCommerce pages and everywhere else
// Storefront would print one) - the main nav + page titles already
// orient visitors without it.
add_action( 'storefront_before_content', function () {
	remove_action( 'storefront_before_content', 'woocommerce_breadcrumb', 10 );
}, 0 );
add_action( 'woocommerce_before_shop_loop', function () {
	remove_action( 'woocommerce_before_shop_loop', 'woocommerce_output_all_notices', 10 );
}, 0 );
add_action( 'woocommerce_before_main_content', 'woocommerce_output_all_notices', 6 );

/* -------------------------------------------------------------------
 * Checkout: order confirmation page value-prop message + GA4 purchase
 * event placeholder (digital marketing - conversion tracking)
 * ---------------------------------------------------------------- */
add_action( 'woocommerce_thankyou', function ( $order_id ) {
	if ( empty( LEAFY_GA4_MEASUREMENT_ID ) || ! $order_id ) {
		return;
	}
	$order = wc_get_order( $order_id );
	if ( ! $order ) { return; }
	?>
	<script>
	window.dataLayer = window.dataLayer || [];
	dataLayer.push({
		event: 'purchase',
		transaction_id: '<?php echo esc_js( $order->get_order_number() ); ?>',
		value: <?php echo esc_js( $order->get_total() ); ?>,
		currency: '<?php echo esc_js( $order->get_currency() ); ?>'
	});
	</script>
	<?php
} );

/* -------------------------------------------------------------------
 * Shop: category filter pills under the shop/category banner, so
 * visitors can jump between the six ranges without the (removed)
 * sidebar.
 * ---------------------------------------------------------------- */
function leafy_category_pills() {
	$terms = get_terms( array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => true,
		'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
		'orderby'    => 'term_order',
	) );
	if ( empty( $terms ) || is_wp_error( $terms ) ) {
		return;
	}
	$current = is_product_category() ? get_queried_object_id() : 0;
	echo '<nav class="leafy-cat-pills" aria-label="' . esc_attr( leafy_t( 'Product categories', 'Produktkategorier' ) ) . '">';
	echo '<a href="' . esc_url( leafy_shop_url() ) . '"' . ( $current ? '' : ' class="is-active" aria-current="page"' ) . '>' . esc_html( leafy_t( 'All', 'Alle' ) ) . '</a>';
	foreach ( $terms as $term ) {
		$active = ( $current === $term->term_id );
		echo '<a href="' . esc_url( get_term_link( $term ) ) . '"' . ( $active ? ' class="is-active" aria-current="page"' : '' ) . '>' . esc_html( leafy_term_label( $term ) ) . '</a>';
	}
	echo '</nav>';
}

// Danish labels for the six product categories (category names are
// stored in English; products and categories aren't duplicated per
// language).
function leafy_term_label( $term ) {
	$da = array(
		'green-tea'   => 'Grøn te',
		'black-tea'   => 'Sort te',
		'fruit-tea'   => 'Frugtte',
		'herbal-tea'  => 'Urtete',
		'gift-sets'   => 'Gavesæt',
		'accessories' => 'Tilbehør',
	);
	return ( leafy_is_da() && isset( $da[ $term->slug ] ) ) ? $da[ $term->slug ] : $term->name;
}

// Category label above each product title in the grid.
add_action( 'woocommerce_shop_loop_item_title', function () {
	global $product;
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
	if ( $terms && ! is_wp_error( $terms ) ) {
		echo '<span class="leafy-loop-cat">' . esc_html( leafy_term_label( $terms[0] ) ) . '</span>';
	}
}, 5 );

/* -------------------------------------------------------------------
 * Single product: category eyebrow above the title + delivery/payment
 * reassurance right under Add to cart (where the purchase decision is
 * made), with the thresholds from the shipping zones.
 * ---------------------------------------------------------------- */
add_action( 'woocommerce_single_product_summary', function () {
	global $product;
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
	if ( $terms && ! is_wp_error( $terms ) ) {
		echo '<a class="leafy-product-cat" href="' . esc_url( get_term_link( $terms[0] ) ) . '">' . esc_html( leafy_term_label( $terms[0] ) ) . '</a>';
	}
}, 4 );

add_action( 'woocommerce_single_product_summary', 'leafy_product_trust', 35 );
function leafy_product_trust() {
	$items = array(
		array( 'cycle', leafy_t( 'Ships within 1-2 business days from Copenhagen', 'Sendes inden for 1-2 hverdage fra København' ) ),
		array( 'globe', leafy_t( 'Free delivery over 500 kr. in Denmark, 800 kr. in Europe', 'Gratis levering over 500 kr. i Danmark, 800 kr. i Europa' ) ),
		array( 'shield', leafy_t( 'Secure card payment via Stripe', 'Sikker kortbetaling via Stripe' ) ),
	);
	echo '<ul class="leafy-trust">';
	foreach ( $items as $item ) {
		echo '<li><span class="icon-badge">' . leafy_icon( $item[0] ) . '</span><span>' . esc_html( $item[1] ) . '</span></li>';
	}
	echo '</ul>';
}

/* -------------------------------------------------------------------
 * Cart + checkout: "X kr. away from free shipping" progress bar.
 * Thresholds are read from the shipping zones' Free Shipping methods
 * (DK 500, Europe 800), and the bar updates live from the WooCommerce
 * blocks cart store when quantities or the country change.
 * ---------------------------------------------------------------- */
function leafy_free_shipping_thresholds() {
	$map = array();
	if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
		return $map;
	}
	foreach ( WC_Shipping_Zones::get_zones() as $zone_data ) {
		$zone = new WC_Shipping_Zone( $zone_data['id'] );
		$min  = null;
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( 'free_shipping' === $method->id && in_array( $method->requires, array( 'min_amount', 'either' ), true ) ) {
				$min = (float) $method->min_amount;
			}
		}
		if ( null === $min ) {
			continue;
		}
		foreach ( $zone->get_zone_locations() as $loc ) {
			if ( 'country' === $loc->type ) {
				$map[ $loc->code ] = $min;
			}
		}
	}
	return $map;
}

add_filter( 'render_block', function ( $html, $block ) {
	if ( ! in_array( $block['blockName'], array( 'woocommerce/cart', 'woocommerce/checkout' ), true ) ) {
		return $html;
	}
	$bar = '<div class="leafy-freeship" hidden aria-live="polite">'
		. '<p class="leafy-freeship__text">' . leafy_icon( 'globe' ) . '<span class="leafy-freeship__msg"></span></p>'
		. '<div class="leafy-freeship__track" aria-hidden="true"><div class="leafy-freeship__fill"></div></div>'
		. '</div>';
	return $bar . $html;
}, 10, 2 );

add_action( 'wp_footer', function () {
	if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || is_checkout() ) || is_order_received_page() ) {
		return;
	}
	$cfg = array(
		'thresholds' => leafy_free_shipping_thresholds(),
		'fallback'   => WC()->countries->get_base_country(),
		'currency'   => html_entity_decode( get_woocommerce_currency_symbol() ),
		'decimals'   => wc_get_price_decimals(),
		'away'       => leafy_t( 'You are %s away from <strong>free shipping</strong>.', 'Du mangler %s for at få <strong>gratis fragt</strong>.' ),
		'done'       => leafy_t( 'Nice - your order ships for <strong>free</strong>!', 'Sådan - din ordre sendes <strong>gratis</strong>!' ),
	);
	?>
	<script>
	(function () {
		var cfg = <?php echo wp_json_encode( $cfg ); ?>;
		function fmt(v) { return v.toFixed(cfg.decimals).replace('.', ',') + ' ' + cfg.currency; }
		function render() {
			var bars = document.querySelectorAll('.leafy-freeship');
			if (!bars.length || !window.wp || !wp.data || !wp.data.select('wc/store/cart')) return;
			var cart = wp.data.select('wc/store/cart').getCartData();
			if (!cart || !cart.totals || !cart.items) return;
			var addr = (cart.shippingAddress && cart.shippingAddress.country) || cfg.fallback;
			var min = cfg.thresholds[addr];
			var unit = Math.pow(10, cart.totals.currency_minor_unit || 0);
			var spent = (parseInt(cart.totals.total_items, 10) + parseInt(cart.totals.total_items_tax || 0, 10) - parseInt(cart.totals.total_discount || 0, 10) - parseInt(cart.totals.total_discount_tax || 0, 10)) / unit;
			bars.forEach(function (bar) {
				if (!min || !cart.items.length) { bar.hidden = true; return; }
				var left = Math.max(0, min - spent);
				bar.hidden = false;
				bar.classList.toggle('is-done', left <= 0);
				bar.querySelector('.leafy-freeship__msg').innerHTML = left > 0 ? cfg.away.replace('%s', '<strong>' + fmt(left) + '</strong>') : cfg.done;
				bar.querySelector('.leafy-freeship__fill').style.width = Math.min(100, (spent / min) * 100) + '%';
			});
		}
		function boot() {
			if (!window.wp || !wp.data) return setTimeout(boot, 300);
			wp.data.subscribe(render);
			render();
		}
		document.addEventListener('DOMContentLoaded', boot);
	})();
	</script>
	<?php
}, 50 );

/* -------------------------------------------------------------------
 * My account (logged out): short intro with what an account gives
 * you, above the Login / Register cards.
 * ---------------------------------------------------------------- */
add_action( 'woocommerce_before_customer_login_form', function () {
	$perks = array(
		array( 'cycle', leafy_t( 'Track your orders', 'Følg dine ordrer' ) ),
		array( 'teacup', leafy_t( 'Faster checkout', 'Hurtigere betaling' ) ),
		array( 'envelope', leafy_t( 'Subscriber-only offers', 'Eksklusive tilbud' ) ),
	);
	echo '<div class="leafy-account-intro"><p>' . esc_html( leafy_t( 'Log in to see your orders and saved addresses - or create an account in under a minute.', 'Log ind for at se dine ordrer og gemte adresser - eller opret en konto på under et minut.' ) ) . '</p><ul class="leafy-account-perks">';
	foreach ( $perks as $perk ) {
		echo '<li>' . leafy_icon( $perk[0] ) . esc_html( $perk[1] ) . '</li>';
	}
	echo '</ul></div>';
} );

/* -------------------------------------------------------------------
 * Polylang (free) + WooCommerce: the Danish Kurv/Kassen/Min konto
 * pages are translations of Cart/Checkout/My account. Point
 * WooCommerce's page lookups at the current language's translation so
 * is_cart()/is_checkout(), redirects and every theme link stay in the
 * visitor's language.
 *
 * 'shop' is deliberately NOT mapped: the shop page is a product archive
 * (rewrite rules are built from it), which Polylang free can't
 * translate. The Danish "Butik" page renders the same grid via the
 * [leafy_shop_da] shortcode instead - see leafy_shop_url().
 * ---------------------------------------------------------------- */
foreach ( array( 'cart', 'checkout', 'myaccount', 'terms' ) as $leafy_wc_page ) {
	add_filter( "woocommerce_get_{$leafy_wc_page}_page_id", function ( $id ) {
		if ( $id > 0 && function_exists( 'pll_get_post' ) && ! is_admin() ) {
			$translated = pll_get_post( $id );
			if ( $translated ) {
				return $translated;
			}
		}
		return $id;
	} );
}

/* -------------------------------------------------------------------
 * Language-aware links: the shop (Danish "Butik" page when browsing in
 * Danish) and any page by its English ID.
 * ---------------------------------------------------------------- */
function leafy_shop_url() {
	$shop_id = wc_get_page_id( 'shop' );
	if ( leafy_is_da() && function_exists( 'pll_get_post' ) ) {
		$da = pll_get_post( $shop_id, 'da' );
		if ( $da ) {
			return get_permalink( $da );
		}
	}
	return get_permalink( $shop_id );
}
function leafy_page_url( $page ) {
	if ( ! $page ) {
		return '';
	}
	$id = is_object( $page ) ? $page->ID : (int) $page;
	if ( function_exists( 'pll_get_post' ) ) {
		$tr = pll_get_post( $id );
		if ( $tr ) {
			$id = $tr;
		}
	}
	return get_permalink( $id );
}

/* -------------------------------------------------------------------
 * [leafy_shop_da] - Danish shop page: same banner, category pills and
 * product grid as the English shop archive.
 * ---------------------------------------------------------------- */
add_shortcode( 'leafy_shop_da', function () {
	ob_start();
	echo '<div class="leafy-shop-header"><h1>Butik</h1><p>' . esc_html( leafy_t( 'Whole-leaf tea and brewing accessories, hand-packed in Copenhagen.', 'Helbladet te og tilbehør, pakket i hånden i København.' ) ) . '</p>';
	leafy_category_pills();
	echo '</div>';
	echo do_shortcode( '[products limit="12" columns="3" orderby="title" order="ASC" paginate="true"]' );
	return ob_get_clean();
} );
// The page title is already in the banner - hide Storefront's duplicate.
add_action( 'storefront_page', function () {
	$content = is_page() ? (string) get_post_field( 'post_content', get_queried_object_id() ) : '';
	if ( has_shortcode( $content, 'leafy_shop_da' ) || has_shortcode( $content, 'leafy_contact_page' ) ) {
		remove_action( 'storefront_page', 'storefront_page_header', 10 );
	}
}, 0 );

/* -------------------------------------------------------------------
 * Header cart: show just the item count in the badge ("2") instead of
 * Storefront's "2 items", which has no Danish translation and was too
 * wide for the badge. Pluggable function in Storefront.
 * ---------------------------------------------------------------- */
function storefront_cart_link() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return;
	}
	$count = WC()->cart->get_cart_contents_count();
	$label = sprintf( leafy_t( 'Cart: %d items', 'Kurv: %d varer' ), $count );
	?>
	<a class="cart-contents" href="<?php echo esc_url( wc_get_cart_url() ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>">
		<?php echo wp_kses_post( WC()->cart->get_cart_subtotal() ); ?> <span class="count"><?php echo esc_html( $count ); ?></span>
	</a>
	<?php
}

/* -------------------------------------------------------------------
 * Shipping method names are stored once (English) in the zones -
 * translate them for Danish visitors at checkout.
 * ---------------------------------------------------------------- */
add_filter( 'woocommerce_package_rates', function ( $rates ) {
	if ( ! leafy_is_da() ) {
		return $rates;
	}
	$da = array(
		'Home Delivery (1-2 days)'           => 'Levering til døren (1-2 dage)',
		'Free Delivery'                      => 'Gratis levering',
		'European Shipping (3-5 days)'       => 'Forsendelse i Europa (3-5 dage)',
		'Free European Shipping'             => 'Gratis forsendelse i Europa',
		'International Shipping (5-10 days)' => 'International forsendelse (5-10 dage)',
		'Rest of World Shipping (7-14 days)' => 'Forsendelse til resten af verden (7-14 dage)',
	);
	foreach ( $rates as $rate ) {
		$label = $rate->get_label();
		if ( isset( $da[ $label ] ) ) {
			$rate->set_label( $da[ $label ] );
		}
	}
	return $rates;
}, 20 );
// Rates are cached per package hash - include the language so switching
// EN/DA recalculates them with the right labels.
add_filter( 'woocommerce_cart_shipping_packages', function ( $packages ) {
	foreach ( $packages as $i => $package ) {
		$packages[ $i ]['leafy_lang'] = leafy_is_da() ? 'da' : 'en';
	}
	return $packages;
} );

// Privacy policy link (footer, checkout terms text, registration form)
// should point to the page in the visitor's language.
add_filter( 'option_wp_page_for_privacy_policy', function ( $id ) {
	if ( $id && ! is_admin() && function_exists( 'pll_get_post' ) ) {
		$translated = pll_get_post( (int) $id );
		if ( $translated ) {
			return $translated;
		}
	}
	return $id;
} );
