<?php
// Exit if accessed directly
if ( !defined( 'ABSPATH' ) ) exit;

// BEGIN ENQUEUE PARENT ACTION
// AUTO GENERATED - Do not modify or remove comment markers above or below:

if ( !function_exists( 'chld_thm_cfg_locale_css' ) ):
    function chld_thm_cfg_locale_css( $uri ){
        if ( empty( $uri ) && is_rtl() && file_exists( get_template_directory() . '/rtl.css' ) )
            $uri = get_template_directory_uri() . '/rtl.css';
        return $uri;
    }
endif;
add_filter( 'locale_stylesheet_uri', 'chld_thm_cfg_locale_css' );
         
if ( !function_exists( 'child_theme_configurator_css' ) ):
    function child_theme_configurator_css() {
        $style_path = trailingslashit( get_stylesheet_directory() ) . 'style.css';
        $ver = file_exists( $style_path ) ? filemtime( $style_path ) : null;
        wp_enqueue_style( 'chld_thm_cfg_child', trailingslashit( get_stylesheet_directory_uri() ) . 'style.css', array( 'hello-elementor','hello-elementor-theme-style','hello-elementor-header-footer' ), $ver );
    }
endif;
add_action( 'wp_enqueue_scripts', 'child_theme_configurator_css', 10 );

// END ENQUEUE PARENT ACTION
add_filter('use_block_editor_for_post', '__return_false', 10);

// Nạp file cấu hình Custom Field Group (Marquee, etc.)
if ( file_exists( get_stylesheet_directory() . '/custom-field-group.php' ) ) {
    require_once get_stylesheet_directory() . '/custom-field-group.php';
}

// Nạp file cấu hình Menu Header Drilldown Shortcode [menu__header]
if ( file_exists( get_stylesheet_directory() . '/menu-header.php' ) ) {
    require_once get_stylesheet_directory() . '/menu-header.php';
}

// Nạp file cấu hình Hệ thống Đặt lịch chụp ảnh Memora Booking
if ( file_exists( get_stylesheet_directory() . '/inc/booking-system.php' ) ) {
    require_once get_stylesheet_directory() . '/inc/booking-system.php';
}

// Nạp Shortcode [gallery_swiper] – Slider ảnh với pagination ngôi sao
if ( file_exists( get_stylesheet_directory() . '/inc/gallery-swiper-shortcode.php' ) ) {
    require_once get_stylesheet_directory() . '/inc/gallery-swiper-shortcode.php';
}

// Nạp Shortcode [dia_chi_noi_bat] – Giới thiệu địa chỉ nổi bật
if ( file_exists( get_stylesheet_directory() . '/inc/dia-chi-noi-bat-shortcode.php' ) ) {
    require_once get_stylesheet_directory() . '/inc/dia-chi-noi-bat-shortcode.php';
}

// Nạp Shortcode [danh_sach_phong] – Danh sách phòng chụp ảnh của địa chỉ
if ( file_exists( get_stylesheet_directory() . '/inc/danh-sach-phong-shortcode.php' ) ) {
    require_once get_stylesheet_directory() . '/inc/danh-sach-phong-shortcode.php';
}

// Nạp Shortcode [thong_tin_phong_swiper] – Slider ảnh phòng chụp kèm mô tả WYSIWYG
if ( file_exists( get_stylesheet_directory() . '/inc/thong-tin-phong-swiper-shortcode.php' ) ) {
    require_once get_stylesheet_directory() . '/inc/thong-tin-phong-swiper-shortcode.php';
}

// Nạp tính năng Nút liên hệ nổi ở góc dưới bên phải [nut_lien_he]
if ( file_exists( get_stylesheet_directory() . '/inc/nut-lien-he.php' ) ) {
    require_once get_stylesheet_directory() . '/inc/nut-lien-he.php';
}

// Nạp tích hợp WooCommerce Checkout native + Booking (pre-fill, cart, link order)
if ( file_exists( get_stylesheet_directory() . '/inc/wc-checkout-booking.php' ) ) {
    require_once get_stylesheet_directory() . '/inc/wc-checkout-booking.php';
}

/**
 * Nạp font chữ local của theme (assets/css/fonts.css → assets/fonts/).
 * Version theo filemtime để tự xóa cache trình duyệt khi file CSS thay đổi.
 */
add_action( 'wp_enqueue_scripts', 'memora_enqueue_local_fonts', 5 );
add_action( 'elementor/preview/enqueue_styles', 'memora_enqueue_local_fonts' );
function memora_enqueue_local_fonts() {
    $rel  = '/assets/css/fonts.css';
    $path = get_stylesheet_directory() . $rel;
    if ( ! file_exists( $path ) ) return;

    wp_enqueue_style(
        'memora-local-fonts',
        get_stylesheet_directory_uri() . $rel,
        array(),
        filemtime( $path )
    );
}

/**
 * Tự động gắn version = filemtime (thời gian chỉnh sửa file) cho TẤT CẢ file CSS/JS của theme.
 * Bất cứ khi nào bạn sửa CSS/JS rồi lưu, tham số ?ver= sẽ tự đổi sang timestamp mới.
 * Khi đó chỉ cần bấm Reload (F5) là trình duyệt nhận file mới ngay lập tức, không bị dính cache.
 */
add_filter( 'style_loader_src', 'memora_auto_version_theme_assets', 9999, 2 );
add_filter( 'script_loader_src', 'memora_auto_version_theme_assets', 9999, 2 );
function memora_auto_version_theme_assets( $src, $handle ) {
    if ( ! $src ) {
        return $src;
    }

    $theme_uri = get_stylesheet_directory_uri();
    $clean_src = strtok( $src, '?' );

    $theme_uri_no_proto = preg_replace( '#^https?:#', '', $theme_uri );
    $clean_src_no_proto = preg_replace( '#^https?:#', '', $clean_src );

    if ( strpos( $clean_src_no_proto, $theme_uri_no_proto ) === 0 ) {
        $rel_path  = substr( $clean_src_no_proto, strlen( $theme_uri_no_proto ) );
        $file_path = get_stylesheet_directory() . $rel_path;
        if ( file_exists( $file_path ) ) {
            $src = add_query_arg( 'ver', filemtime( $file_path ), $clean_src );
        }
    }

    return $src;
}


/**
 * Lấy danh sách font face của tất cả Elementor Custom Fonts.
 * Đọc meta 'elementor_font_files' (Elementor Pro lưu mỗi weight/style là 1 phần tử
 * dạng [ 'font_weight' => '400', 'font_style' => 'normal', 'woff2' => [ 'url' => ... ], ... ]).
 *
 * @return array [ family => [ [ 'weight' => '400', 'style' => 'normal', 'src' => "url(..) format(..),..." ], ... ] ]
 */
function memora_get_custom_font_faces() {
    static $cache = null;
    if ( null !== $cache ) return $cache;
    $cache = [];

    if ( ! post_type_exists( 'elementor_font' ) ) return $cache;

    $font_posts = get_posts( [
        'post_type'      => 'elementor_font',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
        'no_found_rows'  => true,
    ] );

    // Thứ tự ưu tiên định dạng: trình duyệt lấy src hợp lệ đầu tiên
    $format_map = [
        'woff2' => 'woff2',
        'woff'  => 'woff',
        'ttf'   => 'truetype',
        'otf'   => 'opentype',
        'svg'   => 'svg',
    ];

    foreach ( $font_posts as $font_post ) {
        $files = get_post_meta( $font_post->ID, 'elementor_font_files', true );
        if ( empty( $files ) || ! is_array( $files ) ) continue;

        $family = $font_post->post_title;
        foreach ( $files as $face ) {
            if ( ! is_array( $face ) ) continue;

            $sources = [];
            foreach ( $format_map as $type => $fmt ) {
                $url = '';
                if ( ! empty( $face[ $type ]['url'] ) ) {
                    $url = $face[ $type ]['url'];
                } elseif ( ! empty( $face[ $type ]['id'] ) ) {
                    $url = wp_get_attachment_url( (int) $face[ $type ]['id'] );
                }
                if ( $url ) {
                    $sources[] = "url('" . esc_url( $url ) . "') format('{$fmt}')";
                }
            }
            if ( empty( $sources ) ) continue;

            $weight = ! empty( $face['font_weight'] ) ? $face['font_weight'] : 'normal';
            $style  = ! empty( $face['font_style'] ) ? $face['font_style'] : 'normal';

            $cache[ $family ][] = [
                'weight' => preg_replace( '/[^a-z0-9 ]/i', '', $weight ),
                'style'  => preg_replace( '/[^a-z]/i', '', $style ),
                'src'    => implode( ',', $sources ),
            ];
        }
    }

    return $cache;
}

/**
 * In @font-face cho 1 family – MỖI weight/style một rule riêng
 * (không gộp nhiều file vào chung 1 src, vì trình duyệt chỉ dùng file hợp lệ đầu tiên).
 */
function memora_build_font_face_css( $family, $faces, $extra_descriptors = '' ) {
    $css = '';
    foreach ( $faces as $face ) {
        $css .= "@font-face{font-family:'" . esc_attr( $family ) . "';font-weight:{$face['weight']};font-style:{$face['style']};src:{$face['src']};{$extra_descriptors}}\n";
    }
    return $css;
}

/**
 * Force-load tất cả Elementor Custom Fonts (@font-face) vào wp_head.
 * Elementor chỉ load font khi widget Elementor trên trang dùng font đó.
 * Hook này đảm bảo font luôn available cho PHP shortcodes.
 */
add_action( 'wp_head', 'memora_force_elementor_custom_fonts', 1 );
function memora_force_elementor_custom_fonts() {
    // Chỉ chạy ở frontend
    if ( is_admin() ) return;

    $css = '';
    foreach ( memora_get_custom_font_faces() as $family => $faces ) {
        $css .= memora_build_font_face_css( $family, $faces );
    }

    if ( $css ) {
        echo "\n<style id=\"memora-elementor-custom-fonts\">\n" . $css . "</style>\n";
    }
}

/**
 * Override font metrics cho font 'Cocomat Pro' để cân bằng vùng bôi đen (selection box) và căn giữa dọc tự nhiên.
 * Trị tận gốc lỗi file font gốc có Ascent quá cao và Descent quá thấp làm chữ bị dính sát đáy vùng bôi đen.
 *
 * Lưu ý: Safari KHÔNG hỗ trợ ascent-override/descent-override/line-gap-override.
 * Vì vậy các file Cocomat Pro đã được vá sẵn metrics (asc 85% / desc 20% / gap 0) ngay trong font,
 * block này chỉ còn là lớp bảo vệ cho Chrome/Firefox nếu ai đó upload lại file font gốc chưa vá.
 * Mỗi weight dùng đúng file của weight đó (theo cấu hình Elementor Custom Fonts).
 */
add_action( 'wp_head', 'memora_override_cocomat_metrics', 9999 );
function memora_override_cocomat_metrics() {
    if ( is_admin() ) return;

    $faces = memora_get_custom_font_faces();
    if ( empty( $faces['Cocomat Pro'] ) ) return;

    $css = memora_build_font_face_css(
        'Cocomat Pro',
        $faces['Cocomat Pro'],
        'ascent-override:85%;descent-override:20%;line-gap-override:0%;'
    );

    echo "\n<style id=\"memora-cocomat-metrics-fix\">\n" . $css . "</style>\n";
}


// Force desktop layout on all devices by setting viewport width to 1200px on small screens, and standard viewport on large screens
function tocfl_force_desktop_viewport($html) {
    // Remove all existing viewport meta tags to avoid duplicates or overrides
    $html = preg_replace('/<meta\s+name=["\']viewport["\'][^>]*>/i', '', $html);
    
    $target_width = 600;
    if ( isset($_SERVER['REQUEST_URI']) ) {
        $path = strtok($_SERVER['REQUEST_URI'], '?');
        if ( preg_match( '#^/paper_download/?$#', $path ) ) {
            $target_width = 600;
        }
    }
    
    // Insert the dynamic desktop viewport script right after <head>
    $dynamic_viewport_script = '
<script type="text/javascript">
(function() {
    var targetWidth = ' . $target_width . ';
    function getViewportContent() {
        var screenW = window.screen.width;
        var innerW = window.innerWidth;
        // visualViewport cho phép tính đúng kích thước thực tế kể cả khi đang scale hoặc co kéo trên DevTools Responsive
        var actualWidth = (window.visualViewport && window.visualViewport.width && window.visualViewport.scale) 
            ? (window.visualViewport.width * window.visualViewport.scale)
            : ((innerW && innerW < screenW) ? innerW : screenW);

        return (actualWidth < targetWidth) ? "width=" + targetWidth : "width=device-width, initial-scale=1.0";
    }

    var content = getViewportContent();
    document.write(\'<meta name="viewport" id="memora-viewport" content="\' + content + \'">\');

    function updateViewport() {
        var meta = document.getElementById("memora-viewport") || document.querySelector(\'meta[name="viewport"]\');
        if (!meta) return;
        var newContent = getViewportContent();
        if (meta.getAttribute("content") !== newContent) {
            meta.setAttribute("content", newContent);
        }
    }

    window.addEventListener("resize", updateViewport);
    window.addEventListener("orientationchange", updateViewport);
})();
</script>
';
    if (stripos($html, '<head>') !== false) {
        $html = str_ireplace('<head>', '<head>' . $dynamic_viewport_script, $html);
    } elseif (stripos($html, '<head') !== false) {
        $html = preg_replace('/(<head[^>]*>)/i', '$1' . $dynamic_viewport_script, $html);
    }
    return $html;
}

function tocfl_start_buffer() {
    ob_start('tocfl_force_desktop_viewport');
}
add_action('template_redirect', 'tocfl_start_buffer', 1);




/**
 * Fix taxonomy 'dia-chi' (tạo bởi SCF) hiển thị trong Elementor Archive conditions.
 * Elementor dùng get_taxonomies(['show_in_nav_menus' => true]) để build danh sách.
 * Hook này chạy sau SCF (priority 999) để đảm bảo các args cần thiết đúng.
 */
add_action( 'init', 'memora_fix_dia_chi_taxonomy_for_elementor', 999 );
function memora_fix_dia_chi_taxonomy_for_elementor() {
    global $wp_taxonomies;

    if ( ! isset( $wp_taxonomies['dia-chi'] ) ) {
        return;
    }

    // Đảm bảo taxonomy xuất hiện trong Elementor Archive conditions
    $wp_taxonomies['dia-chi']->public            = true;
    $wp_taxonomies['dia-chi']->publicly_queryable = true;
    $wp_taxonomies['dia-chi']->show_in_nav_menus = true;
    $wp_taxonomies['dia-chi']->show_ui           = true;
}










/**
 * Tự động hủy đơn có Origin "Unknown", chưa thanh toán quá 15 phút.
 */

// 1. Lên lịch quét mỗi 5 phút.
add_action( 'init', function () {
    if ( ! function_exists( 'as_has_scheduled_action' ) ) {
        return;
    }

    if ( ! as_has_scheduled_action( 'auo_cancel_unknown_orders' ) ) {
        as_schedule_recurring_action( time(), 5 * MINUTE_IN_SECONDS, 'auo_cancel_unknown_orders' );
    }
}, 20 );

// 2. Kiểm tra đơn có Origin "Unknown" (loại trừ đơn Web admin / tạo tại quầy CRM).
function auo_is_unknown_origin( $order ) {
    if ( 'crm_walk_in' === $order->get_meta( '_booking_source' ) ) {
        return false;
    }

    $source_type = strtolower( trim( (string) $order->get_meta( '_wc_order_attribution_source_type' ) ) );
    $known       = array( 'utm', 'organic', 'referral', 'typein', 'admin', 'web admin', 'mobile_app' );

    return ! in_array( $source_type, $known, true );
}

// 3. Quét và hủy đơn.
add_action( 'auo_cancel_unknown_orders', function () {
    // Tắt Order Attribution thì mọi đơn đều "Unknown" => dừng lại.
    if ( 'yes' !== get_option( 'woocommerce_feature_order_attribution_enabled', 'yes' ) ) {
        return;
    }

    $cutoff = time() - ( 15 * MINUTE_IN_SECONDS );

    $order_ids = wc_get_orders( array(
        'type'         => 'shop_order',
        'status'       => array( 'pending', 'on-hold', 'failed' ),
        'date_created' => '<' . $cutoff,
        'orderby'      => 'date',
        'order'        => 'DESC',
        'limit'        => 30,
        'return'       => 'ids',
    ) );

    foreach ( $order_ids as $order_id ) {
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            continue;
        }

        // Bỏ qua đơn đã thanh toán hoặc từng Completed.
        if ( $order->get_date_paid() || $order->get_date_completed() || $order->is_paid() ) {
            continue;
        }

        // Chỉ xử lý Origin Unknown.
        if ( ! auo_is_unknown_origin( $order ) ) {
            continue;
        }

        $order->update_meta_data( '_booking_shooting_status', 'huy' );
        $order->update_status(
            'cancelled',
            'Tự động hủy: Origin Unknown, chưa thanh toán sau 15 phút.'
        );
    }
} );


/**
 * Trang Admin xuất CSV các đơn hàng có Origin: Unknown,
 * Status khác Cancelled & Completed, tạo cách đây hơn 15 phút.
 */
add_action( 'admin_menu', function () {
    add_submenu_page(
        'woocommerce',
        'Xuất đơn Unknown (>15p)',
        'Xuất đơn Unknown (>15p)',
        'manage_woocommerce',
        'memora-export-unknown-orders',
        'memora_render_export_unknown_orders_page'
    );
} );

function memora_query_unknown_non_final_orders( $limit = -1 ) {
    if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_get_order_statuses' ) ) {
        return array();
    }

    // Lấy tất cả status trừ cancelled và completed
    $all_statuses    = array_keys( wc_get_order_statuses() );
    $target_statuses = array_values( array_diff( $all_statuses, array( 'wc-cancelled', 'wc-completed' ) ) );

    $cutoff = time() - ( 15 * MINUTE_IN_SECONDS );

    $orders = wc_get_orders( array(
        'type'         => 'shop_order',
        'status'       => $target_statuses,
        'date_created' => '<' . $cutoff,
        'orderby'      => 'date',
        'order'        => 'DESC',
        'limit'        => $limit,
    ) );

    $known   = array( 'utm', 'organic', 'referral', 'typein', 'admin', 'web admin', 'mobile_app' );
    $matched = array();

    foreach ( $orders as $order ) {
        $source_type = strtolower( trim( (string) $order->get_meta( '_wc_order_attribution_source_type' ) ) );
        if ( ! in_array( $source_type, $known, true ) ) {
            $matched[] = $order;
        }
    }

    return $matched;
}

function memora_render_export_unknown_orders_page() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_die( 'Bạn không có quyền truy cập trang này.' );
    }

    $export_url = wp_nonce_url(
        admin_url( 'admin-post.php?action=memora_export_unknown_orders_csv' ),
        'memora_export_unknown_orders_nonce'
    );
    $orders = memora_query_unknown_non_final_orders( -1 );
    ?>
    <div class="wrap">
        <h1>Xuất đơn hàng Origin: Unknown (trên 15 phút, chưa Cancelled/Completed)</h1>
        <p>Tìm thấy <strong><?php echo count( $orders ); ?></strong> đơn hàng thỏa điều kiện.</p>
        <p>
            <a href="<?php echo esc_url( $export_url ); ?>"
               class="button button-primary"
               onclick="return confirm('Xác nhận tải file CSV và chuyển toàn bộ <?php echo count( $orders ); ?> đơn hàng này sang trạng thái Cancelled ngay?');">
                Tải CSV &amp; Chuyển sang Cancelled ngay
            </a>
        </p>
    </div>
    <?php
}

add_action( 'admin_post_memora_export_unknown_orders_csv', function () {
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_die( 'Bạn không có quyền thực hiện thao tác này.' );
    }
    check_admin_referer( 'memora_export_unknown_orders_nonce' );

    if ( function_exists( 'set_time_limit' ) ) {
        @set_time_limit( 0 );
    }

    $orders   = memora_query_unknown_non_final_orders( -1 );
    $filename = 'unknown-orders-' . wp_date( 'Y-m-d-His' ) . '.csv';

    header( 'Content-Type: text/csv; charset=UTF-8' );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
    header( 'Pragma: no-cache' );
    header( 'Expires: 0' );

    $out = fopen( 'php://output', 'w' );
    // UTF-8 BOM để mở bằng Excel không lỗi tiếng Việt
    fwrite( $out, "\xEF\xBB\xBF" );

    fputcsv( $out, array(
        'ID Đơn',
        'Mã đặt lịch',
        'Khách hàng',
        'SĐT',
        'Ngày tạo',
        'Trạng thái trước khi hủy',
        'Trạng thái sau xử lý',
        'Tổng tiền',
        'Origin',
        'Nguồn tạo (_booking_source)',
        'Ngày chụp',
        'Giờ chụp',
    ) );

    foreach ( $orders as $order ) {
        $date_created  = $order->get_date_created();
        $source_type   = trim( (string) $order->get_meta( '_wc_order_attribution_source_type' ) );
        $booking_code  = $order->get_meta( '_memora_booking_code' ) ?: $order->get_meta( '_booking_code' );
        $shoot_date    = $order->get_meta( '_booking_date' ) ?: $order->get_meta( '_memora_booking_date' );
        $shoot_time    = $order->get_meta( '_booking_time' ) ?: $order->get_meta( '_memora_booking_time' );
        $customer      = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
        $prev_status   = wc_get_order_status_name( $order->get_status() );

        // Chuyển đơn sang Cancelled ngay sau khi ghi nhận vào file xuất
        $order->update_meta_data( '_booking_shooting_status', 'huy' );
        $order->update_status(
            'cancelled',
            'Xuất CSV danh sách Origin Unknown (>15p) và chuyển Cancelled hàng loạt.'
        );

        fputcsv( $out, array(
            $order->get_id(),
            $booking_code ? '#' . $booking_code : '',
            $customer,
            $order->get_billing_phone(),
            $date_created ? $date_created->date_i18n( 'Y-m-d H:i:s' ) : '',
            $prev_status,
            'Cancelled',
            $order->get_total(),
            $source_type !== '' ? $source_type : 'Unknown',
            (string) $order->get_meta( '_booking_source' ),
            $shoot_date,
            $shoot_time,
        ) );
    }

    fclose( $out );
    exit;
} );


/**
 * Tự động hủy đơn ngay khi hết 15 phút hiển thị QR (xử lý hoàn toàn trong theme, không sửa plugin).
 * 1) Móc vào REST API kiểm tra trạng thái VietQR: nếu quá 15 phút QR mà chưa thanh toán -> Cancelled ngay.
 */
add_filter( 'rest_pre_dispatch', function ( $result, $server, $request ) {
    $route = $request->get_route();
    if ( ! preg_match( '#^/memora-vietqr/v1/order/(\d+)/status$#', $route, $m ) ) {
        return $result;
    }

    if ( ! function_exists( 'wc_get_order' ) ) {
        return $result;
    }

    $order_id = absint( $m[1] );
    $key      = (string) $request->get_param( 'key' );
    $order    = wc_get_order( $order_id );

    if ( ! $order || ! $key || ! hash_equals( (string) $order->get_order_key(), $key ) ) {
        return $result;
    }

    if ( $order->is_paid() || ! in_array( $order->get_status(), array( 'pending', 'on-hold', 'failed' ), true ) ) {
        return $result;
    }

    // Loại trừ đơn Web admin / tạo tại quầy CRM
    $source_type = strtolower( trim( (string) $order->get_meta( '_wc_order_attribution_source_type' ) ) );
    if ( 'crm_walk_in' === $order->get_meta( '_booking_source' ) || in_array( $source_type, array( 'admin', 'web admin' ), true ) ) {
        return $result;
    }

    $qr_created = absint( $order->get_meta( '_memora_vietqr_qr_created_at' ) );
    $expires_at = $qr_created ? ( $qr_created + 15 * MINUTE_IN_SECONDS ) : 0;

    if ( $expires_at > 0 && time() >= $expires_at ) {
        $order->update_meta_data( '_booking_shooting_status', 'huy' );
        $order->update_status(
            'cancelled',
            'Tự động hủy: hết thời gian quét mã QR (15 phút) chưa thanh toán.'
        );
    }

    return $result;
}, 10, 3 );

/**
 * 2) Phía trình duyệt: ngay giây đồng hồ QR chạm 00:00, gọi endpoint status để server hủy đơn tức thì.
 */
add_action( 'wp_footer', function () {
    if ( is_admin() ) {
        return;
    }
    ?>
    <script>
    (function () {
        var modal = document.querySelector('.memora-vietqr-modal[data-vietqr-expiry]');
        var statusEl = document.querySelector('.memora-vietqr-status[data-url]');
        if (!modal || !statusEl) return;

        var expiry = Number(modal.dataset.vietqrExpiry || 0) * 1000;
        var url = statusEl.dataset.url;
        var key = statusEl.dataset.key;
        if (!expiry || !url || !key) return;

        var endpoint = url + (url.indexOf('?') < 0 ? '?' : '&') + 'key=' + encodeURIComponent(key);
        var waitMs = Math.max(0, expiry - Date.now()) + 300;

        window.setTimeout(function () {
            fetch(endpoint, { cache: 'no-store', credentials: 'omit', headers: { 'Accept': 'application/json' } })
                .catch(function () {});
        }, waitMs);
    })();
    </script>
    <?php
}, 99 );
