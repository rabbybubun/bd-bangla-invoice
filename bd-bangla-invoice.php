<?php
/**
 * Plugin Name:       BD Bangla Invoice – PDF Invoices for WooCommerce
 * Plugin URI:        https://bdplugins.smrabby.com
 * Description:       Beautiful Bangla PDF invoices for WooCommerce: correct Bangla font built in, Bangla numerals, amount in words, A4 and 80mm thermal sizes, packing slips, email attachment and bulk print.
 * Version:           1.3.2
 * Author:            Md. Rabby Islam
 * Author URI:        https://smrabby.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bd-bangla-invoice
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'BDBI_VERSION', '1.3.2' );
define( 'BDBI_DIR', plugin_dir_path( __FILE__ ) );

function bdbi_settings() {
	$defaults = array(
		'shop_name'    => get_bloginfo( 'name' ),
		'shop_address' => '',
		'shop_phone'   => '',
		'bkash_number' => '',
		'nagad_number' => '',
		'payment_methods' => array(),
		'signature_id' => 0,
		'signature_name' => '',
		'show_on_checkout' => 'yes',
		'logo_id'      => 0,
		'footer_note'  => __( 'ধন্যবাদ! আবার আসবেন।', 'bd-bangla-invoice' ),
		'attach_email' => 'yes',
		'template'     => 'classic',
		'primary_color' => '#122e5e',
		'show_logo'    => 'yes',
		'show_methods_invoice' => 'yes',
	);
	return wp_parse_args( get_option( 'bdbi_settings', array() ), $defaults );
}

function bdbi_payment_methods() {
	$s = bdbi_settings();
	$methods = array();
	if ( ! empty( $s['payment_methods'] ) && is_array( $s['payment_methods'] ) ) {
		foreach ( $s['payment_methods'] as $m ) {
			if ( ! empty( $m['name'] ) ) {
				$methods[] = array(
					'name'        => $m['name'],
					'account'     => isset( $m['account'] ) ? $m['account'] : '',
					'instruction' => isset( $m['instruction'] ) ? $m['instruction'] : '',
					'qr_id'       => isset( $m['qr_id'] ) ? (int) $m['qr_id'] : 0,
				);
			}
		}
	}
	if ( empty( $methods ) ) {
		if ( ! empty( $s['bkash_number'] ) ) {
			$methods[] = array( 'name' => 'bKash', 'account' => $s['bkash_number'], 'instruction' => '', 'qr_id' => 0 );
		}
		if ( ! empty( $s['nagad_number'] ) ) {
			$methods[] = array( 'name' => 'Nagad', 'account' => $s['nagad_number'], 'instruction' => '', 'qr_id' => 0 );
		}
	}
	return $methods;
}

function bdbi_bn( $text ) {
	return str_replace(
		array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ),
		array( '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ),
		(string) $text
	);
}

function bdbi_money( $amount ) {
	return '৳' . bdbi_bn( number_format( (float) $amount, 2 ) );
}

function bdbi_amount_in_words( $amount ) {
	$ones = array( '', 'এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'ছয়', 'সাত', 'আট', 'নয়', 'দশ', 'এগারো', 'বারো', 'তেরো', 'চৌদ্দ', 'পনেরো', 'ষোলো', 'সতেরো', 'আঠারো', 'ঊনিশ' );
	$tens = array( '', '', 'বিশ', 'ত্রিশ', 'চল্লিশ', 'পঞ্চাশ', 'ষাট', 'সত্তর', 'আশি', 'নব্বই' );
	$num  = (int) round( (float) $amount );
	if ( 0 === $num ) {
		return 'শূন্য টাকা মাত্র';
	}
	$below100 = function ( $n ) use ( $ones, $tens ) {
		if ( $n < 20 ) {
			return $ones[ $n ];
		}
		$t = intdiv( $n, 10 );
		$o = $n % 10;
		return $tens[ $t ] . ( $o ? ' ' . $ones[ $o ] : '' );
	};
	$parts = array();
	$crore = intdiv( $num, 10000000 );
	$num  %= 10000000;
	$lakh  = intdiv( $num, 100000 );
	$num  %= 100000;
	$hazar = intdiv( $num, 1000 );
	$num  %= 1000;
	$sho   = intdiv( $num, 100 );
	$rest  = $num % 100;
	if ( $crore ) {
		$parts[] = $below100( $crore ) . ' কোটি';
	}
	if ( $lakh ) {
		$parts[] = $below100( $lakh ) . ' লক্ষ';
	}
	if ( $hazar ) {
		$parts[] = $below100( $hazar ) . ' হাজার';
	}
	if ( $sho ) {
		$parts[] = $ones[ $sho ] . 'শত';
	}
	if ( $rest ) {
		$parts[] = $below100( $rest );
	}
	return implode( ' ', $parts ) . ' টাকা মাত্র';
}

function bdbi_invoice_html( $order, $thermal = false, $packing = false ) {
	$s        = bdbi_settings();
	$logo_url = $s['logo_id'] ? wp_get_attachment_url( (int) $s['logo_id'] ) : '';
	$font     = $thermal ? '11px' : '13px';
	$items    = '';
	foreach ( $order->get_items() as $item ) {
		$items .= '<tr>'
			. '<td>' . esc_html( $item->get_name() ) . '</td>'
			. '<td style="text-align:center;">' . esc_html( bdbi_bn( $item->get_quantity() ) ) . '</td>'
			. ( $packing ? '' : '<td style="text-align:right;">' . esc_html( bdbi_money( $order->get_item_subtotal( $item, false ) ) ) . '</td>' )
			. ( $packing ? '' : '<td style="text-align:right;">' . esc_html( bdbi_money( $item->get_total() ) ) . '</td>' )
			. '</tr>';
	}
	$trxid = $order->get_meta( '_bdpg_trxid' );
	if ( ! $trxid ) {
		$trxid = $order->get_meta( '_bdcs_trxid' );
	}
	$due = (float) $order->get_meta( '_bdpg_due_amount' );

	$color    = $s['primary_color'] ? $s['primary_color'] : '#122e5e';
	$template = $s['template'] ? $s['template'] : 'classic';
	$head_css = 'classic' === $template
		? '.head{border-bottom:3px solid #16a34a;padding-bottom:10px;margin-bottom:12px;}'
		: ( 'modern' === $template
			? '.head{background:' . $color . ';color:#fff;padding:16px;border-radius:8px;margin-bottom:14px;}.head .shop{color:#fff;}'
			: '.head{border-bottom:1px solid #e2e8f0;padding-bottom:8px;margin-bottom:10px;text-align:center;}' );
	$html  = '<html><head><meta charset="utf-8"><style>'
		. 'body{font-family:hindsiliguri,sans-serif;font-size:' . $font . ';color:#1e293b;}'
		. 'table{width:100%;border-collapse:collapse;}'
		. 'th{background:' . $color . ';color:#fff;padding:6px;text-align:left;}'
		. 'td{border-bottom:1px solid #e2e8f0;padding:6px;}'
		. $head_css
		. '.shop{font-size:' . ( $thermal ? '16px' : '22px' ) . ';font-weight:bold;color:' . ( 'modern' === $template ? '#fff' : $color ) . ';}'
		. '.totals td{border:none;padding:3px 6px;}'
		. '</style></head><body>';
	$html .= '<div class="head">';
	if ( $logo_url && ! $thermal && 'yes' === $s['show_logo'] ) {
		$html .= '<img src="' . esc_url( $logo_url ) . '" style="max-height:60px;"><br>';
	}
	$html .= '<div class="shop">' . esc_html( $s['shop_name'] ) . '</div>';
	if ( $s['shop_address'] ) {
		$html .= '<div>' . esc_html( $s['shop_address'] ) . '</div>';
	}
	if ( $s['shop_phone'] ) {
		$html .= '<div>' . esc_html__( 'মোবাইল:', 'bd-bangla-invoice' ) . ' ' . esc_html( bdbi_bn( $s['shop_phone'] ) ) . '</div>';
	}
	$html .= '</div>';
	$html .= '<h2 style="text-align:center;color:' . $color . ';">' . ( $packing ? esc_html__( 'প্যাকিং স্লিপ', 'bd-bangla-invoice' ) : esc_html__( 'ইনভয়েস', 'bd-bangla-invoice' ) ) . '</h2>';
	$html .= '<table><tr><td style="border:none;width:55%;">'
		. '<strong>' . esc_html__( 'ক্রেতা:', 'bd-bangla-invoice' ) . '</strong> ' . esc_html( $order->get_formatted_billing_full_name() ) . '<br>'
		. esc_html( $order->get_billing_address_1() ) . '<br>'
		. esc_html( $order->get_billing_state() ) . ( $order->get_meta( '_billing_area' ) ? ', ' . esc_html( $order->get_meta( '_billing_area' ) ) : '' ) . '<br>'
		. esc_html__( 'মোবাইল:', 'bd-bangla-invoice' ) . ' ' . esc_html( bdbi_bn( $order->get_billing_phone() ) )
		. '</td><td style="border:none;">'
		. '<strong>' . esc_html__( 'অর্ডার নম্বর:', 'bd-bangla-invoice' ) . '</strong> ' . esc_html( bdbi_bn( $order->get_order_number() ) ) . '<br>'
		. '<strong>' . esc_html__( 'তারিখ:', 'bd-bangla-invoice' ) . '</strong> ' . esc_html( bdbi_bn( $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd/m/Y' ) : '' ) ) . '<br>'
		. '<strong>' . esc_html__( 'পেমেন্ট:', 'bd-bangla-invoice' ) . '</strong> ' . esc_html( $order->get_payment_method_title() )
		. ( $trxid ? '<br><strong>TrxID:</strong> ' . esc_html( $trxid ) : '' )
		. '</td></tr></table>';
	$html .= '<table style="margin-top:12px;"><tr><th>' . esc_html__( 'পণ্য', 'bd-bangla-invoice' ) . '</th><th style="text-align:center;">' . esc_html__( 'পরিমাণ', 'bd-bangla-invoice' ) . '</th>'
		. ( $packing ? '' : '<th style="text-align:right;">' . esc_html__( 'দর', 'bd-bangla-invoice' ) . '</th><th style="text-align:right;">' . esc_html__( 'মোট', 'bd-bangla-invoice' ) . '</th>' )
		. '</tr>' . $items . '</table>';
	if ( ! $packing ) {
		$html .= '<table class="totals" style="margin-top:10px;">'
			. '<tr><td style="text-align:right;">' . esc_html__( 'সাবটোটাল:', 'bd-bangla-invoice' ) . '</td><td style="text-align:right;width:120px;">' . esc_html( bdbi_money( $order->get_subtotal() ) ) . '</td></tr>'
			. '<tr><td style="text-align:right;">' . esc_html__( 'ডেলিভারি চার্জ:', 'bd-bangla-invoice' ) . '</td><td style="text-align:right;">' . esc_html( bdbi_money( $order->get_shipping_total() ) ) . '</td></tr>';
		if ( (float) $order->get_discount_total() > 0 ) {
			$html .= '<tr><td style="text-align:right;">' . esc_html__( 'ছাড়:', 'bd-bangla-invoice' ) . '</td><td style="text-align:right;">-' . esc_html( bdbi_money( $order->get_discount_total() ) ) . '</td></tr>';
		}
		foreach ( $order->get_fees() as $fee ) {
			$html .= '<tr><td style="text-align:right;">' . esc_html( $fee->get_name() ) . ':</td><td style="text-align:right;">' . esc_html( bdbi_money( $fee->get_total() ) ) . '</td></tr>';
		}
		$html .= '<tr><td style="text-align:right;font-weight:bold;">' . esc_html__( 'সর্বমোট:', 'bd-bangla-invoice' ) . '</td><td style="text-align:right;font-weight:bold;">' . esc_html( bdbi_money( $order->get_total() ) ) . '</td></tr>';
		if ( $due > 0 ) {
			$html .= '<tr><td style="text-align:right;">' . esc_html__( 'বাকি (COD):', 'bd-bangla-invoice' ) . '</td><td style="text-align:right;">' . esc_html( bdbi_money( $due ) ) . '</td></tr>';
		}
		$html .= '</table>';
		$html .= '<p><strong>' . esc_html__( 'কথায়:', 'bd-bangla-invoice' ) . '</strong> ' . esc_html( bdbi_amount_in_words( $order->get_total() ) ) . '</p>';
	}
	$methods = bdbi_payment_methods();
	if ( ! empty( $methods ) && ! $packing && 'yes' === $s['show_methods_invoice'] ) {
		$html .= '<div style="margin-top:14px;border:1px solid #e2e8f0;border-radius:6px;padding:10px;">';
		$html .= '<strong style="color:#122e5e;">' . esc_html__( 'পেমেন্ট করুন', 'bd-bangla-invoice' ) . '</strong>';
		$html .= '<table style="margin-top:6px;">';
		foreach ( $methods as $m ) {
			$qr_url = $m['qr_id'] ? wp_get_attachment_url( (int) $m['qr_id'] ) : '';
			$html .= '<tr><td style="border:none;vertical-align:top;">'
				. '<strong>' . esc_html( $m['name'] ) . '</strong>'
				. ( $m['account'] ? ': ' . esc_html( bdbi_bn( $m['account'] ) ) : '' )
				. ( $m['instruction'] ? '<br><span style="color:#475569;">' . esc_html( $m['instruction'] ) . '</span>' : '' )
				. '</td>'
				. ( $qr_url && ! $thermal ? '<td style="border:none;width:90px;text-align:right;"><img src="' . esc_url( $qr_url ) . '" style="width:80px;height:80px;"></td>' : '' )
				. '</tr>';
		}
		$html .= '</table></div>';
	}
	if ( ! $packing && ( $s['signature_id'] || $s['signature_name'] ) ) {
		$sig_url = $s['signature_id'] ? wp_get_attachment_url( (int) $s['signature_id'] ) : '';
		$html .= '<div style="text-align:right;margin-top:26px;">';
		if ( $sig_url ) {
			$html .= '<img src="' . esc_url( $sig_url ) . '" style="max-height:55px;"><br>';
		}
		$html .= '<span style="border-top:1px solid #1e293b;padding-top:4px;">'
			. esc_html( $s['signature_name'] ? $s['signature_name'] : __( 'অনুমোদিত স্বাক্ষর', 'bd-bangla-invoice' ) )
			. '</span></div>';
	}
	$html .= '<p style="text-align:center;margin-top:16px;">' . esc_html( $s['footer_note'] ) . '</p>';
	$html .= '</body></html>';
	return $html;
}

function bdbi_generate_pdf( $order, $thermal = false, $packing = false ) {
	require_once BDBI_DIR . 'lib/vendor/autoload.php';
	$upload_dir = wp_upload_dir();
	$tmp_dir    = $upload_dir['basedir'] . '/bd-bangla-invoice/tmp';
	wp_mkdir_p( $tmp_dir );
	$mpdf = new \Mpdf\Mpdf( array(
		'format'       => $thermal ? array( 80, 200 ) : 'A4',
		'tempDir'      => $tmp_dir,
		'fontDir'      => array_merge( ( new \Mpdf\Config\ConfigVariables() )->getDefaults()['fontDir'], array( BDBI_DIR . 'lib/vendor/mpdf/mpdf/ttfonts' ) ),
		'fontdata'     => array_merge( ( new \Mpdf\Config\FontVariables() )->getDefaults()['fontdata'], array(
			'hindsiliguri' => array(
				'R' => 'HindSiliguri-Regular.ttf',
				'B' => 'HindSiliguri-Bold.ttf',
			),
		) ),
		'default_font' => 'hindsiliguri',
	) );
	$mpdf->WriteHTML( bdbi_invoice_html( $order, $thermal, $packing ) );
	return $mpdf->Output( '', 'S' );
}

function bdbi_download( $order_id, $thermal = false, $packing = false ) {
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		wp_die( esc_html__( 'অর্ডার পাওয়া যায়নি।', 'bd-bangla-invoice' ) );
	}
	$pdf      = bdbi_generate_pdf( $order, $thermal, $packing );
	$filename = ( $packing ? 'packing-slip-' : 'invoice-' ) . $order->get_order_number() . '.pdf';
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	header( 'Content-Length: ' . strlen( $pdf ) );
	echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PDF binary output.
	exit;
}

/* Admin actions */
add_action( 'admin_post_bdbi_invoice', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'অনুমতি নেই।', 'bd-bangla-invoice' ) );
	}
	check_admin_referer( 'bdbi_invoice' );
	$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
	$thermal  = isset( $_GET['thermal'] );
	$packing  = isset( $_GET['packing'] );
	bdbi_download( $order_id, $thermal, $packing );
} );

add_action( 'woocommerce_admin_order_data_after_order_details', function ( $order ) {
	$base = wp_nonce_url( admin_url( 'admin-post.php?action=bdbi_invoice&order_id=' . $order->get_id() ), 'bdbi_invoice' );
	echo '<p class="form-field form-field-wide">'
		. '<a class="button" href="' . esc_url( $base ) . '">' . esc_html__( 'বাংলা ইনভয়েস (A4)', 'bd-bangla-invoice' ) . '</a> '
		. '<a class="button" href="' . esc_url( $base . '&thermal=1' ) . '">' . esc_html__( 'থার্মাল (80mm)', 'bd-bangla-invoice' ) . '</a> '
		. '<a class="button" href="' . esc_url( $base . '&packing=1' ) . '">' . esc_html__( 'প্যাকিং স্লিপ', 'bd-bangla-invoice' ) . '</a></p>';
} );

/* Bulk print */
add_filter( 'bulk_actions-edit-shop_order', function ( $actions ) {
	$actions['bdbi_bulk_print'] = __( 'বাংলা ইনভয়েস প্রিন্ট (একসাথে)', 'bd-bangla-invoice' );
	return $actions;
} );
add_filter( 'bulk_actions-woocommerce_page_wc-orders', function ( $actions ) {
	$actions['bdbi_bulk_print'] = __( 'বাংলা ইনভয়েস প্রিন্ট (একসাথে)', 'bd-bangla-invoice' );
	return $actions;
} );

function bdbi_handle_bulk( $redirect, $action, $ids ) {
	if ( 'bdbi_bulk_print' !== $action || empty( $ids ) ) {
		return $redirect;
	}
	require_once BDBI_DIR . 'lib/vendor/autoload.php';
	$upload_dir = wp_upload_dir();
	$tmp_dir    = $upload_dir['basedir'] . '/bd-bangla-invoice/tmp';
	wp_mkdir_p( $tmp_dir );
	$mpdf = new \Mpdf\Mpdf( array(
		'format'       => 'A4',
		'tempDir'      => $tmp_dir,
		'fontDir'      => array_merge( ( new \Mpdf\Config\ConfigVariables() )->getDefaults()['fontDir'], array( BDBI_DIR . 'lib/vendor/mpdf/mpdf/ttfonts' ) ),
		'fontdata'     => array_merge( ( new \Mpdf\Config\FontVariables() )->getDefaults()['fontdata'], array(
			'hindsiliguri' => array( 'R' => 'HindSiliguri-Regular.ttf', 'B' => 'HindSiliguri-Bold.ttf' ),
		) ),
		'default_font' => 'hindsiliguri',
	) );
	$first = true;
	foreach ( $ids as $id ) {
		$order = wc_get_order( $id );
		if ( ! $order ) {
			continue;
		}
		if ( ! $first ) {
			$mpdf->AddPage();
		}
		$mpdf->WriteHTML( bdbi_invoice_html( $order ) );
		$first = false;
	}
	$pdf = $mpdf->Output( '', 'S' );
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="invoices-bulk.pdf"' );
	echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PDF binary output.
	exit;
}
add_filter( 'handle_bulk_actions-edit-shop_order', 'bdbi_handle_bulk', 10, 3 );
add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', 'bdbi_handle_bulk', 10, 3 );

/* Customer download (My Account) */
add_filter( 'woocommerce_my_account_my_orders_actions', function ( $actions, $order ) {
	$actions['bdbi_invoice'] = array(
		'url'  => wp_nonce_url( admin_url( 'admin-post.php?action=bdbi_customer_invoice&order_id=' . $order->get_id() ), 'bdbi_customer_invoice' ),
		'name' => __( 'ইনভয়েস', 'bd-bangla-invoice' ),
	);
	return $actions;
}, 10, 2 );

add_action( 'admin_post_bdbi_customer_invoice', function () {
	check_admin_referer( 'bdbi_customer_invoice' );
	$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
	$order    = wc_get_order( $order_id );
	if ( ! $order || (int) $order->get_customer_id() !== get_current_user_id() ) {
		wp_die( esc_html__( 'অনুমতি নেই।', 'bd-bangla-invoice' ) );
	}
	bdbi_download( $order_id );
} );

/* Email attachment */
add_filter( 'woocommerce_email_attachments', function ( $attachments, $email_id, $order ) {
	$s = bdbi_settings();
	if ( 'yes' !== $s['attach_email'] || ! $order instanceof WC_Order ) {
		return $attachments;
	}
	if ( ! in_array( $email_id, array( 'customer_processing_order', 'customer_completed_order', 'customer_on_hold_order' ), true ) ) {
		return $attachments;
	}
	$upload_dir = wp_upload_dir();
	$dir        = $upload_dir['basedir'] . '/bd-bangla-invoice';
	wp_mkdir_p( $dir );
	$file = $dir . '/invoice-' . $order->get_order_number() . '.pdf';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writing generated PDF to uploads.
	file_put_contents( $file, bdbi_generate_pdf( $order ) );
	$attachments[] = $file;
	return $attachments;
}, 10, 3 );

/* Settings */

/* ---------- BD Plugins shared admin menu ---------- */
if ( ! function_exists( 'bdplugins_register_parent_menu' ) ) {
	function bdplugins_register_parent_menu() {
		if ( isset( $GLOBALS['admin_page_hooks']['bd-bangla-invoice'] ) ) {
			return;
		}
		add_menu_page(
			__( 'BD Plugins', 'bd-bangla-invoice' ),
			__( 'BD Plugins', 'bd-bangla-invoice' ),
			'manage_woocommerce',
			'bd-bangla-invoice',
			'bdplugins_overview_page',
			'dashicons-store',
			56
		);
		add_submenu_page(
			'bd-bangla-invoice',
			__( 'Overview', 'bd-bangla-invoice' ),
			__( 'Overview', 'bd-bangla-invoice' ),
			'manage_woocommerce',
			'bd-bangla-invoice',
			'bdplugins_overview_page'
		);
	}
	function bdplugins_overview_page() {
		$plugins = array(
			array( 'slug' => 'bd-cod-suite', 'file' => 'bd-cod-suite/bd-cod-suite.php', 'name' => 'BD COD Suite', 'desc' => __( 'COD অর্ডার সুরক্ষা, জেলাভিত্তিক ডেলিভারি চার্জ, ফেক অর্ডার ব্লক।', 'bd-bangla-invoice' ), 'url' => admin_url( 'admin.php?page=bd-cod-suite' ) ),
			array( 'slug' => 'bd-payment-gateway', 'file' => 'bd-payment-gateway/bd-payment-gateway.php', 'name' => 'BD Payment Gateway', 'desc' => __( 'bKash ও Nagad Send Money পেমেন্ট, TrxID যাচাই।', 'bd-bangla-invoice' ), 'url' => admin_url( 'admin.php?page=bd-payment-gateway' ) ),
			array( 'slug' => 'bd-bangla-invoice', 'file' => 'bd-bangla-invoice/bd-bangla-invoice.php', 'name' => 'BD Bangla Invoice', 'desc' => __( 'বাংলা PDF ইনভয়েস, পেমেন্ট মেথড ও স্বাক্ষর।', 'bd-bangla-invoice' ), 'url' => admin_url( 'admin.php?page=bd-bangla-invoice' ) ),
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'BD Plugins', 'bd-bangla-invoice' ) . '</h1>';
		echo '<p>' . esc_html__( 'বাংলাদেশি WooCommerce স্টোরের জন্য তৈরি প্লাগিন স্যুট — Md. Rabby Islam', 'bd-bangla-invoice' ) . '</p>';
		$bdp_lang = get_option( 'bdplugins_lang', 'bn' );
		$bdp_nonce = wp_create_nonce( 'bdplugins_lang' );
		echo '<p style="margin:10px 0 2px;">' . esc_html__( 'ভাষা / Language:', 'bd-bangla-invoice' ) . ' ';
		foreach ( array( 'bn' => 'বাংলা', 'en' => 'English' ) as $lc => $ll ) {
			$style = ( $bdp_lang === $lc ) ? 'background:#122e5e;color:#fff;border-color:#122e5e;' : '';
			echo '<a class="button button-small" style="' . esc_attr( $style ) . '" href="' . esc_url( admin_url( 'admin-post.php?action=bdplugins_set_lang&lang=' . $lc . '&_wpnonce=' . $bdp_nonce ) ) . '">' . esc_html( $ll ) . '</a> ';
		}
		echo '</p>';
		if ( function_exists( 'bdcs_settings' ) && function_exists( 'wc_get_orders' ) ) {
			$today = current_time( 'Y-m-d' );
			$orders_today = wc_get_orders( array( 'limit' => -1, 'date_created' => $today, 'status' => array( 'pending', 'processing', 'on-hold', 'completed' ), 'return' => 'ids' ) );
			$cod_today = 0; $advance_today = 0.0;
			foreach ( $orders_today as $oid ) {
				$o = wc_get_order( $oid );
				if ( $o && 'cod' === $o->get_payment_method() ) { $cod_today++; }
				if ( $o ) { $advance_today += (float) $o->get_meta( '_bdcs_advance_amount' ); }
			}
			$blocked_total = count( (array) get_option( 'bdcs_block_log', array() ) );
			$stats = array(
				array( __( 'আজকের অর্ডার', 'bd-bangla-invoice' ), count( $orders_today ) ),
				array( __( 'আজকের COD অর্ডার', 'bd-bangla-invoice' ), $cod_today ),
				array( __( 'আজকের অগ্রিম সংগ্রহ', 'bd-bangla-invoice' ), '৳' . number_format_i18n( $advance_today ) ),
				array( __( 'ব্লক হওয়া অর্ডার (মোট)', 'bd-bangla-invoice' ), $blocked_total ),
			);
			echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;max-width:1000px;margin-top:14px;">';
			foreach ( $stats as $st ) {
				echo '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;box-shadow:0 4px 16px rgba(15,23,42,.06);"><div style="font-size:24px;font-weight:800;color:#122e5e;">' . esc_html( $st[1] ) . '</div><div style="color:#64748b;font-size:13px;margin-top:2px;">' . esc_html( $st[0] ) . '</div></div>';
			}
			echo '</div>';
		}
		echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;max-width:1000px;margin-top:16px;">';
		$bdp_logos = array(
			'bd-cod-suite' => '<svg width="44" height="44" viewBox="0 0 48 48"><rect width="48" height="48" rx="11" fill="#16a34a"/><path d="M24 8l12 4v10c0 8-5 14-12 18C17 36 12 30 12 22V12z" fill="#fff" opacity=".22"/><path d="M18 24l4.5 4.5L31 19" stroke="#fff" stroke-width="3.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>',
			'bd-payment-gateway' => '<svg width="44" height="44" viewBox="0 0 48 48"><rect width="48" height="48" rx="11" fill="#122e5e"/><rect x="9" y="14" width="30" height="21" rx="4" fill="#fff" opacity=".22"/><rect x="9" y="18" width="30" height="5" fill="#fff"/><circle cx="15" cy="29" r="2.4" fill="#fff"/><rect x="20" y="27.4" width="10" height="3.2" rx="1.6" fill="#fff"/></svg>',
			'bd-bangla-invoice' => '<svg width="44" height="44" viewBox="0 0 48 48"><rect width="48" height="48" rx="11" fill="#ea580c"/><path d="M15 8h13l7 7v25H15z" fill="#fff" opacity=".22"/><path d="M28 8v7h7" fill="#fff" opacity=".5"/><text x="24" y="33" font-size="16" font-weight="700" fill="#fff" text-anchor="middle">৳</text></svg>',
		);
		foreach ( $plugins as $p ) {
			$active  = is_plugin_active( $p['file'] );
			$installed = file_exists( WP_PLUGIN_DIR . '/' . $p['file'] );
			$data    = $installed ? get_plugin_data( WP_PLUGIN_DIR . '/' . $p['file'] ) : array( 'Version' => '' );
			echo '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;box-shadow:0 4px 16px rgba(15,23,42,.06);">';
			echo '<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px;">' . ( isset( $bdp_logos[ $p['slug'] ] ) ? wp_kses_post( $bdp_logos[ $p['slug'] ] ) : '' ) . '<h2 style="margin:0;">' . esc_html( $p['name'] ) . '</h2></div>';
			echo '<p style="color:#475569;">' . esc_html( $p['desc'] ) . '</p>';
			echo '<p>' . ( $active ? '<span style="color:#16a34a;font-weight:600;">● ' . esc_html__( 'Active', 'bd-bangla-invoice' ) . '</span> · v' . esc_html( $data['Version'] ) : ( $installed ? '<span style="color:#d97706;font-weight:600;">● ' . esc_html__( 'Installed, Inactive', 'bd-bangla-invoice' ) . '</span> · v' . esc_html( $data['Version'] ) : '<span style="color:#94a3b8;">○ ' . esc_html__( 'Not installed', 'bd-bangla-invoice' ) . '</span>' ) ) . '</p>';
			if ( $active ) {
				echo '<a class="button button-primary" href="' . esc_url( $p['url'] ) . '">' . esc_html__( 'সেটিংস', 'bd-bangla-invoice' ) . '</a>';
			} elseif ( $installed ) {
				$activate_url = wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . $p['file'] ), 'activate-plugin_' . $p['file'] );
				echo '<a class="button button-primary" href="' . esc_url( $activate_url ) . '">' . esc_html__( 'Activate করুন', 'bd-bangla-invoice' ) . '</a>';
			} else {
				$install_url = admin_url( 'plugin-install.php?s=' . $p['slug'] . '&tab=search&type=term' );
				echo '<a class="button button-primary" href="' . esc_url( $install_url ) . '">' . esc_html__( 'Install করুন', 'bd-bangla-invoice' ) . '</a> ';
				echo '<a class="button" target="_blank" rel="noopener" href="https://smrabby.com">' . esc_html__( 'ডাউনলোড', 'bd-bangla-invoice' ) . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';
		$blocked = count( get_option( 'bdcs_block_log', array() ) );
		echo '<style>.bdp-card{border-radius:14px;padding:22px;box-shadow:0 4px 18px rgba(15,23,42,.07);height:100%;box-sizing:border-box}.bdp-card h2{margin:0 0 10px;font-size:19px;display:flex;align-items:center;gap:8px}.bdp-chip{display:inline-block;background:#eff6ff;color:#122e5e;border:1px solid #dbeafe;border-radius:999px;padding:4px 12px;font-size:12.5px;font-weight:600;margin:0 6px 6px 0}.bdp-check{list-style:none;padding:0;margin:10px 0}.bdp-check li{padding:5px 0 5px 26px;position:relative;color:#334155}.bdp-check li:before{content:"✓";position:absolute;left:0;color:#16a34a;font-weight:700}.bdp-stat{text-align:center;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 4px}.bdp-stat b{display:block;font-size:20px;color:#122e5e}.bdp-stat span{font-size:11.5px;color:#64748b}</style>';
		echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;max-width:1000px;margin-top:16px;align-items:stretch;">';
		// Support card
		echo '<div class="bdp-card" style="background:linear-gradient(135deg,#122e5e,#1d4ed8);color:#fff;">';
		echo '<h2 style="color:#fff;"><span class="dashicons dashicons-format-chat" style="font-size:22px;width:22px;height:22px;"></span>' . esc_html__( 'সাপোর্ট দরকার?', 'bd-bangla-invoice' ) . '</h2>';
		echo '<p style="color:#dbeafe;line-height:1.6;">' . esc_html__( 'সেটআপ, কাস্টমাইজেশন বা কোনো সমস্যায় সরাসরি যোগাযোগ করুন — বাংলায় সাপোর্ট পাবেন।', 'bd-bangla-invoice' ) . '</p>';
		echo '<p><a class="button" style="background:#25d366;border-color:#25d366;color:#fff;font-weight:700;padding:6px 18px;border-radius:8px;" target="_blank" rel="noopener" href="https://wa.me/8801306968286?text=' . rawurlencode( 'আসসালামু আলাইকুম, BD Plugins নিয়ে সাপোর্ট দরকার।' ) . '">💬 ' . esc_html__( 'WhatsApp-এ মেসেজ করুন', 'bd-bangla-invoice' ) . '</a></p>';
		echo '<p style="color:#dbeafe;margin:0;">✉ ' . esc_html__( 'ইমেইল:', 'bd-bangla-invoice' ) . ' <a style="color:#fff;font-weight:600;" href="mailto:rabbyislam.tech@gmail.com">rabbyislam.tech@gmail.com</a></p>';
		echo '<p style="color:#bfdbfe;font-size:12.5px;margin-top:12px;">' . esc_html__( 'সাধারণত একই দিনে উত্তর পাবেন (সকাল ৯টা – রাত ১০টা)।', 'bd-bangla-invoice' ) . '</p>';
		echo '</div>';
		// Services card
		echo '<div class="bdp-card" style="background:#fff;border:1px solid #e2e8f0;">';
		echo '<h2 style="color:#122e5e;"><span class="dashicons dashicons-admin-site" style="font-size:22px;width:22px;height:22px;color:#16a34a;"></span>' . esc_html__( 'আমাদের সার্ভিস', 'bd-bangla-invoice' ) . '</h2>';
		echo '<p style="color:#475569;line-height:1.6;">' . esc_html__( 'Faridpur Web Host — ওয়েবসাইট ডিজাইন ও ডেভেলপমেন্ট, WooCommerce স্টোর, হোস্টিং ও মাসিক মেইনটেন্যান্স।', 'bd-bangla-invoice' ) . '</p>';
		echo '<ul class="bdp-check">';
		echo '<li>' . esc_html__( 'ব্যবসায়িক ওয়েবসাইট ও অনলাইন শপ তৈরি', 'bd-bangla-invoice' ) . '</li>';
		echo '<li>' . esc_html__( 'হোস্টিং: ৳১,৫৯৯/বছর থেকে (ফ্রি SSL ও মাইগ্রেশন)', 'bd-bangla-invoice' ) . '</li>';
		echo '<li>' . esc_html__( 'মেইনটেন্যান্স ও স্পিড অপ্টিমাইজেশন', 'bd-bangla-invoice' ) . '</li>';
		echo '</ul>';
		echo '<p style="margin:12px 0 0;"><a class="button button-primary" style="border-radius:8px;padding:4px 16px;" target="_blank" rel="noopener" href="https://smrabby.com/services/">' . esc_html__( 'সার্ভিস ও প্রাইস দেখুন', 'bd-bangla-invoice' ) . '</a> <a class="button" style="border-radius:8px;padding:4px 16px;" target="_blank" rel="noopener" href="https://faridpurwebhost.com">Faridpur Web Host</a></p>';
		echo '</div>';
		// About / stats card
		echo '<div class="bdp-card" style="background:#fff;border:1px solid #e2e8f0;">';
		echo '<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px;"><div style="width:52px;height:52px;border-radius:50%;background:linear-gradient(135deg,#122e5e,#16a34a);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:19px;">RI</div><div><h2 style="color:#122e5e;margin:0;">Md. Rabby Islam</h2><span style="color:#64748b;font-size:12.5px;">' . esc_html__( 'ওয়েব ডেভেলপার ও উদ্যোক্তা, ফরিদপুর', 'bd-bangla-invoice' ) . '</span></div></div>';
		echo '<p style="color:#475569;line-height:1.6;">' . esc_html__( 'বাংলাদেশি ছোট ব্যবসা ও অনলাইন শপের জন্য ব্যবহারিক টুল তৈরি করেন।', 'bd-bangla-invoice' ) . '</p>';
		echo '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin:12px 0;">';
		echo '<div class="bdp-stat"><b>৭+</b><span>' . esc_html__( 'বছরের অভিজ্ঞতা', 'bd-bangla-invoice' ) . '</span></div>';
		echo '<div class="bdp-stat"><b>২৫০+</b><span>' . esc_html__( 'প্রজেক্ট', 'bd-bangla-invoice' ) . '</span></div>';
		echo '<div class="bdp-stat"><b>১২০+</b><span>' . esc_html__( 'ক্লায়েন্ট', 'bd-bangla-invoice' ) . '</span></div>';
		echo '</div>';
		echo '<p><span class="bdp-chip">🛡 ' . esc_html__( 'ব্লক হওয়া অর্ডার:', 'bd-bangla-invoice' ) . ' ' . esc_html( $blocked ) . '</span></p>';
		echo '<p style="margin:6px 0 0;"><a class="button" style="border-radius:8px;padding:4px 16px;" target="_blank" rel="noopener" href="https://smrabby.com">' . esc_html__( 'smrabby.com দেখুন', 'bd-bangla-invoice' ) . '</a></p>';
		echo '</div>';
		echo '</div>';
		echo '<p style="color:#94a3b8;margin-top:18px;">BD Plugins © ' . esc_html( gmdate( 'Y' ) ) . ' Md. Rabby Islam · <a href="https://smrabby.com" target="_blank" rel="noopener">smrabby.com</a></p>';
		echo '</div>';
	}
}

add_action( 'admin_menu', function () {
	bdplugins_register_parent_menu();
	add_submenu_page(
		'bd-bangla-invoice',
		__( 'BD Bangla Invoice', 'bd-bangla-invoice' ),
		__( 'BD Bangla Invoice', 'bd-bangla-invoice' ),
		'manage_woocommerce',
		'bd-bangla-invoice',
		'bdbi_settings_page'
	);
} );

add_action( 'admin_init', function () {
	register_setting( 'bdbi', 'bdbi_settings', 'bdbi_sanitize_settings' );
} );

function bdbi_sanitize_settings( $input ) {
	$out = bdbi_settings();
	$out['shop_name']    = isset( $input['shop_name'] ) ? sanitize_text_field( $input['shop_name'] ) : $out['shop_name'];
	$out['shop_address'] = isset( $input['shop_address'] ) ? sanitize_textarea_field( $input['shop_address'] ) : '';
	$out['shop_phone']   = isset( $input['shop_phone'] ) ? sanitize_text_field( $input['shop_phone'] ) : '';
	$out['bkash_number'] = isset( $input['bkash_number'] ) ? sanitize_text_field( $input['bkash_number'] ) : '';
	$out['nagad_number'] = isset( $input['nagad_number'] ) ? sanitize_text_field( $input['nagad_number'] ) : '';
	$methods = array();
	if ( isset( $input['payment_methods'] ) && is_array( $input['payment_methods'] ) ) {
		foreach ( $input['payment_methods'] as $m ) {
			$name = isset( $m['name'] ) ? sanitize_text_field( $m['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$methods[] = array(
				'name'        => $name,
				'account'     => isset( $m['account'] ) ? sanitize_text_field( $m['account'] ) : '',
				'instruction' => isset( $m['instruction'] ) ? sanitize_textarea_field( $m['instruction'] ) : '',
				'qr_id'       => isset( $m['qr_id'] ) ? absint( $m['qr_id'] ) : 0,
			);
		}
	}
	$out['payment_methods'] = $methods;
	$out['signature_id']    = isset( $input['signature_id'] ) ? absint( $input['signature_id'] ) : 0;
	$out['signature_name']  = isset( $input['signature_name'] ) ? sanitize_text_field( $input['signature_name'] ) : '';
	$out['show_on_checkout'] = ! empty( $input['show_on_checkout'] ) ? 'yes' : 'no';
	$out['logo_id']      = isset( $input['logo_id'] ) ? absint( $input['logo_id'] ) : 0;
	$out['footer_note']  = isset( $input['footer_note'] ) ? sanitize_text_field( $input['footer_note'] ) : $out['footer_note'];
	$out['attach_email'] = ! empty( $input['attach_email'] ) ? 'yes' : 'no';
	$out['template']     = isset( $input['template'] ) && in_array( $input['template'], array( 'classic', 'modern', 'minimal' ), true ) ? $input['template'] : 'classic';
	$out['primary_color'] = isset( $input['primary_color'] ) ? ( sanitize_hex_color( $input['primary_color'] ) ?: '#122e5e' ) : '#122e5e';
	$out['show_logo']    = ! empty( $input['show_logo'] ) ? 'yes' : 'no';
	$out['show_methods_invoice'] = ! empty( $input['show_methods_invoice'] ) ? 'yes' : 'no';
	return $out;
}

function bdbi_settings_page() {
	$s = bdbi_settings();
	wp_enqueue_media();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'BD Bangla Invoice সেটিংস', 'bd-bangla-invoice' ); ?></h1>
		<div style="display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap;">
		<div style="flex:1 1 560px;min-width:320px;">
		<form method="post" action="options.php">
			<?php settings_fields( 'bdbi' ); ?>
			<table class="form-table">
				<tr><th><?php esc_html_e( 'দোকানের নাম', 'bd-bangla-invoice' ); ?></th>
					<td><input type="text" name="bdbi_settings[shop_name]" id="bdbi_shop_name" value="<?php echo esc_attr( $s['shop_name'] ); ?>" class="regular-text"></td></tr>
				<tr><th><?php esc_html_e( 'ঠিকানা', 'bd-bangla-invoice' ); ?></th>
					<td><textarea name="bdbi_settings[shop_address]" id="bdbi_shop_address" rows="2" cols="50"><?php echo esc_textarea( $s['shop_address'] ); ?></textarea></td></tr>
				<tr><th><?php esc_html_e( 'মোবাইল', 'bd-bangla-invoice' ); ?></th>
					<td><input type="text" name="bdbi_settings[shop_phone]" id="bdbi_shop_phone" value="<?php echo esc_attr( $s['shop_phone'] ); ?>"></td></tr>
				<tr><th><?php esc_html_e( 'পেমেন্ট মেথডসমূহ', 'bd-bangla-invoice' ); ?></th>
					<td>
					<?php $bdbi_methods = bdbi_payment_methods(); ?>
					<div id="bdbi-methods">
					<?php foreach ( $bdbi_methods as $bdbi_i => $bdbi_m ) : ?>
						<div class="bdbi-method" style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin-bottom:12px;max-width:640px;">
							<p style="margin:0 0 8px;"><strong class="bdbi-method-title"><?php echo esc_html( $bdbi_m['name'] ); ?></strong></p>
							<p><label><?php esc_html_e( 'মেথডের নাম', 'bd-bangla-invoice' ); ?><br><input type="text" class="regular-text bdbi-m-name" name="bdbi_settings[payment_methods][<?php echo (int) $bdbi_i; ?>][name]" value="<?php echo esc_attr( $bdbi_m['name'] ); ?>" readonly></label></p>
							<p><label><?php esc_html_e( 'নম্বর / অ্যাকাউন্ট', 'bd-bangla-invoice' ); ?><br><input type="text" class="regular-text bdbi-m-account" name="bdbi_settings[payment_methods][<?php echo (int) $bdbi_i; ?>][account]" value="<?php echo esc_attr( $bdbi_m['account'] ); ?>" readonly></label></p>
							<p><label><?php esc_html_e( 'নির্দেশনা (কাস্টমার দেখবে)', 'bd-bangla-invoice' ); ?><br><textarea class="large-text bdbi-m-instruction" rows="2" name="bdbi_settings[payment_methods][<?php echo (int) $bdbi_i; ?>][instruction]" readonly><?php echo esc_textarea( $bdbi_m['instruction'] ); ?></textarea></label></p>
							<p>
								<input type="hidden" class="bdbi-m-qr" name="bdbi_settings[payment_methods][<?php echo (int) $bdbi_i; ?>][qr_id]" value="<?php echo esc_attr( $bdbi_m['qr_id'] ); ?>">
								<button type="button" class="button bdbi-qr-btn"><?php esc_html_e( 'QR কোড ছবি বাছুন', 'bd-bangla-invoice' ); ?></button>
								<span class="bdbi-qr-name"><?php echo $bdbi_m['qr_id'] ? esc_html( basename( (string) get_attached_file( (int) $bdbi_m['qr_id'] ) ) ) : ''; ?></span>
								<?php if ( $bdbi_m['qr_id'] ) : ?><br><img class="bdbi-qr-preview" src="<?php echo esc_url( wp_get_attachment_url( (int) $bdbi_m['qr_id'] ) ); ?>" style="width:80px;height:80px;margin-top:6px;"><?php endif; ?>
							</p>
							<p style="margin:0;">
								<button type="button" class="button bdbi-edit-btn"><?php esc_html_e( 'Edit', 'bd-bangla-invoice' ); ?></button>
								<button type="button" class="button bdbi-delete-btn"><?php esc_html_e( 'Delete', 'bd-bangla-invoice' ); ?></button>
							</p>
						</div>
					<?php endforeach; ?>
					</div>
					<p><button type="button" class="button button-secondary" id="bdbi-add-method">+ <?php esc_html_e( 'পেমেন্ট মেথড যোগ করুন', 'bd-bangla-invoice' ); ?></button></p>
					<p class="description"><?php esc_html_e( 'যত খুশি মেথড যোগ করুন (bKash, Nagad, Rocket, ব্যাংক ইত্যাদি)। প্রতিটির নির্দেশনা ও QR কোড ইনভয়েস ও চেকআউট পেজে দেখাবে।', 'bd-bangla-invoice' ); ?></p>
					</td></tr>
				<tr><th><?php esc_html_e( 'চেকআউটে পেমেন্ট মেথড দেখান', 'bd-bangla-invoice' ); ?></th>
					<td><label><input type="checkbox" name="bdbi_settings[show_on_checkout]" value="1" <?php checked( $s['show_on_checkout'], 'yes' ); ?>> <?php esc_html_e( 'চেকআউট পেজে QR ও নির্দেশনাসহ কার্ড দেখান', 'bd-bangla-invoice' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'মালিক / ক্যাশিয়ারের স্বাক্ষর', 'bd-bangla-invoice' ); ?></th>
					<td>
						<input type="hidden" name="bdbi_settings[signature_id]" id="bdbi_signature_id" value="<?php echo esc_attr( $s['signature_id'] ); ?>">
						<button type="button" class="button" id="bdbi_signature_btn"><?php esc_html_e( 'স্বাক্ষরের ছবি বাছুন', 'bd-bangla-invoice' ); ?></button>
						<span id="bdbi_signature_name"><?php echo $s['signature_id'] ? esc_html( basename( (string) get_attached_file( (int) $s['signature_id'] ) ) ) : ''; ?></span>
						<?php if ( $s['signature_id'] ) : ?><br><img id="bdbi_signature_preview" src="<?php echo esc_url( wp_get_attachment_url( (int) $s['signature_id'] ) ); ?>" style="max-height:60px;margin-top:6px;"><?php endif; ?>
						<p><label><?php esc_html_e( 'স্বাক্ষরের নিচে নাম/পদবি', 'bd-bangla-invoice' ); ?><br><input type="text" name="bdbi_settings[signature_name]" id="bdbi_signature_name_input" value="<?php echo esc_attr( $s['signature_name'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'যেমন: মোঃ রাব্বী ইসলাম, মালিক', 'bd-bangla-invoice' ); ?>"></label></p>
						<p class="description"><?php esc_html_e( 'স্বচ্ছ (transparent) PNG স্বাক্ষর সবচেয়ে ভালো দেখায়। ইনভয়েসের নিচে ডান দিকে বসবে।', 'bd-bangla-invoice' ); ?></p>
					</td></tr>
				<tr><th><?php esc_html_e( 'লোগো', 'bd-bangla-invoice' ); ?></th>
					<td>
						<input type="hidden" name="bdbi_settings[logo_id]" id="bdbi_logo_id" value="<?php echo esc_attr( $s['logo_id'] ); ?>">
						<button type="button" class="button" id="bdbi_logo_btn"><?php esc_html_e( 'লোগো বাছুন', 'bd-bangla-invoice' ); ?></button>
						<span id="bdbi_logo_name"><?php echo $s['logo_id'] ? esc_html( basename( (string) get_attached_file( (int) $s['logo_id'] ) ) ) : ''; ?></span>
					</td></tr>
				<tr><th><?php esc_html_e( 'নিচের নোট', 'bd-bangla-invoice' ); ?></th>
					<td><input type="text" name="bdbi_settings[footer_note]" id="bdbi_footer_note" value="<?php echo esc_attr( $s['footer_note'] ); ?>" class="regular-text"></td></tr>
				<tr><th><?php esc_html_e( 'ইনভয়েস ডিজাইন (টেমপ্লেট)', 'bd-bangla-invoice' ); ?></th>
					<td>
						<select name="bdbi_settings[template]" id="bdbi_template">
							<option value="classic" <?php selected( $s['template'], 'classic' ); ?>><?php esc_html_e( 'ক্লাসিক (নেভি হেডার লাইন)', 'bd-bangla-invoice' ); ?></option>
							<option value="modern" <?php selected( $s['template'], 'modern' ); ?>><?php esc_html_e( 'মডার্ন (রঙিন হেডার ব্যানার)', 'bd-bangla-invoice' ); ?></option>
							<option value="minimal" <?php selected( $s['template'], 'minimal' ); ?>><?php esc_html_e( 'মিনিমাল (সেন্টার, হালকা)', 'bd-bangla-invoice' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'ডান পাশের প্রিভিউতে সাথে সাথে দেখুন।', 'bd-bangla-invoice' ); ?></p>
					</td></tr>
				<tr><th><?php esc_html_e( 'প্রধান রং', 'bd-bangla-invoice' ); ?></th>
					<td><input type="color" name="bdbi_settings[primary_color]" id="bdbi_color" value="<?php echo esc_attr( $s['primary_color'] ); ?>"></td></tr>
				<tr><th><?php esc_html_e( 'ইনভয়েসে লোগো দেখান', 'bd-bangla-invoice' ); ?></th>
					<td><label><input type="checkbox" name="bdbi_settings[show_logo]" id="bdbi_show_logo" value="1" <?php checked( $s['show_logo'], 'yes' ); ?>> <?php esc_html_e( 'চালু', 'bd-bangla-invoice' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'ইনভয়েসে পেমেন্ট মেথড দেখান', 'bd-bangla-invoice' ); ?></th>
					<td><label><input type="checkbox" name="bdbi_settings[show_methods_invoice]" id="bdbi_show_methods" value="1" <?php checked( $s['show_methods_invoice'], 'yes' ); ?>> <?php esc_html_e( 'চালু (QRসহ)', 'bd-bangla-invoice' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'ইমেইলে ইনভয়েস সংযুক্তি', 'bd-bangla-invoice' ); ?></th>
					<td><label><input type="checkbox" name="bdbi_settings[attach_email]" value="1" <?php checked( $s['attach_email'], 'yes' ); ?>> <?php esc_html_e( 'অর্ডার ইমেইলের সাথে PDF পাঠান', 'bd-bangla-invoice' ); ?></label></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php bdbi_export_import_box(); ?>
		</div>
		<div style="flex:1 1 420px;min-width:320px;position:sticky;top:40px;">
			<h2 style="margin:0 0 10px;"><?php esc_html_e( 'লাইভ প্রিভিউ', 'bd-bangla-invoice' ); ?></h2>
			<div id="bdbi-preview" style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;box-shadow:0 6px 24px rgba(15,23,42,.08);padding:22px;font-size:13px;color:#1e293b;">
				<div id="bdbi-pv-head" style="padding-bottom:10px;margin-bottom:12px;">
					<img id="bdbi-pv-logo" src="<?php echo esc_url( $s['logo_id'] ? wp_get_attachment_url( (int) $s['logo_id'] ) : '' ); ?>" style="max-height:52px;<?php echo $s['logo_id'] ? '' : 'display:none;'; ?>">
					<div id="bdbi-pv-shop" style="font-size:21px;font-weight:700;"></div>
					<div id="bdbi-pv-address"></div>
					<div id="bdbi-pv-phone"></div>
				</div>
				<h3 id="bdbi-pv-title" style="text-align:center;margin:6px 0 12px;"><?php esc_html_e( 'ইনভয়েস', 'bd-bangla-invoice' ); ?></h3>
				<table style="width:100%;border-collapse:collapse;">
					<tr><td style="border:none;width:55%;padding:2px 0;"><strong><?php esc_html_e( 'ক্রেতা:', 'bd-bangla-invoice' ); ?></strong> মোঃ করিম উদ্দিন<br>গোয়ালচামট, ফরিদপুর<br><?php esc_html_e( 'মোবাইল:', 'bd-bangla-invoice' ); ?> ০১৭১১-১১১১১১</td>
					<td style="border:none;padding:2px 0;"><strong><?php esc_html_e( 'অর্ডার নম্বর:', 'bd-bangla-invoice' ); ?></strong> ১০২৪<br><strong><?php esc_html_e( 'তারিখ:', 'bd-bangla-invoice' ); ?></strong> ১১/১২/২০২৬<br><strong><?php esc_html_e( 'পেমেন্ট:', 'bd-bangla-invoice' ); ?></strong> Cash on Delivery</td></tr>
				</table>
				<table style="width:100%;border-collapse:collapse;margin-top:12px;">
					<tr id="bdbi-pv-th"><th style="color:#fff;padding:6px;text-align:left;"><?php esc_html_e( 'পণ্য', 'bd-bangla-invoice' ); ?></th><th style="color:#fff;padding:6px;text-align:center;"><?php esc_html_e( 'পরিমাণ', 'bd-bangla-invoice' ); ?></th><th style="color:#fff;padding:6px;text-align:right;"><?php esc_html_e( 'মোট', 'bd-bangla-invoice' ); ?></th></tr>
					<tr><td style="border-bottom:1px solid #e2e8f0;padding:6px;">নমুনা পণ্য এক</td><td style="border-bottom:1px solid #e2e8f0;padding:6px;text-align:center;">২</td><td style="border-bottom:1px solid #e2e8f0;padding:6px;text-align:right;">৳১,০০০.০০</td></tr>
					<tr><td style="border-bottom:1px solid #e2e8f0;padding:6px;">নমুনা পণ্য দুই</td><td style="border-bottom:1px solid #e2e8f0;padding:6px;text-align:center;">১</td><td style="border-bottom:1px solid #e2e8f0;padding:6px;text-align:right;">৳৫০০.০০</td></tr>
				</table>
				<table style="width:100%;margin-top:10px;">
					<tr><td style="text-align:right;padding:3px 6px;"><?php esc_html_e( 'সাবটোটাল:', 'bd-bangla-invoice' ); ?></td><td style="text-align:right;width:120px;padding:3px 6px;">৳১,৫০০.০০</td></tr>
					<tr><td style="text-align:right;padding:3px 6px;"><?php esc_html_e( 'ডেলিভারি চার্জ:', 'bd-bangla-invoice' ); ?></td><td style="text-align:right;padding:3px 6px;">৳১২০.০০</td></tr>
					<tr><td style="text-align:right;font-weight:700;padding:3px 6px;"><?php esc_html_e( 'সর্বমোট:', 'bd-bangla-invoice' ); ?></td><td style="text-align:right;font-weight:700;padding:3px 6px;">৳১,৬২০.০০</td></tr>
				</table>
				<p><strong><?php esc_html_e( 'কথায়:', 'bd-bangla-invoice' ); ?></strong> এক হাজার ছয়শত বিশ টাকা মাত্র</p>
				<div id="bdbi-pv-methods" style="border:1px solid #e2e8f0;border-radius:6px;padding:10px;margin-top:10px;">
					<strong id="bdbi-pv-methods-title"><?php esc_html_e( 'পেমেন্ট করুন', 'bd-bangla-invoice' ); ?></strong>
					<div id="bdbi-pv-methods-list"></div>
				</div>
				<div style="text-align:right;margin-top:24px;">
					<img id="bdbi-pv-sig" src="<?php echo esc_url( $s['signature_id'] ? wp_get_attachment_url( (int) $s['signature_id'] ) : '' ); ?>" style="max-height:50px;<?php echo $s['signature_id'] ? '' : 'display:none;'; ?>"><br>
					<span id="bdbi-pv-signame" style="border-top:1px solid #1e293b;padding-top:4px;"></span>
				</div>
				<p id="bdbi-pv-footer" style="text-align:center;margin-top:16px;"></p>
			</div>
			<p class="description"><?php esc_html_e( 'সেটিংস বদলালেই প্রিভিউ সাথে সাথে আপডেট হবে। সেভ করলে আসল ইনভয়েসেও প্রয়োগ হবে।', 'bd-bangla-invoice' ); ?></p>
		</div>
		</div>
	</div>
	<script>
	(function(){
		function pick(cb){
			var frame = wp.media({ title: 'Image', multiple: false });
			frame.on('select', function () { cb(frame.state().get('selection').first().toJSON()); });
			frame.open();
		}
		document.getElementById('bdbi_logo_btn').addEventListener('click', function () {
			pick(function(att){
				document.getElementById('bdbi_logo_id').value = att.id;
				document.getElementById('bdbi_logo_name').textContent = att.filename;
			});
		});
		document.getElementById('bdbi_signature_btn').addEventListener('click', function () {
			pick(function(att){
				document.getElementById('bdbi_signature_id').value = att.id;
				document.getElementById('bdbi_signature_name').textContent = att.filename;
			});
		});
		var wrap=document.getElementById('bdbi-methods');
		var idx=<?php echo (int) count( $bdbi_methods ); ?>;
		function methodHtml(i){
			return '<p style="margin:0 0 8px;"><strong class="bdbi-method-title"><?php echo esc_js( __( 'নতুন মেথড', 'bd-bangla-invoice' ) ); ?></strong></p>'+
			'<p><label><?php echo esc_js( __( 'মেথডের নাম', 'bd-bangla-invoice' ) ); ?><br><input type="text" class="regular-text bdbi-m-name" name="bdbi_settings[payment_methods]['+i+'][name]" value="" placeholder="bKash / Nagad / Rocket / Bank"></label></p>'+
			'<p><label><?php echo esc_js( __( 'নম্বর / অ্যাকাউন্ট', 'bd-bangla-invoice' ) ); ?><br><input type="text" class="regular-text bdbi-m-account" name="bdbi_settings[payment_methods]['+i+'][account]" value=""></label></p>'+
			'<p><label><?php echo esc_js( __( 'নির্দেশনা (কাস্টমার দেখবে)', 'bd-bangla-invoice' ) ); ?><br><textarea class="large-text bdbi-m-instruction" rows="2" name="bdbi_settings[payment_methods]['+i+'][instruction]"></textarea></label></p>'+
			'<p><input type="hidden" class="bdbi-m-qr" name="bdbi_settings[payment_methods]['+i+'][qr_id]" value="0"><button type="button" class="button bdbi-qr-btn"><?php echo esc_js( __( 'QR কোড ছবি বাছুন', 'bd-bangla-invoice' ) ); ?></button> <span class="bdbi-qr-name"></span></p>'+
			'<p style="margin:0;"><button type="button" class="button bdbi-edit-btn">Edit</button> <button type="button" class="button bdbi-delete-btn">Delete</button></p>';
		}
		document.getElementById('bdbi-add-method').addEventListener('click',function(){
			var d=document.createElement('div'); d.className='bdbi-method';
			d.style.cssText='background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin-bottom:12px;max-width:640px;';
			d.innerHTML=methodHtml(idx++); wrap.appendChild(d); d.querySelector('.bdbi-m-name').focus();
		});
		wrap.addEventListener('click',function(e){
			var card=e.target.closest('.bdbi-method'); if(!card) return;
			if(e.target.classList.contains('bdbi-delete-btn')){ card.remove(); }
			if(e.target.classList.contains('bdbi-edit-btn')){
				card.querySelectorAll('input[type=text],textarea').forEach(function(inp){ inp.removeAttribute('readonly'); });
				card.querySelector('.bdbi-m-name').focus();
			}
			if(e.target.classList.contains('bdbi-qr-btn')){
				pick(function(att){
					card.querySelector('.bdbi-m-qr').value=att.id;
					card.querySelector('.bdbi-qr-name').textContent=att.filename;
				});
			}
		});
		wrap.addEventListener('input',function(e){
			if(e.target.classList.contains('bdbi-m-name')){
				var card=e.target.closest('.bdbi-method'); var t=card.querySelector('.bdbi-method-title');
				if(t) t.textContent=e.target.value||'<?php echo esc_js( __( 'নতুন মেথড', 'bd-bangla-invoice' ) ); ?>';
			}
		});
		// Live preview
		function bnNum(s){ return String(s).replace(/[0-9]/g,function(d){ return '০১২৩৪৫৬৭৮৯'[d]; }); }
		function renderPreview(){
			var color=document.getElementById('bdbi_color').value||'#122e5e';
			var tpl=document.getElementById('bdbi_template').value;
			var head=document.getElementById('bdbi-pv-head');
			head.style.cssText='padding-bottom:10px;margin-bottom:12px;';
			if(tpl==='classic'){ head.style.borderBottom='3px solid #16a34a'; }
			if(tpl==='modern'){ head.style.background=color; head.style.color='#fff'; head.style.padding='16px'; head.style.borderRadius='8px'; }
			if(tpl==='minimal'){ head.style.borderBottom='1px solid #e2e8f0'; head.style.textAlign='center'; }
			var shop=document.getElementById('bdbi-pv-shop');
			shop.textContent=document.getElementById('bdbi_shop_name').value;
			shop.style.color=(tpl==='modern')?'#fff':color;
			document.getElementById('bdbi-pv-address').textContent=document.getElementById('bdbi_shop_address').value;
			var ph=document.getElementById('bdbi_shop_phone').value;
			document.getElementById('bdbi-pv-phone').textContent=ph?('মোবাইল: '+bnNum(ph)):'';
			document.getElementById('bdbi-pv-title').style.color=color;
			document.getElementById('bdbi-pv-methods-title').style.color=color;
			document.querySelectorAll('#bdbi-pv-th th').forEach(function(th){ th.style.background=color; });
			var logo=document.getElementById('bdbi-pv-logo');
			logo.style.display=(document.getElementById('bdbi_show_logo').checked && logo.getAttribute('src'))?'':'none';
			var mbox=document.getElementById('bdbi-pv-methods');
			mbox.style.display=document.getElementById('bdbi_show_methods').checked?'':'none';
			var list=document.getElementById('bdbi-pv-methods-list'); list.innerHTML='';
			wrap.querySelectorAll('.bdbi-method').forEach(function(card){
				var n=card.querySelector('.bdbi-m-name').value; if(!n) return;
				var a=card.querySelector('.bdbi-m-account').value;
				var ins=card.querySelector('.bdbi-m-instruction').value;
				var qr=card.querySelector('.bdbi-qr-preview');
				var row=document.createElement('div'); row.style.cssText='display:flex;justify-content:space-between;align-items:flex-start;padding:6px 0;';
				row.innerHTML='<div><strong></strong>'+(a?': '+bnNum(a):'')+(ins?'<br><span style="color:#475569;"></span>':'')+'</div>'+(qr?'<img src="'+qr.src+'" style="width:64px;height:64px;">':'');
				row.querySelector('strong').textContent=n;
				if(ins) row.querySelector('span').textContent=ins;
				list.appendChild(row);
			});
			var signame=document.getElementById('bdbi_signature_name_input').value;
			document.getElementById('bdbi-pv-signame').textContent=signame||'অনুমোদিত স্বাক্ষর';
			document.getElementById('bdbi-pv-footer').textContent=document.getElementById('bdbi_footer_note').value;
		}
		document.addEventListener('input',renderPreview);
		document.addEventListener('change',renderPreview);
		renderPreview();
	})();
	</script>
	<?php
}

/* ---------- Checkout payment methods display ---------- */
function bdbi_render_checkout_methods() {
	$s = bdbi_settings();
	if ( 'yes' !== $s['show_on_checkout'] ) {
		return;
	}
	$methods = bdbi_payment_methods();
	if ( empty( $methods ) ) {
		return;
	}
	echo '<div class="bdbi-checkout-methods">';
	echo '<h3 class="bdbi-cm-title">' . esc_html__( 'পেমেন্ট করুন', 'bd-bangla-invoice' ) . '</h3>';
	echo '<div class="bdbi-cm-grid">';
	foreach ( $methods as $m ) {
		$qr_url = $m['qr_id'] ? wp_get_attachment_url( (int) $m['qr_id'] ) : '';
		echo '<div class="bdbi-cm-card">';
		echo '<div class="bdbi-cm-name">' . esc_html( $m['name'] ) . '</div>';
		if ( $m['account'] ) {
			echo '<div class="bdbi-cm-account">' . esc_html( $m['account'] ) . '</div>';
		}
		if ( $qr_url ) {
			echo '<img class="bdbi-cm-qr" src="' . esc_url( $qr_url ) . '" alt="' . esc_attr( $m['name'] ) . ' QR">';
		}
		if ( $m['instruction'] ) {
			echo '<div class="bdbi-cm-instruction">' . esc_html( $m['instruction'] ) . '</div>';
		}
		echo '</div>';
	}
	echo '</div></div>';
	echo '<style>
	.bdbi-checkout-methods{margin:22px 0;padding:20px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px}
	.bdbi-cm-title{margin:0 0 14px;font-size:19px;color:#122e5e}
	.bdbi-cm-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px}
	.bdbi-cm-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px;text-align:center;box-shadow:0 2px 10px rgba(15,23,42,.05)}
	.bdbi-cm-name{font-weight:700;font-size:16px;color:#122e5e;margin-bottom:4px}
	.bdbi-cm-account{font-size:17px;font-weight:700;color:#16a34a;letter-spacing:.5px;margin-bottom:8px;word-break:break-all}
	.bdbi-cm-qr{width:150px;height:150px;object-fit:contain;margin:4px auto 8px;display:block}
	.bdbi-cm-instruction{font-size:13.5px;color:#475569;line-height:1.55}
	</style>';
}
add_action( 'woocommerce_review_order_after_payment', 'bdbi_render_checkout_methods', 20 );
add_action( 'woocommerce_thankyou', 'bdbi_render_checkout_methods', 5 );

/* ---------- EN/BN language toggle ---------- */
function bdbi_en_map() {
	return array(
		'Activate করুন' => 'Activate',
		'Active' => 'Active',
		'BD Plugins' => 'BD Plugins',
		'Delete' => 'Delete',
		'Edit' => 'Edit',
		'Faridpur Web Host — ওয়েবসাইট ডিজাইন ও ডেভেলপমেন্ট, WooCommerce স্টোর, হোস্টিং ও মাসিক মেইনটেন্যান্স।' => 'Faridpur Web Host — website design & development, WooCommerce stores, hosting and monthly maintenance.',
		'Install করুন' => 'Install',
		'Installed, Inactive' => 'Installed, Inactive',
		'Not installed' => 'Not installed',
		'Overview' => 'Overview',
		'WhatsApp-এ মেসেজ করুন' => 'Message on WhatsApp',
		'smrabby.com দেখুন' => 'Visit smrabby.com',
		'অনুমতি নেই।' => 'Permission denied.',
		'আমাদের সার্ভিস' => 'Our services',
		'ইমেইল:' => 'Email:',
		'ওয়েব ডেভেলপার ও উদ্যোক্তা, ফরিদপুর' => 'Web developer & entrepreneur, Faridpur',
		'ক্লায়েন্ট' => 'Clients',
		'ডাউনলোড' => 'Download',
		'প্রজেক্ট' => 'Projects',
		'বছরের অভিজ্ঞতা' => 'Years of experience',
		'বাংলাদেশি WooCommerce স্টোরের জন্য তৈরি প্লাগিন স্যুট — Md. Rabby Islam' => 'Plugin suite for Bangladeshi WooCommerce stores — Md. Rabby Islam',
		'বাংলাদেশি ছোট ব্যবসা ও অনলাইন শপের জন্য ব্যবহারিক টুল তৈরি করেন।' => 'Builds practical tools for Bangladeshi small businesses and online shops.',
		'ব্যবসায়িক ওয়েবসাইট ও অনলাইন শপ তৈরি' => 'Business websites & online shops',
		'ব্লক হওয়া অর্ডার:' => 'Blocked orders:',
		'মেইনটেন্যান্স ও স্পিড অপ্টিমাইজেশন' => 'Maintenance & speed optimization',
		'সাধারণত একই দিনে উত্তর পাবেন (সকাল ৯টা – রাত ১০টা)।' => 'Usually replies the same day (9 AM – 10 PM).',
		'সাপোর্ট দরকার?' => 'Need support?',
		'সার্ভিস ও প্রাইস দেখুন' => 'See services & prices',
		'সেটআপ, কাস্টমাইজেশন বা কোনো সমস্যায় সরাসরি যোগাযোগ করুন — বাংলায় সাপোর্ট পাবেন।' => 'Contact directly for setup, customization or any issue — support in Bangla.',
		'সেটিংস' => 'Settings',
		'হোস্টিং: ৳১,৫৯৯/বছর থেকে (ফ্রি SSL ও মাইগ্রেশন)' => 'Hosting from ৳1,599/year (free SSL & migration)',
		'ভাষা / Language:' => 'Language:',
		'সেটিংস এক্সপোর্ট / ইমপোর্ট' => 'Settings export / import',
		'এক সাইটের সেটিংস অন্য সাইটে নিতে JSON ফাইল ডাউনলোড করে সেখানে ইমপোর্ট করুন।' => 'Download the JSON file to move settings to another site, then import it there.',
		'সেটিংস ডাউনলোড (JSON)' => 'Download settings (JSON)',
		'ইমপোর্ট করুন' => 'Import',
		'আজকের অর্ডার' => 'Orders today',
		'আজকের COD অর্ডার' => 'COD orders today',
		'আজকের অগ্রিম সংগ্রহ' => 'Advance collected today',
		'ব্লক হওয়া অর্ডার (মোট)' => 'Blocked orders (total)',
		'COD অর্ডার সুরক্ষা, জেলাভিত্তিক ডেলিভারি চার্জ, ফেক অর্ডার ব্লক।' => 'COD order protection, district delivery charges, fake-order blocking.',
		'bKash ও Nagad Send Money পেমেন্ট, TrxID যাচাই।' => 'bKash & Nagad Send Money payments with TrxID verification.',
		'বাংলা PDF ইনভয়েস, পেমেন্ট মেথড ও স্বাক্ষর।' => 'Bangla PDF invoices, payment methods and signature.',
		'BD Bangla Invoice' => 'BD Bangla Invoice',
		'BD Bangla Invoice সেটিংস' => 'BD Bangla Invoice Settings',
		'QR কোড ছবি বাছুন' => 'Choose QR code image',
		'অনুমোদিত স্বাক্ষর' => 'Authorized signature',
		'অর্ডার ইমেইলের সাথে PDF পাঠান' => 'Attach PDF to order emails',
		'অর্ডার নম্বর:' => 'Order number:',
		'অর্ডার পাওয়া যায়নি।' => 'Order not found.',
		'ইনভয়েস' => 'Invoice',
		'ইনভয়েস ডিজাইন (টেমপ্লেট)' => 'Invoice design (template)',
		'ইনভয়েসে পেমেন্ট মেথড দেখান' => 'Show payment methods on invoice',
		'ইনভয়েসে লোগো দেখান' => 'Show logo on invoice',
		'ইমেইলে ইনভয়েস সংযুক্তি' => 'Invoice email attachment',
		'কথায়:' => 'In words:',
		'ক্রেতা:' => 'Customer:',
		'ক্লাসিক (নেভি হেডার লাইন)' => 'Classic (navy header line)',
		'চালু' => 'Enable',
		'চালু (QRসহ)' => 'Enable (with QR)',
		'চেকআউট পেজে QR ও নির্দেশনাসহ কার্ড দেখান' => 'Show cards with QR and instructions on checkout',
		'চেকআউটে পেমেন্ট মেথড দেখান' => 'Show payment methods on checkout',
		'ছাড়:' => 'Discount:',
		'ঠিকানা' => 'Address',
		'ডান পাশের প্রিভিউতে সাথে সাথে দেখুন।' => 'See it instantly in the preview on the right.',
		'ডেলিভারি চার্জ:' => 'Delivery charge:',
		'তারিখ:' => 'Date:',
		'থার্মাল (80mm)' => 'Thermal (80mm)',
		'দর' => 'Rate',
		'দোকানের নাম' => 'Shop name',
		'ধন্যবাদ! আবার আসবেন।' => 'Thank you! Please come again.',
		'নতুন মেথড' => 'New method',
		'নম্বর / অ্যাকাউন্ট' => 'Number / account',
		'নিচের নোট' => 'Footer note',
		'নির্দেশনা (কাস্টমার দেখবে)' => 'Instruction (shown to customer)',
		'পণ্য' => 'Product',
		'পরিমাণ' => 'Quantity',
		'পেমেন্ট করুন' => 'Pay now',
		'পেমেন্ট মেথড যোগ করুন' => 'Add payment method',
		'পেমেন্ট মেথডসমূহ' => 'Payment methods',
		'পেমেন্ট:' => 'Payment:',
		'প্যাকিং স্লিপ' => 'Packing slip',
		'প্রধান রং' => 'Primary colour',
		'বাংলা ইনভয়েস (A4)' => 'Bangla invoice (A4)',
		'বাংলা ইনভয়েস প্রিন্ট (একসাথে)' => 'Print Bangla invoices (bulk)',
		'বাকি (COD):' => 'Due (COD):',
		'মডার্ন (রঙিন হেডার ব্যানার)' => 'Modern (coloured header banner)',
		'মালিক / ক্যাশিয়ারের স্বাক্ষর' => 'Owner / cashier signature',
		'মিনিমাল (সেন্টার, হালকা)' => 'Minimal (centred, light)',
		'মেথডের নাম' => 'Method name',
		'মোট' => 'Total',
		'মোবাইল' => 'Mobile',
		'মোবাইল:' => 'Mobile:',
		'যত খুশি মেথড যোগ করুন (bKash, Nagad, Rocket, ব্যাংক ইত্যাদি)। প্রতিটির নির্দেশনা ও QR কোড ইনভয়েস ও চেকআউট পেজে দেখাবে।' => 'Add as many methods as you like (bKash, Nagad, Rocket, bank, etc.). Each instruction and QR code shows on the invoice and checkout.',
		'যেমন: মোঃ রাব্বী ইসলাম, মালিক' => 'e.g. Md. Rabby Islam, Owner',
		'লাইভ প্রিভিউ' => 'Live preview',
		'লোগো' => 'Logo',
		'লোগো বাছুন' => 'Choose logo',
		'সর্বমোট:' => 'Grand total:',
		'সাবটোটাল:' => 'Subtotal:',
		'সেটিংস বদলালেই প্রিভিউ সাথে সাথে আপডেট হবে। সেভ করলে আসল ইনভয়েসেও প্রয়োগ হবে।' => 'The preview updates instantly as you change settings. Saving applies them to real invoices.',
		'স্বচ্ছ (transparent) PNG স্বাক্ষর সবচেয়ে ভালো দেখায়। ইনভয়েসের নিচে ডান দিকে বসবে।' => 'A transparent PNG signature looks best. It appears at the bottom right of the invoice.',
		'স্বাক্ষরের ছবি বাছুন' => 'Choose signature image',
		'স্বাক্ষরের নিচে নাম/পদবি' => 'Name/title under signature',
	);
}
add_filter( 'gettext', function ( $translation, $text, $domain ) {
	if ( in_array( $domain, array( 'bd-bangla-invoice', 'bd-bangla-invoice' ), true ) && 'en' === get_option( 'bdplugins_lang', 'bn' ) ) {
		$map = bdbi_en_map();
		if ( isset( $map[ $text ] ) ) { return $map[ $text ]; }
	}
	return $translation;
}, 10, 3 );

/* ---------- Settings export / import ---------- */
add_action( 'admin_post_bdbi_export_settings', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'bdbi_export' ) ) {
		wp_die( esc_html__( 'অনুমতি নেই।', 'bd-bangla-invoice' ) );
	}
	$data = array( 'plugin' => 'bd-bangla-invoice', 'exported' => current_time( 'mysql' ), 'options' => array() );
	$data['options']['bdbi_settings'] = get_option( 'bdbi_settings' );
	header( 'Content-Type: application/json' );
	header( 'Content-Disposition: attachment; filename="bd-bangla-invoice-settings.json"' );
	echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
	exit;
} );

add_action( 'admin_post_bdbi_import_settings', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'bdbi_import' ) ) {
		wp_die( esc_html__( 'অনুমতি নেই।', 'bd-bangla-invoice' ) );
	}
	$back = wp_get_referer() ? wp_get_referer() : admin_url();
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- uploaded JSON settings file, validated below.
	if ( empty( $_FILES['bdbi_import_file']['tmp_name'] ) ) {
		wp_safe_redirect( add_query_arg( 'bdbi_import', 'nofile', $back ) );
		exit;
	}
	$raw = file_get_contents( sanitize_text_field( wp_unslash( $_FILES['bdbi_import_file']['tmp_name'] ) ) );
	// phpcs:enable
	$data = json_decode( $raw, true );
	if ( ! is_array( $data ) || empty( $data['options'] ) || ( $data['plugin'] ?? '' ) !== 'bd-bangla-invoice' ) {
		wp_safe_redirect( add_query_arg( 'bdbi_import', 'invalid', $back ) );
		exit;
	}
	foreach ( $data['options'] as $key => $value ) {
		update_option( sanitize_key( $key ), $value );
	}
	wp_safe_redirect( add_query_arg( 'bdbi_import', 'done', $back ) );
	exit;
} );

function bdbi_export_import_box() {
	?>
	<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin-top:22px;max-width:820px;">
		<h2 style="margin-top:0;"><?php esc_html_e( 'সেটিংস এক্সপোর্ট / ইমপোর্ট', 'bd-bangla-invoice' ); ?></h2>
		<p><?php esc_html_e( 'এক সাইটের সেটিংস অন্য সাইটে নিতে JSON ফাইল ডাউনলোড করে সেখানে ইমপোর্ট করুন।', 'bd-bangla-invoice' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( admin_url( 'admin-post.php?action=bdbi_export_settings&_wpnonce=' . wp_create_nonce( 'bdbi_export' ) ) ); ?>"><?php esc_html_e( 'সেটিংস ডাউনলোড (JSON)', 'bd-bangla-invoice' ); ?></a></p>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bdbi_import_settings">
			<?php wp_nonce_field( 'bdbi_import' ); ?>
			<input type="file" name="bdbi_import_file" accept=".json,application/json" required>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'ইমপোর্ট করুন', 'bd-bangla-invoice' ); ?></button>
		</form>
	</div>
	<?php
}
