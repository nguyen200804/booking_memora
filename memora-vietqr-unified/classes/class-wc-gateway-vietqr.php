<?php



if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * VietQR Transfer Payment Gateway.
 *
 * Provides a VietQR Payment Gateway. Based on code by Mike Pepper.
 *
 * @class       WC_Gateway_VietQR
 * @extends     WC_Payment_Gateway
 * @version     2.3.0
 * @package     WooCommerce\Classes\Payment
 */
class WC_Gateway_VietQR extends WC_Payment_Gateway
{

	/**
	 * Array of locales
	 *
	 * @var array
	 */
	public $locale;
	public $banks_list;
	public $instructions;
	public $prefix;
	public $developer_id;
	public $account_details;

	/**
	 * Constructor for the gateway.
	 */
	static private $URL_BANKS_LIST = "https://api.vietqr.io/v2/banks";
	static private $URL_QRCODE = "https://api.vietqr.io/v2/generate";
	public function __construct()
	{
		$this->id                 = 'vietqr';
		$this->icon               = apply_filters('woocommerce_vietqr_icon', '');
		$this->has_fields         = false;
		$this->icon               = apply_filters('woocommerce_icon_vietqr', plugins_url('../assets/img/vietqr.png', __FILE__));
		$this->method_title       = __('Direct bank transfer (Scan VietQR)', 'vietqr');
		$this->method_description = __('Take payments by scanning QR code with Vietnamese banking App. Supported by most major banks in Vietnam', 'vietqr');

		global $wp_session;

		//chỗ này cần cache lại, nếu ko sẽ bị gọi rất nhiều lần.
		$this->banks_list =  $this->get_option('vietqr_banks', array('data'=>array()));
		$vietqr_banks_expired = $this->get_option("vietqr_banks_expired");
		
		//luu cache 1h.
		$CACHE_LIFE = 1 * 60 * 60;

		if (is_admin() && (!is_array($this->banks_list) || !$vietqr_banks_expired || $vietqr_banks_expired < time() || $vietqr_banks_expired > time() + $CACHE_LIFE)) {
			//call api.
			$this->banks_list = $this->get_banks_list();
			$this->banks_list = json_decode($this->banks_list, true);
            if (!is_array($this->banks_list) || empty($this->banks_list['data'])) $this->banks_list = array('data'=>array());
			//load banklist.
			$this->update_option("vietqr_banks", $this->banks_list);
			$this->update_option("vietqr_banks_expired", time() + $CACHE_LIFE);
		}

		// Load the settings.
		$this->init_form_fields();
		$this->init_settings();

		// Define user set variables.
		$this->title        = $this->get_option('title');
		$this->description  = $this->get_option('description');

		//xử lý cập nhật lại câu description payment 
		//TODO: xóa dòng dưới khi đã sang năm 2023
		if (strpos($this->description, "Hơn 14 ngân hàng Việt Nam") !== false){
			$this->description = str_replace( "Hơn 14 ngân hàng Việt Nam", "Hầu hết ngân hàng Việt Nam", $this->description);
			$this->update_option("description", $this->description);
		}


		$this->instructions = $this->get_option('instructions');
		$this->prefix = $this->get_option('prefix');
		$this->developer_id = $this->get_option('developer_id');
		// VietQR account fields shown on the thanks page and in emails.
		$this->account_details = get_option(
			'woocommerce_vietqr_accounts',
			array(
				array(
					'account_name'   => $this->get_option('account_name'),
					'account_number' => $this->get_option('account_number'),
					'bank_name'      => $this->get_option('bank_name'),
					'bank_id'      => $this->get_option('bank_id'),
				),
			)
		);

		add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
		add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'save_account_details'));
		add_action('woocommerce_thankyou_vietqr', array($this, 'thankyou_page'));
		// Customer Emails.
		add_action('woocommerce_email_before_order_table', array($this, 'email_instructions'), 10, 3);
		// Legacy developer diagnostic endpoint disabled for privacy.
		// Styles are loaded only on customer pages, not during WC Settings/REST requests.
        if (!is_admin()) wp_enqueue_style('vietqr-custome-styles', plugins_url('../assets/css/custom.css', __FILE__));

	}
	public function vietqr_developer_payment_handler()
	{
		//serving to support customers and developers to install vietqr
		header('Content-type: application/json');
		preg_match('/(http(|s)):\/\/(.*?)\//si',  WC()->api_request_url(''), $output);
		$developer = array(
			'developer_id'   => $this->developer_id,
			'php_version' => phpversion(),
			'url' => $output[0],
			'prefix' => $this->get_option('prefix'),
			'account' => $this->account_details,
			'website_name' => get_bloginfo('name'),
			'wordpress_version' => get_bloginfo('version')
		);
		echo json_encode($developer);
		die();
	}
	/**
	 * Initialise Gateway Settings Form Fields. 
	 * 
	 */
	public function console_log($output, $with_script_tags = true)
	{
		$js_code = 'console.log(' . json_encode($output, JSON_HEX_TAG) .
			');';
		if ($with_script_tags) {
			$js_code = '<script>' . $js_code . '</script>';
		}
		echo $js_code;
	}
	public function init_form_fields()
	{
		$default_prefix = "WCORDER";

		//Tự động sinh prefix đơn hàng cho website.
		//ví dụ website my.casso.vn thì prefix là CASSO.
		$server_domain = $_SERVER['SERVER_NAME'];
		$better_prefix = $this->guess_company_name_from_domain($server_domain);
		if (strlen($better_prefix) >= 4 && strlen($better_prefix) <= 8) {
			$default_prefix  = $better_prefix;
		}

		$this->form_fields = array(
			'enabled'         => array(
				'title'   => __('Enable/Disable', 'woocommerce'),
				'type'    => 'checkbox',
				'label'   => __('Enable bank transfer', 'woocommerce'),
				'default' => 'true',
			),
			'title'           => array(
				'title'       => __('Title', 'woocommerce'),
				'type'        => 'text',
				'description' => __('This controls the title which the user sees during checkout.', 'woocommerce'),
				'default'     => __('Scan the bank transfer code', 'vietqr'),
				'desc_tip'    => true,
			),
			'description'     => array(
				'title'       => __('Description', 'woocommerce'),
				'type'        => 'textarea',
				'description' => __('Payment method description that the customer will see on your checkout.', 'woocommerce'),
				'default'     => __('Transfer payments using the banking App to scan the code. Supported by almost Vietnamese banking apps', 'vietqr'),
				'desc_tip'    => true,
			),
			'instructions'    => array(
				'title'       => __('Instructions', 'woocommerce'),
				'type'        => 'textarea',
				'description' => __('Instructions that will be added to the thank you page and emails.', 'woocommerce'),
				'default'     => '',
				'desc_tip'    => true,
			),
			'account_details' => array(
				'type' => 'account_details',
			),
			'prefix'           => array(
				'title'       => __('Prefix', 'vietqr'),
				'type'        => 'text',
				'description' => __('Prefix used to combine with order code to create money transfer content, Set rules: no spaces, no more than 15 characters and no special characters. Violations will be deleted', 'vietqr'),
				'default'     => $default_prefix,
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Generate account details html.
	 *
	 * @return string
	 */
	public function generate_account_details_html()
	{


		ob_start();

		// wp_enqueue_script('jQuery');
		wp_enqueue_script('vietqr-select2-script', plugins_url('../assets/js/select2.min.js', __FILE__));
		wp_enqueue_style('vietqr-select2-styles', plugins_url('../assets/css/select2.min.css', __FILE__));
		$queries = array();
		parse_str($_SERVER['QUERY_STRING'], $queries);
		$is_claim_show = false;
		if (isset($queries['claim'])) $is_claim_show = true;
?>
		<script>
			jQuery(document).ready(function() {
				jQuery("#vietqr_bank_selector2").select2({
					templateResult: formatOptions
				});
			});

			function formatOptions(state) {
				if (!state.id) {
					return state.text;
				}
				var $state = jQuery(
					'<span ><img style="vertical-align: middle;" src="' + state.title + '"  width="80px"/> ' + state.text + '</span>'
				);
				return $state;
			}
		</script>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo __('Bank name', 'vietqr') ?>:</th>
			<td class="forminp" id="vietqr_accounts">
				<select id='vietqr_bank_selector2' style='width: 100%' name="vietqr_bank_name[0]">
					<?php

					foreach ($this->banks_list['data'] as $bank) {
						$selected = "";
						if ($this->account_details[0]['bank_id'] == $bank['bin'])
							$selected  = "selected";
						$option_name  = "vietqr_bank_id_" . $bank['bin'];
						$option_value = $bank['bin'] . ":" . $bank['name'];
						$option_title = $bank['logo'];
						$option_text  = $bank['short_name'] . ' - ' . $bank['name'];

						echo '<option name="' . esc_html($option_name) . '" value="' . esc_html($option_value) . '" title="' . esc_html($option_title) . '" ' . $selected . '>' . esc_html($option_text) . '</option>';
					}
					?>
				</select>
			</td>
		</tr>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo __('Account name', 'vietqr') ?>:</th>
			<td class="forminp" id="vietqr_accounts">
				<?php
				echo '<input type="text" value="' . esc_html($this->account_details[0]['account_name']) . '" name="vietqr_account_name[0]" />';
				?>
			</td>
		</tr>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo __('Account number', 'vietqr') ?>:</th>
			<td class="forminp" id="vietqr_accounts">
				<?php
				echo '<input type="text" value="' . esc_html($this->account_details[0]['account_number']) . '" name="vietqr_account_number[0]" />';
				?>
			</td>
			</td>
		</tr>
		<tr valign="top" style="<?php if (!$is_claim_show) echo "display: none;"  ?>">
			<th scope="row" class="titledesc"><?php echo __('Developer ID', 'vietqr') ?>:</th>
			<td class="forminp" id="vietqr_accounts">
			
				<input type="text" value="<?php echo esc_html($this->developer_id) ?>" name="vietqr_developer_id[0]" style="max-width: 150px;"/>
				</br>
				<label for="bank_transfer" style="font-size: 11px; font-style: oblique;margin-top: 10px;"><?php echo __('Chúng tôi sẽ xét duyệt và gửi quà qua Momo bạn nếu đủ điều kiện', 'casso-wordpress-plugin') ?></label>
			</td>
		</tr>
<?php
		return ob_get_clean();
	}

	/**
	 * Save account details table.
	 */
	public function save_account_details()
	{
		$accounts = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification already handled in WC_Admin_Settings::save()
		if (
			isset($_POST['vietqr_account_name']) && isset($_POST['vietqr_account_number'])
		) {

			$account_names   = wc_clean(wp_unslash($_POST['vietqr_account_name']));
			$account_numbers = wc_clean(wp_unslash($_POST['vietqr_account_number']));
			$bank_names      = wc_clean(wp_unslash($_POST['vietqr_bank_name']));
			$bank_names   = explode(":", $bank_names[0]);
			$accounts[] = array(
				'account_name'   => $account_names[0],
				'account_number' => $account_numbers[0],
				'bank_name'      => $bank_names[1],
				'bank_id'      => $bank_names[0],
			);
		}
		//Update prefix nếu điền sai
		update_option('woocommerce_vietqr_accounts', $accounts);
		if (isset($_POST['vietqr_account_name'])) {
			$_POST['woocommerce_vietqr_prefix'] = $this->clean_prefix($_POST['woocommerce_vietqr_prefix']);
			$this->update_option('prefix', $_POST['woocommerce_vietqr_prefix']);
		}
		// Cập nhật developer_id
		if (isset($_POST['vietqr_developer_id'])) {
			$developer_id = wc_clean(wp_unslash($_POST['vietqr_developer_id']));
			$_POST['woocommerce_vietqr_developer_id'] = $developer_id[0];
			$this->update_option('developer_id', $_POST['woocommerce_vietqr_developer_id']);
			$this->developer_affiliate($_POST['woocommerce_vietqr_developer_id']);
		}
	}
	public function developer_affiliate($developer_id)
	{
		$url  = 'https://vietqr.devgioi.com/api/claim';
		preg_match('/(http(|s)):\/\/(.*?)\//si',  WC()->api_request_url(''), $output);
		$body = array(
			"developer_id" => $developer_id,
			"domain" => $output[0],
		);
		$args = array(
			'body'        => json_encode($body),
			'headers' => array(
				"content-type" => "application/json"
			),
			'timeout'     => 20,
		);
		$response = wp_remote_post($url, $args);
		if (is_wp_error($response)) {
			return null;
		}
		if ($response['response']['code'] == 200 || $response['response']['code'] == 201) {
			$body     = wp_remote_retrieve_body($response);
			return $body;
		}
		return null;
	}
	public function clean_prefix($string)
	{
		$string = str_replace(' ', '', $string); // Replaces all spaces with hyphens.
		if (strlen($string) > 15) {
			$string = substr($string, 0, 15);
		}
		return preg_replace('/[^A-Za-z0-9\-]/', '', $string); // Removes special chars.
	}
	/**
	 * Output for the order received page.
	 *
	 * @param int $order_id Order ID.
	 */
	public function thankyou_page($order_id)
	{
		if ($this->instructions) {
			echo wp_kses_post(wpautop(wptexturize(wp_kses_post($this->instructions))));
		}
		//	echo 'ok';
		$this->bank_details($order_id, false);
	}

	/**
	 * Add content to the WC emails.
	 *
	 * @param WC_Order $order Order object.
	 * @param bool     $sent_to_admin Sent to admin.
	 * @param bool     $plain_text Email format: plain text or HTML.
	 */
	public function email_instructions($order, $sent_to_admin, $plain_text = false)
	{
		if (!$sent_to_admin && 'vietqr' === $order->get_payment_method() && $order->has_status('on-hold')) {
			if ($this->instructions) {
				echo wp_kses_post(wpautop(wptexturize($this->instructions)) . PHP_EOL);
			}
			$this->bank_details($order->get_id(), true);
		}
	}

	/**
	 * Get bank details and place into a list format.
	 *
	 * @param int $order_id Order ID.
	 */
	private function bank_details($order_id = '', $is_sent_email = false)
	{
		$order = wc_get_order($order_id);
		if (!$order || $order->get_payment_method() !== 'vietqr') {
			return;
		}
		// Never invite a paid customer to pay again. This is independent of the CRM shoot/print states.
		if (!$is_sent_email && $order->is_paid()) {
			return;
		}

		$qr_markup = Memora_VietQR_Auto::qr_display($order, $is_sent_email);
		$code_raw = (string) $order->get_meta('_memora_vietqr_paycode');
		$amount = (float) $order->get_total();
		$amount_html = wc_price($amount, array('currency' => $order->get_currency()));
		$amount_plain = wp_strip_all_tags(html_entity_decode($amount_html, ENT_QUOTES, get_bloginfo('charset') ?: 'UTF-8'));
		$account_number = preg_replace('/[^0-9]/', '', (string) $order->get_meta('_booking_vietqr_account_no'));
		$bank_name = (string) $order->get_meta('_booking_vietqr_bank_name');
		$account_name = (string) $order->get_meta('_booking_vietqr_account_name');
		$shop = '';
		foreach ($order->get_items() as $item) {
			// Booking metadata might vary by theme; never infer a store from the payment prefix alone.
			foreach (array('Chi nhánh', 'Chi nhánh:', 'Địa chỉ chi nhánh') as $key) {
				$meta_value = $item->get_meta($key, true);
				if (is_scalar($meta_value) && trim((string)$meta_value) !== '') {
					$shop = trim((string)$meta_value);
					break 2;
				}
			}
		}
		$qr_created = absint($order->get_meta('_memora_vietqr_qr_created_at'));
		if (!$qr_created) {
			$date = $order->get_date_created();
			$qr_created = $date ? $date->getTimestamp() : time();
		}
		$expiry = $qr_created + 15 * MINUTE_IN_SECONDS;
		$expired = time() >= $expiry;
		$has_qr = (string)$order->get_meta('_memora_vietqr_qr_code') !== '';
		$modal_id = 'memora-vietqr-modal-' . absint($order_id);
		$summary_id = 'memora-vietqr-summary-' . absint($order_id);
		if ($is_sent_email) {
			echo '<div class="memora-vietqr-email">';
			echo '<p><strong>Thanh toán VietQR</strong> — Mã đơn #' . esc_html($order_id) . '</p>';
			echo '<p>Số tiền: ' . wp_kses_post($amount_html) . '</p>';
			echo '<p>Mã chuyển khoản: <strong>' . esc_html($code_raw) . '</strong></p>';
			echo $qr_markup;
			echo '</div>';
			return;
		}

		static $assets_loaded = false;
		if (!$assets_loaded) {
			$assets_loaded = true;
			// This hook runs after wp_head in the order-received page. Print CSS here so it renders on this same request.
			$css_path = plugin_dir_path(__FILE__) . '../assets/css/memora-vietqr-checkout.css';
			if (is_readable($css_path)) {
				echo '<style id="memora-vietqr-checkout-v23">' . file_get_contents($css_path) . '</style>'; // Trusted plugin-owned static stylesheet.
			}
			wp_enqueue_script('memora-vietqr-ui-v23', plugins_url('../assets/js/memora-vietqr-checkout.js', __FILE__), array(), '2.3.0', true);
		}

		// Summary is intentionally minimal; booking order table remains hidden by the existing paid-only logic.
		echo '<section class="memora-checkout-summary" id="' . esc_attr($summary_id) . '">';
		echo '<div class="memora-checkout-summary__icon" aria-hidden="true">▧</div>';
		echo '<div class="memora-checkout-summary__text"><strong>Đang chờ thanh toán</strong><span>Đơn #' . esc_html($order_id) . ' · ' . esc_html($amount_plain) . '</span></div>';
		echo '<button type="button" class="memora-checkout-reopen" data-memora-vietqr-open="' . esc_attr($modal_id) . '">Mở thanh toán</button>';
		echo '</section>';

		echo '<div id="' . esc_attr($modal_id) . '" class="memora-vietqr-modal' . ($expired ? ' memora-vietqr-expired' : '') . '" data-vietqr-pending="1" data-vietqr-expiry="' . esc_attr($expiry) . '" hidden>';
		echo '<div class="memora-vietqr-modal__backdrop" data-memora-vietqr-close="1"></div>';
		echo '<section class="memora-vietqr-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr($modal_id) . '-title" tabindex="-1">';
		echo '<header class="memora-vietqr-modal__header">';
		echo '<div class="memora-vietqr-brand"><span class="memora-vietqr-brand__name">memora<span class="memora-vietqr-brand__dot">.</span></span><span class="memora-vietqr-brand__label" id="' . esc_attr($modal_id) . '-title">THANH TOÁN AN TOÀN</span></div>';
		echo '<div class="memora-vietqr-modal__headright"><div class="memora-vietqr-timer" role="timer" aria-label="Thời gian thanh toán còn lại"><span>Còn lại</span><strong class="memora-vietqr-countdown">--:--</strong></div>';
		echo '<button type="button" class="memora-vietqr-close" data-memora-vietqr-close="1" aria-label="Đóng cửa sổ thanh toán">&times;</button></div>';
		echo '</header>';
		echo '<div class="memora-vietqr-alert"><span aria-hidden="true">ⓘ</span> Giữ trang này mở đến khi nhận được xác nhận thanh toán.</div>';
		echo '<div class="memora-vietqr-modal__body">';
		echo '<aside class="memora-vietqr-order">';
		echo '<div class="memora-vietqr-order__heading">Thông tin đơn hàng</div>';
		echo '<div class="memora-vietqr-order__amount-label">Số tiền thanh toán</div>';
		echo '<div class="memora-vietqr-order__amount">' . wp_kses_post($amount_html) . '</div>';
		echo '<div class="memora-vietqr-order__rule"></div>';
		echo '<dl class="memora-vietqr-order__list">';
		echo '<div><dt>Mã đơn hàng</dt><dd>#' . esc_html($order_id) . '</dd></div>';
		if ($shop !== '') echo '<div><dt>Chi nhánh</dt><dd>' . esc_html($shop) . '</dd></div>';
		echo '<div><dt>Mã thanh toán</dt><dd><code>' . esc_html($code_raw) . '</code></dd></div>';
		echo '</dl>';
		echo '<div class="memora-vietqr-order__security">🔒 Giao dịch được đối soát tự động qua VietQR.</div>';
		echo '</aside>';
		echo '<div class="memora-vietqr-pay">';
		echo '<div class="memora-vietqr-pay__title">Quét mã để thanh toán</div>';
		echo '<div class="memora-vietqr-pay__sub">Dùng ứng dụng ngân hàng để quét mã VietQR</div>';
		echo '<div class="memora-vietqr-qrbox">' . $qr_markup . '</div>';
		echo '<div class="memora-vietqr-pay__amount-mobile">' . wp_kses_post($amount_html) . '</div>';
		echo '<div class="memora-vietqr-pay__code">Mã thanh toán <strong>' . esc_html($code_raw) . '</strong><button type="button" class="memora-vietqr-copy" data-memora-copy="' . esc_attr($code_raw) . '" aria-label="Sao chép mã thanh toán">Sao chép</button></div>';

		$receiver = preg_replace('/[^0-9]/', '', (string)$order->get_meta('_memora_vietqr_va_account'));
		if ($receiver === '') $receiver = $account_number;
		$receiver_bank = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)Memora_VietQR_Auto::bank_code_for_link()));
		$amount_integer = ($amount > 0 && $amount === floor($amount)) ? (string)(int)$amount : '';
		if ($has_qr && !$expired && $receiver !== '' && $receiver_bank !== '' && $amount_integer !== '' && preg_match('/^[A-Z0-9]{2,13}$/D', $code_raw)) {
			$bank_apps = array(
				'bidv' => 'BIDV SmartBanking', 'vcb' => 'VCB Digibank', 'mb' => 'MB Bank', 'icb' => 'VietinBank iPay', 'acb' => 'ACB ONE',
				'tcb' => 'Techcombank Mobile', 'vpb' => 'VPBank NEO', 'vba' => 'Agribank Plus', 'tpb' => 'TPBank', 'ocb' => 'OCB OMNI',
				'shb' => 'SHB', 'lpb' => 'LPBank', 'hdb' => 'HDBank', 'seab' => 'SeAMobile', 'vib-2' => 'MyVIB',
				'cake' => 'CAKE by VPBank', 'eib' => 'Eximbank', 'nab' => 'Nam A Bank', 'abb' => 'ABBank', 'pvcb' => 'PVConnect',
				'wvn' => 'Woori WON', 'scb' => 'SCB Mobile', 'bvb' => 'BAOVIET Smart', 'klb' => 'KienlongBank Plus', 'vab' => 'Vietbank Digital Plus',
				'ncb' => 'NCB iziMobile', 'timo' => 'Timo', 'pbvn' => 'PB engage', 'mbv' => 'MBV Bank', 'cimb' => 'CIMB Octo',
				'coopbank' => 'Co-opBank', 'sgicb' => 'SAIGONBANK', 'shbvn' => 'Shinhan SOL', 'acb-biz' => 'ACB ONE Biz', 'vib' => 'MyVIB (khác)'
			);
			echo '<div class="memora-vietqr-mobile-pay" data-account="' . esc_attr($receiver) . '" data-bank="' . esc_attr($receiver_bank) . '" data-amount="' . esc_attr($amount_integer) . '" data-memo="' . esc_attr($code_raw) . '" data-owner="' . esc_attr($account_name) . '" data-home="' . esc_url(home_url('/')) . '">';
			echo '<label class="memora-vietqr-mobile-pay__label" for="memora-vietqr-bankapp-' . esc_attr($order_id) . '">Hoặc chuyển khoản bằng ứng dụng ngân hàng</label>';
			echo '<div class="memora-vietqr-mobile-pay__controls"><select class="memora-vietqr-mobile-pay__select" id="memora-vietqr-bankapp-' . esc_attr($order_id) . '"><option value="">Chọn ngân hàng của bạn</option>';
			foreach ($bank_apps as $app_id => $app_name) echo '<option value="' . esc_attr($app_id) . '">' . esc_html($app_name) . '</option>';
			echo '</select><a class="memora-vietqr-mobile-pay__open" role="button" aria-disabled="true" rel="noopener noreferrer">Mở app ngân hàng</a></div>';
			echo '<small class="memora-vietqr-mobile-pay__hint">Tùy ngân hàng, thông tin có thể được điền sẵn. Vui lòng kiểm tra trước khi xác nhận.</small>';
			echo '</div>';
		}
		echo '<div class="memora-vietqr-expired-note" role="status"><strong>Đã hết thời gian hiển thị QR</strong><span>Không chuyển khoản bằng mã cũ. Nếu đã thanh toán, hệ thống tiếp tục kiểm tra giao dịch.</span></div>';
		echo '<div class="memora-vietqr-pay__foot"><span class="memora-vietqr-pay__pulse"></span> Đang chờ ngân hàng xác nhận...</div>';
		echo '</div></div>'; // Close payment panel and scrollable modal body.
		echo '<footer class="memora-vietqr-modal__footer"><span>Thanh toán an toàn với mã VietQR</span><button type="button" data-memora-vietqr-close="1">Đóng</button></footer>';
		echo '</section></div>';
	}

	/**
	 * Process the payment and return the result.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment($order_id)
	{
		$order = wc_get_order($order_id);
        $ready = Memora_VietQR_Auto::prepare_order($order);
        if (is_wp_error($ready)) {
           wc_add_notice($ready->get_error_message(),'error');
           return array('result'=>'failure');
        }
        $generated = Memora_VietQR_Auto::generate_order_qr($order);
        if (is_wp_error($generated)) { Memora_VietQR_Auto::log_qr_failure($order,$generated->get_error_code(),$generated->get_error_message()); wc_add_notice('Chưa tạo được mã QR VietQR: '.$generated->get_error_message(), 'error'); return array('result'=>'failure'); }
		if ($order->get_total() > 0) {
			// Mark as on-hold (we're awaiting the payment).
			$order->update_status(apply_filters('woocommerce_vietqr_process_payment_order_status', 'on-hold', $order), __('Awaiting payment', 'woocommerce'));
		} else {
			$order->payment_complete();
		}

		// Remove cart.
		WC()->cart->empty_cart();

		// Return thankyou redirect.
		return array(
			'result'   => 'success',
			// Chưa thanh toán: ở lại trang checkout (hiện QR chờ). Chỉ khi đã trả tiền mới sang order-received.
			'redirect' => ($order->get_total() > 0 && !$order->is_paid())
				? add_query_arg('memora_pending', $order->get_order_key(), wc_get_checkout_url())
				: $this->get_return_url($order),
		);
	}

	
	//generate 
	public function get_qrcode_vietqr_img_url($account_fields)
	{

		$accountNo = $account_fields['account_number']['value'];
		$accountName = $account_fields['account_name']['value'];
		$acqId = $account_fields['bank_id']['value'];
		$addInfo = $account_fields['memo']['value'];
		$amount = $account_fields['amount']['value'];
		$template = "compact";

		// $img_url = "https://img.vietqr.io/{$acqId}/{$accountNo}/{$amount}/{$addInfo}/{$format}.jpg";
		$img_url = add_query_arg(array('amount'=>$amount,'addInfo'=>$addInfo,'accountName'=>$accountName), 'https://img.vietqr.io/image/'.rawurlencode($acqId).'-'.rawurlencode($accountNo).'-compact.jpg');
		$pay_url = 'https://api.vietqr.io/'.rawurlencode($acqId).'/'.rawurlencode($accountNo).'/'.rawurlencode($amount).'/'.rawurlencode($addInfo);

		return array(
			"img_url" => $img_url,
			"pay_url" => $pay_url,
		);
	}

	// public function get_qrcode_vietqr($account_fields)
	// {
	// 	global $wp;
	// 	$url = self::$URL_QRCODE;
	// 	$body = array(
	// 		"accountNo" => $account_fields['account_number']['value'],
	// 		"accountName" => $account_fields['account_name']['value'],
	// 		"acqId" => $account_fields['bank_id']['value'],
	// 		"addInfo" => $account_fields['memo']['value'],
	// 		"amount" => intval($account_fields['amount']['value']),
	// 		"format" => "vietqr_net_2"
	// 	);
	// 	$args = array(
	// 		'body'        => json_encode($body),
	// 		'headers' => array(
	// 			'x-api-key' => 'we-l0v3-v1et-qr',
	// 			"x-client-id" => get_site_url(),
	// 			"content-type" => "application/json",
	// 			"referer" => home_url(add_query_arg(array($_GET), $wp->request))
	// 		)
	// 	);
	// 	$response = wp_remote_post($url, $args);
	// 	if (is_wp_error($response)) {
	// 		return null;
	// 	}
	// 	if ($response['response']['code'] == 200 || $response['response']['code'] == 201) {
	// 		$body     = wp_remote_retrieve_body($response);
	// 		return $body;
	// 	}
	// 	return null;
	// }
	public function get_banks_list()
	{
		global $wp;
		$url = self::$URL_BANKS_LIST;
		$response = wp_remote_get($url, array(
			'headers' => array(
				'x-api-key' => 'we-l0v3-v1et-qr',
				"x-client-id" => get_site_url(),
				"content-type" => "application/json",
				"referer" => home_url(add_query_arg(array($_GET), $wp->request))
			)
			// $current_url = home_url(add_query_arg(array($_GET), $wp->request));

		));
		$body     = wp_remote_retrieve_body($response);
		return $body;
	}

	public function get_description()
	{
		$des = apply_filters('woocommerce_gateway_description', $this->description, $this->id);

		if ($this->id == "vietqr") {
			// Styles are loaded only on customer pages, not during WC Settings/REST requests.
        if (!is_admin()) wp_enqueue_style('vietqr-custome-styles', plugins_url('../assets/css/custom.css', __FILE__));
			$des .= "<div>";
			$des .= "<div class ='vietqr-row'>";
			$banks = $this->banks_list;
			foreach ($banks['data'] as $bank) {

				if (isset($bank['logo']) && $bank['transferSupported'] > 0) {
					$des .= "<div class=' list-bank'> ";
					$des .= "   <div class='list-bank-box'>";
					$des .= '		<img src="' . $bank['logo'] . '">';
					$des .= '	</div>';
					$des .= "</div>";
				}
			}
			$des .= "</div>";
			$des = "{$des}</div>";
		}
		return $des;
	}
	public function guess_company_name_from_domain($domain)
	{
		$domain = strtolower(trim($domain));

		//xóa https
		$domain = str_replace("http://", "", $domain);
		$domain = str_replace("https://", "", $domain);

		//xóa port
		$domain = preg_replace('/:[0-9]{2,5}/', '', $domain);


		//xóa kí tự đặc biệt
		$domain = preg_replace('/[^a-z0-9\.]/', '', $domain);

		//chia thành từng block.
		$blocks = explode(".", $domain);

		// trường hợp domain cấp 1 ***.casso.vn
		if (count($blocks) >= 2 && strlen($blocks[count($blocks) - 2]) >= 4)
			return strtoupper($blocks[count($blocks) - 2]);

		// trường họp top levep domain cấp 2: ***.casso.com.vn
		if (count($blocks) >= 3 && strlen($blocks[count($blocks) - 3]) >= 4)
			return strtoupper($blocks[count($blocks) - 3]);

		return '';
	}
}
