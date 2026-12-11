<?php
/**
 * Novel Solar — partner page content.
 *
 * One entry per brand, keyed by the WordPress page slug. The shape mirrors the
 * partner components the Nuxt storefront used (hero, feature blocks, reasons,
 * stats, range, CTA), so the two designs stay the same design.
 *
 * Copy is carried over from the live Elementor pages rather than rewritten —
 * the words are Davies'. Corrections made on the way are marked CORRECTED.
 *
 * Every section is optional. A brand with no `quote` simply has no quote band,
 * which is what lets six quite different pages share one template.
 *
 * @package shopic-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return array<string,array<string,mixed>> Brand content keyed by page slug.
 */
function nspp_partner_data() {
	static $data = null;
	if ( null !== $data ) {
		return $data;
	}

	$wa = 'https://wa.me/2348022119908?text=';

	$data = array(

		/* ---------------------------------------------------------------- */
		'powerchina' => array(
			'name'   => 'PowerChina',
			'deep'   => '#00244f',
			'accent' => '#0068B7',
			'light'  => '#7cc4ff',
			'spot'   => '#C8235A',
			'tag'    => 'powerchina',
			'banner' => array(
				'src'     => 'https://novelsolar.com/wp-content/uploads/2026/09/Gemini_Generated_Image_iqvk5riqvk5riqvk.jpeg',
				'alt'     => 'Novel Solar and PowerChina partnership',
				'caption' => 'Official Partnership',
			),
			'hero'   => array(
				'eyebrow'      => 'Official Partnership',
				'title'        => 'PowerChina Solar System',
				'title_accent' => 'One System. Complete Energy Solution.',
				'lead'         => 'Combine PowerChina inverters with PowerChina lithium batteries for a unified, intelligent solar system that captures excess day energy and provides uninterrupted power during grid outages.',
				'note'         => array(
					'head'   => 'Sun dey shine, make your power dey work!',
					'sun'    => true,
					'body'   => 'With PowerChina Inverter + Lithium Battery + Solar Panels, you fit reduce your dependence on NEPA and generator.',
					'kicker' => 'Use solar. Store power. Enjoy better backup.',
				),
				'buttons'      => array(
					array(
						'label' => 'Shop PowerChina',
						'url'   => '#nspp-range',
						'style' => 'light',
						'icon'  => 'down',
					),
					array(
						'label' => 'Visit the PowerChina store',
						'url'   => 'https://novelsolar.com/powerchinastore/',
						'style' => 'ghost',
						'icon'  => 'arrow',
					),
				),
			),
			'features' => array(
				array(
					'image'   => 'https://novelsolar.com/wp-content/uploads/2026/09/powerchina-novel-solar-mou-signing.jpg',
					'alt'     => 'Sammi Zhou of PowerChina I²-ESS and Dahunsi Adewale of Novel Solar signing the partnership agreement',
					'caption' => 'Signing at the Nigeria Energy Exhibition and Conference, Lagos.',
					'eyebrow' => 'An Official Partnership',
					'heading' => 'Representing PowerChina in Nigeria',
					'body'    => 'The partnership was signed by <strong>Sammi Zhou</strong>, Global Director of PowerChina I²-ESS, and <strong>Dahunsi Adewale</strong>, CEO of Novel Solar, at the Nigeria Energy Exhibition and Conference in Lagos.',
					'link'    => array(
						'label'    => 'Read the article in Punch',
						'url'      => 'https://punchng.com/powerchina-partners-nigerian-firm-on-affordable-solar-solutions/',
						'external' => true,
					),
					'points'  => array(
						array(
							'icon'  => 'handshake',
							'title' => 'Official distributor',
							'text'  => 'Under a signed Memorandum of Understanding, Novel Solar distributes PowerChina I²-ESS products to end users nationwide.',
						),
						array(
							'icon'  => 'factory',
							'title' => 'EPC &amp; OEM manufacturing',
							'text'  => 'PowerChina I²-ESS is a government-backed engineering, procurement and construction group and original equipment manufacturer.',
						),
						array(
							'icon'  => 'building',
							'title' => 'Homes to industrial scale',
							'text'  => 'Beyond residential: commercial and industrial systems, mini-grids and other large-scale installations.',
						),
					),
				),
			),
			'quote'  => array(
				'text' => 'We want Nigerians to have access to reliable solar equipment, products that are durable and cost-efficient.',
				'by'   => 'Dahunsi Adewale — Chief Executive Officer, Novel Solar',
			),
			'lines'  => array(
				'items' => array(
					array(
						'icon'    => 'bolt',
						'image'   => 'https://novelsolar.com/wp-content/uploads/2026/09/ChatGPT-Image-Sep-21-2026-09_35_06-AM-Photoroom.png',
						'title'   => 'PowerChina Hybrid Inverter',
						'tagline' => 'Reliable Power. Smarter Energy.',
						'text'    => 'Seamless, high-efficiency power management across homes, offices and commercial spaces, built to integrate solar, battery storage and grid inputs for dependable energy on demand.',
					),
					array(
						'icon'    => 'battery',
						'image'   => 'https://novelsolar.com/wp-content/uploads/2026/09/ChatGPT-Image-Sep-21-2026-09_38_52-AM.png',
						'title'   => 'PowerChina Lithium Battery',
						'tagline' => 'Store More. Power Longer.',
						'text'    => 'Engineered with intelligent battery management, PowerChina lithium batteries offer high-efficiency storage with extended cycle life for solar and backup use.',
					),
				),
			),
			'picks'  => array(
				'heading' => 'Choose your storage capacity',
				'sub'     => 'Scale the system to match your home or business load.',
				'items'   => array(
					array(
						'capacity' => '10 kWh',
						'title'    => 'PowerChina 10kWh Lithium Battery',
						'text'     => 'Wall-mounted LiFePO4 storage sized for homes and small offices that need dependable overnight backup.',
						'image'    => 'https://novelsolar.com/wp-content/uploads/2026/09/New-10kWh-Lithium-BatteryPower-China.png',
						'url'      => 'https://novelsolar.com/product/10kwh-48v-powerchina-lithium-battery/',
					),
					array(
						'capacity' => '16 kWh',
						'title'    => 'PowerChina 16kWh Lithium Battery',
						'text'     => 'Floor-standing, mobile storage for larger homes and commercial loads that run longer and draw harder.',
						'image'    => 'https://novelsolar.com/wp-content/uploads/2026/09/16kWh-Powerchina-Lithium-Battery.png',
						'url'      => 'https://novelsolar.com/product/16kwh-48v-powerchina-lithium-battery/',
					),
				),
			),
			'range'  => array(
				'eyebrow' => 'Shop PowerChina',
				'heading' => 'The PowerChina range',
				'all'     => array(
					'label' => 'View all',
					'url'   => 'https://novelsolar.com/powerchinastore/',
				),
				'empty'   => 'PowerChina products are being restocked. Call us or request a quote and we will find you the right setup.',
			),
			'cta'    => array(
				'heading' => 'Powering a smarter, more reliable energy future',
				'text'    => 'Hybrid inverters, lithium batteries and complete solar systems. Not sure what size you need? Let us help.',
				'buttons' => array(
					array(
						'label' => 'Size my system',
						'url'   => 'https://novelsolar.com/calculator/',
						'style' => 'solid',
						'icon'  => 'calc',
					),
					array(
						'label' => 'Talk to an expert',
						'url'   => $wa . 'Hi, I%27m interested in PowerChina products',
						'style' => 'outline',
						'icon'  => 'chat',
					),
				),
			),
		),

		/* ---------------------------------------------------------------- */
		'hithium' => array(
			'name'    => 'Hithium',
			'deep'    => '#00164d',
			'accent'  => '#00AEEF',
			'light'   => '#7fdcff',
			'spot'    => '#00AEEF',
			'tag'     => 'hithium',
			/* No `logo`: the only Hithium image on the live page that looked
			   like a mark (Hthium.png) is a 500×500 product photo, unreadable
			   at logo size. Hithium is the one brand with no co-brand banner. */
			'hero'    => array(
				'eyebrow'      => 'The most preferred solar generator in Nigeria',
				'title'        => 'Power that fits your life.',
				'title_accent' => 'Anytime. Anywhere.',
				'lead'         => 'No smoke. No noise. Just clean energy in a box.',
				'note'         => array(
					'head'   => 'Your TV on, your fan blowing, your fridge humming, your laptop charging — all at once.',
					'body'   => 'No panic. No fuel. No hidden costs. That is what the Hithium Heroee 1 kWh and 2 kWh solar generators give you.',
					'kicker' => 'Lightweight. Reliable. Built for daily life.',
				),
				'buttons'      => array(
					array(
						'label' => 'Buy Hithium 1 kWh',
						'url'   => 'https://novelsolar.com/product/hthium-1kwh-solar-generator/',
						'style' => 'light',
						'icon'  => 'arrow',
					),
					array(
						'label' => 'Buy Hithium 2 kWh',
						'url'   => 'https://novelsolar.com/product/hithium-heroee-2-solar-generator/',
						'style' => 'ghost',
						'icon'  => 'arrow',
					),
				),
			),
			'trusted'  => 'Trusted by smart homes, small businesses and everyday people across Nigeria.',
			'features' => array(
				array(
					'image'   => 'https://novelsolar.com/wp-content/uploads/2025/08/Hithium-appliances.png',
					'alt'     => 'Appliances a Hithium Heroee solar generator can run',
					'eyebrow' => 'Everyday power',
					'heading' => 'A whole room, running at once',
					'body'    => 'Heroee 1 kWh carries TVs, fans, bulbs, routers and laptops. Heroee 2 kWh carries bigger TVs, small fridges and freezers, salon tools and POS shops.',
					'points'  => array(
						array(
							'icon'  => 'battery',
							'title' => 'Lithium battery power',
							'text'  => 'LiFePO₄ cells rated up to 10,000 cycles — years of reliable energy.',
						),
						array(
							'icon'  => 'box',
							'title' => 'Portable and compact',
							'text'  => 'Carry it like a suitcase and power any room in the house.',
						),
						array(
							'icon'  => 'leaf',
							'title' => 'Silent and clean',
							'text'  => 'Zero fumes, zero noise, one hundred per cent calm.',
						),
					),
				),
			),
			'reasons' => array(
				'eyebrow' => 'What makes Heroee special',
				'heading' => 'Not just a generator — a daily habit of freedom',
				'items'   => array(
					array( 'title' => 'Lithium battery power', 'text' => 'LiFePO₄ — up to 10,000 cycles, which is years of reliable energy.' ),
					array( 'title' => 'Portable and compact', 'text' => 'Carry it like a suitcase, power any room.' ),
					array( 'title' => 'Silent and clean', 'text' => 'Zero fumes, zero noise, 100% calm.' ),
					array( 'title' => 'Heroee 1 kWh', 'text' => 'TVs, fans, bulbs, routers, laptops.' ),
					array( 'title' => 'Heroee 2 kWh', 'text' => 'Bigger TVs, small fridges and freezers, salon tools, POS shops.' ),
					array( 'title' => 'Fresh stock only', 'text' => 'Straight from the factory to you, not shelf-aged leftovers.' ),
				),
			),
			'stats'   => array(
				array( 'value' => '₦30k–₦60k', 'label' => 'saved on fuel every month' ),
				array( 'value' => '8–12 hrs', 'label' => 'runtime on common household loads' ),
				array( 'value' => '10,000+', 'label' => 'recharge cycles, almost ten years of use' ),
				array( 'value' => '5,000+', 'label' => 'users already powered up with Hithium' ),
			),
			'video'   => array(
				/* A YouTube Short: vertical, so it gets a vertical frame rather
				   than two black bars down a 16:9 one. */
				'url'      => 'https://www.youtube.com/embed/oO4AfSe3bn8',
				'heading'  => 'See a Heroee at work',
				'portrait' => true,
			),
			'range'   => array(
				'eyebrow' => 'Shop Hithium',
				'heading' => 'The Hithium range',
				'empty'   => 'Hithium generators are being restocked. Message us on WhatsApp and we will tell you the moment they land.',
			),
			'voices'  => array(
				'heading' => 'What owners say',
				'items'   => array(
					array( 'quote' => 'Since I got Heroee, I have not touched my gen in months. Quiet, clean and saves me money.', 'name' => 'Sola', 'place' => 'Lagos' ),
					array( 'quote' => 'My salon fan and clippers run all day on the 2 kWh. Customers love the calm.', 'name' => 'Sola', 'place' => '' ),
				),
			),
			'reviews' => true,
			'cta'     => array(
				'heading' => 'Do not wait for “next time.”',
				'text'    => 'Your freedom is already in stock.',
				'buttons' => array(
					array( 'label' => 'Buy Hithium 1 kWh', 'url' => 'https://novelsolar.com/product/hthium-1kwh-solar-generator/', 'style' => 'solid', 'icon' => 'arrow' ),
					array( 'label' => 'Buy Hithium 2 kWh', 'url' => 'https://novelsolar.com/product/hithium-heroee-2-solar-generator/', 'style' => 'outline', 'icon' => 'arrow' ),
					array( 'label' => 'Chat on WhatsApp', 'url' => 'https://api.whatsapp.com/send?phone=2349154288168', 'style' => 'whatsapp', 'icon' => 'chat' ),
				),
			),
		),

		/* ---------------------------------------------------------------- */
		'itel' => array(
			'name'   => 'itel Energy',
			'deep'   => '#00164d',
			'accent' => '#002888',
			'light'  => '#8fb3ff',
			'spot'   => '#002888',
			'tag'    => 'itel',
			'banner' => array(
				'src'     => 'https://novelsolar.com/wp-content/uploads/2025/11/logo-new-novel.-itel.png',
				'alt'     => 'Novel Solar and itel Energy',
				'caption' => 'Official Partnership',
			),
			'hero'   => array(
				'eyebrow'      => 'itel solar inverters and batteries',
				'title'        => 'itel lights up your life',
				'title_accent' => '…Enjoy better life',
				'lead'         => 'Dominating Nigeria’s solar space, itel Energy delivers trusted, high-performance solutions that keep homes powered without stress.',
				'note'         => array(
					'head'   => 'Five years replacement warranty.',
					'body'   => 'Peace of mind guaranteed. One time purchase, long term peace.',
					'kicker' => 'No panic. No regrets.',
				),
				'buttons'      => array(
					array( 'label' => 'Shop the itel store', 'url' => 'https://novelsolar.com/itelenergy/', 'style' => 'light', 'icon' => 'arrow' ),
					array( 'label' => 'Chat on WhatsApp', 'url' => $wa . 'Hi, I%27m interested in your Itel products', 'style' => 'ghost', 'icon' => 'chat' ),
				),
			),
			'trusted'  => 'Trusted by smart homes, small businesses and everyday people across Nigeria.',
			'features' => array(
				array(
					'image'   => 'https://novelsolar.com/wp-content/uploads/2025/11/itel-4-new.jpg',
					'alt'     => 'itel Energy inverter and battery',
					'eyebrow' => 'Replacement warranty',
					'heading' => 'Fast replacement warranty on itel Energy products',
					'body'    => 'A warranty is worth what it is worth to claim. itel Energy products carry up to five years of replacement cover, handled here in Nigeria.',
					'points'  => array(
						array( 'icon' => 'shield', 'title' => 'Peace of mind guaranteed', 'text' => 'One time purchase. Long term peace.' ),
						array( 'icon' => 'clock', 'title' => 'Up to 5 years', 'text' => 'Replacement warranty on itel Energy products.' ),
						array( 'icon' => 'check', 'title' => 'No panic. No regrets.', 'text' => 'Fresh stock, straight from the factory.' ),
					),
				),
			),
			'reasons' => array(
				'eyebrow' => 'Why you should choose',
				'heading' => 'itel Solar',
				'items'   => array(
					array( 'title' => 'Up to 5 years', 'text' => 'Replacement warranty on itel Energy products.' ),
					array( 'title' => 'Lithium battery power', 'text' => 'LiFePO₄ — up to 10,000 cycles, which is years of reliable energy.' ),
					array( 'title' => 'Silent and clean', 'text' => 'Zero fumes, zero noise, 100% calm.' ),
					array( 'title' => 'Fits any location', 'text' => 'TVs, small fridges and freezers, salon tools, POS shops.' ),
					array( 'title' => 'Fresh stock only', 'text' => 'Straight from the factory to you, not shelf-aged leftovers.' ),
					array( 'title' => 'Multi-layer safety', 'text' => 'Full battery safety protection built in.' ),
					array( 'title' => 'IP20 fan cooling', 'text' => 'Fan and natural cooling, wide temperature range: −20 °C to 60 °C.' ),
					array( 'title' => 'Smarter over time', 'text' => 'Integrated PID recovery for higher PV module performance, and AI-optimised battery cycle life for lower LCOS.' ),
				),
			),
			'stats'   => array(
				array( 'value' => '₦30k–₦60k', 'label' => 'saved on fuel every month' ),
				array( 'value' => '8–12 hrs', 'label' => 'runtime on common household loads' ),
				array( 'value' => '10,000+', 'label' => 'recharge cycles, almost ten years of use' ),
				array( 'value' => '10+ years', 'label' => 'itel delivering energy solutions worldwide' ),
			),
			'video'   => array(
				'url'     => 'https://www.youtube.com/embed/csgFmt6GJeQ',
				'heading' => 'itel is not just about the products. It is a brand new way of life.',
			),
			'range'   => array(
				'eyebrow' => 'Shop itel',
				'heading' => 'The itel range',
				'all'     => array( 'label' => 'View all', 'url' => 'https://novelsolar.com/itelenergy/' ),
				'empty'   => 'itel products are being restocked. Message us on WhatsApp and we will tell you the moment they land.',
			),
			'voices'  => array(
				'heading' => 'What owners say',
				'items'   => array(
					array( 'quote' => 'I have tried other brands, but itel Solar stands out. Affordable, durable, and perfect for Nigerian power conditions. Zero regrets.', 'name' => 'Olubadan', 'place' => '' ),
					array( 'quote' => 'This itel Solar na lifesaver! Light steady, fridge dey chill, fan dey blow. No fuel wahala again. I happy well-well.', 'name' => 'Chika', 'place' => '' ),
					array( 'quote' => 'Reliable backup, fast charging, and great battery life. My appliances run smoothly all day. Highly recommend itel Solar products.', 'name' => 'Joseph', 'place' => '' ),
				),
			),
			'reviews' => true,
			'cta'     => array(
				'heading' => 'Do not wait for “next time.”',
				'text'    => '…Enjoy better life today.',
				'buttons' => array(
					array( 'label' => 'Buy itel products now', 'url' => 'https://novelsolar.com/itelenergy/', 'style' => 'solid', 'icon' => 'arrow' ),
					array( 'label' => 'Chat on WhatsApp', 'url' => $wa . 'Hi, I%27m interested in your Itel products', 'style' => 'whatsapp', 'icon' => 'chat' ),
				),
			),
		),

		/* ---------------------------------------------------------------- */
		'livoltek' => array(
			'name'   => 'Livoltek',
			'deep'   => '#00164d',
			'accent' => '#00AEEF',
			'light'  => '#7fdcff',
			'spot'   => '#00AEEF',
			'tag'    => 'livoltek',
			'banner' => array(
				'src'     => 'https://novelsolar.com/wp-content/uploads/2025/12/livol-header.png',
				'alt'     => 'Novel Solar and Livoltek',
				'caption' => 'Official Partnership',
			),
			'hero'   => array(
				'eyebrow'      => 'Reliable power. Sustainable future.',
				'title'        => 'Light up your home',
				'title_accent' => 'with Livoltek',
				'lead'         => 'Superior load management technology. Empower your family with Livoltek — clean, strong and dependable energy.',
				'note'         => array(
					'head'   => 'Steady light, zero wahala.',
					'body'   => 'Choose Livoltek and forget blackout worries: stable power, smart energy, better life.',
					'kicker' => '',
				),
				'buttons'      => array(
					array( 'label' => 'Visit the Livoltek shop', 'url' => 'https://novelsolar.com/livoltekshop/', 'style' => 'light', 'icon' => 'arrow' ),
					array( 'label' => 'Chat on WhatsApp', 'url' => $wa . 'Hi, I%27m interested in your Livoltek products', 'style' => 'ghost', 'icon' => 'chat' ),
				),
			),
			'trusted'  => 'Trusted by smart homes, small businesses and everyday people across Nigeria.',
			'features' => array(
				array(
					'image'   => 'https://novelsolar.com/wp-content/uploads/2025/12/livol-all-in1-add-battery.jpg',
					'alt'     => 'Livoltek all-in-one inverter and battery',
					'eyebrow' => 'Trusted performance',
					'heading' => 'Confidence in every connection',
					'body'    => 'One smart investment, years of reliable power. Engineered to last and backed by quality you can trust.',
					'points'  => array(
						array( 'icon' => 'shield', 'title' => 'Engineered to last', 'text' => 'Backed by quality you can trust.' ),
						array( 'icon' => 'bolt', 'title' => 'Solar that actually delivers', 'text' => 'No noise. No fuel. No hassle.' ),
						array( 'icon' => 'check', 'title' => 'Peace of mind guaranteed', 'text' => 'One time purchase. Long term peace.' ),
					),
				),
			),
			'reasons' => array(
				'eyebrow' => 'Why you should choose',
				'heading' => 'Livoltek',
				'items'   => array(
					array( 'title' => 'Up to 2 years', 'text' => 'Replacement warranty on Livoltek products.' ),
					array( 'title' => 'Lithium battery power', 'text' => 'LiFePO₄ — up to 10,000 cycles, which is years of reliable energy.' ),
					array( 'title' => 'High conversion efficiency', 'text' => 'High charging efficiency too, so no power is wasted.' ),
					array( 'title' => 'Built for harsh conditions', 'text' => 'Livoltek systems adapt to difficult power situations and hold performance steady.' ),
					array( 'title' => 'Fresh stock only', 'text' => 'Straight from the factory to you, not shelf-aged leftovers.' ),
					array( 'title' => 'Multi-layer safety', 'text' => 'Full battery safety protection built in.' ),
					array( 'title' => 'IP20 fan cooling', 'text' => 'Fan and natural cooling, wide temperature range: −20 °C to 60 °C.' ),
					array( 'title' => 'Wide battery compatibility', 'text' => 'Supports lead-acid, AGM, gel and lithium batteries.' ),
				),
			),
			/* CORRECTED: the live page's fourth stat read "powered up with Itel" on the Livoltek page. */
			'stats'   => array(
				array( 'value' => '₦30k–₦60k', 'label' => 'saved on fuel every month' ),
				array( 'value' => '8–12 hrs', 'label' => 'runtime on common household loads' ),
				array( 'value' => '10,000+', 'label' => 'recharge cycles, almost ten years of use' ),
				array( 'value' => '5+ years', 'label' => 'Livoltek delivering energy solutions worldwide' ),
			),
			'video'   => array(
				'url'     => 'https://www.youtube.com/embed/FAheETV39y0',
				'heading' => 'Livoltek, in use',
			),
			'range'   => array(
				'eyebrow' => 'Shop Livoltek',
				'heading' => 'The Livoltek range',
				'all'     => array( 'label' => 'View all', 'url' => 'https://novelsolar.com/livoltekshop/' ),
				'empty'   => 'Livoltek products are being restocked. Message us on WhatsApp and we will tell you the moment they land.',
			),
			'reviews' => true,
			'cta'     => array(
				'heading' => 'Do not wait for “next time.”',
				'text'    => '…Enjoy better life today.',
				'buttons' => array(
					array( 'label' => 'Buy Livoltek products now', 'url' => 'https://novelsolar.com/livoltekshop/', 'style' => 'solid', 'icon' => 'arrow' ),
					array( 'label' => 'Chat on WhatsApp', 'url' => $wa . 'Hi, I%27m interested in your Livoltek products', 'style' => 'whatsapp', 'icon' => 'chat' ),
				),
			),
		),

		/* ---------------------------------------------------------------- */
		'yinergy' => array(
			'name'   => 'Yinergy',
			'deep'   => '#062414',
			'accent' => '#2CA84A',
			'light'  => '#8be0a0',
			'spot'   => '#be121e',
			'tag'    => 'yinergy',
			'banner' => array(
				'src'     => 'https://novelsolar.com/wp-content/uploads/2025/12/Untitled-design-1.png',
				'alt'     => 'Novel Solar and Yinergy',
				'caption' => 'Official Partnership',
			),
			'hero'   => array(
				'eyebrow'      => 'Yinergy OG Series',
				'title'        => 'All day,',
				'title_accent' => 'Everyday',
				'lead'         => 'Yinergy is revolutionising Nigeria’s solar market with reliable power, smart technology and unbeatable value — delivering clean, consistent energy where it matters most.',
				'note'         => array(
					'head'   => 'Yinergy OG Series no dey joke.',
					'body'   => 'Na correct power wey fit your heavy appliances. E get sharp brain, strong surge.',
					'kicker' => 'Light go just dey steady like cruise.',
				),
				'buttons'      => array(
					array( 'label' => 'See the Yinergy range', 'url' => '#nspp-range', 'style' => 'light', 'icon' => 'down' ),
					array( 'label' => 'Chat on WhatsApp', 'url' => $wa . 'Hi, I%27m interested in your Yinergy products', 'style' => 'ghost', 'icon' => 'chat' ),
				),
			),
			'features' => array(
				array(
					'image'   => 'https://novelsolar.com/wp-content/uploads/2025/11/1755596940082pzcq3.png',
					'alt'     => 'Yinergy OG Series hybrid inverter',
					'eyebrow' => 'The OG Series',
					'heading' => 'Built for Nigeria’s power, not somebody else’s',
					'body'    => 'Yinergy’s OG Series is winning the Nigerian market with power systems built for our own challenges: 300% surge resistance for heavy appliances, smart load control for smooth usage, and advanced electronic-digital integration for steady, intelligent energy. Backed by reliable local support.',
					'points'  => array(
						array( 'icon' => 'bolt', 'title' => '300% surge capacity', 'text' => 'High surge and overload headroom for heavy appliances.' ),
						array( 'icon' => 'check', 'title' => 'Smart load control', 'text' => 'Keeps usage smooth when everything is running at once.' ),
						array( 'icon' => 'shield', 'title' => 'Local support', 'text' => 'Backed by service you can actually reach.' ),
					),
				),
			),
			'reasons' => array(
				'eyebrow' => 'Why you should choose',
				'heading' => 'Yinergy',
				'items'   => array(
					array( 'title' => 'High surge and overload capacity', 'text' => 'Heavy appliances start without tripping the system.' ),
					array( 'title' => 'High efficiency', 'text' => 'High PV conversion and inverter efficiency, so energy is not lost on the way.' ),
					array( 'title' => 'High compatibility', 'text' => 'Supports lithium, lead-acid, gel and other battery types.' ),
					array( 'title' => 'High reliability', 'text' => 'Built-in transformer isolation adds protection for users.' ),
					array( 'title' => 'Durability and build quality', 'text' => 'Transformer isolation, protection algorithms and monitoring keep operation stable over time.' ),
					array( 'title' => 'Smart controls and monitoring', 'text' => 'Temperature, voltage and current protection, with the control you need when you are managing heavy loads.' ),
				),
			),
			'range'   => array(
				'eyebrow' => 'Shop Yinergy',
				'heading' => 'The Yinergy range',
				'empty'   => 'Yinergy inverters are being restocked. Message us on WhatsApp and we will tell you the moment they land.',
			),
			'cta'     => array(
				'heading' => 'Steady power, every day',
				'text'    => 'Tell us what you run at home or in the shop and we will tell you which OG Series inverter fits.',
				'buttons' => array(
					array( 'label' => 'Size my system', 'url' => 'https://novelsolar.com/calculator/', 'style' => 'solid', 'icon' => 'calc' ),
					array( 'label' => 'Chat on WhatsApp', 'url' => $wa . 'Hi, I%27m interested in your Yinergy products', 'style' => 'whatsapp', 'icon' => 'chat' ),
				),
			),
		),

		/* ---------------------------------------------------------------- */
		'haisic' => array(
			'name'   => 'Haisic',
			'deep'   => '#0b2a5c',
			'accent' => '#2563eb',
			'light'  => '#93c5fd',
			'spot'   => '#2563eb',
			'tag'    => 'haisic',
			'hero'   => array(
				'eyebrow'      => 'Haisic × Novel Solar',
				'title'        => 'Powering Nigeria',
				'title_accent' => 'with Haisic',
				'lead'         => 'Haisic is a leading energy product brand in Nigeria, delivering premium, long-lasting solar solutions to keep your home and business running without interruption.',
				'buttons'      => array(
					array( 'label' => 'Explore the Haisic collection', 'url' => 'https://novelsolar.com/haisic-store/', 'style' => 'light', 'icon' => 'arrow' ),
					array( 'label' => 'See the range', 'url' => '#nspp-range', 'style' => 'ghost', 'icon' => 'down' ),
				),
			),
			'features' => array(
				array(
					'image'   => 'https://novelsolar.com/wp-content/uploads/2026/02/Gemini_Generated_Image_nzjvygnzjvygnzjv.png',
					'alt'     => 'Haisic solar products',
					'eyebrow' => 'Reliability you can trust',
					'heading' => 'Say goodbye to power outages',
					'body'    => 'Haisic products are engineered for the Nigerian climate, for maximum efficiency and durability — whether you are running heavy appliances or just keeping the lights on.',
					'link'    => array( 'label' => 'Shop inverters and batteries', 'url' => 'https://novelsolar.com/haisic-store/' ),
				),
				array(
					'image'   => 'https://novelsolar.com/wp-content/uploads/2026/02/Gemini_Generated_Image_wos1lywos1lywos1.png',
					'alt'     => 'Haisic energy solutions',
					'eyebrow' => 'Built for maximum output',
					'heading' => 'Capture and store energy properly',
					'body'    => 'Top-tier solar technology, so the energy you generate is the energy you keep. True independence from the grid, with equipment designed to scale as your needs grow.',
					'link'    => array( 'label' => 'View the store catalogue', 'url' => 'https://novelsolar.com/haisic-store/' ),
					'flip'    => true,
				),
			),
			'range'   => array(
				'eyebrow' => 'Shop Haisic',
				'heading' => 'The Haisic range',
				'all'     => array( 'label' => 'View all', 'url' => 'https://novelsolar.com/haisic-store/' ),
				'empty'   => 'Haisic products are being restocked. Call us and we will find you the right setup.',
			),
			'cta'     => array(
				'heading' => 'Ready to upgrade your power setup?',
				'text'    => 'Browse the full catalogue of Haisic energy products and take control of your power today.',
				'buttons' => array(
					array( 'label' => 'Visit the full store', 'url' => 'https://novelsolar.com/haisic-store/', 'style' => 'solid', 'icon' => 'arrow' ),
					array( 'label' => 'Chat on WhatsApp', 'url' => $wa . 'Hi, I%27m interested in your Haisic products', 'style' => 'whatsapp', 'icon' => 'chat' ),
				),
			),
		),
	);

	return $data;
}
