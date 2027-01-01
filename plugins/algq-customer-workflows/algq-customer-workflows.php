<?php
/**
 * Plugin Name: Algonquian Customer Workflows
 * Plugin URI: https://algonquianrealestate.com/property-services/property-service-request/
 * Description: Reconciles customer entry routes and captures private, quote-first property service inquiries for staff review.
 * Version: 1.0.0
 * Author: Algonquian Real Estate, LLC
 * Author URI: https://algonquianrealestate.com/technology/
 * Text Domain: algq-customer-workflows
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 */
defined( 'ABSPATH' ) || exit;

final class ALGQ_Customer_Workflows {
    public const VERSION = '1.0.0';
    public const TYPE = 'algq_service_request';
    private const PAYLOAD = '_algq_cwf_payload';
    private const STATE = '_algq_cwf_state';
    private const SERVICE_PATHS = array( 'services', 'property-services', 'property-check-ins', 'property-services/property-check-ins', 'property-stewardship-services/vendor-coordination', 'vendor-coordination' );
    private const REQUEST_PATHS = array( 'property-services/property-service-request', 'property-service-request' );
    private const SERVICES = array(
        'exterior' => 'Exterior property check-in',
        'interior' => 'Authorized exterior and interior check-in',
        'vendor' => 'Vendor coordination',
        'stewardship' => 'Recurring property stewardship',
        'other' => 'Other property support',
    );

    public static function init(): void {
        add_action( 'init', array( __CLASS__, 'register' ) );
        add_action( 'template_redirect', array( __CLASS__, 'route_request' ), 7 );
        add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 99 );
        add_action( 'admin_post_algq_cwf_submit', array( __CLASS__, 'submit' ) );
        add_action( 'admin_post_nopriv_algq_cwf_submit', array( __CLASS__, 'submit' ) );
        add_action( 'admin_post_algq_cwf_update', array( __CLASS__, 'update_staff' ) );
        add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
    }

    public static function register(): void {
        // Owns prospective service inquiries only, not clients/visits/deals/orders.
        $cap = 'manage_algq_stewardship';
        $caps = array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ), $cap );
        register_post_type( self::TYPE, array(
            'label' => 'Property service inquiries', 'public' => false,
            'publicly_queryable' => false, 'exclude_from_search' => true,
            'show_ui' => false, 'show_in_rest' => false, 'show_in_nav_menus' => false,
            'rewrite' => false, 'query_var' => false, 'supports' => array(),
            'map_meta_cap' => false, 'capabilities' => $caps,
        ) );
        add_shortcode( 'algq_customer_service_request', array( __CLASS__, 'form' ) );
    }

    public static function activate(): void {
        self::register();
        // Existing nested page is authoritative; no overwrite or duplicate.
        if ( ! self::request_page_id() ) {
            foreach ( self::REQUEST_PATHS as $path ) {
                if ( get_page_by_path( $path, OBJECT, 'page' ) instanceof WP_Post ) {
                    return; // Honor existing unpublished / restricted pages; do not duplicate or publish them.
                }
            }
            $parent = get_page_by_path( 'property-services' );
            wp_insert_post( array(
                'post_type' => 'page', 'post_status' => 'publish',
                'post_name' => 'property-service-request', 'post_title' => 'Submit a Service Request',
                'post_parent' => $parent instanceof WP_Post && 'publish' === $parent->post_status ? $parent->ID : 0,
                'post_content' => '[algq_customer_service_request]',
            ) );
        }
    }

    public static function request_page_id(): int {
        foreach ( self::REQUEST_PATHS as $path ) {
            $page = get_page_by_path( $path, OBJECT, 'page' );
            if ( $page instanceof WP_Post && 'publish' === $page->post_status && '' === $page->post_password ) {
                return (int) $page->ID;
            }
        }
        return 0;
    }

    private static function request_url(): string {
        $id = self::request_page_id();
        return $id ? (string) get_permalink( $id ) : home_url( '/contact/' );
    }

    public static function seller_target(): string {
        $page = get_page_by_path( 'submit-a-property', OBJECT, 'page' );
        if ( ! $page instanceof WP_Post || 'publish' !== $page->post_status || '' !== $page->post_password ) {
            return '';
        }
        foreach ( array( 'algq_deal_intake_form', 'algq_property_submission', 'deal_intake_form_public' ) as $tag ) {
            if ( shortcode_exists( $tag ) && has_shortcode( $page->post_content, $tag ) ) {
                return (string) get_permalink( $page->ID );
            }
        }
        return '';
    }

    private static function path(): string {
        $id = get_queried_object_id();
        return is_page() && $id ? trim( (string) get_page_uri( $id ), '/' ) : '';
    }

    public static function can_manage(): bool {
        return current_user_can( 'manage_algq_stewardship' ) || current_user_can( 'manage_options' );
    }

    public static function can_view_stewardship(): bool {
        return is_user_logged_in() && ( current_user_can( 'view_algq_stewardship_portal' ) || self::can_manage() );
    }

    public static function route_request(): void {
        if ( is_admin() || is_preview() || is_feed() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
            return;
        }
        $path = self::path();
        if ( 'deal-intake-form' === $path ) {
            $target = self::seller_target();
            if ( $target ) {
                self::no_cache();
                wp_safe_redirect( $target, 302, 'Algonquian Customer Workflows' );
                exit;
            }
        }
        if ( in_array( $path, self::REQUEST_PATHS, true ) || in_array( $path, array( 'client-portal', 'property-stewardship-portal' ), true ) ) {
            self::no_cache();
            header( 'Referrer-Policy: same-origin', true );
        }
        if ( in_array( $path, array( 'client-portal', 'property-stewardship-portal' ), true ) ) {
            header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
            header( 'Referrer-Policy: same-origin', true );
            if ( ! is_user_logged_in() ) {
                wp_safe_redirect( wp_login_url( get_permalink( get_queried_object_id() ) ), 302, 'Algonquian Customer Workflows' );
                exit;
            }
            if ( ! self::can_view_stewardship() ) {
                wp_die( 'This account is not authorized for property stewardship records.', 'Access restricted', array( 'response' => 403 ) );
            }
        }
    }

    private static function no_cache(): void {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        nocache_headers();
    }

    public static function filter_content( string $content ): string {
        if ( is_admin() || is_preview() || is_feed() || ! is_main_query() || ! in_the_loop() ) {
            return $content;
        }
        return self::render_route( self::path(), $content );
    }

    public static function render_route( string $path, string $content ): string {
        if ( 'deal-intake-form' === $path ) {
            // Never generate a competing seller form when its authoritative plugin is absent.
            $target = self::seller_target();
            return $target ? $content . self::cta( 'Submit your property', $target ) : $content . '<p>Property intake is temporarily unavailable. <a href="' . esc_url( home_url( '/contact/' ) ) . '">Contact Algonquian Real Estate.</a></p>';
        }
        if ( in_array( $path, self::REQUEST_PATHS, true ) ) {
            if ( preg_match( '/<form\b/i', $content ) ) {
                return $content; // Do not compete with any already-rendered native form.
            }
            return $content . self::form();
        }
        if ( 'property-stewardship-services' === $path ) {
            // Replace only the audited misrouted Senior Property Assistance body at render time.
            // All original WordPress content and the distinct senior-assistance page remain intact.
            $wrong = preg_match( '/<h1[^>]*>\s*(?:<[^>]+>\s*)*Senior Property Assistance\s*(?:<\/[^>]+>\s*)*<\/h1>/i', $content );
            if ( $wrong ) {
                $content = '<section class="algq-cwf"><h1>Property Stewardship Services</h1><p>Owner-authorized observations, photographs, condition reports and local vendor coordination.</p><p>Choose a one-time check-in or discuss recurring stewardship. Scope, authorization, pricing and availability are confirmed in writing before work begins.</p><p>This is not a licensed inspection, security service, emergency service or permission to enter.</p></section>';
                if ( shortcode_exists( 'algq_property_stewardship' ) ) {
                    $content .= do_shortcode( '[algq_property_stewardship]' );
                }
            }
            return $content . self::cta( 'Request property support', self::request_url() );
        }
        if ( in_array( $path, self::SERVICE_PATHS, true ) ) {
            $content = str_replace( array( 'href="#service-request"', "href='#service-request'" ), 'href="' . esc_url( self::request_url() ) . '"', $content );
            return $content . self::cta( 'Request a service quote', self::request_url() );
        }
        if ( in_array( $path, array( 'client-portal', 'property-stewardship-portal' ), true ) ) {
            $intro = '<section class="algq-cwf"><h1>Property Stewardship Client Portal</h1><p>View authorized properties and visit reports.</p>';
            if ( ! self::can_view_stewardship() ) {
                return $intro . '<p>Authorized access is required.</p><a href="' . esc_url( wp_login_url( home_url( '/client-portal/' ) ) ) . '">Sign in</a></section>';
            }
            return $intro . '</section>' . ( shortcode_exists( 'algq_stewardship_portal' ) ? do_shortcode( '[algq_stewardship_portal]' ) : '<p>The stewardship workspace is temporarily unavailable. Contact ARE for assistance.</p>' );
        }
        // Buyer registration, login, dashboards and marketplace remain owned by their native plugins.
        return $content;
    }

    private static function cta( string $label, string $url ): string {
        return '<section class="algq-cwf"><h2>' . esc_html( $label ) . '</h2><p>An inquiry does not reserve an appointment or authorize entry. ARE confirms scope and price in writing.</p><a class="algq-cwf-button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></section>';
    }

    public static function assets(): void {
        $path = self::path();
        if ( in_array( $path, array_merge( self::REQUEST_PATHS, self::SERVICE_PATHS, array( 'property-stewardship-services', 'client-portal', 'property-stewardship-portal', 'deal-intake-form' ) ), true ) ) {
            wp_enqueue_style( 'algq-customer-workflows', plugin_dir_url( __FILE__ ) . 'assets/customer-workflows.css', array(), self::VERSION );
        }
    }

    public static function issue_token(): string {
        $seed = wp_generate_uuid4() . '.' . time();
        return $seed . '.' . hash_hmac( 'sha256', $seed, wp_salt( 'nonce' ) );
    }

    private static function token_id( string $token ): string {
        if ( ! preg_match( '/^([a-f0-9-]{36})\.([0-9]{10})\.([a-f0-9]{64})$/D', $token, $m ) ) {
            return '';
        }
        $at = (int) $m[2];
        if ( $at > time() + 15 || $at < time() - HOUR_IN_SECONDS ) {
            return '';
        }
        return hash_equals( hash_hmac( 'sha256', $m[1] . '.' . $m[2], wp_salt( 'nonce' ) ), $m[3] ) ? $m[1] : '';
    }

    private static function lock_key( string $id ): string {
        return 'algq_cwf_once_' . hash( 'sha256', $id );
    }

    private static function text( array $fields, string $name ): string {
        return isset( $fields[ $name ] ) && is_string( $fields[ $name ] ) ? sanitize_text_field( $fields[ $name ] ) : '';
    }

    private static function textarea( array $fields, string $name ): string {
        return isset( $fields[ $name ] ) && is_string( $fields[ $name ] ) ? sanitize_textarea_field( $fields[ $name ] ) : '';
    }

    public static function form(): string {
        $token = self::issue_token();
        $status = isset( $_GET['are_request'] ) && is_string( $_GET['are_request'] ) ? sanitize_key( wp_unslash( $_GET['are_request'] ) ) : '';
        $receipt = isset( $_GET['are_receipt'] ) && is_string( $_GET['are_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['are_receipt'] ) ) : '';
        $receipt_id = self::token_id( $receipt );
        $saved = $receipt_id ? (int) get_option( self::lock_key( $receipt_id ), 0 ) : 0;
        ob_start(); ?>
        <section class="algq-cwf" aria-labelledby="algq-cwf-heading">
            <h2 id="algq-cwf-heading">Request a property service quote</h2>
            <?php if ( 'received' === $status && $saved && self::TYPE === get_post_type( $saved ) ) : ?>
                <p role="status">Your inquiry was received. ARE will review it and confirm scope, price and availability. No appointment or payment has been confirmed.</p>
            <?php elseif ( 'retry' === $status ) : ?>
                <p role="alert">The request could not be confirmed. Review the required fields and try a fresh form, or contact ARE.</p>
            <?php endif; ?>
            <p>Tell us about your property and requested support. Do not include door codes, keys, financial documents or sensitive access instructions.</p>
            <form class="algq-cwf-request-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="algq_cwf_submit">
                <input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
                <?php wp_nonce_field( 'algq_cwf_request', 'nonce' ); ?>
                <label class="algq-cwf-trap" aria-hidden="true">Leave blank<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                <label>Your name <input required name="name" maxlength="120" autocomplete="name"></label>
                <label>Email <input required type="email" name="email" maxlength="190" autocomplete="email"></label>
                <label>Phone (optional) <input type="tel" name="phone" maxlength="40" autocomplete="tel"></label>
                <label>Property street address <input required name="address" maxlength="200" autocomplete="street-address"></label>
                <label>Town or city <input required name="city" maxlength="100" autocomplete="address-level2"></label>
                <label>Requested support <select required name="service"><option value="">Choose a service</option><?php foreach ( self::SERVICES as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
                <label>Preferred timing (optional) <input name="timing" maxlength="120"></label>
                <label>Visible concern or requested scope (optional) <textarea name="concerns" rows="4" maxlength="1000"></textarea></label>
                <label class="algq-cwf-checkbox"><input required type="checkbox" name="consent" value="1"> I am the owner or an authorized representative, or am requesting an initial conversation. I consent to ARE contacting me about this inquiry. This does not authorize access, charges or vendor work.</label>
                <button class="algq-cwf-button" type="submit">Submit inquiry</button>
            </form>
        </section>
        <?php return (string) ob_get_clean();
    }

    public static function accept_request( array $fields ) {
        if ( ! self::request_page_id() || ! wp_verify_nonce( self::text( $fields, 'nonce' ), 'algq_cwf_request' ) || '' !== self::text( $fields, 'website' ) || self::text( $fields, 'consent' ) !== '1' ) {
            return new WP_Error( 'invalid_request', 'Please submit a fresh form.' );
        }
        $token = self::text( $fields, 'token' );
        $token_id = self::token_id( $token );
        if ( '' === $token_id ) {
            return new WP_Error( 'expired_request', 'Please submit a fresh form.' );
        }
        $payload = array(
            'name' => self::text( $fields, 'name' ), 'email' => sanitize_email( self::text( $fields, 'email' ) ),
            'phone' => self::text( $fields, 'phone' ), 'address' => self::text( $fields, 'address' ),
            'city' => self::text( $fields, 'city' ), 'service' => self::text( $fields, 'service' ),
            'timing' => self::text( $fields, 'timing' ), 'concerns' => self::textarea( $fields, 'concerns' ),
            'consent_version' => '2027-01-01', 'received_utc' => gmdate( 'c' ),
        );
        foreach ( array( 'name' => 120, 'email' => 190, 'phone' => 40, 'address' => 200, 'city' => 100, 'timing' => 120, 'concerns' => 1000 ) as $key => $max ) {
            if ( strlen( $payload[ $key ] ) > $max ) {
                return new WP_Error( 'invalid_field', 'A field exceeds its allowed length.' );
            }
        }
        if ( ! $payload['name'] || ! is_email( $payload['email'] ) || ! $payload['address'] || ! $payload['city'] || ! isset( self::SERVICES[ $payload['service'] ] ) ) {
            return new WP_Error( 'invalid_field', 'Complete the required fields.' );
        }
        $key = self::lock_key( $token_id );
        $existing = get_option( $key, false );
        if ( false !== $existing ) {
            return (int) $existing && self::TYPE === get_post_type( (int) $existing ) ? array( 'status' => 'received', 'id' => (int) $existing, 'receipt' => $token ) : new WP_Error( 'pending_request', 'Request is still being processed.' );
        }
        $ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? 'local' );
        $rate_key = 'algq_cwf_rate_' . hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
        $rate = (int) get_transient( $rate_key );
        if ( $rate >= 6 ) {
            return new WP_Error( 'rate_limit', 'Please wait before submitting another inquiry.' );
        }
        if ( ! add_option( $key, 'pending', '', false ) ) {
            return new WP_Error( 'pending_request', 'Request is still being processed.' );
        }
        set_transient( $rate_key, $rate + 1, 10 * MINUTE_IN_SECONDS );
        $id = wp_insert_post( array( 'post_type' => self::TYPE, 'post_status' => 'private', 'post_title' => 'Service inquiry ' . strtoupper( substr( $token_id, 0, 8 ) ) ), true );
        if ( is_wp_error( $id ) || ! $id ) {
            delete_option( $key );
            return new WP_Error( 'save_failed', 'Inquiry was not saved.' );
        }
        $state = array( 'status' => 'received', 'updated_utc' => gmdate( 'c' ) );
        if ( ! add_post_meta( $id, self::PAYLOAD, wp_slash( wp_json_encode( $payload ) ), true ) || ! add_post_meta( $id, self::STATE, wp_slash( wp_json_encode( $state ) ), true ) ) {
            // Only delete the incomplete record just created by this request.
            wp_delete_post( $id, true );
            delete_option( $key );
            return new WP_Error( 'save_failed', 'Inquiry was not fully saved.' );
        }
        if ( ! update_option( $key, (string) $id, false ) ) {
            return new WP_Error( 'save_failed', 'Inquiry was saved but receipt confirmation failed. Contact ARE.' );
        }
        // Only the requester's acknowledgment; no access data, no price/payment/appointment.
        $mail = wp_mail( $payload['email'], 'Algonquian Real Estate: service inquiry received', 'We received your property-service inquiry. We will review scope, authorization, price and availability. This is not a confirmed appointment, charge or permission to enter.' );
        update_post_meta( $id, '_algq_cwf_receipt_mail_accepted', $mail ? 'yes' : 'no' );
        $staff_email = sanitize_email( (string) apply_filters( 'algq_cwf_staff_inbox', get_option( 'admin_email' ) ) );
        if ( is_email( $staff_email ) ) {
            $staff_mail = wp_mail( $staff_email, 'Algonquian Real Estate: new service inquiry', 'A new private service inquiry is available in the authorized WordPress Service Inquiries workspace. Review the record before making any quote or commitment. No property or contact information is included in this message.' );
            update_post_meta( $id, '_algq_cwf_staff_mail_accepted', $staff_mail ? 'yes' : 'no' );
        }
        self::audit( $id, 'received' );
        return array( 'status' => 'received', 'id' => (int) $id, 'receipt' => $token );
    }

    public static function submit(): void {
        self::no_cache();
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            wp_die( 'Method not allowed.', '', array( 'response' => 405 ) );
        }
        $result = self::accept_request( wp_unslash( $_POST ) );
        $args = is_wp_error( $result ) ? array( 'are_request' => 'retry' ) : array( 'are_request' => 'received', 'are_receipt' => $result['receipt'] );
        wp_safe_redirect( add_query_arg( $args, self::request_url() ), 303, 'Algonquian Customer Workflows' );
        exit;
    }

    public static function transition( int $id, string $next, array $fields ) {
        if ( ! self::can_manage() || self::TYPE !== get_post_type( $id ) || 'private' !== get_post_status( $id ) ) {
            return new WP_Error( 'forbidden', 'Unauthorized request.' );
        }
        $raw = (string) get_post_meta( $id, self::STATE, true );
        $state = json_decode( $raw, true );
        if ( ! is_array( $state ) || ! isset( $state['status'] ) ) {
            return new WP_Error( 'invalid_state', 'Request state is unavailable.' );
        }
        $allowed = array( 'received' => array( 'reviewed', 'declined' ), 'reviewed' => array( 'quoted', 'declined' ), 'quoted' => array( 'scheduled', 'declined' ), 'scheduled' => array( 'handed_off', 'declined' ), 'handed_off' => array(), 'declined' => array() );
        if ( ! in_array( $next, $allowed[ $state['status'] ] ?? array(), true ) ) {
            return new WP_Error( 'invalid_transition', 'Complete the previous workflow step.' );
        }
        if ( 'quoted' === $next ) {
            $amount = self::text( $fields, 'amount' ); $scope = self::textarea( $fields, 'scope' );
            if ( ! preg_match( '/^(?:0|[1-9][0-9]{0,5})(?:\.[0-9]{1,2})?$/D', $amount ) || ! $scope || strlen( $scope ) > 2000 ) {
                return new WP_Error( 'invalid_quote', 'Enter an agreed scope and nonnegative USD quote.' );
            }
            $state['quote_usd'] = number_format( (float) $amount, 2, '.', '' );
            $state['scope'] = $scope;
        }
        if ( 'scheduled' === $next ) {
            $appointment = self::text( $fields, 'appointment' );
            $authorization_ref = self::text( $fields, 'authorization_ref' );
            $date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $appointment, wp_timezone() );
            if ( self::text( $fields, 'authorized' ) !== '1' || ! $authorization_ref || strlen( $authorization_ref ) > 200 || ! $date || $date->format( 'Y-m-d\TH:i' ) !== $appointment || $date->getTimestamp() <= time() ) {
                return new WP_Error( 'invalid_appointment', 'Written quote acceptance, access authorization and future appointment are required.' );
            }
            $state['appointment_utc'] = $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
            $state['written_authorization_confirmed'] = true;
            $state['authorization_reference'] = $authorization_ref;
        }
        if ( 'handed_off' === $next ) {
            $client_id = absint( self::text( $fields, 'client_id' ) );
            if ( self::text( $fields, 'handoff_confirmed' ) !== '1' || ! $client_id || 'algq_stewardship' !== get_post_type( $client_id ) || in_array( get_post_status( $client_id ), array( 'trash', 'auto-draft' ), true ) || ! get_user_by( 'id', absint( get_post_meta( $client_id, '_algq_steward_owner_user_id', true ) ) ) ) {
                return new WP_Error( 'invalid_client', 'Select an existing authorized stewardship client record.' );
            }
            $state['stewardship_client_id'] = $client_id;
        }
        $state['status'] = $next;
        $state['updated_utc'] = gmdate( 'c' );
        $state['staff_user_id'] = get_current_user_id();
        if ( ! update_post_meta( $id, self::STATE, wp_slash( wp_json_encode( $state ) ), $raw ) ) {
            return new WP_Error( 'stale_state', 'Request changed; reload before trying again.' );
        }
        self::audit( $id, $next );
        return true;
    }

    private static function audit( int $id, string $status ): void {
        if ( function_exists( 'algq_log_event' ) ) {
            algq_log_event( 'customer_workflow.service_request_' . $status, array( 'record_id' => $id, 'status' => $status ), array( 'plugin' => 'algq-customer-workflows', 'object_type' => self::TYPE, 'object_id' => (string) $id ) );
        }
    }

    public static function admin_menu(): void {
        if ( self::can_manage() ) {
            add_menu_page( 'Service Inquiries', 'Service Inquiries', current_user_can( 'manage_algq_stewardship' ) ? 'manage_algq_stewardship' : 'manage_options', 'algq-customer-workflows', array( __CLASS__, 'staff_screen' ), 'dashicons-clipboard', 28 );
        }
    }

    public static function staff_screen(): void {
        if ( ! self::can_manage() ) {
            wp_die( 'Unauthorized.', '', array( 'response' => 403 ) );
        }
        $page = max( 1, absint( $_GET['paged'] ?? 1 ) );
        $q = new WP_Query( array( 'post_type' => self::TYPE, 'post_status' => 'private', 'posts_per_page' => 20, 'paged' => $page ) );
        echo '<div class="wrap"><h1>Property Service Inquiries</h1><p>Review, confirm written quotes, schedule authorized visits and link to existing stewardship records. No funds are moved here.</p>';
        foreach ( $q->posts as $record ) {
            $payload = json_decode( (string) get_post_meta( $record->ID, self::PAYLOAD, true ), true ) ?: array();
            $state = json_decode( (string) get_post_meta( $record->ID, self::STATE, true ), true ) ?: array();
            $current = (string) ( $state['status'] ?? '' );
            echo '<article class="card" style="max-width:900px"><h2>' . esc_html( $record->post_title ) . ' · ' . esc_html( $current ) . '</h2><dl>';
            foreach ( $payload as $key => $value ) { echo '<dt><strong>' . esc_html( ucfirst( str_replace( '_', ' ', $key ) ) ) . '</strong></dt><dd>' . esc_html( (string) $value ) . '</dd>'; }
            foreach ( $state as $key => $value ) { if ( 'status' !== $key ) { echo '<dt><strong>' . esc_html( ucfirst( str_replace( '_', ' ', $key ) ) ) . '</strong></dt><dd>' . esc_html( (string) $value ) . '</dd>'; } }
            echo '<dt>Acknowledgment accepted by mail transport</dt><dd>' . esc_html( (string) get_post_meta( $record->ID, '_algq_cwf_receipt_mail_accepted', true ) ) . '</dd><dt>Staff notification accepted by mail transport</dt><dd>' . esc_html( (string) get_post_meta( $record->ID, '_algq_cwf_staff_mail_accepted', true ) ) . '</dd></dl>';
            $steps = array( 'received' => 'reviewed', 'reviewed' => 'quoted', 'quoted' => 'scheduled', 'scheduled' => 'handed_off' );
            if ( isset( $steps[ $current ] ) ) {
                $next = $steps[ $current ];
                echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="algq_cwf_update"><input type="hidden" name="id" value="' . esc_attr( (string) $record->ID ) . '">';
                wp_nonce_field( 'algq_cwf_update_' . $record->ID, 'nonce' );
                if ( 'quoted' === $next ) { echo '<p><label>Written quote (USD) <input required type="number" min="0" step="0.01" name="amount"></label></p><p><label>Written service scope <textarea required name="scope" rows="3"></textarea></label></p>'; }
                if ( 'scheduled' === $next ) { echo '<p><label>Appointment (' . esc_html( wp_timezone_string() ) . ') <input required type="datetime-local" name="appointment"></label></p><p><label><input type="checkbox" required name="authorized" value="1"> I have documented the owner’s acceptance, authority, agreed scope and permitted access. No payment is implied.</label></p><p><label>Reference to written authorization (not access credentials) <input required maxlength="200" name="authorization_ref"></label></p>'; }
                if ( 'handed_off' === $next ) { echo '<p><label>Existing authorized stewardship client record ID <input required type="number" min="1" name="client_id"></label></p><p><label><input type="checkbox" required name="handoff_confirmed" value="1"> I verified the client and owner authority match this request.</label></p>'; }
                echo '<button class="button button-primary" name="next" value="' . esc_attr( $next ) . '">Mark ' . esc_html( str_replace( '_', ' ', $next ) ) . '</button></form>';
                echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="algq_cwf_update"><input type="hidden" name="id" value="' . esc_attr( (string) $record->ID ) . '">';
                wp_nonce_field( 'algq_cwf_update_' . $record->ID, 'nonce' );
                echo '<button class="button" name="next" value="declined">Decline / close inquiry</button></form>';
            }
            echo '</article>';
        }
        if ( ! $q->posts ) { echo '<p>No service inquiries yet.</p>'; }
        if ( $page > 1 ) { echo '<a href="' . esc_url( add_query_arg( array( 'page' => 'algq-customer-workflows', 'paged' => $page - 1 ), admin_url( 'admin.php' ) ) ) . '">Previous</a> '; }
        if ( $page < $q->max_num_pages ) { echo '<a href="' . esc_url( add_query_arg( array( 'page' => 'algq-customer-workflows', 'paged' => $page + 1 ), admin_url( 'admin.php' ) ) ) . '">Next</a>'; }
        echo '</div>';
    }

    public static function update_staff(): void {
        $id = absint( $_POST['id'] ?? 0 );
        if ( ! self::can_manage() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! wp_verify_nonce( self::text( wp_unslash( $_POST ), 'nonce' ), 'algq_cwf_update_' . $id ) ) {
            wp_die( 'Unauthorized.', '', array( 'response' => 403 ) );
        }
        $fields = wp_unslash( $_POST );
        $result = self::transition( $id, self::text( $fields, 'next' ), $fields );
        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ), 'Review required', array( 'response' => 400, 'back_link' => true ) );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=algq-customer-workflows' ), 303, 'Algonquian Customer Workflows' );
        exit;
    }
}

ALGQ_Customer_Workflows::init();
register_activation_hook( __FILE__, array( 'ALGQ_Customer_Workflows', 'activate' ) );
