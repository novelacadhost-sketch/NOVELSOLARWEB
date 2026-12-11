<?php
/**
 * Novel Solar — partner intro page template.
 *
 * Renders one brand from preview/partner-data.php. Every section is optional,
 * which is what lets six pages of quite different length share one template:
 * a brand with no `quote` has no quote band, not an empty one.
 *
 * The page's own Elementor content is deliberately NOT rendered — this
 * replaces it rather than decorating it.
 *
 * @package shopic-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$b = nspp_partner();

get_header();

if ( ! $b ) {
	get_footer();
	return;
}

$vars = sprintf(
	'--pp-deep:%s;--pp-accent:%s;--pp-light:%s;--pp-spot:%s;',
	esc_attr( $b['deep'] ),
	esc_attr( $b['accent'] ),
	esc_attr( $b['light'] ),
	esc_attr( $b['spot'] )
);
?>
<div id="primary" class="nspp" style="<?php echo $vars; ?>">
	<main id="main" class="site-main nspp-main" role="main">

	<?php if ( ! empty( $b['banner']['src'] ) ) : ?>
		<section class="nspp-banner">
			<div class="nspp-in">
				<img src="<?php echo esc_url( $b['banner']['src'] ); ?>" alt="<?php echo esc_attr( $b['banner']['alt'] ); ?>" loading="eager" decoding="async">
				<?php if ( ! empty( $b['banner']['caption'] ) ) : ?>
					<p class="nspp-banner-cap"><?php echo esc_html( $b['banner']['caption'] ); ?></p>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php $h = isset( $b['hero'] ) ? $b['hero'] : array(); ?>
	<?php if ( $h ) : ?>
		<section class="nspp-hero">
			<span class="nspp-blob nspp-blob--a" aria-hidden="true"></span>
			<span class="nspp-blob nspp-blob--b" aria-hidden="true"></span>
			<div class="nspp-in nspp-hero-in">
				<?php if ( ! empty( $h['logo'] ) ) : ?>
					<img class="nspp-hero-logo" src="<?php echo esc_url( $h['logo'] ); ?>" alt="<?php echo esc_attr( $b['name'] ); ?>" loading="eager" decoding="async">
				<?php endif; ?>

				<?php if ( ! empty( $h['eyebrow'] ) ) : ?>
					<span class="nspp-eyebrow nspp-eyebrow--on-dark"><?php echo esc_html( $h['eyebrow'] ); ?></span>
				<?php endif; ?>

				<h1 class="nspp-h1">
					<?php echo esc_html( $h['title'] ); ?>
					<?php if ( ! empty( $h['title_accent'] ) ) : ?>
						<span><?php echo esc_html( $h['title_accent'] ); ?></span>
					<?php endif; ?>
				</h1>

				<?php if ( ! empty( $h['lead'] ) ) : ?>
					<p class="nspp-lead"><?php echo esc_html( $h['lead'] ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $h['note'] ) ) : ?>
					<div class="nspp-note">
						<p class="nspp-note-head">
							<?php echo esc_html( $h['note']['head'] ); ?>
							<?php echo empty( $h['note']['sun'] ) ? '' : nspp_sun(); ?>
						</p>
						<?php if ( ! empty( $h['note']['body'] ) ) : ?>
							<p class="nspp-note-body"><?php echo esc_html( $h['note']['body'] ); ?></p>
						<?php endif; ?>
						<?php if ( ! empty( $h['note']['kicker'] ) ) : ?>
							<p class="nspp-note-kicker"><?php echo esc_html( $h['note']['kicker'] ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $h['buttons'] ) ) : ?>
					<div class="nspp-btns">
						<?php foreach ( $h['buttons'] as $btn ) { nspp_button( $btn ); } ?>
					</div>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['trusted'] ) ) : ?>
		<section class="nspp-trusted">
			<div class="nspp-in"><p><?php echo esc_html( $b['trusted'] ); ?></p></div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['features'] ) ) : ?>
		<?php foreach ( $b['features'] as $i => $f ) : ?>
			<section class="nspp-feature<?php echo empty( $f['flip'] ) ? '' : ' nspp-feature--flip'; ?><?php echo ( $i % 2 ) ? ' nspp-tint' : ''; ?>">
				<div class="nspp-in nspp-feature-in">
					<figure class="nspp-feature-fig">
						<img src="<?php echo esc_url( $f['image'] ); ?>" alt="<?php echo esc_attr( $f['alt'] ); ?>" loading="lazy" decoding="async">
						<?php if ( ! empty( $f['caption'] ) ) : ?>
							<figcaption><?php echo esc_html( $f['caption'] ); ?></figcaption>
						<?php endif; ?>
					</figure>
					<div class="nspp-feature-body">
						<?php if ( ! empty( $f['eyebrow'] ) ) : ?>
							<span class="nspp-eyebrow"><?php echo esc_html( $f['eyebrow'] ); ?></span>
						<?php endif; ?>
						<h2 class="nspp-h2"><?php echo esc_html( $f['heading'] ); ?></h2>
						<?php if ( ! empty( $f['body'] ) ) : ?>
							<p class="nspp-body"><?php echo wp_kses_post( $f['body'] ); ?></p>
						<?php endif; ?>
						<?php if ( ! empty( $f['link'] ) ) : ?>
							<a class="nspp-link" href="<?php echo esc_url( $f['link']['url'] ); ?>"<?php echo empty( $f['link']['external'] ) ? '' : ' target="_blank" rel="noopener"'; ?>>
								<?php echo esc_html( $f['link']['label'] ); ?>
								<?php echo nspp_icon( empty( $f['link']['external'] ) ? 'arrow' : 'external' ); ?>
							</a>
						<?php endif; ?>
						<?php if ( ! empty( $f['points'] ) ) : ?>
							<div class="nspp-points">
								<?php foreach ( $f['points'] as $p ) : ?>
									<div class="nspp-point">
										<?php echo nspp_icon( $p['icon'] ); ?>
										<h3><?php echo wp_kses_post( $p['title'] ); ?></h3>
										<p><?php echo esc_html( $p['text'] ); ?></p>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</section>
		<?php endforeach; ?>
	<?php endif; ?>

	<?php if ( ! empty( $b['quote'] ) ) : ?>
		<section class="nspp-quote">
			<blockquote class="nspp-in">
				<p>&ldquo;<?php echo esc_html( $b['quote']['text'] ); ?>&rdquo;</p>
				<footer><?php echo esc_html( $b['quote']['by'] ); ?></footer>
			</blockquote>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['lines']['items'] ) ) : ?>
		<section class="nspp-lines nspp-tint">
			<div class="nspp-in nspp-lines-in">
				<?php foreach ( $b['lines']['items'] as $line ) : ?>
					<article class="nspp-line">
						<?php if ( ! empty( $line['image'] ) ) : ?>
							<img class="nspp-line-img" src="<?php echo esc_url( $line['image'] ); ?>" alt="<?php echo esc_attr( $line['title'] ); ?>" loading="lazy" decoding="async">
						<?php else : ?>
							<?php echo nspp_icon( $line['icon'] ); ?>
						<?php endif; ?>
						<h3><?php echo esc_html( $line['title'] ); ?></h3>
						<p class="nspp-line-tag"><?php echo esc_html( $line['tagline'] ); ?></p>
						<p><?php echo esc_html( $line['text'] ); ?></p>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['picks']['items'] ) ) : ?>
		<section class="nspp-picks">
			<div class="nspp-in">
				<div class="nspp-head nspp-head--center">
					<h2 class="nspp-h2"><?php echo esc_html( $b['picks']['heading'] ); ?></h2>
					<?php if ( ! empty( $b['picks']['sub'] ) ) : ?>
						<p class="nspp-sub"><?php echo esc_html( $b['picks']['sub'] ); ?></p>
					<?php endif; ?>
				</div>
				<div class="nspp-picks-grid">
					<?php foreach ( $b['picks']['items'] as $p ) : ?>
						<a class="nspp-pick" href="<?php echo esc_url( $p['url'] ); ?>">
							<img src="<?php echo esc_url( $p['image'] ); ?>" alt="<?php echo esc_attr( $p['title'] ); ?>" loading="lazy" decoding="async">
							<div>
								<span class="nspp-pick-cap"><?php echo esc_html( $p['capacity'] ); ?></span>
								<h3><?php echo esc_html( $p['title'] ); ?></h3>
								<p><?php echo esc_html( $p['text'] ); ?></p>
								<span class="nspp-link">View product<?php echo nspp_icon( 'arrow' ); ?></span>
							</div>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['reasons']['items'] ) ) : ?>
		<section class="nspp-reasons nspp-tint">
			<div class="nspp-in">
				<div class="nspp-head">
					<?php if ( ! empty( $b['reasons']['eyebrow'] ) ) : ?>
						<span class="nspp-eyebrow"><?php echo esc_html( $b['reasons']['eyebrow'] ); ?></span>
					<?php endif; ?>
					<h2 class="nspp-h2"><?php echo esc_html( $b['reasons']['heading'] ); ?></h2>
				</div>
				<div class="nspp-reasons-grid">
					<?php foreach ( $b['reasons']['items'] as $r ) : ?>
						<div class="nspp-reason">
							<?php echo nspp_icon( 'check' ); ?>
							<div>
								<h3><?php echo esc_html( $r['title'] ); ?></h3>
								<p><?php echo esc_html( $r['text'] ); ?></p>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['stats'] ) ) : ?>
		<section class="nspp-stats">
			<div class="nspp-in nspp-stats-grid">
				<?php foreach ( $b['stats'] as $s ) : ?>
					<div class="nspp-stat">
						<span class="nspp-stat-v"><?php echo esc_html( $s['value'] ); ?></span>
						<span class="nspp-stat-l"><?php echo esc_html( $s['label'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['video']['url'] ) ) : ?>
		<section class="nspp-video nspp-tint">
			<div class="nspp-in">
				<?php if ( ! empty( $b['video']['heading'] ) ) : ?>
					<div class="nspp-head nspp-head--center">
						<h2 class="nspp-h2"><?php echo esc_html( $b['video']['heading'] ); ?></h2>
					</div>
				<?php endif; ?>
				<div class="nspp-video-frame<?php echo empty( $b['video']['portrait'] ) ? '' : ' nspp-video-frame--portrait'; ?>">
					<iframe
						src="<?php echo esc_url( $b['video']['url'] ); ?>"
						title="<?php echo esc_attr( $b['name'] ); ?> video"
						loading="lazy"
						allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
						referrerpolicy="strict-origin-when-cross-origin"
						allowfullscreen></iframe>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['range'] ) ) : ?>
		<?php
		$count = nspp_partner_product_count( $b['tag'] );
		?>
		<section id="nspp-range" class="nspp-range">
			<div class="nspp-in">
				<div class="nspp-head nspp-head--row">
					<div>
						<?php if ( ! empty( $b['range']['eyebrow'] ) ) : ?>
							<span class="nspp-eyebrow"><?php echo esc_html( $b['range']['eyebrow'] ); ?></span>
						<?php endif; ?>
						<h2 class="nspp-h2"><?php echo esc_html( $b['range']['heading'] ); ?></h2>
					</div>
					<?php if ( $count && ! empty( $b['range']['all'] ) ) : ?>
						<a class="nspp-link" href="<?php echo esc_url( $b['range']['all']['url'] ); ?>">
							<?php echo esc_html( $b['range']['all']['label'] ); ?><?php echo nspp_icon( 'arrow' ); ?>
						</a>
					<?php endif; ?>
				</div>
				<?php if ( $count ) : ?>
					<?php echo nspp_partner_products( $b['tag'] ); ?>
				<?php else : ?>
					<p class="nspp-empty"><?php echo esc_html( $b['range']['empty'] ); ?></p>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['voices']['items'] ) ) : ?>
		<section class="nspp-voices nspp-tint">
			<div class="nspp-in">
				<div class="nspp-head nspp-head--center">
					<h2 class="nspp-h2"><?php echo esc_html( $b['voices']['heading'] ); ?></h2>
				</div>
				<div class="nspp-voices-grid">
					<?php foreach ( $b['voices']['items'] as $v ) : ?>
						<figure class="nspp-voice">
							<blockquote><?php echo esc_html( $v['quote'] ); ?></blockquote>
							<figcaption>
								<?php echo esc_html( $v['name'] ); ?><?php echo empty( $v['place'] ) ? '' : ', ' . esc_html( $v['place'] ); ?>
							</figcaption>
						</figure>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['reviews'] ) && shortcode_exists( 'trustindex' ) ) : ?>
		<section class="nspp-reviews">
			<div class="nspp-in">
				<?php echo do_shortcode( '[trustindex no-registration=google]' ); ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $b['cta'] ) ) : ?>
		<section class="nspp-cta">
			<div class="nspp-in">
				<h2 class="nspp-h2"><?php echo esc_html( $b['cta']['heading'] ); ?></h2>
				<?php if ( ! empty( $b['cta']['text'] ) ) : ?>
					<p class="nspp-sub"><?php echo esc_html( $b['cta']['text'] ); ?></p>
				<?php endif; ?>
				<div class="nspp-btns nspp-btns--center">
					<?php foreach ( $b['cta']['buttons'] as $btn ) { nspp_button( $btn ); } ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

	</main>
</div>
<?php
get_footer();
