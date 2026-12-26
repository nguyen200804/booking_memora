<?php
if (!defined('ABSPATH')) exit;
final class Memora_VietQR_Auto {
 const OPT='memora_vietqr_auto_settings';
 const TABLE='memora_vietqr_transactions';
 static function opts(){return (array)get_option(self::OPT,array());}
 static function activate(){global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';$table=$wpdb->prefix.self::TABLE;$charset=$wpdb->get_charset_collate();dbDelta("CREATE TABLE $table (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 tx_key varchar(80) NOT NULL,
 order_id bigint(20) unsigned NOT NULL DEFAULT 0,
 store_code varchar(32) NOT NULL DEFAULT '',
 amount decimal(18,2) NOT NULL DEFAULT 0,
 account_mask varchar(32) NOT NULL DEFAULT '',
 status varchar(30) NOT NULL DEFAULT '',
 reason varchar(220) NOT NULL DEFAULT '',
 created_at datetime NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY tx_key (tx_key),
 KEY order_id (order_id)
 ) $charset;");}
 static function init(){
  add_action('rest_api_init',function(){register_rest_route('memora-vietqr/v1','/bank/api/transaction-sync',array('methods'=>'POST','callback'=>array(__CLASS__,'webhook'),'permission_callback'=>'__return_true'));register_rest_route('memora-vietqr/v1','/api/token_generate',array('methods'=>'POST','callback'=>array(__CLASS__,'token_endpoint'),'permission_callback'=>'__return_true'));});
  add_action('admin_menu',function(){add_submenu_page('woocommerce','VietQR đối soát','VietQR đối soát','manage_woocommerce','memora-vietqr-auto',array(__CLASS__,'admin_page'));});
  add_action('admin_init',array(__CLASS__,'save_settings'));
  add_filter('woocommerce_vietqr_account_fields',array(__CLASS__,'order_fields'),99,2);
  add_action('woocommerce_thankyou_vietqr',array(__CLASS__,'sync_gateway'),9,1);
  add_action('woocommerce_view_order',array(__CLASS__,'sync_gateway'),9,1);
  add_action('woocommerce_email_before_order_table',function($order){if($order instanceof WC_Order) self::sync_gateway($order->get_id());},9);
  add_action('woocommerce_admin_order_data_after_billing_address',array(__CLASS__,'order_admin_box'));
  add_action('woocommerce_thankyou',array(__CLASS__,'hide_pending_order_details'),1,1);

  add_action('rest_api_init',function(){register_rest_route('memora-vietqr/v1','/order-status/(?P<id>\d+)',array('methods'=>'GET','callback'=>array(__CLASS__,'public_order_status'),'permission_callback'=>'__return_true'));});
 }
 static function normalize($v){return preg_replace('/[^A-Z0-9]/','',strtoupper((string)$v));}
 static function prefix($v){return preg_replace('/[^A-Z0-9]/','',strtoupper((string)$v));}
 static function account($v){return preg_replace('/[^0-9A-Za-z]/','',strtoupper((string)$v));}
 /** Allow bank/VietQR descriptors around a complete, unique order code.
  * Never accept a partial code, or a code embedded inside another alphanumeric ID.
  */
 static function memo_has_code($memo,$code){
  $memo=strtoupper(remove_accents((string)$memo));
  $code=self::normalize($code);
  if(!$code || strlen($code)<2) return false;
  // Separate natural-language words, but allow common bank glue such as IBFTCODE.
  // Only allow a known transfer prefix before a code that ends the alphanumeric run.
  $compact=self::normalize($memo);
  if($compact===$code) return true;
  $runs=preg_split('/[^A-Z0-9]+/',$memo,-1,PREG_SPLIT_NO_EMPTY);
  foreach($runs as $run){
   if($run===$code) return true;
   foreach(array('IBFT','FT','CK','TT','PAY','VQR','VIETQR','MBVCB','NAPAS') as $prefix){
    if($run===$prefix.$code) return true;
   }
  }
  return false;
 }
 static function safe_memo_diagnostic($memo,$code){
  // Do not persist full raw bank memo in notes, even though generated QR content is usually public.
  $normalized=self::normalize($memo);
  return 'expected='.self::normalize($code).', returned_length='.strlen($normalized).', returned_sha256_12='.substr(hash('sha256',$normalized),0,12).', code_present='.(strpos($normalized,self::normalize($code))!==false?'yes':'no');
 }

 static function branch_id($order){$id=absint($order->get_meta('_booking_dia_chi_id'));if(!$id){$room=absint($order->get_meta('_booking_phong_id'));if($room && function_exists('memora_get_location_id_from_room')) $id=absint(memora_get_location_id_from_room($room));}return $id;}
 static function raw_config($order){
  $bid=self::branch_id($order);
  $cfg=function_exists('memora_get_vietqr_config') ? memora_get_vietqr_config($bid,$order) : array();
  if (!is_array($cfg)) $cfg=array();
  if (!$cfg) {
   $accs=(array)get_option('woocommerce_vietqr_accounts',array());$acc=isset($accs[0])?(array)$accs[0]:array();
   $settings=(array)get_option('woocommerce_vietqr_settings',array());
   $cfg=array('bank_id'=>$acc['bank_id']??'','bank_name'=>$acc['bank_name']??'','account_number'=>$acc['account_number']??'','account_name'=>$acc['account_name']??'','prefix'=>$settings['prefix']??'MEMORA');
  }
  // Use branch's own prefix even if bank account is shared with another branch.
  if($bid && get_term_meta($bid,'_memora_vietqr_prefix',true)) $cfg['prefix']=get_term_meta($bid,'_memora_vietqr_prefix',true);
  return $cfg;
 }
 static function prepare_order($order){
  if(!$order || !$order instanceof WC_Order || $order->get_payment_method()!=='vietqr') return new WP_Error('not_vietqr','Đơn hàng không sử dụng VietQR.');
  if($order->get_meta('_memora_vietqr_paycode')) return true;
  $bid=self::branch_id($order);$cfg=self::raw_config($order);
  $prefix=self::prefix($cfg['prefix']??'');$acc=self::account($cfg['account_number']??'');$bin=preg_replace('/\D/','',(string)($cfg['bank_id']??''));
  if(!$prefix || strlen($prefix)>20 || strlen($prefix.strval($order->get_id()))>26 || !$acc || strlen($bin)!==6) return new WP_Error('bad_cfg','Thiếu cấu hình ngân hàng hoặc mã cửa hàng VietQR.');
  $opts=self::opts();
  if($bid && empty($opts['allow_ambiguous_prefix'])){
    $terms=get_terms(array('taxonomy'=>'dia-chi','hide_empty'=>false,'fields'=>'ids'));
    if(!is_wp_error($terms)) foreach($terms as $other){if((int)$other===$bid)continue;
      $p=self::prefix(get_term_meta($other,'_memora_vietqr_prefix',true));
      if($p===$prefix) return new WP_Error('prefix_duplicate','Hai cửa hàng có mã chuyển khoản trùng nhau. Vui lòng đặt mã riêng cho từng cửa hàng.');
    }
  }
  // Fail closed when a booking belongs to a branch but its unique store prefix is not configured.
  if($bid && !self::prefix(get_term_meta($bid,'_memora_vietqr_prefix',true))) return new WP_Error('branch_prefix_missing','Cửa hàng chưa được thiết lập mã chuyển khoản riêng.');
  $code=$prefix.$order->get_id();
  $order->update_meta_data('_memora_vietqr_paycode',$code);
  $order->update_meta_data('_memora_vietqr_branch_id',$bid);
  $order->update_meta_data('_booking_vietqr_bank_id',$bin);
  $order->update_meta_data('_booking_vietqr_bank_name',sanitize_text_field($cfg['bank_name']??''));
  $order->update_meta_data('_booking_vietqr_account_no',$acc);
  $order->update_meta_data('_booking_vietqr_account_name',sanitize_text_field($cfg['account_name']??''));
  $order->update_meta_data('_booking_vietqr_prefix',$prefix);
  $order->save(); return true;
 }
 static function order_fields($fields,$id){$order=wc_get_order($id);if(!$order || $order->get_payment_method()!=='vietqr')return $fields;
  // Legacy orders may have snapshots, never overwrite them with a different current branch.
  $code=(string)$order->get_meta('_memora_vietqr_paycode');
  $acc=self::account($order->get_meta('_booking_vietqr_account_no'));
  if(!$code || !$acc){$ok=self::prepare_order($order);if(is_wp_error($ok))return $fields;$code=(string)$order->get_meta('_memora_vietqr_paycode');$acc=self::account($order->get_meta('_booking_vietqr_account_no'));}
  foreach(array('bank_id'=>'_booking_vietqr_bank_id','bank_name'=>'_booking_vietqr_bank_name','account_number'=>'_booking_vietqr_account_no','account_name'=>'_booking_vietqr_account_name') as $k=>$meta){if(isset($fields[$k]))$fields[$k]['value']=$order->get_meta($meta);}
  if(isset($fields['memo']))$fields['memo']['value']=$code;
  return $fields;
 }
 static function sync_gateway($id){$order=wc_get_order($id);if(!$order || $order->get_payment_method()!=='vietqr')return;
  if(!$order->get_meta('_memora_vietqr_paycode'))return;
  $gateways=WC()->payment_gateways()->payment_gateways();if(empty($gateways['vietqr']))return;
  $gateway=$gateways['vietqr'];$gateway->prefix=(string)$order->get_meta('_booking_vietqr_prefix');
  $gateway->account_details=array(array('bank_id'=>$order->get_meta('_booking_vietqr_bank_id'),'bank_name'=>$order->get_meta('_booking_vietqr_bank_name'),'account_number'=>$order->get_meta('_booking_vietqr_account_no'),'account_name'=>$order->get_meta('_booking_vietqr_account_name')));
 }
 /** Hide WooCommerce order-detail table until a verified payment is complete.
  * This also works with the Memora theme which calls woocommerce_thankyou directly.
  */
 static function hide_pending_order_details($order_id){
  $order=wc_get_order(absint($order_id));
  if($order instanceof WC_Order && $order->get_payment_method()==='vietqr' && !$order->is_paid()){
   remove_action('woocommerce_thankyou','woocommerce_order_details_table',10);
  }
 }
 static function public_order_status($request){
  $order=wc_get_order(absint($request['id']));
  $key=(string)$request->get_param('key');
  if(!$order || !$key || !hash_equals((string)$order->get_order_key(),$key) || $order->get_payment_method()!=='vietqr')return new WP_Error('not_found','Not found',array('status'=>404));
  nocache_headers();
  return rest_ensure_response(array('paid'=>$order->is_paid(),'status'=>$order->get_status(),'redirect'=>$order->is_paid()?esc_url_raw($order->get_checkout_order_received_url()):'','expires_at'=>absint($order->get_meta('_memora_vietqr_qr_created_at')) ? absint($order->get_meta('_memora_vietqr_qr_created_at'))+900 : 0));
 }
 static function maybe_retry_qr($order){
  if(!$order || $order->get_payment_method()!=='vietqr'||$order->is_paid()||$order->get_meta('_memora_vietqr_qr_code'))return;
  if((int)$order->get_meta('_memora_vietqr_qr_last_attempt')>time()-75)return;
  $order->update_meta_data('_memora_vietqr_qr_last_attempt',time());$order->save();
  $prepared=self::prepare_order($order);
  $result=is_wp_error($prepared)?$prepared:self::generate_order_qr($order);
  if(is_wp_error($result))self::log_qr_failure($order,$result->get_error_code(),$result->get_error_message());
 }
 static function log_qr_failure($order,$reason,$message){
  $reason=sanitize_key($reason);$message=mb_substr(sanitize_text_field($message),0,240);
  $prev=(string)$order->get_meta('_memora_vietqr_last_qr_error');
  $order->update_meta_data('_memora_vietqr_last_qr_error',$reason.': '.$message);
  $order->save();
  if($prev!==$reason.': '.$message)$order->add_order_note('VietQR QR generation failed: '.$reason.' - '.$message);
 }
 static function qr_display($order,$in_email=false){
  if(!$order || $order->get_payment_method()!=='vietqr')return '';
  if(!$in_email)self::maybe_retry_qr($order);
  $payload=(string)$order->get_meta('_memora_vietqr_qr_code');
  $link=(string)$order->get_meta('_memora_vietqr_qr_link');
  // The 15-minute window governs display only. It cannot invalidate a bank QR
  // already saved or scanned, so valid late callbacks must still be reconciled.
  if(!$in_email && $payload!==''){
   $created=absint($order->get_meta('_memora_vietqr_qr_created_at'));
   if(!$created){$date=$order->get_date_created();$created=$date?$date->getTimestamp():time();}
   if(time()>=$created+900){
    $html='<div class="memora-vietqr-expiry-server" role="status">Mã QR đã hết 15 phút hiển thị. Nếu đã chuyển khoản, hệ thống vẫn kiểm tra xác nhận từ ngân hàng.</div>';
    $html.='<div class="memora-vietqr-status" data-url="'.esc_url(rest_url('memora-vietqr/v1/order-status/'.$order->get_id())).'" data-key="'.esc_attr($order->get_order_key()).'"></div>';
    wp_enqueue_script('memora-vietqr-check',plugins_url('../assets/js/memora-payment.js',__FILE__),array(),'2.3.0',true);
    return $html;
   }
  }
  if($payload===''){
   $last=(string)$order->get_meta('_memora_vietqr_last_qr_error');
   $html='<div class="memora-vietqr-error" style="text-align:center;color:#9a3412">Chưa tạo được mã VietQR chính thức. Vui lòng tải lại trang sau ít phút hoặc liên hệ cửa hàng. Không chuyển khoản khi chưa có mã QR.</div>';
   if(current_user_can('manage_woocommerce') && $last)$html.='<small style="display:block;color:#666">Chẩn đoán quản trị: '.esc_html($last).'</small>';
   return $html;
  }
  $html='<div class="memora-vietqr-payment" style="text-align:center;margin:20px auto;max-width:440px"><h3>Quét mã VietQR để thanh toán</h3>';
  if(!$in_email){
   $html.='<div class="memora-vietqr-code" data-qr="'.esc_attr($payload).'" style="max-width:300px;margin:10px auto;min-height:240px"></div>';
  } else $html.='<p>Vui lòng mở liên kết VietQR bên dưới để xem mã thanh toán.</p>';
  $html.='<p><strong>'.wp_kses_post(wc_price($order->get_total(),array('currency'=>$order->get_currency()))).'</strong><br>Mã thanh toán: <strong>'.esc_html($order->get_meta('_memora_vietqr_paycode')).'</strong></p>';
  if($link)$html.='<p><a href="'.esc_url($link).'" target="_blank" rel="noopener noreferrer">Xem mã QR trên VietQR</a></p>';
  if(!$in_email && !$order->is_paid()){
    $html.='<p class="memora-vietqr-wait" aria-live="polite">Đang chờ ngân hàng xác nhận thanh toán...</p>';
    $html.='<div class="memora-vietqr-status" data-url="'.esc_url(rest_url('memora-vietqr/v1/order-status/'.$order->get_id())).'" data-key="'.esc_attr($order->get_order_key()).'"></div>';
    wp_enqueue_script('memora-vietqr-qr',plugins_url('../assets/js/memora-qr.js',__FILE__),array(),'2.3.0',true);
    wp_enqueue_script('memora-vietqr-check',plugins_url('../assets/js/memora-payment.js',__FILE__),array('memora-vietqr-qr'),'2.3.0',true);
  }
  return $html.'</div>';
 }
 static function b64u($bytes){return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');}
 static function unb64u($v){return base64_decode(strtr($v,'-_','+/'),true);}
 static function jwt_issue(){
  $o=self::opts();$secret=(string)($o['jwt_secret']??''); if(strlen($secret)<32)return '';
  $head=self::b64u(wp_json_encode(array('alg'=>'HS256','typ'=>'JWT')));
  $body=self::b64u(wp_json_encode(array('iat'=>time(),'exp'=>time()+300,'iss'=>home_url('/'),'aud'=>'vietqr-callback')));
  $parts=$head.'.'.$body;return $parts.'.'.self::b64u(hash_hmac('sha256',$parts,$secret,true));
 }
 static function jwt_verify($jwt){
  $s=(string)(self::opts()['jwt_secret']??'');$parts=explode('.',$jwt);if(strlen($s)<32||count($parts)!==3)return false;
  $h=json_decode(self::unb64u($parts[0]),true);$p=json_decode(self::unb64u($parts[1]),true);
  if(!is_array($h)||($h['alg']??'')!=='HS256'||!is_array($p)||($p['aud']??'')!=='vietqr-callback'||($p['iss']??'')!==home_url('/')||empty($p['exp'])||$p['exp']<time()||($p['iat']??0)>time()+60)return false;
  return hash_equals(self::b64u(hash_hmac('sha256',$parts[0].'.'.$parts[1],$s,true)),$parts[2]);
 }
 static function token_endpoint($request){
  $o=self::opts();$auth=(string)$request->get_header('authorization');
  if(stripos($auth,'Basic ')!==0)return new WP_Error('unauthorized','Basic authentication required',array('status'=>401));
  $decoded=base64_decode(trim(substr($auth,6)),true);if($decoded===false||strpos($decoded,':')===false)return new WP_Error('unauthorized','Invalid credentials',array('status'=>401));
  list($u,$p)=explode(':',$decoded,2);
  if(empty($o['callback_user'])||empty($o['callback_pass'])||!hash_equals((string)$o['callback_user'],$u)||!hash_equals((string)$o['callback_pass'],$p))return new WP_Error('unauthorized','Invalid credentials',array('status'=>401));
  $jwt=self::jwt_issue();if(!$jwt)return new WP_Error('not_configured','Callback JWT secret not configured',array('status'=>503));
  return rest_ensure_response(array('access_token'=>$jwt,'token_type'=>'Bearer','expires_in'=>300));
 }
 static function bank_code_for_link(){return strtoupper(preg_replace('/[^A-Za-z0-9]/','',(string)(self::opts()['bank_code']??'')));}
 static function api_token(){
  $o=self::opts();if(empty($o['api_user'])||empty($o['api_pass']))return new WP_Error('missing_credentials','Chưa nhập tài khoản API VietQR.');
  $host=(!empty($o['environment'])&&$o['environment']==='prod')?'https://api.vietqr.org':'https://dev.vietqr.org';
  $res=wp_remote_post($host.'/vqr/api/token_generate',array('timeout'=>18,'headers'=>array('Authorization'=>'Basic '.base64_encode($o['api_user'].':'.$o['api_pass']),'Content-Type'=>'application/json')));
  if(is_wp_error($res))return new WP_Error('vietqr_connection','Không kết nối được VietQR Get Token.');
  $data=json_decode(wp_remote_retrieve_body($res),true);
  if(wp_remote_retrieve_response_code($res)!==200||empty($data['access_token']))return new WP_Error('vietqr_credentials','VietQR Get Token HTTP '.(int)wp_remote_retrieve_response_code($res).'; kiểm tra tài khoản và môi trường API.');
  return (string)$data['access_token'];
 }
 /**
  * Verify VietQR Generate response without accepting an unverified QR.
  * VietQR may assign a virtual account (vaAccount) on MB/BIDV.
  * Return a field-only diagnostic: never persist an unmasked bank account or QR payload in logs.
  */
 static function validate_generate_response($data,$expected){
  if(!is_array($data))return new WP_Error('vietqr_mismatch','Phản hồi VietQR không phải JSON object.');
  $problems=array();
  foreach(array('orderId','content','amount','bankAccount') as $field){
   if(!isset($data[$field]) || (string)$data[$field]==='')$problems[]=$field.'(thiếu)';
  }
  if($problems)return new WP_Error('vietqr_mismatch','Generate QR thiếu trường: '.implode(', ',$problems));
  $order_id=self::normalize($data['orderId']);
  if($order_id!==$expected['code'])$problems[]='orderId';
  if(!self::memo_has_code($data['content'],$expected['code']))$problems[]='content ['.self::safe_memo_diagnostic($data['content'],$expected['code']).']';
  if(!is_numeric($data['amount']) || (float)$data['amount']!==(float)$expected['amount'])$problems[]='amount';
  if(!empty($data['bankCode']) && self::normalize($data['bankCode'])!==self::normalize($expected['bank']))$problems[]='bankCode';
  $reported=self::account($data['bankAccount']);
  $va=self::account($data['vaAccount']??'');
  $payload=(string)($data['qrCode']??'');
  // Permit a returned virtual account only if VietQR explicitly supplies vaAccount,
  // and that account is actually present in the QR payload generated by VietQR.
  if($va!=='' && ($reported===$expected['account'] || $reported===$va)){
   if(strpos($payload,$va)===false)$problems[]='vaAccount/qrCode';
  } elseif($reported!==$expected['account']){
   $problems[]='bankAccount';
  }
  if($problems)return new WP_Error('vietqr_mismatch','Generate QR không khớp trường: '.implode(', ',array_unique($problems)));
  return array('settlement_account'=>$expected['account'],'virtual_account'=>$va);
 }
 static function generate_order_qr($order){
  if(!$order||$order->get_payment_method()!=='vietqr')return new WP_Error('bad_order','Sai phương thức thanh toán');
  $code=(string)$order->get_meta('_memora_vietqr_paycode');if(!preg_match('/^[A-Z0-9]{2,26}$/',$code))return new WP_Error('bad_code','Mã đơn VietQR không hợp lệ');
  if($order->get_meta('_memora_vietqr_qr_code'))return true;
  $o=self::opts();
  $bank=strtoupper(preg_replace('/[^A-Za-z0-9]/','',(string)($o['bank_code']??'')));
  // VietQR bankCode is the textual bank code (e.g. BIDV), not the six-digit BIN saved by Casso.
  $account=self::account($order->get_meta('_booking_vietqr_account_no'));
  $name=remove_accents((string)$order->get_meta('_booking_vietqr_account_name'));
  $name=trim(preg_replace('/[^A-Za-z ]/','',strtoupper($name)));
  $amount=(float)$order->get_total();
  if($order->get_currency()!=='VND'||$amount<=0||$amount!=floor($amount)||!$bank||!$account||!$name)return new WP_Error('invalid_qr_data','Thiếu mã ngân hàng, số tài khoản hoặc tên chủ TK; đơn phải dùng VND nguyên số');
  $token=self::api_token();if(is_wp_error($token))return $token;
  $host=(!empty($o['environment'])&&$o['environment']==='prod')?'https://api.vietqr.org':'https://dev.vietqr.org';
  $body=array('bankCode'=>$bank,'bankAccount'=>$account,'userBankName'=>$name,'content'=>$code,'qrType'=>0,'amount'=>(int)$amount,'orderId'=>$code,'transType'=>'C');
  $res=wp_remote_post($host.'/vqr/api/qr/generate-customer',array('timeout'=>25,'headers'=>array('Content-Type'=>'application/json','Authorization'=>'Bearer '.$token),'body'=>wp_json_encode($body)));
  if(is_wp_error($res))return new WP_Error('vietqr_unreachable','Không kết nối được API tạo QR VietQR');
  $http=wp_remote_retrieve_response_code($res);$data=json_decode(wp_remote_retrieve_body($res),true);
  if($http!==200 || !is_array($data) || ($data['status']??'')==='FAILED'){
    $err=is_array($data)?(string)($data['message']??$data['errorReason']??'unknown'): 'invalid response';
    return new WP_Error('vietqr_api_error','Generate QR HTTP '.$http.' - '.substr(sanitize_text_field($err),0,100));
  }
  // qrCode is VietQR's EMV payment payload, not a URL or image; render locally as QR modules.
  $payload=(string)($data['qrCode']??'');
  if(!preg_match('/^[\x20-\x7E]{40,2048}$/D',$payload))return new WP_Error('vietqr_missing_qrcode','API không trả qrCode hợp lệ');
  $verified=self::validate_generate_response($data,array('code'=>$code,'amount'=>$amount,'account'=>$account,'bank'=>$bank));
  if(is_wp_error($verified))return $verified;
  $link=(string)($data['qrLink']??'');
  if($link && (!wp_http_validate_url($link)||parse_url($link,PHP_URL_SCHEME)!=='https'))return new WP_Error('bad_qr_link','Liên kết QR VietQR không hợp lệ');
  $order->update_meta_data('_memora_vietqr_va_account',$verified['virtual_account']);
  $order->update_meta_data('_memora_vietqr_qr_created_at',time());
  $order->update_meta_data('_memora_vietqr_qr_code',$payload);
  $order->update_meta_data('_memora_vietqr_qr_link',esc_url_raw($link));
  $order->update_meta_data('_memora_vietqr_qr_content',$code);
  $order->update_meta_data('_memora_vietqr_api_content',sanitize_text_field((string)$data['content']));
  $order->update_meta_data('_memora_vietqr_qr_amount',(int)$amount);
  $order->update_meta_data('_memora_vietqr_qr_ref',sanitize_text_field($data['transactionRefId']??''));
  $order->delete_meta_data('_memora_vietqr_last_qr_error');
  $order->save();return true;
 }
 static function reply($error,$reason,$message,$ref=null,$http=200){return new WP_REST_Response(array('error'=>$error,'errorReason'=>$reason,'toastMessage'=>$message,'object'=>$ref?array('reftransactionid'=>$ref):null),$http);}
 static function webhook($request){
  $auth=(string)$request->get_header('authorization');
  if(stripos($auth,'Bearer ')!==0||!self::jwt_verify(trim(substr($auth,7))))return self::reply(true,'INVALID_TOKEN','Invalid or expired Bearer token',null,401);
  $tx=$request->get_json_params();if(!is_array($tx))return self::reply(true,'INVALID_BODY','Invalid JSON',null,400);
  foreach(array('bankaccount','amount','transType','content','transactionid','transactiontime','referencenumber','orderId') as $required){if(!isset($tx[$required])||$tx[$required]==='')return self::reply(true,'MISSING_FIELD','Missing '.$required,null,400);}
  $ref=(string)$tx['referencenumber'];$id=(string)$tx['transactionid'];$code=self::normalize($tx['orderId']);
  if(!preg_match('/^[A-Za-z0-9_-]{1,70}$/',$ref)||!preg_match('/^[A-Za-z0-9_-]{1,70}$/',$id)||!preg_match('/^[A-Z0-9]{2,26}$/',$code)||!is_numeric($tx['amount'])||!is_numeric($tx['transactiontime'])||((float)$tx['amount'])<=0)return self::reply(true,'INVALID_FIELD','Invalid transaction fields',null,400);
  $key='vietqr:'.hash('sha256',self::account($tx['bankaccount']).'|'.$ref);$account=self::account($tx['bankaccount']);$amount=(float)$tx['amount'];
  if(self::existing($key))return self::reply(false,null,'Previously received transaction',$id);
  if($tx['transType']!=='C') {self::log($key,0,$code,$amount,$account,'rejected','Không phải giao dịch tiền vào');return self::reply(true,'NOT_CREDIT','Not an incoming transfer',$id);}
  $matches=wc_get_orders(array('limit'=>3,'type'=>'shop_order','meta_key'=>'_memora_vietqr_paycode','meta_value'=>$code,'return'=>'objects'));
  $matching=array();foreach($matches as $order){if($order instanceof WC_Order && $order->get_payment_method()==='vietqr' && self::normalize($order->get_meta('_memora_vietqr_paycode'))===$code)$matching[]=$order;}
  if(count($matching)!==1){self::log($key,0,$code,$amount,$account,'unmatched','Không tìm thấy duy nhất đơn hàng');return self::reply(true,'ORDER_NOT_FOUND','Order not found or ambiguous',$id);}
  $order=$matching[0];$oid=$order->get_id();$expected=self::normalize($order->get_meta('_memora_vietqr_qr_content'));
  $received=self::normalize($tx['content']);
  if(!$expected||!self::memo_has_code($tx['content'],$expected))$reason='Nội dung chuyển khoản không chứa đúng mã thanh toán';
  elseif(!in_array($account,array_filter(array(self::account($order->get_meta('_booking_vietqr_account_no')),self::account($order->get_meta('_memora_vietqr_va_account')))),true))$reason='Sai tài khoản nhận';
  elseif($order->get_currency()!=='VND'||$amount!==(float)$order->get_total()||$amount!==(float)$order->get_meta('_memora_vietqr_qr_amount'))$reason='Số tiền không khớp';
  elseif($order->is_paid()||!in_array($order->get_status(),array('pending','on-hold','failed'),true))$reason='Đơn không còn chờ thanh toán';
  elseif($order->get_meta('_memora_vietqr_qr_code')==='')$reason='Đơn chưa tạo QR bằng VietQR API';
  else $reason='';
  if($reason){self::log($key,$oid,$code,$amount,$account,'review',$reason);return self::reply(true,'REVIEW_REQUIRED','Transaction requires manual review',$id);}
  if(!self::log($key,$oid,$code,$amount,$account,'processing','Đang cập nhật đơn'))return self::reply(false,null,'Previously received transaction',$id);
  try{
   $order=wc_get_order($oid);if(!$order||$order->is_paid())throw new Exception('Order already paid or missing');
   // Keep Memora booking workflow statuses independent from the WooCommerce paid status.
   // Never mark a photo session or printing job as done just because money was received.
   $order->update_meta_data('_booking_payment_status','da_ck');
   if(!(string)$order->get_meta('_booking_shooting_status'))$order->update_meta_data('_booking_shooting_status','cho_chup');
   if(!(string)$order->get_meta('_booking_invoice_status'))$order->update_meta_data('_booking_invoice_status','chua_in');
   if(!(string)$order->get_meta('_booking_print_status'))$order->update_meta_data('_booking_print_status','chua_in');
   $order->save();
   if(!$order->payment_complete($id))throw new Exception('payment_complete failed');
   $order->add_order_note('VietQR Transaction Sync: ref '.$ref.', transaction '.$id.', code '.$code);
   if(!empty(self::opts()['force_completed'])&&$order->get_status()==='processing')$order->update_status('completed','VietQR: tự hoàn tất đơn.');
   self::update_log($key,'paid','Đã xác nhận tiền vào');return self::reply(false,null,'Transaction processed',$id);
  }catch(Throwable $e){self::update_log($key,'review','Cần kiểm tra cập nhật đơn');return self::reply(true,'ORDER_UPDATE_FAILED','Manual review required',$id,500);}
 }
 static function table(){global $wpdb;return $wpdb->prefix.self::TABLE;}
 static function existing($k){global $wpdb;$table=self::table();return (bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE tx_key=%s LIMIT 1",$k));}
 static function log($key,$oid,$code,$amount,$acc,$status,$reason){global $wpdb;$table=self::table();$mask= strlen($acc)>4?str_repeat('*',min(8,strlen($acc)-4)).substr($acc,-4):'****';$r=$wpdb->insert($table,array('tx_key'=>$key,'order_id'=>$oid,'store_code'=>substr($code,0,32),'amount'=>$amount,'account_mask'=>$mask,'status'=>$status,'reason'=>$reason,'created_at'=>current_time('mysql')),array('%s','%d','%s','%f','%s','%s','%s','%s'));return $r===1;}
 static function update_log($key,$status,$reason){global $wpdb;$wpdb->update(self::table(),array('status'=>$status,'reason'=>$reason),array('tx_key'=>$key),array('%s','%s'),array('%s'));}
 static function save_settings(){
  if(!isset($_POST['memora_vietqr_save'])||!current_user_can('manage_woocommerce'))return;
  check_admin_referer('memora_vietqr_auto_save');$old=self::opts();$new=$old;
  $new['environment']=(isset($_POST['environment'])&&$_POST['environment']==='prod')?'prod':'dev';
  $new['bank_code']=strtoupper(preg_replace('/[^A-Za-z0-9]/','',(string)wp_unslash($_POST['bank_code']??'')));
  $new['callback_user']=sanitize_text_field(wp_unslash($_POST['callback_user']??''));
  foreach(array('api_user','api_pass','callback_pass','jwt_secret') as $field){$v=trim((string)wp_unslash($_POST[$field]??''));if($v!=='')$new[$field]=$v;}
  $new['force_completed']=empty($_POST['force_completed'])?0:1;
  update_option(self::OPT,$new,false);
  wp_safe_redirect(admin_url('admin.php?page=memora-vietqr-auto&saved=1'));exit;
 }
 static function order_admin_box($order){if($order->get_payment_method()!=='vietqr')return;echo '<p><strong>VietQR / mã cửa hàng:</strong> '.esc_html($order->get_meta('_memora_vietqr_paycode')).'</p><p><strong>Tài khoản nhận:</strong> '.esc_html($order->get_meta('_booking_vietqr_account_no')).'</p>';}
 static function admin_page(){
  if(!current_user_can('manage_woocommerce'))wp_die('Forbidden');global $wpdb;
  $rows=$wpdb->get_results('SELECT * FROM '.self::table().' ORDER BY id DESC LIMIT 100');$o=self::opts();
  echo '<div class="wrap"><h1>Memora VietQR - API Callback & Đối soát</h1>';
  echo '<p><strong>Get Token (gửi VietQR):</strong> <code>'.esc_html(rest_url('memora-vietqr/v1/api/token_generate')).'</code></p>';
  echo '<p><strong>Transaction Sync (gửi VietQR):</strong> <code>'.esc_html(rest_url('memora-vietqr/v1/bank/api/transaction-sync')).'</code></p>';
  echo '<p>Tài khoản API VietQR gọi đi và tài khoản Basic Auth VietQR gọi vào là <strong>hai bộ thông tin khác nhau</strong>.</p>';
  echo '<form method="post">';wp_nonce_field('memora_vietqr_auto_save');echo '<table class="form-table">';
  echo '<tr><th>Môi trường</th><td><select name="environment"><option value="dev" '.selected(($o['environment']??'dev'),'dev',false).'>DEV / Sandbox</option><option value="prod" '.selected(($o['environment']??'dev'),'prod',false).'>PROD / GoLive</option></select></td></tr>';
  echo '<tr><th>Mã ngân hàng VietQR (ví dụ MB)</th><td><input name="bank_code" value="'.esc_attr($o['bank_code']??'').'" required></td></tr>';
  echo '<tr><th>Username API VietQR cấp</th><td><input type="password" name="api_user" placeholder="'.(empty($o['api_user'])?'Chưa cấu hình':'Đã lưu - để trống giữ nguyên').'" autocomplete="new-password"></td></tr>';
  echo '<tr><th>Password API VietQR cấp</th><td><input type="password" name="api_pass" placeholder="'.(empty($o['api_pass'])?'Chưa cấu hình':'Đã lưu - để trống giữ nguyên').'" autocomplete="new-password"></td></tr>';
  echo '<tr><th>Username Basic Auth cấp cho VietQR</th><td><input name="callback_user" value="'.esc_attr($o['callback_user']??'').'" autocomplete="off"></td></tr>';
  echo '<tr><th>Password Basic Auth cấp cho VietQR</th><td><input type="password" name="callback_pass" placeholder="'.(empty($o['callback_pass'])?'Chưa cấu hình':'Đã lưu - để trống giữ nguyên').'" autocomplete="new-password"></td></tr>';
  echo '<tr><th>JWT Signing Secret</th><td><input type="password" name="jwt_secret" placeholder="'.(empty($o['jwt_secret'])?'Nhập chuỗi bí mật >=32 ký tự':'Đã lưu - để trống giữ nguyên').'" autocomplete="new-password"><p>Chuỗi bí mật ngẫu nhiên tối thiểu 32 ký tự, không cung cấp ra ngoài. Token callback có hạn 300 giây.</p></td></tr>';
  echo '<tr><th>Trạng thái</th><td><label><input type="checkbox" name="force_completed" '.checked(!empty($o['force_completed']),true,false).'> Tự chuyển sang Completed sau khi đối soát thành công</label></td></tr>';
  echo '</table><button class="button button-primary" name="memora_vietqr_save" value="1">Lưu cấu hình</button></form>';
  echo '<h2>100 callback mới nhất</h2><table class="widefat striped"><thead><tr><th>Thời gian</th><th>Mã giao dịch</th><th>Đơn</th><th>Mã cửa hàng / đơn</th><th>Số tiền</th><th>TK</th><th>Kết quả</th><th>Chi tiết</th></tr></thead><tbody>';
  foreach((array)$rows as $r){$link=$r->order_id?admin_url('admin.php?page=wc-orders&action=edit&id='.$r->order_id):'';echo '<tr><td>'.esc_html($r->created_at).'</td><td>'.esc_html($r->tx_key).'</td><td>'.($link?'<a href="'.esc_url($link).'">#'.absint($r->order_id).'</a>':'—').'</td><td>'.esc_html($r->store_code).'</td><td>'.esc_html(number_format((float)$r->amount,0,',','.')).'</td><td>'.esc_html($r->account_mask).'</td><td>'.esc_html($r->status).'</td><td>'.esc_html($r->reason).'</td></tr>';}
  echo '</tbody></table></div>';
 }
}
