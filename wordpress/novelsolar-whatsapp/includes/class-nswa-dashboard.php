<?php
defined( 'ABSPATH' ) || exit;

/**
 * Settings → WhatsApp Clicks.
 *
 * Read-only report over the per-click history NSWA_Stats keeps: how many chats
 * each number was given in a chosen window, shown as a stacked chart, a table
 * and the pages the clicks came from. Ranges are 24 hours, 7 days, a month,
 * 3 months, or any dates picked by hand.
 */
class NSWA_Dashboard {

	const PAGE = 'nswa-clicks';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_nswa_export', array( $this, 'handle_export' ) );
	}

	public function add_page() {
		add_submenu_page(
			'options-general.php',
			__( 'WhatsApp Clicks', 'nswa' ),
			__( 'WhatsApp Clicks', 'nswa' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'options-general.php?page=' . self::PAGE ) );
	}

	/** id => name, for every number ever configured, so a removed agent still reads as a name. */
	private static function labels() {
		$settings = NSWA_Settings::all();
		$out      = array();
		foreach ( $settings['agents'] as $agent ) {
			$agent  = wp_parse_args( is_array( $agent ) ? $agent : array(), NSWA_Settings::agent_defaults() );
			$number = NSWA_Settings::normalise_number( $agent['number'], $settings['country_code'] );
			if ( '' !== $number ) {
				$out[ $number ] = '' !== trim( (string) $agent['label'] ) ? trim( (string) $agent['label'] ) : $number;
			}
		}
		return $out;
	}

	private static function name( $labels, $id ) {
		return isset( $labels[ $id ] ) ? $labels[ $id ] : $id;
	}

	private static function palette() {
		return array( '#2271b1', '#00a32a', '#d63638', '#dba617', '#8c5be0', '#e26f1f', '#1d9d9d', '#7a8793' );
	}

	private static function requested_range() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only report.
		$preset = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '7d';
		$from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		// phpcs:enable
		return NSWA_Stats::resolve_range( $preset, $from, $to );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$range  = self::requested_range();
		$report = NSWA_Stats::report( $range );
		$labels = self::labels();
		$colors = array();
		$pal    = self::palette();
		$n      = 0;

		// Colours follow the order of the whole report, not the order in a bucket,
		// so a number keeps the same colour from bar to bar.
		foreach ( array_keys( $report['agents'] ) as $id ) {
			$colors[ $id ] = $pal[ $n % count( $pal ) ];
			$n++;
		}

		$since = (int) get_option( NSWA_Stats::SINCE_OPTION, 0 );

		$presets = array(
			'24h' => __( '24 hours', 'nswa' ),
			'7d'  => __( '7 days', 'nswa' ),
			'30d' => __( '1 month', 'nswa' ),
			'90d' => __( '3 months', 'nswa' ),
		);

		$custom_from = 'custom' === $range['key'] ? $range['start'] : '';
		$custom_to   = 'custom' === $range['key'] ? $range['end'] : '';

		$max = 0;
		foreach ( $report['buckets'] as $b ) {
			$max = max( $max, $b['total'] );
		}
		$count_buckets = count( $report['buckets'] );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WhatsApp Clicks', 'nswa' ); ?></h1>

			<p>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . NSWA_Admin::PAGE ) ); ?>">&larr; <?php esc_html_e( 'Back to the rotator settings', 'nswa' ); ?></a>
			</p>

			<?php if ( ! $report['ready'] ) : ?>
				<div class="notice notice-error"><p>
					<?php esc_html_e( 'The click history table could not be created, so there is nothing to report yet. The per-number counts on the settings page still work.', 'nswa' ); ?>
				</p></div>
				</div>
				<?php
				return;
			endif;
			?>

			<?php if ( $since ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: date the detailed history began */
						esc_html__( 'Detailed history began on %s. Clicks before that are only in the all-time totals on the settings page and cannot be placed in a date range.', 'nswa' ),
						esc_html( wp_date( get_option( 'date_format' ), $since ) )
					);
					?>
				</p>
			<?php endif; ?>

			<div style="margin:14px 0;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
				<span>
					<?php foreach ( $presets as $key => $text ) : ?>
						<a class="button <?php echo $key === $range['key'] ? 'button-primary' : ''; ?>"
							href="<?php echo esc_url( self::url( array( 'range' => $key ) ) ); ?>"><?php echo esc_html( $text ); ?></a>
					<?php endforeach; ?>
				</span>

				<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" style="display:flex;gap:6px;align-items:center;">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>" />
					<input type="hidden" name="range" value="custom" />
					<label>
						<?php esc_html_e( 'From', 'nswa' ); ?>
						<input type="date" name="from" value="<?php echo esc_attr( $custom_from ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" />
					</label>
					<label>
						<?php esc_html_e( 'to', 'nswa' ); ?>
						<input type="date" name="to" value="<?php echo esc_attr( $custom_to ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" />
					</label>
					<button type="submit" class="button <?php echo 'custom' === $range['key'] ? 'button-primary' : ''; ?>"><?php esc_html_e( 'Custom range', 'nswa' ); ?></button>
				</form>
			</div>

			<h2 style="margin-bottom:4px;">
				<?php echo esc_html( $range['label'] ); ?>
				&mdash;
				<?php
				printf(
					/* translators: %s: number of clicks */
					esc_html( _n( '%s click', '%s clicks', $report['total'], 'nswa' ) ),
					esc_html( number_format_i18n( $report['total'] ) )
				);
				?>
			</h2>
			<?php if ( 'custom' === $range['key'] ) : ?>
				<p class="description"><?php esc_html_e( 'Custom ranges run up to a year, ending today at the latest.', 'nswa' ); ?></p>
			<?php endif; ?>

			<?php if ( 0 === $report['total'] ) : ?>
				<p><?php esc_html_e( 'No clicks recorded in this period.', 'nswa' ); ?></p>
			<?php else : ?>

				<div style="max-width:1000px;background:#fff;border:1px solid #c3c4c7;padding:16px;margin:12px 0;">
					<div style="display:flex;align-items:flex-end;gap:<?php echo $count_buckets > 40 ? 1 : 3; ?>px;height:200px;border-bottom:1px solid #c3c4c7;">
						<?php foreach ( $report['buckets'] as $b ) : ?>
							<?php
							$tip = $b['label'] . ': ' . $b['total'];
							foreach ( $b['by'] as $id => $c ) {
								$tip .= "\n" . self::name( $labels, $id ) . ' — ' . $c;
							}
							$height = $max > 0 ? round( $b['total'] / $max * 100, 2 ) : 0;
							?>
							<div title="<?php echo esc_attr( $tip ); ?>" style="flex:1;min-width:0;height:100%;display:flex;flex-direction:column;justify-content:flex-end;">
								<div style="height:<?php echo esc_attr( (string) $height ); ?>%;display:flex;flex-direction:column-reverse;min-height:<?php echo $b['total'] > 0 ? 2 : 0; ?>px;">
									<?php foreach ( $report['agents'] as $id => $_total ) : ?>
										<?php
										if ( empty( $b['by'][ $id ] ) ) {
											continue;
										}
										?>
										<div style="flex:<?php echo (int) $b['by'][ $id ]; ?> 1 0;background:<?php echo esc_attr( $colors[ $id ] ); ?>;"></div>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
					<div style="display:flex;justify-content:space-between;color:#646970;font-size:12px;margin-top:6px;">
						<span><?php echo esc_html( $report['buckets'][0]['label'] ); ?></span>
						<span><?php printf( /* translators: %s: highest bar */ esc_html__( 'Tallest bar: %s', 'nswa' ), esc_html( (string) $max ) ); ?></span>
						<span><?php echo esc_html( $report['buckets'][ $count_buckets - 1 ]['label'] ); ?></span>
					</div>
				</div>

				<table class="widefat striped" style="max-width:700px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Number', 'nswa' ); ?></th>
							<th style="width:90px;"><?php esc_html_e( 'Clicks', 'nswa' ); ?></th>
							<th style="width:90px;"><?php esc_html_e( 'Share', 'nswa' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $report['agents'] as $id => $c ) : ?>
							<tr>
								<td>
									<span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:<?php echo esc_attr( $colors[ $id ] ); ?>;margin-right:6px;"></span>
									<strong><?php echo esc_html( self::name( $labels, $id ) ); ?></strong>
									<?php if ( isset( $labels[ $id ] ) && $labels[ $id ] !== $id ) : ?>
										<code style="margin-left:6px;"><?php echo esc_html( $id ); ?></code>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( number_format_i18n( $c ) ); ?></td>
								<td><?php echo esc_html( round( $c / $report['total'] * 100 ) ); ?>%</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( ! empty( $report['pages'] ) ) : ?>
					<h3><?php esc_html_e( 'Where the clicks came from', 'nswa' ); ?></h3>
					<table class="widefat striped" style="max-width:700px;">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Page', 'nswa' ); ?></th>
								<th style="width:90px;"><?php esc_html_e( 'Clicks', 'nswa' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $report['pages'] as $p ) : ?>
								<tr>
									<td><code><?php echo esc_html( $p['page'] ); ?></code></td>
									<td><?php echo esc_html( number_format_i18n( (int) $p['n'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<p style="margin-top:16px;">
					<?php
					$export = wp_nonce_url(
						admin_url(
							'admin-post.php?' . http_build_query(
								array(
									'action' => 'nswa_export',
									'range'  => $range['key'],
									'from'   => isset( $range['start'] ) ? $range['start'] : '',
									'to'     => isset( $range['end'] ) ? $range['end'] : '',
								)
							)
						),
						'nswa_export'
					);
					?>
					<a class="button" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( 'Download as CSV', 'nswa' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nswa' ) );
		}
		check_admin_referer( 'nswa_export' );

		$range  = self::requested_range();
		$report = NSWA_Stats::report( $range );
		$labels = self::labels();
		$ids    = array_keys( $report['agents'] );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="whatsapp-clicks-' . sanitize_file_name( $range['key'] ) . '-' . gmdate( 'Ymd' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		$row = array( 'hour' === $range['mode'] ? 'Hour' : 'Day' );
		foreach ( $ids as $id ) {
			$row[] = self::csv_safe( self::name( $labels, $id ) );
		}
		$row[] = 'Total';
		fputcsv( $out, $row );

		foreach ( $report['buckets'] as $b ) {
			$row = array( $b['key'] );
			foreach ( $ids as $id ) {
				$row[] = isset( $b['by'][ $id ] ) ? $b['by'][ $id ] : 0;
			}
			$row[] = $b['total'];
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/** A label starting with = + - @ would run as a formula when the file opens in a spreadsheet. */
	private static function csv_safe( $text ) {
		return preg_match( '/^[=+\-@\t\r]/', $text ) ? "'" . $text : $text;
	}
}
