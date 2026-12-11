<?php
/**
 * Novel Solar — storefront preview: the blog index prints excerpts.
 *
 * Measured on /blog-page/ before writing any of this: the index renders four
 * posts with `the_content()`, not an excerpt, so it ships four complete
 * articles — 35,922px tall, 4,740 words, 23 images, 345 KB of HTML. A reader
 * scrolls about forty screens to reach the fourth headline, and every article
 * exists in full at two URLs at once, which is the duplicate content Yoast is
 * on this site to avoid.
 *
 * The theme builds each listing item from an action, not a template file:
 *
 *     add_action( 'shopic_loop_post', 'shopic_post_content', 30 );
 *
 * and that callback calls the_content() with a "Read More" argument that the
 * posts never use, because none of them carries a <!--more--> tag. Swapping
 * that one callback is the whole change. The single view is a DIFFERENT hook
 * (`shopic_single_post`), so a post still reads in full at its own URL with
 * nothing here touching it.
 *
 * Filtering `the_content` instead was tried first and is the wrong tool: the
 * excerpt WordPress generates for a post with no manual excerpt is itself
 * produced by running the_content, so the filter re-enters itself and needs a
 * recursion guard, and it competes on priority with Yoast and Elementor, both
 * of which also filter the_content on this site. Removing one action has
 * neither problem.
 *
 * Every hook here no-ops unless the preview is on for this request.
 *
 * @package shopic-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Swap the listing item's body for an excerpt.
 *
 * On template_redirect because the theme registers its own hooks while the
 * PARENT functions.php loads, which is after this file — removing the action
 * at require time would remove something that is not there yet.
 */
function nsp_blog_swap_loop_content() {
	if ( ! nsp_preview_active() || is_singular() ) {
		return;
	}

	remove_action( 'shopic_loop_post', 'shopic_post_content', 30 );
	add_action( 'shopic_loop_post', 'nsp_blog_loop_excerpt', 30 );
}
add_action( 'template_redirect', 'nsp_blog_swap_loop_content' );

/**
 * One listing item's body: the excerpt, and a link to the article.
 *
 * Keeps the theme's .entry-content wrapper so the rest of the stylesheet —
 * the theme's and this preview's — still finds what it expects.
 */
function nsp_blog_loop_excerpt() {
	$excerpt = get_the_excerpt();

	if ( '' === trim( (string) $excerpt ) ) {
		/* Nothing to show: let the theme have it back rather than print an
		   empty card. */
		if ( function_exists( 'shopic_post_content' ) ) {
			shopic_post_content();
		}
		return;
	}
	?>
	<div class="entry-content">
		<p class="nsp-post-excerpt"><?php echo esc_html( $excerpt ); ?></p>
		<a class="nsp-post-more" href="<?php echo esc_url( get_permalink() ); ?>">
			<?php echo esc_html__( 'Read article', 'shopic-child' ); ?>
			<span aria-hidden="true">&rarr;</span>
		</a>
	</div>
	<?php
}

/**
 * A shorter excerpt than WordPress's 55 words.
 *
 * Three lines in a card, which is what the layout clamps to anyway; 55 words
 * would be written, measured and then hidden by the clamp.
 *
 * @param int $length Words.
 * @return int
 */
function nsp_blog_excerpt_length( $length ) {
	return nsp_preview_active() ? 28 : $length;
}
add_filter( 'excerpt_length', 'nsp_blog_excerpt_length', 999 );

/**
 * The excerpt's trailing ellipsis, without the […] brackets.
 *
 * @param string $more More string.
 * @return string
 */
function nsp_blog_excerpt_more( $more ) {
	return nsp_preview_active() ? '…' : $more;
}
add_filter( 'excerpt_more', 'nsp_blog_excerpt_more', 999 );
