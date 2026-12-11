<?php
/**
 * Plugin Name:       BD Bangla Invoice – PDF Invoices for WooCommerce
 * Plugin URI:        https://smrabby.com
 * Description:       Beautiful Bangla PDF invoices for WooCommerce: correct Bangla font built in, Bangla numerals, amount in words, A4 and 80mm thermal sizes, packing slips, email attachment and bulk print.
 * Version:           1.0.0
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

define( 'BDBI_VERSION', '1.0.0' );
define( 'BDBI_DIR', plugin_dir_path( __FILE__ ) );

function bdbi_settings() {
	$defaults = array(
		'shop_name'    => get_bloginfo( 'name' ),
		'shop_address' => '',
		'shop_phone'   => '',
		'bkash_number' => '',
		'nagad_number' => '',
		'logo_id'      => 0,
		'footer_note'  => __( 'ধন্যবাদ! আবার আসবেন।', 'bd-bangla-invoice' ),
		'attach_email' => 'yes',
	);
	return wp_parse_args( get_option( 'bdbi_settings', array() ), $defaults );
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

	$html  = '<html><head><meta charset="utf-8"><style>'
		. 'body{font-family:hindsiliguri,sans-serif;font-size:' . $font . ';color:#1e293b;}'
		. 'table{width:100%;border-collapse:collapse;}'
		. 'th{background:#122e5e;color:#fff;padding:6px;text-align:left;}'
		. 'td{border-bottom:1px solid #e2e8f0;padding:6px;}'
		. '.head{border-bottom:3px solid #16a34a;padding-bottom:10px;margin-bottom:12px;}'
		. '.shop{font-size:' . ( $thermal ? '16px' : '22px' ) . ';font-weight:bold;color:#122e5e;}'
		. '.totals td{border:none;padding:3px 6px;}'
		. '</style></head><body>';
	$html .= '<div class="head">';
	if ( $logo_url && ! $thermal ) {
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
	$html .= '<h2 style="text-align:center;color:#122e5e;">' . ( $packing ? esc_html__( 'প্যাকিং স্লিপ', 'bd-bangla-invoice' ) : esc_html__( 'ইনভয়েস', 'bd-bangla-invoice' ) ) . '</h2>';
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
	if ( $s['bkash_number'] || $s['nagad_number'] ) {
		$html .= '<p>';
		if ( $s['bkash_number'] ) {
			$html .= 'bKash: ' . esc_html( bdbi_bn( $s['bkash_number'] ) ) . ' &nbsp; ';
		}
		if ( $s['nagad_number'] ) {
			$html .= 'Nagad: ' . esc_html( bdbi_bn( $s['nagad_number'] ) );
		}
		$html .= '</p>';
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
add_action( 'admin_menu', function () {
	add_options_page(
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
	$out['logo_id']      = isset( $input['logo_id'] ) ? absint( $input['logo_id'] ) : 0;
	$out['footer_note']  = isset( $input['footer_note'] ) ? sanitize_text_field( $input['footer_note'] ) : $out['footer_note'];
	$out['attach_email'] = ! empty( $input['attach_email'] ) ? 'yes' : 'no';
	return $out;
}

function bdbi_settings_page() {
	$s = bdbi_settings();
	wp_enqueue_media();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'BD Bangla Invoice সেটিংস', 'bd-bangla-invoice' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'bdbi' ); ?>
			<table class="form-table">
				<tr><th><?php esc_html_e( 'দোকানের নাম', 'bd-bangla-invoice' ); ?></th>
					<td><input type="text" name="bdbi_settings[shop_name]" value="<?php echo esc_attr( $s['shop_name'] ); ?>" class="regular-text"></td></tr>
				<tr><th><?php esc_html_e( 'ঠিকানা', 'bd-bangla-invoice' ); ?></th>
					<td><textarea name="bdbi_settings[shop_address]" rows="2" cols="50"><?php echo esc_textarea( $s['shop_address'] ); ?></textarea></td></tr>
				<tr><th><?php esc_html_e( 'মোবাইল', 'bd-bangla-invoice' ); ?></th>
					<td><input type="text" name="bdbi_settings[shop_phone]" value="<?php echo esc_attr( $s['shop_phone'] ); ?>"></td></tr>
				<tr><th>bKash <?php esc_html_e( 'নম্বর', 'bd-bangla-invoice' ); ?></th>
					<td><input type="text" name="bdbi_settings[bkash_number]" value="<?php echo esc_attr( $s['bkash_number'] ); ?>"></td></tr>
				<tr><th>Nagad <?php esc_html_e( 'নম্বর', 'bd-bangla-invoice' ); ?></th>
					<td><input type="text" name="bdbi_settings[nagad_number]" value="<?php echo esc_attr( $s['nagad_number'] ); ?>"></td></tr>
				<tr><th><?php esc_html_e( 'লোগো', 'bd-bangla-invoice' ); ?></th>
					<td>
						<input type="hidden" name="bdbi_settings[logo_id]" id="bdbi_logo_id" value="<?php echo esc_attr( $s['logo_id'] ); ?>">
						<button type="button" class="button" id="bdbi_logo_btn"><?php esc_html_e( 'লোগো বাছুন', 'bd-bangla-invoice' ); ?></button>
						<span id="bdbi_logo_name"><?php echo $s['logo_id'] ? esc_html( basename( (string) get_attached_file( (int) $s['logo_id'] ) ) ) : ''; ?></span>
					</td></tr>
				<tr><th><?php esc_html_e( 'নিচের নোট', 'bd-bangla-invoice' ); ?></th>
					<td><input type="text" name="bdbi_settings[footer_note]" value="<?php echo esc_attr( $s['footer_note'] ); ?>" class="regular-text"></td></tr>
				<tr><th><?php esc_html_e( 'ইমেইলে ইনভয়েস সংযুক্তি', 'bd-bangla-invoice' ); ?></th>
					<td><label><input type="checkbox" name="bdbi_settings[attach_email]" value="1" <?php checked( $s['attach_email'], 'yes' ); ?>> <?php esc_html_e( 'অর্ডার ইমেইলের সাথে PDF পাঠান', 'bd-bangla-invoice' ); ?></label></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<script>
	document.getElementById('bdbi_logo_btn').addEventListener('click', function () {
		var frame = wp.media({ title: 'Logo', multiple: false });
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			document.getElementById('bdbi_logo_id').value = att.id;
			document.getElementById('bdbi_logo_name').textContent = att.filename;
		});
		frame.open();
	});
	</script>
	<?php
}
