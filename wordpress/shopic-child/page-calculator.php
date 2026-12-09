<?php
/**
 * Template Name: Solar Load Calculator
 * Description: Precision Solar Load & Backup Hours Calculator aligned with NovelSolar storefront.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/inc/ns-calc-catalog.php';

// Inverters and batteries, sized from the live catalogue, for the "core components only" block.
$ns_components = ns_calc_component_catalog();

/*
 * Complete-package ladder. These ids are hand-picked because a bundle's watts and
 * kWh are not derivable from its name. A product deleted from WooCommerce simply
 * drops out below, so check this list before deleting one: ids 9957, 9048 and 9449
 * were removed here after their products went, which is why the smallest rung is
 * now 900 W. Loads under that are answered by the core-components block instead.
 */
$ns_catalog = array();
if ( function_exists( 'wc_get_product' ) ) {
	$candidate_specs = array(
		array( 'id' => 8595,  'max_w' => 900,   'kwh' => 2.4,  'type' => 'Complete Solar System (Tubular)' ),
		array( 'id' => 8627,  'max_w' => 1500,  'kwh' => 2.5,  'type' => 'Complete Solar System (Lithium)' ),
		array( 'id' => 11386, 'max_w' => 2000,  'kwh' => 1.0,  'type' => 'Solar Generator' ),
		array( 'id' => 8605,  'max_w' => 1600,  'kwh' => 4.8,  'type' => 'Complete Solar System (Tubular)' ),
		array( 'id' => 8637,  'max_w' => 2000,  'kwh' => 2.5,  'type' => 'Complete Solar System (Lithium)' ),
		array( 'id' => 8607,  'max_w' => 2200,  'kwh' => 4.8,  'type' => 'Complete Solar System (Tubular)' ),
		array( 'id' => 8639,  'max_w' => 3200,  'kwh' => 5.0,  'type' => 'Complete Solar System (Lithium)' ),
		array( 'id' => 8642,  'max_w' => 3200,  'kwh' => 7.5,  'type' => 'Complete Solar System (Lithium)' ),
		array( 'id' => 9451,  'max_w' => 3600,  'kwh' => 8.0,  'type' => 'All-in-One Solar Generator' ),
		array( 'id' => 8609,  'max_w' => 3600,  'kwh' => 9.6,  'type' => 'Complete Solar System (Tubular)' ),
		array( 'id' => 8611,  'max_w' => 4200,  'kwh' => 9.6,  'type' => 'Complete Solar System (Tubular)' ),
		array( 'id' => 8645,  'max_w' => 4200,  'kwh' => 10.0, 'type' => 'Complete Solar System (Lithium)' ),
		array( 'id' => 8617,  'max_w' => 5200,  'kwh' => 14.4, 'type' => 'Complete Solar System (Tubular)' ),
		array( 'id' => 8647,  'max_w' => 7200,  'kwh' => 15.0, 'type' => 'Complete Solar System (Lithium)' ),
		array( 'id' => 8613,  'max_w' => 6500,  'kwh' => 19.2, 'type' => 'Complete Solar System (Tubular)' ),
		array( 'id' => 8615,  'max_w' => 8500,  'kwh' => 19.2, 'type' => 'Complete Solar System (Tubular)' ),
		array( 'id' => 8651,  'max_w' => 12000, 'kwh' => 15.0, 'type' => 'Complete Solar System (Lithium)' ),
		array( 'id' => 8649,  'max_w' => 12000, 'kwh' => 17.5, 'type' => 'Complete Solar System (Lithium)' ),
	);

	foreach ( $candidate_specs as $spec ) {
		$product = wc_get_product( $spec['id'] );
		if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_in_stock() ) {
			continue;
		}
		$price = (float) $product->get_price();
		$ns_catalog[] = array(
			'id'    => $spec['id'],
			'title' => $product->get_name(),
			'url'   => get_permalink( $spec['id'] ),
			'price' => $price,
			'maxW'  => $spec['max_w'],
			'kwh'   => $spec['kwh'],
			'type'  => $spec['type'],
		);
	}
}

get_header();
?>

<style>
#ns-calc-root {
	--ns-blue: #002888;
	--ns-blue-dark: #001d66;
	--ns-orange: #f97316;
	--ns-orange-hover: #ea580c;
	--ns-slate: #0f172a;
	--ns-muted: #64748b;
	--ns-border: #e2e8f0;
	--ns-surface: #ffffff;
	--ns-bg: #f8fafc;
	color: var(--ns-slate);
	background: var(--ns-bg);
	width: 100%;
	max-width: 100vw;
	overflow-x: hidden;
	padding-bottom: 64px;
	font-family: inherit;
	box-sizing: border-box;
}
#ns-calc-root *, #ns-calc-root *::before, #ns-calc-root *::after {
	box-sizing: border-box;
}
#ns-calc-root .ns-hero {
	background: linear-gradient(135deg, #002888 0%, #001f6b 100%);
	padding: 56px 20px;
	text-align: center;
	color: #ffffff;
}
#ns-calc-root .ns-hero h1 {
	color: #ffffff;
	font-size: clamp(28px, 4vw, 44px);
	font-weight: 800;
	margin: 0 0 12px;
	line-height: 1.15;
}
#ns-calc-root .ns-hero p {
	color: #dbeafe;
	max-width: 680px;
	margin: 0 auto;
	font-size: 17px;
	line-height: 1.6;
}
#ns-calc-root .ns-container {
	max-width: 1200px;
	margin: 0 auto;
	padding: 36px 20px 0;
}
#ns-calc-root .ns-intro {
	margin-bottom: 24px;
}
#ns-calc-root .ns-intro h2 {
	color: var(--ns-blue);
	font-size: 26px;
	font-weight: 800;
	margin: 0 0 6px;
}
#ns-calc-root .ns-intro p {
	color: var(--ns-muted);
	margin: 0;
	font-size: 15px;
}
#ns-calc-root .ns-grid {
	display: grid;
	grid-template-columns: minmax(0, 1fr);
	gap: 28px;
	align-items: start;
}
#ns-calc-root .ns-grid > * {
	min-width: 0;
	max-width: 100%;
}
@media (min-width: 1024px) {
	#ns-calc-root .ns-grid {
		grid-template-columns: minmax(0, 2fr) minmax(320px, 1fr);
	}
	#ns-calc-root .ns-sidebar {
		position: sticky;
		top: 96px;
	}
}
@media (min-width: 768px) {
	#ns-calc-root .ns-hero {
		width: 100vw;
		margin-left: calc(50% - 50vw);
	}
}
#ns-calc-root .ns-card {
	background: var(--ns-surface);
	border: 1px solid #f1f5f9;
	border-radius: 16px;
	box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
}
#ns-calc-root .ns-card-head {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: center;
	gap: 12px;
	padding: 20px 24px;
	border-bottom: 1px solid #f1f5f9;
}
#ns-calc-root .ns-card-head h3 {
	margin: 0;
	font-size: 18px;
	font-weight: 700;
	color: var(--ns-slate);
}
#ns-calc-root .ns-btn-reset {
	background: transparent;
	border: 1px solid #fecaca;
	color: #ef4444;
	padding: 6px 14px;
	border-radius: 8px;
	font-size: 13px;
	font-weight: 700;
	cursor: pointer;
	display: inline-flex;
	align-items: center;
	gap: 6px;
}
#ns-calc-root .ns-btn-reset:hover {
	background: #fef2f2;
	border-color: #ef4444;
	color: #dc2626;
}
#ns-calc-root .ns-controls-bar {
	display: flex;
	flex-wrap: wrap;
	gap: 16px;
	align-items: center;
	justify-content: space-between;
	padding: 16px 24px;
	background: #f8fafc;
	border-bottom: 1px solid #f1f5f9;
}
#ns-calc-root .ns-ctrl-group {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}
#ns-calc-root .ns-ctrl-label {
	font-size: 13px;
	font-weight: 700;
	color: var(--ns-slate);
	margin-right: 4px;
}
#ns-calc-root .ns-pill {
	background: #ffffff;
	border: 1px solid var(--ns-border);
	color: var(--ns-slate);
	padding: 5px 11px;
	border-radius: 999px;
	font-size: 12px;
	font-weight: 700;
	cursor: pointer;
	transition: all 0.15s ease;
}
#ns-calc-root .ns-pill:hover {
	border-color: var(--ns-blue);
	color: var(--ns-blue);
	background: #eff6ff;
}
#ns-calc-root .ns-pill.is-active {
	background: var(--ns-blue);
	border-color: var(--ns-blue);
	color: #ffffff;
}
#ns-calc-root .ns-table-wrap {
	width: 100%;
	max-width: 100%;
	overflow-x: auto;
	-webkit-overflow-scrolling: touch;
}
#ns-calc-root table.ns-table {
	width: 100%;
	border-collapse: collapse;
	min-width: 620px;
	margin: 0;
}
#ns-calc-root table.ns-table th {
	text-align: left;
	font-size: 12px;
	text-transform: uppercase;
	letter-spacing: 0.04em;
	color: var(--ns-muted);
	font-weight: 700;
	padding: 12px 16px;
	background: #ffffff;
	border-bottom: 1px solid #f1f5f9;
}
#ns-calc-root table.ns-table td {
	padding: 12px 16px;
	border-bottom: 1px solid #f1f5f9;
	vertical-align: middle;
	font-size: 14px;
	background: #ffffff;
}
#ns-calc-root table.ns-table tr.is-active td {
	background: #f8faff;
}
#ns-calc-root .ns-app-cell {
	display: flex;
	align-items: center;
	gap: 12px;
}
#ns-calc-root .ns-app-icon {
	width: 36px;
	height: 36px;
	border-radius: 10px;
	background: #f1f5f9;
	color: #64748b;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	flex-shrink: 0;
	transition: all 0.15s ease;
}
#ns-calc-root tr.is-active .ns-app-icon {
	background: var(--ns-blue);
	color: #ffffff;
}
#ns-calc-root .ns-app-name {
	font-weight: 600;
	color: var(--ns-slate);
}
#ns-calc-root .ns-qty-box {
	display: inline-flex;
	align-items: center;
	border: 1px solid var(--ns-border);
	border-radius: 8px;
	background: #ffffff;
	overflow: hidden;
}
#ns-calc-root .ns-qty-btn {
	width: 30px;
	height: 32px;
	padding: 0;
	border: none;
	background: #f8fafc;
	color: var(--ns-slate);
	font-size: 16px;
	font-weight: 700;
	cursor: pointer;
	line-height: 1;
	border-radius: 0;
}
#ns-calc-root .ns-qty-btn:hover {
	background: #e2e8f0;
	color: var(--ns-blue);
}
#ns-calc-root .ns-num-input {
	width: 66px;
	height: 32px;
	padding: 4px 6px;
	border: 1px solid var(--ns-border);
	border-radius: 8px;
	text-align: center;
	font-size: 14px;
	font-weight: 600;
	color: var(--ns-slate);
	background: #ffffff;
}
#ns-calc-root .ns-qty-box .ns-num-input {
	width: 44px;
	border: none;
	border-left: 1px solid var(--ns-border);
	border-right: 1px solid var(--ns-border);
	border-radius: 0;
}
#ns-calc-root .ns-row-total {
	font-weight: 700;
	color: var(--ns-muted);
	white-space: nowrap;
}
#ns-calc-root tr.is-active .ns-row-total {
	color: var(--ns-blue);
}
#ns-calc-root .ns-row-wh {
	display: block;
	font-size: 11px;
	font-weight: 500;
	color: var(--ns-muted);
}
#ns-calc-root .ns-del-btn {
	background: transparent;
	border: none;
	color: #94a3b8;
	cursor: pointer;
	font-size: 16px;
	padding: 4px 6px;
	margin-left: 4px;
}
#ns-calc-root .ns-del-btn:hover {
	color: #ef4444;
	background: transparent;
}
#ns-calc-root .ns-custom-add {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
	padding: 16px 24px;
	background: #ffffff;
	border-top: 1px solid #f1f5f9;
	align-items: center;
}
#ns-calc-root .ns-custom-add input {
	height: 36px;
	padding: 6px 10px;
	border: 1px solid var(--ns-border);
	border-radius: 8px;
	font-size: 13px;
}
#ns-calc-root .ns-custom-name {
	flex: 1 1 180px;
}
#ns-calc-root .ns-custom-num {
	width: 92px;
}
#ns-calc-root .ns-btn-add {
	height: 36px;
	padding: 0 16px;
	background: var(--ns-blue);
	color: #ffffff;
	border: none;
	border-radius: 8px;
	font-size: 13px;
	font-weight: 700;
	cursor: pointer;
}
#ns-calc-root .ns-btn-add:hover {
	background: var(--ns-blue-dark);
}
#ns-calc-root .ns-tip-box {
	margin-top: 16px;
	padding: 14px 18px;
	border-radius: 12px;
	background: rgba(239, 246, 255, 0.7);
	border: 1px dashed #bfdbfe;
	color: #1e40af;
	font-size: 13px;
	font-style: italic;
}
#ns-calc-root .ns-estimate-card {
	background: var(--ns-blue);
	color: #ffffff;
	border-radius: 16px;
	padding: 24px;
	box-shadow: 0 18px 36px rgba(0, 40, 136, 0.18);
}
#ns-calc-root .ns-est-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 18px;
}
#ns-calc-root .ns-est-head h3 {
	color: #ffffff;
	margin: 0;
	font-size: 20px;
	font-weight: 800;
}
#ns-calc-root .ns-live-badge {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	background: rgba(255, 255, 255, 0.15);
	padding: 4px 10px;
	border-radius: 999px;
	font-size: 11px;
	font-weight: 800;
	letter-spacing: 0.06em;
	color: #ffffff;
}
#ns-calc-root .ns-live-dot {
	width: 7px;
	height: 7px;
	border-radius: 50%;
	background: #4ade80;
}
#ns-calc-root .ns-est-row {
	display: flex;
	justify-content: space-between;
	align-items: baseline;
	padding: 10px 0;
	border-bottom: 1px solid rgba(255, 255, 255, 0.14);
	gap: 12px;
}
#ns-calc-root .ns-est-row:last-of-type {
	border-bottom: none;
}
#ns-calc-root .ns-est-label {
	font-size: 13px;
	color: #dbeafe;
}
#ns-calc-root .ns-est-val {
	font-size: 16px;
	font-weight: 800;
	color: #ffffff;
	text-align: right;
}
#ns-calc-root .ns-est-sub {
	display: block;
	font-size: 11px;
	font-weight: 500;
	color: #bfdbfe;
}
#ns-calc-root .ns-cost-box {
	margin-top: 14px;
	padding: 14px;
	border-radius: 12px;
	background: rgba(255, 255, 255, 0.1);
	border: 1px solid rgba(255, 255, 255, 0.16);
}
#ns-calc-root .ns-cost-box .ns-est-label {
	display: block;
	margin-bottom: 4px;
}
#ns-calc-root .ns-cost-val {
	font-size: 20px;
	font-weight: 800;
	color: #fbbf24;
}
#ns-calc-root .ns-cta-stack {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin-top: 16px;
}
#ns-calc-root .ns-btn-quote {
	display: block;
	width: 100%;
	text-align: center;
	background: var(--ns-orange);
	color: #ffffff;
	padding: 13px 18px;
	border-radius: 12px;
	font-size: 15px;
	font-weight: 800;
	text-decoration: none;
	border: none;
	transition: background 0.15s ease;
}
#ns-calc-root .ns-btn-quote:hover {
	background: var(--ns-orange-hover);
	color: #ffffff;
}
#ns-calc-root .ns-btn-pdf {
	width: 100%;
	text-align: center;
	background: #ffffff;
	color: var(--ns-blue);
	padding: 12px 18px;
	border-radius: 12px;
	font-size: 14px;
	font-weight: 700;
	border: 1px solid var(--ns-border);
	cursor: pointer;
}
#ns-calc-root .ns-btn-pdf:hover {
	background: #eff6ff;
	border-color: var(--ns-blue);
	color: var(--ns-blue);
}
#ns-calc-root .ns-rec-card,
#ns-calc-root .ns-help-card {
	margin-top: 16px;
	padding: 18px 20px;
	background: #ffffff;
	border: 1px solid #f1f5f9;
	border-radius: 16px;
	box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
}
#ns-calc-root .ns-rec-card h4,
#ns-calc-root .ns-help-card h4 {
	margin: 0 0 10px;
	font-size: 15px;
	font-weight: 800;
	color: var(--ns-slate);
}
#ns-calc-root .ns-core-intro {
	margin: -4px 0 14px;
	font-size: 13px;
	line-height: 1.55;
	color: var(--ns-muted);
}
/* Always one column: this card sits in the results sidebar, which is ~380px
   wide even on a desktop, and side-by-side columns wrap product names 3 deep. */
#ns-calc-root .ns-core-grid {
	display: block;
}
#ns-calc-root .ns-core-col + .ns-core-col {
	margin-top: 18px;
}
#ns-calc-root .ns-core-head {
	font-size: 12px;
	font-weight: 800;
	text-transform: uppercase;
	letter-spacing: 0.04em;
	color: var(--ns-blue);
	padding-bottom: 6px;
	margin-bottom: 4px;
	border-bottom: 1px solid var(--ns-border);
}
#ns-calc-root .ns-core-need {
	float: right;
	font-weight: 600;
	text-transform: none;
	letter-spacing: 0;
	color: var(--ns-muted);
}
#ns-calc-root .ns-core-sub {
	display: flex;
	align-items: baseline;
	gap: 8px;
	flex-wrap: wrap;
	padding: 12px 0 4px;
}
#ns-calc-root .ns-core-sub:first-child {
	padding-top: 2px;
}
#ns-calc-root .ns-core-sub-name {
	font-size: 13px;
	font-weight: 800;
	color: var(--ns-slate);
}
#ns-calc-root .ns-core-sub-hint {
	font-size: 12px;
	color: var(--ns-muted);
}
#ns-calc-root .ns-core-none {
	padding: 10px 0;
	font-size: 13px;
	line-height: 1.55;
	color: var(--ns-muted);
}
#ns-calc-root .ns-rec-item {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 10px;
	padding: 10px 0;
	border-top: 1px solid #f1f5f9;
}
#ns-calc-root .ns-rec-item:first-of-type {
	border-top: none;
	padding-top: 2px;
}
#ns-calc-root .ns-rec-title {
	font-size: 13px;
	font-weight: 700;
	color: var(--ns-slate);
	display: block;
}
#ns-calc-root .ns-rec-meta {
	font-size: 12px;
	color: var(--ns-muted);
}
#ns-calc-root .ns-rec-link {
	font-size: 12px;
	font-weight: 800;
	color: var(--ns-blue);
	white-space: nowrap;
	text-decoration: none;
}
#ns-calc-root .ns-rec-link:hover {
	text-decoration: underline;
}
#ns-calc-root .ns-wa-link {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	color: var(--ns-blue);
	font-weight: 800;
	font-size: 14px;
	text-decoration: none;
	margin-top: 6px;
}
#ns-calc-root .ns-wa-link:hover {
	text-decoration: underline;
}
#ns-calc-root .ns-faq-card {
	margin-top: 40px;
	padding: 28px;
}
#ns-calc-root .ns-faq-card h3 {
	margin: 0 0 12px;
	font-size: 20px;
	font-weight: 800;
}
#ns-calc-root .ns-faq-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
	gap: 18px;
	margin-top: 18px;
}
#ns-calc-root .ns-faq-item {
	display: flex;
	gap: 10px;
	align-items: flex-start;
	font-size: 13px;
	color: var(--ns-muted);
	line-height: 1.5;
}
#ns-calc-root .ns-faq-badge {
	width: 22px;
	height: 22px;
	border-radius: 50%;
	background: #fff7ed;
	color: var(--ns-orange);
	font-weight: 800;
	font-size: 12px;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	flex-shrink: 0;
	border: 1px solid #fed7aa;
}
@media print {
	header, footer, #masthead, #colophon, .ns-btn-reset, .ns-controls-bar, .ns-custom-add, .ns-cta-stack, .ns-help-card, .shopic-handheld-footer-bar, #ns-wa-widget {
		display: none !important;
	}
	#ns-calc-root {
		width: auto;
		margin: 0;
		background: #ffffff;
		padding: 0;
	}
	#ns-calc-root .ns-estimate-card {
		background: #ffffff !important;
		color: #0f172a !important;
		border: 2px solid #002888;
		box-shadow: none;
	}
	#ns-calc-root .ns-estimate-card h3,
	#ns-calc-root .ns-est-val,
	#ns-calc-root .ns-cost-val {
		color: #002888 !important;
	}
	#ns-calc-root .ns-est-label,
	#ns-calc-root .ns-est-sub {
		color: #475569 !important;
	}
}
</style>

<div id="ns-calc-root">
	<div class="ns-hero">
		<h1>Precision Load Calculator</h1>
		<p>Accurately estimate your power requirements, backup hours, battery storage, and solar array size for your home or business.</p>
	</div>

	<div class="ns-container">
		<div class="ns-intro">
			<h2>Solar Load Calculator</h2>
			<p>Select your appliances, adjust unit wattages if needed, and set daily running hours to get a live system size estimate.</p>
		</div>

		<div class="ns-grid">
			<div>
				<div class="ns-card">
					<div class="ns-card-head">
						<h3>Appliance Load Details</h3>
						<button type="button" id="ns-reset-btn" class="ns-btn-reset">Reset</button>
					</div>

					<div class="ns-controls-bar">
						<div class="ns-ctrl-group">
							<span class="ns-ctrl-label">Backup Time (Hours/Day):</span>
							<button type="button" class="ns-pill" data-hours="4">4h</button>
							<button type="button" class="ns-pill is-active" data-hours="6">6h</button>
							<button type="button" class="ns-pill" data-hours="8">8h</button>
							<button type="button" class="ns-pill" data-hours="12">12h</button>
							<button type="button" class="ns-pill" data-hours="24">24h</button>
							<input type="number" id="ns-global-hours" class="ns-num-input" value="6" min="0.5" max="24" step="0.5" aria-label="Default hours per day" />
						</div>
					</div>

					<div class="ns-table-wrap">
						<table class="ns-table">
							<thead>
								<tr>
									<th>Appliance</th>
									<th>Quantity</th>
									<th>Unit Load (W)</th>
									<th>Hours / Day</th>
									<th>Total</th>
								</tr>
							</thead>
							<tbody id="ns-appliance-body"></tbody>
						</table>
					</div>

					<div class="ns-custom-add">
						<input type="text" id="ns-custom-name" class="ns-custom-name" placeholder="Add custom appliance (e.g. Deep Freezer)" />
						<input type="number" id="ns-custom-watts" class="ns-custom-num" placeholder="Watts" min="1" value="150" aria-label="Custom appliance watts" />
						<input type="number" id="ns-custom-qty" class="ns-custom-num" placeholder="Qty" min="1" value="1" aria-label="Custom appliance quantity" />
						<input type="number" id="ns-custom-hrs" class="ns-custom-num" placeholder="Hours" min="0.5" max="24" step="0.5" value="6" aria-label="Custom appliance hours" />
						<button type="button" id="ns-add-custom" class="ns-btn-add">+ Add</button>
					</div>
				</div>

				<div class="ns-tip-box">
					Tip: Adjust "Unit Load (W)" and "Hours / Day" on any row to match your exact usage, or use the quick backup hour buttons above.
				</div>
			</div>

			<div class="ns-sidebar">
				<div class="ns-estimate-card">
					<div class="ns-est-head">
						<h3>System Estimate</h3>
						<span class="ns-live-badge"><span class="ns-live-dot"></span> LIVE</span>
					</div>

					<div class="ns-est-row">
						<span class="ns-est-label">Total Connected Load</span>
						<span class="ns-est-val" id="ns-out-watts">0 Watts</span>
					</div>
					<div class="ns-est-row">
						<span class="ns-est-label">Daily Energy Demand</span>
						<span class="ns-est-val"><span id="ns-out-kwh">0.00 kWh</span><span class="ns-est-sub" id="ns-out-wh">0 Wh / day</span></span>
					</div>
					<div class="ns-est-row">
						<span class="ns-est-label">Inverter Rating (1.2×)</span>
						<span class="ns-est-val"><span id="ns-out-inv">0 VA</span><span class="ns-est-sub" id="ns-out-kva">0.0 kVA min.</span></span>
					</div>
					<div class="ns-est-row">
						<span class="ns-est-label">Battery Bank Needed</span>
						<span class="ns-est-val"><span id="ns-out-batt-kwh">0.0 kWh</span><span class="ns-est-sub" id="ns-out-batt-ah">0 Ah @ 12V</span></span>
					</div>
					<div class="ns-est-row">
						<span class="ns-est-label">Solar Panel Capacity</span>
						<span class="ns-est-val"><span id="ns-out-panel-w">0 Watts</span><span class="ns-est-sub" id="ns-out-panel-kw">0.0 kW array</span></span>
					</div>
					<div class="ns-est-row">
						<span class="ns-est-label">Panel Quantity</span>
						<span class="ns-est-val" id="ns-out-panel-qty">0 Units</span>
					</div>
					<div class="ns-est-row">
						<span class="ns-est-label">Charge Controller</span>
						<span class="ns-est-val"><span id="ns-out-ctrl">0.0 Amps</span><span class="ns-est-sub" id="ns-out-sysv">@ 12V system</span></span>
					</div>
					<div class="ns-est-row">
						<span class="ns-est-label">Panel Mounting Racks</span>
						<span class="ns-est-val" id="ns-out-racks">0 Racks</span>
					</div>

					<div class="ns-cost-box">
						<span class="ns-est-label">Est. Cost Range</span>
						<span class="ns-cost-val" id="ns-out-cost">₦0 - ₦0</span>
					</div>

					<div class="ns-cta-stack">
						<a id="ns-quote-link" href="<?php echo esc_url( home_url( '/quotation-request/' ) ); ?>" class="ns-btn-quote">Get Final Quote →</a>
						<button type="button" id="ns-pdf-btn" class="ns-btn-pdf">Download / Print Summary (PDF)</button>
					</div>
				</div>

				<div id="ns-rec-card" class="ns-rec-card" style="display:none;">
					<h4>Matching NovelSolar Systems</h4>
					<div id="ns-rec-list"></div>
				</div>

				<div id="ns-core-card" class="ns-rec-card" style="display:none;">
					<h4>Prefer just the inverter and battery?</h4>
					<p class="ns-core-intro">Core components only, sized for your figures above &mdash; <strong>no solar panels, racks, charge controller, cables or installation</strong>. Choose this if you already have panels, or you only want backup power.</p>
					<div class="ns-core-grid">
						<div class="ns-core-col">
							<div class="ns-core-head">Inverter <span class="ns-core-need" id="ns-core-inv-need"></span></div>
							<div id="ns-core-inv"></div>
						</div>
						<div class="ns-core-col">
							<div class="ns-core-head">Battery <span class="ns-core-need" id="ns-core-bat-need"></span></div>
							<div id="ns-core-bat"></div>
						</div>
					</div>
				</div>

				<div class="ns-help-card">
					<h4>Need expert help?</h4>
					<div style="font-size:13px;color:#64748b;">Free solar sizing consultation with our engineers</div>
					<a id="ns-wa-link" href="https://wa.me/2348022119908" target="_blank" rel="noopener noreferrer" class="ns-wa-link">Chat on WhatsApp ↗</a>
				</div>
			</div>
		</div>

		<section class="ns-card ns-faq-card">
			<h3>How does it work?</h3>
			<p style="color:#64748b;font-size:15px;line-height:1.65;margin:0;">
				This calculator combines your <strong>Total Connected Load (W)</strong> and your chosen <strong>Usage Hours (Wh/day)</strong> using standard solar engineering safety margins (1.2× inverter headroom, 1.25× minimum panel buffer, 5 peak sun hours/day recharge, and battery Depth-of-Discharge) so your system covers both peak surge and desired runtime.
			</p>
			<div class="ns-faq-grid">
				<div class="ns-faq-item">
					<span class="ns-faq-badge">i</span>
					<div><strong>Inverter Rating:</strong> Sized at 1.2× your simultaneous connected load to handle motor start-up surges safely.</div>
				</div>
				<div class="ns-faq-item">
					<span class="ns-faq-badge">i</span>
					<div><strong>Battery Bank &amp; Hours:</strong> Multiplies each appliance's watts by its daily hours, then adjusts for 90% inverter efficiency and battery DoD (80% Lithium / 50% Tubular).</div>
				</div>
				<div class="ns-faq-item">
					<span class="ns-faq-badge">i</span>
					<div><strong>Solar Array Sizing:</strong> Meets both 1.25× peak load and daily kWh recharge within ~5 Peak Sun Hours/day.</div>
				</div>
			</div>
		</section>
	</div>
</div>

<script>
(function() {
	var CATALOG = <?php echo wp_json_encode( $ns_catalog ); ?>;
	var COMPONENTS = <?php echo wp_json_encode( $ns_components ); ?>;
	var MAX_BATTERIES = 16;
	var DEFAULT_DOD = 0.80;    // lithium LiFePO4; sizes the headline Battery Bank figure
	var DEFAULT_PANEL_W = 300;
	var INVERTER_EFFICIENCY = 0.90;
	var BANKS_PER_CHEMISTRY = 2;
	// Both are offered rather than asked for: the customer sees the cost of each
	// instead of having to know what a depth of discharge is.
	var CHEMISTRIES = [
		{
			kind: 'lithium',
			dod: 0.80,
			label: 'Lithium',
			hint: 'longer life, 80% usable',
			none: 'No lithium bank in stock covers this at your system voltage. Ask our engineers.'
		},
		{
			kind: 'tubular',
			dod: 0.50,
			label: 'Tubular',
			hint: 'lower cost, 50% usable, so the bank is larger',
			none: 'A tubular bank this size would need more than ' + MAX_BATTERIES + ' batteries. Lithium is the practical choice here.'
		}
	];
	var defaultHours = 6;
	var appliances = [
		{ id: 'bulb',   name: 'Normal Bulb',        watts: 60,   qty: 0, hours: 6, icon: 'bulb' },
		{ id: 'tube',   name: 'Tube Light',         watts: 18,   qty: 0, hours: 6, icon: 'tube' },
		{ id: 'led',    name: 'LED Light',          watts: 15,   qty: 0, hours: 6, icon: 'bulb' },
		{ id: 'fan',    name: 'Electric Fan',       watts: 70,   qty: 0, hours: 6, icon: 'fan' },
		{ id: 'music',  name: 'Music System',       watts: 50,   qty: 0, hours: 6, icon: 'music' },
		{ id: 'tv32',   name: 'LCD/LED TV 32"',     watts: 150,  qty: 0, hours: 6, icon: 'tv' },
		{ id: 'tv42',   name: 'LCD/LED TV 42"',     watts: 200,  qty: 0, hours: 6, icon: 'tv' },
		{ id: 'fr1',    name: 'Fridge (165-250L)',  watts: 150,  qty: 0, hours: 6, icon: 'fridge' },
		{ id: 'fr2',    name: 'Fridge (250-350L)',  watts: 200,  qty: 0, hours: 6, icon: 'fridge' },
		{ id: 'fr3',    name: 'Fridge (350-450L)',  watts: 250,  qty: 0, hours: 6, icon: 'fridge' },
		{ id: 'fr4',    name: 'Fridge (450L+)',     watts: 300,  qty: 0, hours: 6, icon: 'fridge' },
		{ id: 'ac1',    name: 'AC 1 Ton',           watts: 1000, qty: 0, hours: 6, icon: 'ac' }
	];

	var icons = {
		bulb:   '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18h6M10 22h4M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/></svg>',
		tube:   '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="9" width="18" height="6" rx="2"/><path d="M7 9v6M17 9v6"/></svg>',
		fan:    '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="2"/><path d="M12 10V4a2 2 0 0 1 4 0c0 2-2 4-4 6zm2 2h6a2 2 0 0 1 0 4c-2 0-4-2-6-4zm-2 2v6a2 2 0 0 1-4 0c0-2 2-4 4-6zm-2-2H4a2 2 0 0 1 0-4c2 0 4 2 6 4z"/></svg>',
		music:  '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="14" r="4"/><circle cx="12" cy="7" r="1"/></svg>',
		tv:     '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M8 21h8M12 18v3"/></svg>',
		fridge: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M5 10h14M9 6v2M9 13v3"/></svg>',
		ac:     '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="10" rx="2"/><path d="M6 14h12M8 18l-1 3M12 18v3M16 18l1 3"/></svg>',
		custom: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>'
	};

	var tbody = document.getElementById('ns-appliance-body');
	var globalHoursEl = document.getElementById('ns-global-hours');
	var pills = document.querySelectorAll('#ns-calc-root .ns-pill[data-hours]');

	function fmtNaira(val) {
		return '₦' + Math.round(val).toLocaleString('en-NG');
	}

	function systemVoltage(invVA) {
		if (invVA <= 1600) return 12;
		if (invVA <= 3800) return 24;
		return 48;
	}

	function renderRows() {
		tbody.innerHTML = '';
		appliances.forEach(function(item, idx) {
			var rowW = Math.round(item.qty * item.watts);
			var rowWh = Math.round(rowW * item.hours);
			var tr = document.createElement('tr');
			if (item.qty > 0) tr.className = 'is-active';

			var tdName = document.createElement('td');
			tdName.innerHTML = '<div class="ns-app-cell"><span class="ns-app-icon">' + (icons[item.icon] || icons.custom) + '</span><span class="ns-app-name"></span></div>';
			tdName.querySelector('.ns-app-name').textContent = item.name;
			if (item.custom) {
				var delBtn = document.createElement('button');
				delBtn.type = 'button';
				delBtn.className = 'ns-del-btn';
				delBtn.title = 'Remove custom appliance';
				delBtn.textContent = '×';
				delBtn.onclick = function() {
					appliances.splice(idx, 1);
					renderRows();
					calculate();
				};
				tdName.querySelector('.ns-app-cell').appendChild(delBtn);
			}

			var tdQty = document.createElement('td');
			tdQty.innerHTML = '<div class="ns-qty-box"><button type="button" class="ns-qty-btn" data-d="-1">-</button><input type="number" class="ns-num-input ns-in-qty" min="0" value="' + item.qty + '"><button type="button" class="ns-qty-btn" data-d="1">+</button></div>';
			tdQty.querySelector('[data-d="-1"]').onclick = function() {
				item.qty = Math.max(0, item.qty - 1);
				updateRowAndCalc(idx, tr, tdQty.querySelector('.ns-in-qty'));
			};
			tdQty.querySelector('[data-d="1"]').onclick = function() {
				item.qty = item.qty + 1;
				updateRowAndCalc(idx, tr, tdQty.querySelector('.ns-in-qty'));
			};
			tdQty.querySelector('.ns-in-qty').oninput = function(e) {
				item.qty = Math.max(0, parseInt(e.target.value, 10) || 0);
				updateRowOnly(tr, item);
				calculate();
			};

			var tdW = document.createElement('td');
			tdW.innerHTML = '<input type="number" class="ns-num-input" min="0" value="' + item.watts + '">';
			tdW.querySelector('input').oninput = function(e) {
				item.watts = Math.max(0, parseFloat(e.target.value) || 0);
				updateRowOnly(tr, item);
				calculate();
			};

			var tdH = document.createElement('td');
			tdH.innerHTML = '<input type="number" class="ns-num-input ns-in-hrs" min="0" max="24" step="0.5" value="' + item.hours + '">';
			tdH.querySelector('input').oninput = function(e) {
				var v = parseFloat(e.target.value);
				item.hours = isNaN(v) ? 0 : Math.min(24, Math.max(0, v));
				item.customHours = true;
				updateRowOnly(tr, item);
				calculate();
			};

			var tdTot = document.createElement('td');
			tdTot.className = 'ns-row-total';
			tdTot.innerHTML = '<span class="ns-w">' + rowW + 'W</span><span class="ns-row-wh">' + rowWh + ' Wh/day</span>';

			tr.appendChild(tdName);
			tr.appendChild(tdQty);
			tr.appendChild(tdW);
			tr.appendChild(tdH);
			tr.appendChild(tdTot);
			tbody.appendChild(tr);
		});
	}

	function updateRowAndCalc(idx, tr, inputEl) {
		var item = appliances[idx];
		inputEl.value = item.qty;
		updateRowOnly(tr, item);
		calculate();
	}

	function updateRowOnly(tr, item) {
		var rowW = Math.round(item.qty * item.watts);
		var rowWh = Math.round(rowW * item.hours);
		tr.className = item.qty > 0 ? 'is-active' : '';
		tr.querySelector('.ns-w').textContent = rowW + 'W';
		tr.querySelector('.ns-row-wh').textContent = rowWh + ' Wh/day';
	}

	function estimateCostRange(totalW, battKwh) {
		if (totalW <= 0) return '₦0 - ₦0';
		if (totalW <= 200 && battKwh <= 1.2) return '₦160,000 - ₦500,000';
		if (totalW <= 600 && battKwh <= 2.8) return '₦500,000 - ₦1,350,000';
		if (totalW <= 1500 && battKwh <= 4.0) return '₦1,100,000 - ₦1,950,000';
		if (totalW <= 3000 && battKwh <= 7.5) return '₦1,800,000 - ₦3,200,000';
		if (totalW <= 5000 && battKwh <= 12.0) return '₦3,000,000 - ₦4,900,000';
		return '₦5,000,000 - ₦7,500,000';
	}

	function renderRecommendations(totalW, battKwh) {
		var recCard = document.getElementById('ns-rec-card');
		var recList = document.getElementById('ns-rec-list');
		if (totalW <= 0 || !CATALOG.length) {
			recCard.style.display = 'none';
			recList.innerHTML = '';
			return;
		}
		var matches = CATALOG.filter(function(p) {
			return p.maxW >= totalW && p.kwh >= Math.max(0.3, battKwh * 0.75);
		});
		if (!matches.length) {
			matches = CATALOG.slice(-2);
		}
		matches.sort(function(a, b) {
			return (a.maxW + a.kwh * 100) - (b.maxW + b.kwh * 100);
		});
		var top = matches.slice(0, 3);
		recList.innerHTML = '';
		top.forEach(function(p) {
			var div = document.createElement('div');
			div.className = 'ns-rec-item';
			var priceTxt = p.price > 0 ? fmtNaira(p.price) : 'Check price';
			div.innerHTML = '<div><span class="ns-rec-title"></span><span class="ns-rec-meta"></span></div><a class="ns-rec-link">View →</a>';
			div.querySelector('.ns-rec-title').textContent = p.title;
			div.querySelector('.ns-rec-meta').textContent = p.type + ' · ' + priceTxt;
			div.querySelector('.ns-rec-link').href = p.url;
			recList.appendChild(div);
		});
		recCard.style.display = 'block';
	}

	function pickInverters(needVA, sysV) {
		var fit = COMPONENTS.inverters.filter(function (p) {
			return p.volts === sysV && p.va >= needVA;
		});
		if (!fit.length) return [];
		// Nearest adequate size, then cheapest within that band, so the customer
		// gets a price choice at the right size rather than three different sizes.
		var smallest = fit[0].va;
		fit.forEach(function (p) { if (p.va < smallest) smallest = p.va; });
		fit = fit.filter(function (p) { return p.va <= smallest * 1.6; });
		fit.sort(function (a, b) { return a.price - b.price; });
		return fit.slice(0, 3);
	}

	function pickBatteries(needKwh, sysV, kind) {
		var out = [];
		COMPONENTS.batteries.forEach(function (b) {
			var series;
			if (b.kind !== kind) return;
			if (b.seriesOk) {
				if (sysV % b.volts !== 0) return;
				series = sysV / b.volts;
			} else {
				// A lithium pack has its own BMS and is paralleled, never series-wired.
				if (b.volts !== sysV) return;
				series = 1;
			}
			var strings = Math.max(1, Math.ceil(needKwh / (b.kwh * series)));
			var qty = series * strings;
			if (qty > MAX_BATTERIES) return;
			out.push({
				title: b.title,
				url: b.url,
				rating: b.rating,
				qty: qty,
				bankKwh: qty * b.kwh,
				total: b.price > 0 ? qty * b.price : 0
			});
		});
		out.sort(function (a, b) { return a.total - b.total; });
		return out.slice(0, 3);
	}

	function coreRow(target, title, meta, url) {
		var div = document.createElement('div');
		div.className = 'ns-rec-item';
		div.innerHTML = '<div><span class="ns-rec-title"></span><span class="ns-rec-meta"></span></div><a class="ns-rec-link">View →</a>';
		div.querySelector('.ns-rec-title').textContent = title;
		div.querySelector('.ns-rec-meta').textContent = meta;
		div.querySelector('.ns-rec-link').href = url;
		target.appendChild(div);
	}

	function coreNote(target, text) {
		var p = document.createElement('p');
		p.className = 'ns-core-none';
		p.textContent = text;
		target.appendChild(p);
	}

	function coreSubhead(target, text, hint) {
		var div = document.createElement('div');
		div.className = 'ns-core-sub';
		div.innerHTML = '<span class="ns-core-sub-name"></span><span class="ns-core-sub-hint"></span>';
		div.querySelector('.ns-core-sub-name').textContent = text;
		div.querySelector('.ns-core-sub-hint').textContent = hint;
		target.appendChild(div);
	}

	function renderCoreOptions(totalW, invVA, dailyWh, sysV) {
		var card = document.getElementById('ns-core-card');
		var invBox = document.getElementById('ns-core-inv');
		var batBox = document.getElementById('ns-core-bat');
		if (totalW <= 0 || (!COMPONENTS.inverters.length && !COMPONENTS.batteries.length)) {
			card.style.display = 'none';
			return;
		}

		invBox.innerHTML = '';
		batBox.innerHTML = '';

		document.getElementById('ns-core-inv-need').textContent = invVA.toLocaleString('en-US') + ' VA @ ' + sysV + 'V';

		var inverters = pickInverters(invVA, sysV);
		if (inverters.length) {
			inverters.forEach(function (p) {
				coreRow(invBox, p.title, p.rating + ' · ' + (p.price > 0 ? fmtNaira(p.price) : 'Check price'), p.url);
			});
		} else {
			coreNote(invBox, 'Nothing in stock covers ' + invVA.toLocaleString('en-US') + ' VA at ' + sysV + 'V. Ask our engineers for a parallel setup.');
		}

		// The energy the customer actually has to draw. Each chemistry is then sized
		// from it by its own usable depth, which is why the tubular bank is the larger
		// number for the same backup -- half of it must stay in the battery.
		var usableKwh = (dailyWh / INVERTER_EFFICIENCY) / 1000;
		document.getElementById('ns-core-bat-need').textContent = usableKwh.toFixed(1) + ' kWh usable';

		var shown = 0;
		CHEMISTRIES.forEach(function (chem) {
			var banks = pickBatteries(usableKwh / chem.dod, sysV, chem.kind);
			coreSubhead(batBox, chem.label, banks.length ? chem.hint : '');
			if (!banks.length) {
				coreNote(batBox, chem.none);
				return;
			}
			shown += banks.length;
			banks.slice(0, BANKS_PER_CHEMISTRY).forEach(function (b) {
				var label = b.qty > 1 ? b.qty + ' × ' + b.title : b.title;
				var meta = b.bankKwh.toFixed(1) + ' kWh bank · ' + (b.total > 0 ? fmtNaira(b.total) + ' total' : 'Check price');
				coreRow(batBox, label, meta, b.url);
			});
		});

		if (!shown) {
			batBox.innerHTML = '';
			coreNote(batBox, 'No battery bank in stock covers ' + usableKwh.toFixed(1) + ' kWh at ' + sysV + 'V. Ask our engineers.');
		}

		card.style.display = 'block';
	}

	function calculate() {
		var totalW = 0;
		var dailyWh = 0;
		var activeItems = [];
		appliances.forEach(function(item) {
			if (item.qty > 0 && item.watts > 0) {
				var w = item.qty * item.watts;
				var wh = w * item.hours;
				totalW += w;
				dailyWh += wh;
				activeItems.push(item.qty + 'x ' + item.name + ' (' + Math.round(item.watts) + 'W × ' + item.hours + 'h)');
			}
		});

		totalW = Math.round(totalW);
		dailyWh = Math.round(dailyWh);
		var dailyKwh = dailyWh / 1000;
		// Battery chemistry and panel size were dropdowns until 2026-12-09, removed
		// because a customer cannot be expected to pick a depth-of-discharge. These
		// are the defaults they shipped with, and they also decide which batteries
		// the core-components block offers: DOD 0.80 means lithium.
		var dod = DEFAULT_DOD;
		var panelSpecW = DEFAULT_PANEL_W;

		var invVA = Math.round(totalW * 1.2);
		var invKva = (invVA / 1000).toFixed(1);
		var sysV = totalW > 0 ? systemVoltage(invVA) : 12;

		// Battery sizing: Daily Wh / (DoD * 0.90 inverter efficiency)
		var battWh = totalW > 0 ? Math.round(dailyWh / (dod * 0.90)) : 0;
		var battKwh = battWh / 1000;
		var battAh = sysV > 0 ? Math.round(battWh / sysV) : 0;

		// Panel sizing: max(1.25 * instant load, dailyWh / (5 peak sun hrs * 0.8 system derating))
		var panelByLoad = Math.round(totalW * 1.25);
		var panelByEnergy = Math.round(dailyWh / (5 * 0.8));
		var panelCapW = totalW > 0 ? Math.max(panelByLoad, panelByEnergy) : 0;
		var panelQty = panelCapW > 0 ? Math.ceil(panelCapW / panelSpecW) : 0;
		var totalPanelKw = ((panelQty * panelSpecW) / 1000).toFixed(1);
		var racks = panelQty > 0 ? Math.ceil(panelQty / 6) : 0;
		var ctrlAmps = totalW > 0 ? ((panelCapW * 1.1) / sysV).toFixed(1) : '0.0';

		document.getElementById('ns-out-watts').textContent = totalW.toLocaleString('en-US') + ' Watts';
		document.getElementById('ns-out-kwh').textContent = dailyKwh.toFixed(2) + ' kWh';
		document.getElementById('ns-out-wh').textContent = dailyWh.toLocaleString('en-US') + ' Wh / day';
		document.getElementById('ns-out-inv').textContent = invVA.toLocaleString('en-US') + ' VA';
		document.getElementById('ns-out-kva').textContent = invKva + ' kVA min.';
		document.getElementById('ns-out-batt-kwh').textContent = battKwh.toFixed(1) + ' kWh';
		document.getElementById('ns-out-batt-ah').textContent = battAh.toLocaleString('en-US') + ' Ah @ ' + sysV + 'V';
		document.getElementById('ns-out-panel-w').textContent = panelCapW.toLocaleString('en-US') + ' Watts';
		document.getElementById('ns-out-panel-kw').textContent = totalPanelKw + ' kW array';
		document.getElementById('ns-out-panel-qty').textContent = panelQty + (panelQty === 1 ? ' Unit (' : ' Units (') + panelSpecW + 'W)';
		document.getElementById('ns-out-ctrl').textContent = ctrlAmps + ' Amps';
		document.getElementById('ns-out-sysv').textContent = '@ ' + sysV + 'V system';
		document.getElementById('ns-out-racks').textContent = racks + (racks === 1 ? ' Rack' : ' Racks');
		document.getElementById('ns-out-cost').textContent = estimateCostRange(totalW, battKwh);

		renderRecommendations(totalW, battKwh);
		renderCoreOptions(totalW, invVA, dailyWh, sysV);

		var waEl = document.getElementById('ns-wa-link');
		if (totalW > 0) {
			var msg = 'Hello NovelSolar, I used your Load Calculator:\n'
				+ '- Peak Load: ' + totalW + 'W (' + invVA + 'VA inverter)\n'
				+ '- Daily Energy: ' + dailyKwh.toFixed(2) + ' kWh/day\n'
				+ '- Battery Needed: ' + battKwh.toFixed(1) + ' kWh (' + battAh + 'Ah @ ' + sysV + 'V)\n'
				+ '- Solar Array: ' + panelQty + 'x ' + panelSpecW + 'W (' + totalPanelKw + ' kW)\n'
				+ '- Appliances: ' + activeItems.join(', ');
			waEl.href = 'https://wa.me/2348022119908?text=' + encodeURIComponent(msg);
		} else {
			waEl.href = 'https://wa.me/2348022119908';
		}
	}

	function setGlobalHours(hrs) {
		defaultHours = Math.min(24, Math.max(0.5, hrs));
		globalHoursEl.value = defaultHours;
		pills.forEach(function(p) {
			p.classList.toggle('is-active', parseFloat(p.getAttribute('data-hours')) === defaultHours);
		});
		appliances.forEach(function(item) {
			item.hours = defaultHours;
			item.customHours = false;
		});
		renderRows();
		calculate();
	}

	pills.forEach(function(pill) {
		pill.addEventListener('click', function() {
			setGlobalHours(parseFloat(pill.getAttribute('data-hours')));
		});
	});

	globalHoursEl.addEventListener('input', function() {
		var v = parseFloat(globalHoursEl.value);
		if (!isNaN(v) && v >= 0.5 && v <= 24) {
			setGlobalHours(v);
		}
	});


	document.getElementById('ns-add-custom').addEventListener('click', function() {
		var nameEl = document.getElementById('ns-custom-name');
		var wattsEl = document.getElementById('ns-custom-watts');
		var qtyEl = document.getElementById('ns-custom-qty');
		var hrsEl = document.getElementById('ns-custom-hrs');
		var name = (nameEl.value || '').trim() || 'Custom Appliance';
		var watts = Math.max(1, parseFloat(wattsEl.value) || 100);
		var qty = Math.max(1, parseInt(qtyEl.value, 10) || 1);
		var hrs = Math.min(24, Math.max(0.5, parseFloat(hrsEl.value) || defaultHours));
		appliances.push({
			id: 'custom-' + Date.now(),
			name: name,
			watts: watts,
			qty: qty,
			hours: hrs,
			icon: 'custom',
			custom: true
		});
		nameEl.value = '';
		renderRows();
		calculate();
	});

	document.getElementById('ns-reset-btn').addEventListener('click', function() {
		defaultHours = 6;
		globalHoursEl.value = 6;
		pills.forEach(function(p) {
			p.classList.toggle('is-active', p.getAttribute('data-hours') === '6');
		});
		appliances = appliances.filter(function(a) { return !a.custom; });
		appliances.forEach(function(a) {
			a.qty = 0;
			a.hours = 6;
		});
		renderRows();
		calculate();
	});

	document.getElementById('ns-pdf-btn').addEventListener('click', function() {
		window.print();
	});

	renderRows();
	calculate();
})();
</script>

<?php
get_footer();
