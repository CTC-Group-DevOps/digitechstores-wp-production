<?php
class ACUI_Import{
    var $session_id = '';

    function __construct(){
    }

    static function current_user_can_export(){
        return current_user_can( apply_filters( 'acui_export_capability', 'edit_users' ) );
    }

    function hooks(){
        add_action( 'wp_ajax_acui_import_users_batch', array( $this, 'ajax_import_users_batch' ) );
        add_action( 'acui_post_import_single_user', array( $this, 'mark_user_as_imported' ), 10, 11 );
        add_action( 'wp_ajax_acui_check_local_path', array( $this, 'ajax_check_local_path' ) );
    }

    function mark_user_as_imported( $headers, $data, $user_id, $role, $positions, $form_data, $is_frontend, $is_cron, $password_changed, $created ){
        if( $user_id )
            update_user_meta( $user_id, '_acui_imported', '1' );
    }

    static function enqueue(){
        wp_enqueue_script( 'acui_import_js', plugins_url( 'assets/import.js', dirname( __FILE__ ) ), array( 'jquery' ), filemtime( plugin_dir_path( dirname( __FILE__ ) ) . 'assets/import.js' ), true );
        wp_localize_script( 'acui_import_js', 'acui_import_js_object', array(
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'starting_process' => __( 'Starting process', 'import-users-from-csv-with-meta' ),
            'step' => __( 'Step', 'import-users-from-csv-with-meta' ),
            'of_approximately' => __( 'of approximately', 'import-users-from-csv-with-meta' ),
            'steps' => __( 'steps', 'import-users-from-csv-with-meta' ),
            'error_thrown' => __( 'Error thrown on the server, cannot continue. Please check console to see full details about the error.', 'import-users-from-csv-with-meta' ),
            'pause'            => __( 'Pause', 'import-users-from-csv-with-meta' ),
            'resume'           => __( 'Resume', 'import-users-from-csv-with-meta' ),
            'stop'             => __( 'Stop', 'import-users-from-csv-with-meta' ),
            'stopped'          => __( 'Import stopped', 'import-users-from-csv-with-meta' ),
            'import_done'      => __( 'Import completed successfully.', 'import-users-from-csv-with-meta' ),
            'import_done_log'  => __( 'The results have been saved in the Log tab.', 'import-users-from-csv-with-meta' ),
            'view_log'         => __( 'View log', 'import-users-from-csv-with-meta' ),
            'new_import'       => __( 'New import', 'import-users-from-csv-with-meta' ),
            'log_url'          => admin_url( 'tools.php?page=acui&tab=log' ),
            'import_url'       => admin_url( 'tools.php?page=acui&tab=homepage' ),
            'review_nonce'     => wp_create_nonce( 'acui_review_notice' ),
        ) );
    }

    function show(){
        if ( !current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) ) {
            wp_die( __( 'You are not allowed to see this content.', 'import-users-from-csv-with-meta' ));
        }
    
        $tab = ( isset ( $_GET['tab'] ) ) ? $_GET['tab'] : 'homepage';
        $sections = $this->get_sections_from_tab( $tab );
	    $section = isset( $_GET['section'] ) ? sanitize_text_field( $_GET['section'] ) : 'main';

        $export_tab_ids = apply_filters( 'acui_export_tab_ids', array( 'export', 'frontend-export', 'cron-export' ) );
        if ( in_array( $tab, $export_tab_ids, true ) && ! self::current_user_can_export() ) {
            wp_die( __( 'You are not allowed to see this content.', 'import-users-from-csv-with-meta' ) );
        }

        if( isset( $_POST ) && !empty( $_POST ) ):
            if ( !wp_verify_nonce( $_POST['security'], 'codection-security' ) ) {
                wp_die( __( 'Nonce check failed', 'import-users-from-csv-with-meta' ) ); 
            }
    
            switch ( $tab ){
                  case 'homepage':
                    ACUISettings()->save_multiple( 'import_backend', $_POST );

                    if( isset( $_POST['uploadfile'] ) && !empty( $_POST['uploadfile'] ) ){
                        $this->fileupload_process( $_POST, false );
                        return;
                    }
                  break;
    
                  case 'frontend':
                      do_action( 'acui_frontend_save_settings', $_POST );
                  break;
    
                case 'columns':
                    do_action( 'acui_columns_save_settings', $_POST );
                  break;
    
                case 'mail-options':
                    do_action( 'acui_mail_options_save_settings', $_POST );
                  break;
    
                  case 'cron':
                      do_action( 'acui_cron_save_settings', $_POST );
                  break;

                  case 'cron-log':
                      do_action( 'acui_cron_log_action', $_POST );
                  break;
              }
        endif;
        
        $this->admin_tabs( $tab );
        $this->secondary_admin_tabs( $tab, $section, $sections );
        $this->show_notices();
        
          switch ( $tab ){
              case 'homepage' :
                ACUI_Homepage::admin_gui();	
            break;
    
            case 'export' :
                ACUI_Exporter::admin_gui();	
            break;
    
            case 'frontend':
                ACUI_Frontend::admin_gui_import();
            break;

            case 'frontend-export':
                ACUI_Frontend::admin_gui_export();
            break;
    
            case 'cron':
                ACUI_Cron::admin_gui();
            break;

            case 'cron-log':
                ACUI_Cron::admin_gui_log();
            break;
            
            case 'columns':
                ACUI_Columns::admin_gui();
            break;
    
            case 'meta-keys':
                ACUI_MetaKeys::admin_gui();
            break;
    
            case 'mail-options':
                ACUI_Email_Options::admin_gui();
            break;
    
            case 'doc':
                ACUI_Doc::message();
            break;

            case 'tools':
                ACUI_Tools::admin_gui();
            break;

            case 'log':
                ACUI_Log::admin_gui();
            break;

            case 'log-cron':
                ACUI_Log::admin_gui_cron();
            break;

            case 'log-history':
                ACUI_History::admin_gui();
            break;

            case 'help':
                ACUI_Help::message();
            break;
    
            default:
                do_action( 'acui_tab_action_' . $tab, $section );
            break;
        }
    }

    function admin_tabs( $current = 'homepage' ){
        $import_tab_ids   = apply_filters( 'acui_import_tab_ids', array( 'homepage', 'frontend', 'cron', 'cron-log' ) );
        $export_tab_ids   = apply_filters( 'acui_export_tab_ids', array( 'export', 'frontend-export', 'cron-export' ) );
        $settings_tab_ids = apply_filters( 'acui_settings_tab_ids', array( 'mail-options', 'columns', 'meta-keys', 'tools' ) );
        $log_tab_ids      = apply_filters( 'acui_log_tab_ids', array( 'log', 'log-cron', 'log-history' ) );

        $all_tabs = array(
            'homepage'        => __( 'Import', 'import-users-from-csv-with-meta' ),
            'export'          => __( 'Export', 'import-users-from-csv-with-meta' ),
            'frontend'        => __( 'Frontend', 'import-users-from-csv-with-meta' ),
            'frontend-export' => __( 'Frontend', 'import-users-from-csv-with-meta' ),
            'cron'            => __( 'Recurring import', 'import-users-from-csv-with-meta' ),
            'cron-log'        => __( 'Execution log', 'import-users-from-csv-with-meta' ),
            'cron-export'     => __( 'Recurring export', 'import-users-from-csv-with-meta' ),
            'mail-options'    => __( 'Mail options', 'import-users-from-csv-with-meta' ),
            'columns'         => __( 'Extra profile fields', 'import-users-from-csv-with-meta' ),
            'meta-keys'       => __( 'Meta keys', 'import-users-from-csv-with-meta' ),
            'doc'             => __( 'Documentation', 'import-users-from-csv-with-meta' ),
            'tools'           => __( 'Tools', 'import-users-from-csv-with-meta' ),
            'log'             => __( 'Log', 'import-users-from-csv-with-meta' ),
            'log-cron'        => __( 'Log recurring', 'import-users-from-csv-with-meta' ),
            'log-history'     => __( 'History', 'import-users-from-csv-with-meta' ),
            'help'            => __( 'More...', 'import-users-from-csv-with-meta' ),
        );

        $all_tabs = apply_filters( 'acui_tabs', $all_tabs );

        $can_export  = self::current_user_can_export();
        $in_import   = in_array( $current, $import_tab_ids );
        $in_export   = in_array( $current, $export_tab_ids ) && $can_export;
        $in_settings = in_array( $current, $settings_tab_ids );
        $in_log      = in_array( $current, $log_tab_ids );

        $grouped = array_merge( $import_tab_ids, $export_tab_ids, $settings_tab_ids, $log_tab_ids );

        echo '<div id="icon-themes" class="icon32"><br></div>';
        echo '<h2 class="nav-tab-wrapper">';

        $import_class = $in_import ? ' nav-tab-active' : '';
        echo "<a class='nav-tab$import_class' href='?page=acui&tab=homepage'>" . __( 'Import', 'import-users-from-csv-with-meta' ) . "</a>";

        if( $can_export ){
            $export_class = $in_export ? ' nav-tab-active' : '';
            echo "<a class='nav-tab$export_class' href='?page=acui&tab=export'>" . __( 'Export', 'import-users-from-csv-with-meta' ) . "</a>";
        }

        $settings_class = $in_settings ? ' nav-tab-active' : '';
        echo "<a class='nav-tab$settings_class' href='?page=acui&tab=mail-options'>" . __( 'Settings', 'import-users-from-csv-with-meta' ) . "</a>";

        $log_class = $in_log ? ' nav-tab-active' : '';
        $log_class = apply_filters( 'acui_tab_class', $log_class, 'log' );
        echo "<a class='nav-tab$log_class' href='?page=acui&tab=log'>" . esc_html( $all_tabs['log'] ) . "</a>";

        foreach( array( 'doc', 'help' ) as $tab ){
            if( !isset( $all_tabs[$tab] ) ) continue;
            $name   = $all_tabs[$tab];
            $class  = ( $tab === $current ) ? ' nav-tab-active' : '';
            $class  = apply_filters( 'acui_tab_class', $class, $tab );
            $href   = apply_filters( 'acui_tab_href', '?page=acui&tab=' . $tab, $tab );
            $target = apply_filters( 'acui_tab_target', '_self', $tab );
            echo "<a class='nav-tab$class' href='$href' target='$target'>$name</a>";
        }

        foreach( $all_tabs as $tab => $name ){
            if( in_array( $tab, $grouped ) || in_array( $tab, array( 'log', 'log-cron', 'log-history', 'doc', 'help' ) ) ) continue;
            $class  = ( $tab === $current ) ? ' nav-tab-active' : '';
            $href   = apply_filters( 'acui_tab_href', '?page=acui&tab=' . $tab, $tab );
            $target = apply_filters( 'acui_tab_target', '_self', $tab );
            echo "<a class='nav-tab$class' href='$href' target='$target'>$name</a>";
        }

        echo '</h2>';

        if( $in_import ){
            $import_subtabs = array(
                'homepage' => __( 'Backend', 'import-users-from-csv-with-meta' ),
                'frontend' => __( 'Frontend', 'import-users-from-csv-with-meta' ),
                'cron'     => __( 'Recurring', 'import-users-from-csv-with-meta' ),
                'cron-log' => __( 'Execution log', 'import-users-from-csv-with-meta' ),
            );
            echo '<div class="wp-clearfix"><ul class="acui-subsubsub">';
            foreach( $import_subtabs as $tab => $name ){
                $class = ( $tab === $current ) ? 'current' : '';
                echo '<li><a class="' . esc_attr( $class ) . '" href="' . esc_url( '?page=acui&tab=' . $tab ) . '">' . esc_html( $name ) . '</a></li>';
            }
            echo '</ul></div>';
        }

        if( $in_export ){
            $export_subtabs = array(
                'export'          => __( 'Backend', 'import-users-from-csv-with-meta' ),
                'frontend-export' => __( 'Frontend', 'import-users-from-csv-with-meta' ),
                'cron-export'     => __( 'Recurring', 'import-users-from-csv-with-meta' ),
            );
            echo '<div class="wp-clearfix"><ul class="acui-subsubsub">';
            foreach( $export_subtabs as $tab => $name ){
                $class  = ( $tab === $current ) ? 'current' : '';
                $href   = '?page=acui&tab=' . $tab;
                $target = '_self';
                if( !function_exists( 'acui_ec_check_active' ) && $tab === 'cron-export' ){
                    $name  .= ' (PRO)';
                    $href   = ACUIHelper()->premium_url( 'recurring-export-addon', 'export-tab' );
                    $target = '_blank';
                }
                echo '<li><a class="' . esc_attr( $class ) . '" href="' . esc_url( $href ) . '" target="' . esc_attr( $target ) . '">' . esc_html( $name ) . '</a></li>';
            }
            echo '</ul></div>';
        }

        if( $in_settings ){
            echo '<div class="wp-clearfix"><ul class="acui-subsubsub">';
            foreach( $all_tabs as $tab => $name ){
                if( !in_array( $tab, $settings_tab_ids ) ) continue;
                $class = ( $tab === $current ) ? 'current' : '';
                echo '<li><a class="' . esc_attr( $class ) . '" href="' . esc_url( '?page=acui&tab=' . $tab ) . '">' . esc_html( $name ) . '</a></li>';
            }
            echo '</ul></div>';
        }

        if( $in_log ){
            $log_subtabs = array(
                'log'     => __( 'Backend', 'import-users-from-csv-with-meta' ),
                'log-cron' => __( 'Recurring', 'import-users-from-csv-with-meta' ),
                'log-history' => __( 'History', 'import-users-from-csv-with-meta' ),
            );
            echo '<div class="wp-clearfix"><ul class="acui-subsubsub">';
            foreach( $log_subtabs as $tab => $name ){
                $class = ( $tab === $current ) ? 'current' : '';
                echo '<li><a class="' . esc_attr( $class ) . '" href="' . esc_url( '?page=acui&tab=' . $tab ) . '">' . esc_html( $name ) . '</a></li>';
            }
            echo '</ul></div>';
        }
    }

    static function secondary_admin_tabs( $active_tab = '', $section = '', $sections = array() ){
        if( empty( $sections ) )
            return;

        $links = array();

        foreach ( $sections as $section_id => $section_name ) {
            $tab_url = add_query_arg(
                array(
                    'page'      => 'acui',
                    'tab'       => $active_tab,
                    'section'   => $section_id,
                ),
                admin_url( 'tools.php' )
            );

            $class = ( $section === $section_id ) ? 'current' : '';
            $links[ $section_id ] = '<li class="' . esc_attr( $class ) . '"><a class="' . esc_attr( $class ) . '" href="' . esc_url( $tab_url ) . '">' . esc_html( $section_name ) . '</a><li>';
        } ?>

        <div class="wp-clearfix">
            <ul class="acui-subsubsub">
                <?php echo implode( '', $links ); ?>
            </ul>
        </div>

        <?php
    }

    function get_sections_from_tab( $tab ){
        switch ( $tab ){
            case 'homepage':
            case 'export':
            case 'frontend':
            case 'frontend-export':
            case 'columns':
            case 'meta-keys':
            case 'doc':
            case 'mail-options':
            case 'cron':
            case 'help':
              return array();
          break;
  
          default:
              return apply_filters( 'acui_tab_section_' . $tab, array() );
          break;
      }
    }

    function show_notices(){
        $notices = ACUI_Helper::get_notices();
        foreach( $notices as $notice ){
            ?>
            <div class="notice notice-success"> 
                <p><strong><?php echo $notice; ?></strong></p>
            </div>
            <?php
        }
    }

    function try_download_file( $path_to_file ){
        if( wp_http_validate_url( $path_to_file ) ){
            if ( ! function_exists( 'download_url' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            $is_google_sheet_export_csv = ( strpos( $path_to_file, 'docs.google.com/spreadsheets' ) && strpos( $path_to_file, 'output=csv' ) ) || ( strpos( $path_to_file, 'drive.google.com' ) && strpos( $path_to_file, 'export=download' ) );

            $extension = strtolower( pathinfo( (string) wp_parse_url( $path_to_file, PHP_URL_PATH ), PATHINFO_EXTENSION ) );

            if( !$is_google_sheet_export_csv && !$this->is_allowed_local_extension( 'file.' . $extension ) ){
                echo "<p>" . __( 'Error, the file is not a CSV', 'import-users-from-csv-with-meta' ) . "</p>";

                $addon_url = $this->get_file_formats_addon_url( $extension );
                if( $addon_url )
                    echo "<p>" . sprintf( __( 'XLSX, XLS, ODS and XML files can be imported with the <a href="%s" target="_blank">File Formats addon</a>.', 'import-users-from-csv-with-meta' ), esc_url( $addon_url ) ) . "</p>";
                return false;
            }

            $path_to_file = $this->fetch_remote_csv_safely( $path_to_file );

            if( is_wp_error( $path_to_file ) ){
                echo "<p>" . sprintf( __( 'Error, problems downloading the file from the URL: %s', 'import-users-from-csv-with-meta' ), $path_to_file->get_error_message() ) . "</p>";
                return false;
            }

            if( !$is_google_sheet_export_csv && 'csv' !== $extension && @rename( $path_to_file, $path_to_file . '.' . $extension ) )
                $path_to_file .= '.' . $extension;
        }

        return $path_to_file;
    }

    // Same SSRF hardening pattern used for the bp_avatar remote fetch (addons/buddypress.php):
    // reject private/loopback/link-local/CGNAT hosts, and re-validate on every redirect hop
    // instead of trusting WP core's download_url(), which follows redirects unchecked.
    function is_safe_remote_csv_url( $url ){
        if( wp_http_validate_url( $url ) === false )
            return false;

        $host = wp_parse_url( $url, PHP_URL_HOST );

        if( empty( $host ) )
            return false;

        $ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );

        if( !filter_var( $ip, FILTER_VALIDATE_IP ) )
            return false;

        $blocked_ranges = array(
            '127.0.0.0/8',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
            '169.254.0.0/16',
            '100.64.0.0/10',
            '198.18.0.0/15',
            '::1/128',
            'fc00::/7',
            'fe80::/10',
        );

        foreach( $blocked_ranges as $range ){
            if( $this->ip_in_range( $ip, $range ) )
                return false;
        }

        return true;
    }

    function ip_in_range( $ip, $range ){
        list( $subnet, $bits ) = explode( '/', $range );

        $ip_bin = inet_pton( $ip );
        $subnet_bin = inet_pton( $subnet );

        if( $ip_bin === false || $subnet_bin === false || strlen( $ip_bin ) !== strlen( $subnet_bin ) )
            return false;

        $bits = (int) $bits;
        $bytes = intdiv( $bits, 8 );
        $remainder_bits = $bits % 8;

        if( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) )
            return false;

        if( $remainder_bits === 0 )
            return true;

        $mask = chr( ( 0xFF << ( 8 - $remainder_bits ) ) & 0xFF );

        return ( $ip_bin[ $bytes ] & $mask ) === ( $subnet_bin[ $bytes ] & $mask );
    }

    function fetch_remote_csv_safely( $url, $max_redirects = 3 ){
        if( !function_exists( 'wp_tempnam' ) )
            require_once ABSPATH . 'wp-admin/includes/file.php';

        for( $i = 0; $i <= $max_redirects; $i++ ){
            if( !$this->is_safe_remote_csv_url( $url ) )
                return new WP_Error( 'acui_unsafe_url', __( 'The URL points to a host that is not allowed (private, loopback, link-local or carrier-grade NAT address).', 'import-users-from-csv-with-meta' ) );

            $tmpfname = wp_tempnam( $url );

            $response = wp_safe_remote_get( $url, array(
                'timeout'     => 300,
                'redirection' => 0,
                'stream'      => true,
                'filename'    => $tmpfname,
            ) );

            if( is_wp_error( $response ) ){
                @unlink( $tmpfname );
                return $response;
            }

            $code = wp_remote_retrieve_response_code( $response );

            if( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ){
                @unlink( $tmpfname );

                $location = wp_remote_retrieve_header( $response, 'location' );

                if( empty( $location ) )
                    return new WP_Error( 'acui_bad_redirect', __( 'The server returned a redirect without a valid destination.', 'import-users-from-csv-with-meta' ) );

                $url = WP_Http::make_absolute_url( $location, $url );
                continue;
            }

            if( $code !== 200 ){
                @unlink( $tmpfname );
                return new WP_Error( 'acui_download_failed', sprintf( __( 'The server responded with HTTP %d.', 'import-users-from-csv-with-meta' ), $code ) );
            }

            return $tmpfname;
        }

        return new WP_Error( 'acui_too_many_redirects', __( 'Too many redirects while trying to download the file.', 'import-users-from-csv-with-meta' ) );
    }

    function manage_file_upload( $path_to_file ){
        $path_to_file = wp_normalize_path( $path_to_file );
        $is_url = ( wp_http_validate_url( $path_to_file ) !== false );
        $path_to_file = $this->try_download_file( $path_to_file );

        if( validate_file( $path_to_file ) !== 0 ){
            echo "<p>" . sprintf( __( 'Error, path to file is not well written: %s', 'import-users-from-csv-with-meta' ), $path_to_file ) . "</p>";
            echo sprintf( __( 'Reload or try <a href="%s">a new import here</a>', 'import-users-from-csv-with-meta' ), get_admin_url( null, 'tools.php?page=acui&tab=homepage' ) );
            return false;
        }
        elseif( empty( $path_to_file ) || !file_exists ( $path_to_file ) ){
            echo "<p>" . __( 'Error, the file cannot be found', 'import-users-from-csv-with-meta' ) . ": $path_to_file</p>";
            echo sprintf( __( 'Reload or try <a href="%s">a new import here</a>', 'import-users-from-csv-with-meta' ), get_admin_url( null, 'tools.php?page=acui&tab=homepage' ) );
            return false;
        }
        elseif( !$is_url && !$this->is_allowed_local_csv( $path_to_file ) ){
            echo "<p>" . sprintf( __( 'Error, the local path must point to a file (%s) located inside the WordPress uploads directory', 'import-users-from-csv-with-meta' ), implode( ', ', array_unique( array_map( 'strtolower', (array) apply_filters( 'acui_allowed_upload_extensions', array( 'csv' ) ) ) ) ) ) . "</p>";
            echo sprintf( __( 'Reload or try <a href="%s">a new import here</a>', 'import-users-from-csv-with-meta' ), get_admin_url( null, 'tools.php?page=acui&tab=homepage' ) );
            return false;
        }

        return $path_to_file;
    }

    function is_allowed_local_extension( $path_to_file ){
        $allowed_extensions = array_map( 'strtolower', (array) apply_filters( 'acui_allowed_upload_extensions', array( 'csv' ) ) );

        return in_array( strtolower( pathinfo( $path_to_file, PATHINFO_EXTENSION ) ), $allowed_extensions, true );
    }

    function is_allowed_local_csv( $path_to_file ){
        if( !$this->is_allowed_local_extension( $path_to_file ) )
            return false;

        $upload_dir = wp_upload_dir();
        $real_path = realpath( $path_to_file );

        if( $real_path === false )
            return false;

        $real_path = wp_normalize_path( $real_path );

        // Sites that generate the CSV outside wp-content/uploads can widen this via code,
        // e.g. add_filter( 'acui_allowed_local_csv_base_dirs', fn( $dirs ) => array_merge( $dirs, array( '/usr/home/user/public_html/DCC/Update' ) ) );
        $allowed_base_dirs = apply_filters( 'acui_allowed_local_csv_base_dirs', array( $upload_dir['basedir'] ), $path_to_file );

        foreach( (array) $allowed_base_dirs as $base_dir ){
            $real_base = realpath( $base_dir );

            if( $real_base === false )
                continue;

            $real_base = wp_normalize_path( $real_base );

            if( strpos( $real_path, trailingslashit( $real_base ) ) === 0 )
                return true;
        }

        return false;
    }

    function get_local_path_status( $path_to_file ){
        $path_to_file = wp_normalize_path( trim( $path_to_file ) );

        if( $path_to_file === '' )
            return array( 'status' => 'empty', 'message' => __( 'Enter a path or URL first.', 'import-users-from-csv-with-meta' ) );

        if( wp_http_validate_url( $path_to_file ) !== false )
            return array( 'status' => 'url', 'message' => __( 'This is a URL. It will be downloaded at import time and is not restricted to the uploads folder.', 'import-users-from-csv-with-meta' ) );

        if( !$this->is_allowed_local_extension( $path_to_file ) )
            return array( 'status' => 'invalid', 'message' => sprintf( __( 'The path must point to a file with one of these extensions: %s.', 'import-users-from-csv-with-meta' ), implode( ', ', array_unique( array_map( 'strtolower', (array) apply_filters( 'acui_allowed_upload_extensions', array( 'csv' ) ) ) ) ) ) );

        if( !file_exists( $path_to_file ) )
            return array( 'status' => 'invalid', 'message' => __( 'The file cannot be found at that path on the server.', 'import-users-from-csv-with-meta' ) );

        if( !$this->is_allowed_local_csv( $path_to_file ) ){
            $upload_dir = wp_upload_dir();
            $allowed_base_dirs = apply_filters( 'acui_allowed_local_csv_base_dirs', array( $upload_dir['basedir'] ), $path_to_file );
            return array( 'status' => 'invalid', 'message' => sprintf( __( 'The file exists but is located outside the allowed folder(s) (%s), so the import will refuse it.', 'import-users-from-csv-with-meta' ), implode( ', ', (array) $allowed_base_dirs ) ) );
        }

        return array( 'status' => 'valid', 'message' => __( 'This path is valid and allowed.', 'import-users-from-csv-with-meta' ) );
    }

    function ajax_check_local_path(){
        check_ajax_referer( 'codection-security', 'security' );

        if( !current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
            wp_die( -1 );

        $path = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
        wp_send_json( $this->get_local_path_status( $path ) );
    }

    function fileupload_process( $form_data, $is_cron = false, $is_frontend  = false ) {
        if ( !defined( 'DOING_CRON' ) && ( !isset( $form_data['security'] ) || !wp_verify_nonce( $form_data['security'], 'codection-security' ) ) ){
            wp_die( __( 'Nonce check failed', 'import-users-from-csv-with-meta' ) ); 
        }

        global $errors;
        $result = null;

        if( empty( $_FILES['uploadfile']['name'] ) ){
            $path_to_file = $this->manage_file_upload( $form_data["path_to_file"] );
            $history_name = wp_basename( sanitize_text_field( (string) $form_data["path_to_file"] ) );

            if( $path_to_file !== false )
                $result = $this->import_users( $path_to_file, $form_data, $is_cron, $is_frontend );        
        }else{
            $history_name = sanitize_file_name( wp_unslash( $_FILES['uploadfile']['name'] ) );
            $result = $this->import_users( sanitize_text_field( $_FILES['uploadfile']['tmp_name'] ), $form_data, $is_cron, $is_frontend );
        }

        if( !$is_cron && is_array( $result ) && !empty( $result['done'] ) )
            ACUI_History::add_import( $is_frontend ? 'frontend' : 'manual', $history_name, $result['results'], $errors );
    }
    
    function fileupload_process_batch_cron( $form_data, $step = 1, $initial_row = 0 ){
        $this->session_id = isset( $form_data['acui_session_id'] ) ? sanitize_key( $form_data['acui_session_id'] ) : '';
        $path_to_file = $this->manage_file_upload( $form_data["path_to_file"] );

        if( $path_to_file !== false )
            return $this->import_users( $path_to_file, $form_data, true, false, $step, $initial_row, ACUI_IMPORT_TIME_LIMIT );

        return array( 'done' => true );
    }

    function read_first_row( $data, &$headers, &$positions, &$headers_filtered ){
        $data = apply_filters( 'pre_acui_import_header', $data );

        if( count( $data ) < 2 ){
            echo "<div id='message' class='error'>" . __( 'File must contain at least 2 columns: username and email', 'import-users-from-csv-with-meta' ) . "</div>";
            return false;
        }

        $restricted_fields = ACUIHelper()->get_restricted_fields();
        $restricted_fields_lower = array_map( 'strtolower', $restricted_fields );
        $i = 0;

        foreach ( $restricted_fields as $acui_restricted_field ) {
            $positions[ $acui_restricted_field ] = false;
        }

        foreach( $data as $element ){
            $headers[] = $element;

            $restricted_index = array_search( strtolower( $element ), $restricted_fields_lower );
            if( $restricted_index !== false )
                $positions[ $restricted_fields[ $restricted_index ] ] = $i;
            elseif( !ACUIHelper()->is_forbidden_meta_key_name( $element ) )
                $headers_filtered[] = $element;

            $i++;
        }

        $old_columns = get_option( "acui_columns" );
        if( get_option( "acui_columns_keep_existing" ) && is_array( $old_columns ) )
            update_option( "acui_columns", array_values( array_unique( array_merge( $old_columns, $headers_filtered ) ) ) );
        else
            update_option( "acui_columns", $headers_filtered );

        ACUIHelper()->print_table_header_footer( $headers );

        return true;
    }

    function prepare_array_of_data( &$data ){
        for( $i = 0; $i < count( $data ); $i++ ){
            $data[$i] = ACUIHelper()->string_conversion( $data[$i] );

            if( is_serialized( $data[$i] ) ) // serialized
                $data[$i] = @unserialize( trim( $data[$i] ), array( 'allowed_classes' => false ) );
            elseif( strpos( $data[$i], "::" ) !== false ) // list of items
                $data[$i] = ACUI_Helper::get_array_from_cell( $data[$i] );                                              
        }
    }

    function import_user( $row, $columns, $headers, $data, $positions, $form_data, $settings ){
        global $errors, $is_frontend, $is_cron;
        $data = apply_filters( 'pre_acui_import_single_user_data', $data, $headers );

        do_action( 'pre_acui_import_single_user', $headers, $data );                        

        $username = apply_filters( 'pre_acui_import_single_user_username', $data[0] );
        $data[0] = ( $username == $data[0] ) ? $username : sprintf( __( 'Converted to: %s', 'import-users-from-csv-with-meta' ), $username );
        $original_email = $data[1];
        $email = apply_filters( 'pre_acui_import_single_user_email', $data[1] );
        $data[1] = ( $email == $data[1] ) ? $email : sprintf( __( 'Converted to: %s', 'import-users-from-csv-with-meta' ), $email );

        $user_id = 0;
        
        $password_position = isset( $positions["password"] ) ? $positions["password"] : false;
        $password_changed = false;
        $password = ( $password_position === false ) ? wp_generate_password( apply_filters( 'acui_auto_password_length', 12 ), apply_filters( 'acui_auto_password_special_chars', true ), apply_filters( 'acui_auto_password_extra_special_chars', false ) ) : $data[ $password_position ];
        
        $role_position = $positions["role"];
        $role = "";
        
        $id_position = isset( $positions["id"] ) ? $positions["id"] : false;
        $id = ( empty( $id_position ) ) ? '' : $data[ $id_position ];

        $first_name_position = isset( $positions["first_name"] ) ? $positions["first_name"] : false;
        $first_name = ( $first_name_position === false ) ? '' : $data[ $first_name_position ];

        $last_name_position = isset( $positions["last_name"] ) ? $positions["last_name"] : false;
        $last_name = ( $last_name_position === false ) ? '' : $data[ $last_name_position ];

        $created = true;
        
        if( $role_position === false ){
            $role = $settings['role_default'];
        }
        else{
            $roles_cells = is_array( $data[ $role_position ] ) ? $data[ $role_position ] : explode( ',', $data[ $role_position ] );

            $roles_cells = array_map( 'trim', $roles_cells );
            
            foreach( $roles_cells as $it => $role_cell )
                $roles_cells[ $it ] = strtolower( $role_cell );
            
            $role = $roles_cells;
        }

        $no_role = ( $role == 'no_role' ) || in_array( 'no_role', $role );

        if( !$no_role && $role_position !== false ){
            $checked_roles = ACUIHelper()->check_roles( $role );

            if( !empty( $checked_roles['not_existing'] ) ){
                foreach( $checked_roles['not_existing'] as $not_existing_role ){
                    if( isset( $checked_roles['suggestions'][ $not_existing_role ] ) )
                        $errors[] = ACUIHelper()->new_error( $row, sprintf( __( 'The role "%1$s" does not exist on this site, but there is a role named like that whose slug is "%2$s": you have to use the slug of the role and not its name', 'import-users-from-csv-with-meta' ), $not_existing_role, $checked_roles['suggestions'][ $not_existing_role ] ) );
                    else
                        $errors[] = ACUIHelper()->new_error( $row, sprintf( __( 'The role "%1$s" does not exist on this site, these are the roles you can use: %2$s', 'import-users-from-csv-with-meta' ), $not_existing_role, implode( ', ', array_keys( ACUIHelper()->get_editable_roles( false ) ) ) ) );
                }

                return array( 'result' => 'ignored', 'user_id' => $user_id );
            }

            if( !empty( $checked_roles['not_editable'] ) ){
                $errors[] = ACUIHelper()->new_error( $row, sprintf( __( 'The role "%1$s" exists but you are not allowed to assign it, probably because another plugin or your own role limits which roles you can manage: you can only assign %2$s', 'import-users-from-csv-with-meta' ), implode( '", "', $checked_roles['not_editable'] ), implode( ', ', array_keys( ACUIHelper()->get_editable_roles( false ) ) ) ) );
                return array( 'result' => 'ignored', 'user_id' => $user_id );
            }

            if( empty( $checked_roles['roles'] ) ){
                $errors[] = ACUIHelper()->new_error( $row, __( 'The role column is empty on this row, you have to write at least one role or use "no_role" if you do not want to assign any', 'import-users-from-csv-with-meta' ) );
                return array( 'result' => 'ignored', 'user_id' => $user_id );
            }

            $role = $checked_roles['roles'];
        }

        if( !empty( $email ) && ( ( sanitize_email( $email ) == '' ) ) ){ // if email is invalid
            $errors[] = ACUIHelper()->new_error( $row,  sprintf( __( 'Invalid email "%s"', 'import-users-from-csv-with-meta' ), $email ) );
            $data[0] = __('Invalid email','import-users-from-csv-with-meta')." ($email)";
            return array( 'result' => 'ignored', 'user_id' => $user_id );
        }
        elseif( empty( $email ) ) {
            $errors[] = ACUIHelper()->new_error( $row,  __( 'Email not specified', 'import-users-from-csv-with-meta' ) );
            $data[0] = __( 'Email not specified', 'import-users-from-csv-with-meta' );
            return array( 'result' => 'ignored', 'user_id' => $user_id );
        }

        if( !empty( $id ) ){ // if user have used id
            if( ACUIHelper()->user_id_exists( $id ) ){
                if( $settings['update_existing_users'] == 'no' ){
                    $errors[] = ACUIHelper()->new_error( $row,  sprintf( __( 'User with ID "%s" exists, we ignore it', 'import-users-from-csv-with-meta' ), $id ), 'notice' );
                    return array( 'result' => 'ignored', 'user_id' => $user_id );
                }

                // we check if username is the same than in row
                $user = get_user_by( 'ID', $id );

                if( $user->user_login == $username ){
                    $user_id = $id;
                    
                    if( $password !== "" && $settings['update_allow_update_passwords'] == 'yes' && $user_id != get_current_user_id() && current_user_can( 'edit_user', $user_id ) ){
                        wp_set_password( $password, $user_id );
                        $password_changed = true;
                    }

                    $new_user_id = ACUIHelper()->maybe_update_email( $user_id, $email, $password, $settings['update_emails_existing_users'], $original_email, $first_name, $last_name );
                    if( empty( $new_user_id ) ){
                        $errors[] = ACUIHelper()->new_error( $row,  sprintf( __( 'User with email "%s" exists, we ignore it', 'import-users-from-csv-with-meta' ), $email ), 'notice' );
                        return array( 'result' => 'ignored', 'user_id' => $user_id );
                    }
                    
                    if( is_wp_error( $new_user_id ) ){
                        $errors[] = ACUIHelper()->new_error( $row,  $new_user_id->get_error_message() );     
                        $data[0] = $new_user_id->get_error_message();
                        $created = false;
                    }
                    elseif( $new_user_id == $user_id)
                        $created = false;
                    else{
                        $user_id = $new_user_id;
                        $new_user = get_user_by( 'id', $new_user_id );
                        $data[0] = sprintf( __( 'Email has changed, new user created with username %s', 'import-users-from-csv-with-meta' ), $new_user->user_login );
                        $errors[] = ACUIHelper()->new_error( $row,  $data[0], 'notice' );
                        $created = true;
                    }
                }
                else{
                    $errors[] = ACUIHelper()->new_error( $row,  sprintf( __( 'Problems with ID "%s" username is not the same in the CSV and in database', 'import-users-from-csv-with-meta' ), $id ) );
                    return array( 'result' => 'ignored', 'user_id' => $user_id );
                }
            }
            else{
                $user_id = wp_insert_user( array(
                    'ID'		  =>  $id,
                    'user_login'  =>  $username,
                    'user_email'  =>  $email,
                    'user_pass'   =>  $password
                ) );

                $created = true;
                $password_changed = true;
            }
        }
        elseif( username_exists( $username ) ){
            $user_object = get_user_by( "login", $username );
            $user_id = $user_object->ID;

            if( $settings['update_existing_users'] == 'no' ){
                $errors[] = ACUIHelper()->new_error( $row,  sprintf( __( 'User with username "%s" exists, we ignore it', 'import-users-from-csv-with-meta' ), $username ), 'notice' );
                return array( 'result' => 'ignored', 'user_id' => $user_id );
            }
            
            if( $password !== "" && $settings['update_allow_update_passwords'] == 'yes' && $user_id != get_current_user_id() && current_user_can( 'edit_user', $user_id ) ){
                wp_set_password( $password, $user_id );
                $password_changed = true;
            }

            $new_user_id = ACUIHelper()->maybe_update_email( $user_id, $email, $password, $settings['update_emails_existing_users'], $original_email, $first_name, $last_name );
            if( empty( $new_user_id ) ){
                $errors[] = ACUIHelper()->new_error( $row,  sprintf( __( 'User with email "%s" exists with other username, it will be ignored', 'import-users-from-csv-with-meta' ), $email ), 'notice' );
                return array( 'result' => 'ignored', 'user_id' => $new_user_id );
            }
            
            if( is_wp_error( $new_user_id ) ){
                $data[0] = $new_user_id->get_error_message();
                $errors[] = ACUIHelper()->new_error( $row,  $data[0] );
                $created = false;
            }
            elseif( $new_user_id == $user_id)
                $created = false;
            else{
                $user_id = $new_user_id;
                $new_user = get_user_by( 'id', $new_user_id );
                $data[0] = sprintf( __( 'Email has changed, new user created with username %s', 'import-users-from-csv-with-meta' ), $new_user->user_login );
                $errors[] = ACUIHelper()->new_error( $row,  $data[0], 'warning' );     
                $created = true;
            }
        }
        elseif( email_exists( $email ) && $settings['allow_multiple_accounts'] == "not_allowed" ){ // if the email is registered, we take the user from this and we don't allow repeated emails
            if( $settings['update_existing_users'] == 'no' ){
                $errors[] = ACUIHelper()->new_error( $row, sprintf( __( 'The email %s already exists in the system but is used by a different user than the one indicated in the CSV', 'import-users-from-csv-with-meta' ), $email ), 'warning' );
                return array( 'result' => 'ignored', 'user_id' => $user_id );
            }

            $user_object = get_user_by( "email", $email );
            $user_id = $user_object->ID;
            
            $data[0] = sprintf( __( 'User already exists as: %s (in this CSV file, it is called: %s)', 'import-users-from-csv-with-meta' ), $user_object->user_login, $username );
            $errors[] = ACUIHelper()->new_error( $row, $data[0], 'warning' );

            if( $password !== "" && $settings['update_allow_update_passwords'] == 'yes' && $user_id != get_current_user_id() && current_user_can( 'edit_user', $user_id ) ){
                wp_set_password( $password, $user_id );
                $password_changed = true;
            }

            $created = false;
        }
        elseif( email_exists( $email ) && $settings['allow_multiple_accounts'] == "allowed" ){ // if the email is registered and repeated emails are allowed
            // if user is new, but the password in csv is empty, generate a password for this user
            if( $password === "" ) {
                $password = wp_generate_password( apply_filters( 'acui_auto_password_length', 12 ), apply_filters( 'acui_auto_password_special_chars', true ), apply_filters( 'acui_auto_password_extra_special_chars', false ) );
            }
            
            $hacked_email = ACUI_AllowMultipleAccounts::hack_email( $email );
            $user_id = wp_create_user( $username, $password, $hacked_email );
            ACUI_AllowMultipleAccounts::hack_restore_remapped_email_address( $user_id, $email );
        }
        else{
            // if user is new, but the password in csv is empty, generate a password for this user
            if( $password === "" ) {
                $password = wp_generate_password( apply_filters( 'acui_auto_password_length', 12 ), apply_filters( 'acui_auto_password_special_chars', true ), apply_filters( 'acui_auto_password_extra_special_chars', false ) );
            }
            
            $user_id = wp_create_user( $username, $password, $email );
            $password_changed = true;
        }
        
        if( is_wp_error( $user_id ) ){ // in case the user is generating errors after this checks
            $errors[] = ACUIHelper()->new_error( $row, sprintf( __( 'Problems with user: "%s" does not exist, error: %s', 'import-users-from-csv-with-meta' ), $username, $user_id->get_error_message() ) );
            return array( 'result' => 'ignored', 'user_id' => 0 );
        }

        $user_object = new WP_User( $user_id );

        $protected_user = !$created && ( !empty( array_intersect( apply_filters( 'acui_protected_roles', array( 'administrator' ) ), ACUIHelper()->get_roles_by_user_id( $user_id ) ) ) || ( is_multisite() && is_super_admin( $user_id ) && !is_super_admin() ) );

        if( $created || $settings['update_roles_existing_users'] != 'no' ){
            
            if( !$protected_user ){
                
                $can_promote_users = ( $settings['caller_can_promote_users'] !== null ) ? (bool) $settings['caller_can_promote_users'] : current_user_can( 'promote_users' );

                if( ( $settings['update_roles_existing_users'] == 'yes' && $can_promote_users ) || $created ){
                    $default_roles = $user_object->roles;
                    foreach ( $default_roles as $default_role ) {
                        $user_object->remove_role( $default_role );
                    }
                }

                if( !$no_role && ( $settings['update_roles_existing_users'] == 'yes' || $settings['update_roles_existing_users'] == 'yes_no_override' || $created ) ){
                    if( !empty( $role ) && !$can_promote_users ){
                        $errors[] = ACUIHelper()->new_error( $row, __( 'You are not allowed to assign roles, the requested role was ignored.', 'import-users-from-csv-with-meta' ), 'warning' );
                        $role = array();
                    }

                    if( !empty( $role ) ){
                        $editable_roles = array_change_key_case( ACUIHelper()->get_editable_roles(), CASE_LOWER );
                        $role = array_filter( (array) $role, function( $single_role ) use ( $editable_roles ) {
                            return array_key_exists( strtolower( trim( $single_role ) ), $editable_roles );
                        } );
                    }

                    $can_create_users = ( $settings['caller_can_promote_users'] !== null ) ? $can_promote_users : current_user_can( 'create_users' );
                    if( !empty( $role ) && in_array( 'administrator', array_map( function( $single_role ){ return strtolower( trim( $single_role ) ); }, (array) $role ), true ) && !$can_create_users ){
                        $errors[] = ACUIHelper()->new_error( $row, __( 'Assigning the administrator role requires the create_users capability; the administrator role was ignored for this row.', 'import-users-from-csv-with-meta' ), 'warning' );
                        $role = array_filter( (array) $role, function( $single_role ){
                            return strtolower( trim( $single_role ) ) !== 'administrator';
                        } );
                    }

                    if( !empty( $role ) ){
                        if( is_array( $role ) ){
                            foreach( $role as $single_role ){
                                $user_object->add_role( $single_role );
                            }
                        }
                        else{
                            $user_object->add_role( $role );
                        }
                    }

                    $invalid_roles = array();
                    if( !empty( $role ) ){
                        if( !is_array( $role ) ){
                            $role_tmp = $role;
                            $role = array();
                            $role[] = $role_tmp;
                        }

                        foreach ($role as $single_role) {
                            if( get_role( $single_role ) ){
                                $user_object->add_role( $single_role );
                            }
                            else{
                                $invalid_roles[] = trim( $single_role );
                            }
                        }
                    }

                    if ( !empty( $invalid_roles ) ){
                        if( count( $invalid_roles ) == 1 )
                            $data[0] = __('Invalid role','import-users-from-csv-with-meta').' (' . reset( $invalid_roles ) . ')';
                        else
                            $data[0] = __('Invalid roles','import-users-from-csv-with-meta').' (' . implode( ', ', $invalid_roles ) . ')';
                
                        $errors[] = ACUIHelper()->new_error( $row, $data[0], 'warning' );  
                    }
                }
            }
        }

        // Multisite add user to current blog
        if( is_multisite() && !( $protected_user && is_user_member_of_blog( $user_id, get_current_blog_id() ) ) ){
            if( $created || $settings['update_roles_existing_users'] != 'no' ){
                if( empty( $role ) ){
                    if( !$created && $settings['update_roles_existing_users'] == 'yes_no_override' && is_user_member_of_blog( $user_id, get_current_blog_id() ) )
                        $role = array();
                    else
                        $role = 'subscriber';
                }

                if( !is_array( $role ) ){
                    add_user_to_blog( get_current_blog_id(), $user_id, $role );
                }
                else{
                    foreach( $role as $single_role ){
                        $user_object->add_role( $single_role );
                    }
                }
            }
            elseif( $settings['update_roles_existing_users'] == 'no' && !is_user_member_of_blog( $user_id, get_current_blog_id() ) ){
                add_user_to_blog( get_current_blog_id(), $user_id, 'subscriber' );
            }                            
        }

        if( $columns > 2 ){
            for( $i = 2 ; $i < $columns; $i++ ):
                $data[$i] = apply_filters( 'pre_acui_import_single_user_single_data', $data[$i], $headers[$i], $i );

                if( !empty( $data ) ){
                    if( strtolower( $headers[ $i ] ) == "password" ){ // passwords -> continue
                        continue;
                    }
                    elseif( strtolower( $headers[ $i ] ) == "user_pass" ){ // hashed pass
                        if( !$created && $settings['update_allow_update_passwords'] == 'no' )
                            continue;

                        if( !$created && $user_id == get_current_user_id() )
                            continue;

                        if( !$created && !current_user_can( 'edit_user', $user_id ) )
                            continue;

                        global $wpdb;
                        $wpdb->update( $wpdb->users, array( 'user_pass' => wp_slash( $data[ $i ] ) ), array( 'ID' => $user_id ) );
                        wp_cache_delete( $user_id, 'users' );
                        continue;
                    }
                    elseif( in_array( $headers[ $i ], ACUIHelper()->get_wp_users_fields() ) ){ // wp_user data
                        if( $data[ $i ] === '' && $settings['empty_cell_action'] == "leave" ){
                            continue;
                        }
                        elseif( !$created && !current_user_can( 'edit_user', $user_id ) ){
                            continue;
                        }
                        else{
                            wp_update_user( array( 'ID' => $user_id, $headers[ $i ] => $data[ $i ] ) );
                            continue;
                        }
                    }
                    elseif( in_array( $headers[ $i ], ACUIHelper()->get_not_meta_fields() ) ){
                        continue;
                    }
                    elseif( ACUIHelper()->is_forbidden_meta_key( $headers[ $i ], $user_id ) ){ // sensitive keys (e.g. wp_capabilities) are never writable as arbitrary meta
                        continue;
                    }
                    else{
                        if( !$created && !current_user_can( 'edit_user', $user_id ) ){
                            continue;
                        }

                        if( $data[ $i ] === '' ){
                            if( $settings['empty_cell_action'] == "delete" )
                                delete_user_meta( $user_id, $headers[ $i ] );
                            else
                                continue;
                        }
                        else{
                            if( is_object( $data[ $i ] ) && get_class( $data[ $i ] ) === '__PHP_Incomplete_Class' )
                                $errors[] = ACUIHelper()->new_error( $row, __( 'Invalid value __PHP_Incomplete_Class', 'import-users-from-csv-with-meta' ), 'warning' );
                            else
                                update_user_meta( $user_id, $headers[ $i ], $data[ $i ] );

                            continue;
                        }
                    }

                }
            endfor;
        }

        ACUIHelper()->print_row_imported( $row, $data, $errors );

        do_action( 'acui_post_import_single_user', $headers, $data, $user_id, $role, $positions, $form_data, $is_frontend, $is_cron, $password_changed, $created, $row );

        $mail_for_this_user = false;
        if( $is_cron ){
            if( get_option( "acui_cron_send_mail" ) ){
                if( $created || ( !$created && get_option( "acui_cron_send_mail_updated" ) ) ){
                    $mail_for_this_user = true;
                }							
            }
        }
        else{
            if( isset( $form_data["sends_email"] ) && $form_data["sends_email"] ){
                if( $created || ( !$created && ( isset( $form_data["send_email_updated"] ) && $form_data["send_email_updated"] ) ) )
                    $mail_for_this_user = true;
            }
        }

        // wordpress default user created and edited emails
        if( get_option('acui_automatic_created_edited_wordpress_email') === 'true' ){
            ( $created ) ? do_action( 'register_new_user', $user_id ) : do_action( 'edit_user_created_user', $user_id, 'both' );
        }
            
        // send email
        $mail_for_this_user = apply_filters( 'acui_send_email_for_user', $mail_for_this_user, $headers, $data, $user_id, $role, $positions, $form_data, $is_frontend, $is_cron, $password_changed );

        if( isset( $mail_for_this_user ) && $mail_for_this_user ){
            if( !$created && $settings['update_allow_update_passwords'] == 'no' )
                $password = __( 'Password has not been changed', 'import-users-from-csv-with-meta' );

            ACUI_Email_Options::send_email( $user_object, $positions, $headers, $data, $created, $password );
        }

        return array( 'result' => ( $created ) ? 'created' : 'updated', 'user_id' => $user_id, 'role' => is_array( $role ) ? $role : array( $role ) );
    }

    function prepare_settings( $form_data ){
        global $is_cron;

        $settings = array();

        $settings['update_existing_users'] = isset( $form_data["update_existing_users"] ) ? sanitize_text_field( $form_data["update_existing_users"] ) : '';

        $role_default = isset( $form_data["role"] ) ? $form_data["role"] : array( '' );
        if( !is_array( $role_default ) )
            $role_default = array( $role_default );
        array_walk( $role_default, 'sanitize_text_field' );
        $role_default = array_values( array_filter( $role_default ) );

        if( isset( $form_data['acui_role_mode'] ) && $form_data['acui_role_mode'] === 'default' )
            $role_default = array( get_option( 'default_role', 'subscriber' ) );
        $settings['role_default'] = $role_default;
        
        $settings['update_emails_existing_users'] = isset( $form_data["update_emails_existing_users"] ) ? sanitize_text_field( $form_data["update_emails_existing_users"] ) : 'yes';
        $settings['update_roles_existing_users'] = isset( $form_data["update_roles_existing_users"] ) ? sanitize_text_field( $form_data["update_roles_existing_users"] ) : 'no';
        $settings['update_allow_update_passwords'] = isset( $form_data["update_allow_update_passwords"] ) ? sanitize_text_field( $form_data["update_allow_update_passwords"] ) : 'yes';
        $settings['empty_cell_action'] = isset( $form_data["empty_cell_action"] ) ? sanitize_text_field( $form_data["empty_cell_action"] ) : '';
        $settings['delete_users_not_present'] = isset( $form_data["delete_users_not_present"] ) ? sanitize_text_field( $form_data["delete_users_not_present"] ) : '';
        $settings['delete_users_assign_posts'] = isset( $form_data["delete_users_assign_posts"] ) ? sanitize_text_field( $form_data["delete_users_assign_posts"] ) : '';
        $settings['delete_users_only_specified_role'] = isset( $form_data["delete_users_only_specified_role"] ) ? sanitize_text_field( $form_data["delete_users_only_specified_role"] ) : false;			
        $settings['change_role_not_present'] = isset( $form_data["change_role_not_present"] ) ? sanitize_text_field( $form_data["change_role_not_present"] ) : '';
        $settings['change_role_not_present_role'] = isset( $form_data["change_role_not_present_role"] ) ? sanitize_text_field( $form_data["change_role_not_present_role"] ) : '';
        $settings['not_present_same_role'] = isset( $form_data["not_present_same_role"] ) ? sanitize_text_field( $form_data["not_present_same_role"] ) : 'no';
        $settings['not_present_only_imported'] = isset( $form_data["not_present_only_imported"] ) ? sanitize_text_field( $form_data["not_present_only_imported"] ) : 'no';
        // The pre-recorded promote_users/create_users decision is only trustworthy on the
        // cron path, where it was derived from a capability at schedule time. On every
        // request-driven path $form_data is the raw request, so a caller could set this
        // value themselves; force it to null there so the checks fall back to
        // current_user_can() for the user actually making the request.
        $settings['caller_can_promote_users'] = ( $is_cron && array_key_exists( 'caller_can_promote_users', $form_data ) ) ? $form_data['caller_can_promote_users'] : null;

        if( $is_cron ){
            $settings['allow_multiple_accounts'] = ( get_option( "acui_cron_allow_multiple_accounts" ) == "allowed" ) ? "allowed" : "not_allowed";
        }
        else {
            $settings['allow_multiple_accounts'] = ( empty( $form_data["allow_multiple_accounts"] ) ) ? "not_allowed" : sanitize_text_field( $form_data["allow_multiple_accounts"] );
        }

        return $settings;
    }

    function time_exceeded( $time_start, $time_per_step ){
        if( $time_per_step == -1 )
            return false;

        return ( microtime( true ) - $time_start ) >= $time_per_step;
    }

    function ajax_import_users_batch(){
        check_ajax_referer( 'codection-security', 'security' );

        if( !current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
            wp_die( __( 'Only users who are allowed to create users can import them.', 'import-users-from-csv-with-meta' ) );

        $step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 1;
        $row = isset( $_POST['row'] ) ? absint( $_POST['row'] ) : 0;
        $file = '';
        $is_temporary_file = false;
        $batch_file_key = 'acui_import_batch_file_' . get_current_user_id();
        $this->session_id = 'u' . get_current_user_id();

        // On first step, we might need to handle the upload if it's there
        if( $step == 1 ){
            $previous_batch_file = get_transient( $batch_file_key );
            if( is_array( $previous_batch_file ) && !empty( $previous_batch_file['temporary'] ) && !empty( $previous_batch_file['path'] ) )
                @unlink( $previous_batch_file['path'] );

            delete_transient( $batch_file_key );

            $wizard_state = get_option( ACUI_Wizard::state_key() );
            $history_name = ( is_array( $wizard_state ) && !empty( $wizard_state['name'] ) ) ? $wizard_state['name'] : '';
            $wizard_file = ACUI_Wizard::build_import_file( wp_unslash( $_POST ) );

            if( is_wp_error( $wizard_file ) )
                wp_send_json_error( array( 'message' => $wizard_file->get_error_message() ) );

            if( $wizard_file ){
                $file = $wizard_file;
                $is_temporary_file = true;
            }
            elseif( !empty( $_FILES['uploadfile']['error'] ) && (int) $_FILES['uploadfile']['error'] !== UPLOAD_ERR_NO_FILE ){
                wp_send_json_error( array( 'message' => ACUI_Private_Files::upload_error_message( $_FILES['uploadfile']['error'] ) ) );
            }
            elseif( !empty( $_FILES['uploadfile']['tmp_name'] ) ){
                $history_name = sanitize_file_name( wp_unslash( $_FILES['uploadfile']['name'] ) );
                $original_ext = strtolower( pathinfo( $_FILES['uploadfile']['name'], PATHINFO_EXTENSION ) );
                $allowed_extensions = apply_filters( 'acui_allowed_upload_extensions', array( 'csv' ) );
                if( !in_array( $original_ext, $allowed_extensions, true ) ){
                    $addon_url = $this->get_file_formats_addon_url( $original_ext );

                    if( $addon_url )
                        wp_send_json_error( array(
                            'message'   => __( 'Invalid file type. XLSX, XLS, ODS and XML files can be imported with the File Formats addon. Do you want to see it?', 'import-users-from-csv-with-meta' ),
                            'addon_url' => $addon_url,
                        ) );

                    wp_send_json_error( array( 'message' => __( 'Invalid file type.', 'import-users-from-csv-with-meta' ) ) );
                }
                $file = ACUI_Private_Files::save_upload( $_FILES['uploadfile'], 'acui-import-' . get_current_user_id() . '-' . ACUI_Private_Files::random_token() . '.' . $original_ext );
                if( is_wp_error( $file ) )
                    wp_send_json_error( array( 'message' => $file->get_error_message() ) );
                $is_temporary_file = true;
            }
            elseif( !empty( $_POST['path_to_file'] ) ){
                $history_name = wp_basename( sanitize_text_field( wp_unslash( $_POST['path_to_file'] ) ) );
                $file = $this->manage_file_upload( $_POST['path_to_file'] );
            }

            if( !empty( $file ) )
                set_transient( $batch_file_key, array( 'path' => $file, 'temporary' => $is_temporary_file, 'name' => isset( $history_name ) ? $history_name : '' ), HOUR_IN_SECONDS );
        }
        else{
            $batch_file = get_transient( $batch_file_key );

            if( is_array( $batch_file ) && !empty( $batch_file['path'] ) ){
                $file = $batch_file['path'];
                $is_temporary_file = !empty( $batch_file['temporary'] );
            }
        }

        if( empty( $file ) || !file_exists( $file ) ){
            wp_send_json_error( array( 'message' => __( 'File not found', 'import-users-from-csv-with-meta' ) ) );
        }

        $form_data = array();
        if( isset( $_POST['form'] ) )
            parse_str( $_POST['form'], $form_data );
        else
            $form_data = $_POST;

        // If it's step 1, we also need to get total rows
        $total_rows = 0;
        if( $step == 1 ){
            $handle = fopen( $file, "r" );
            while( !feof( $handle ) ){
                fgets( $handle );
                $total_rows++;
            }
            fclose( $handle );
            // Subtract header row
            $total_rows = max( 0, $total_rows - 1 );
            set_transient( 'acui_import_total_rows', $total_rows, HOUR_IN_SECONDS );
        }
        else{
            $total_rows = get_transient( 'acui_import_total_rows' );
        }

        ob_start();
        $import_status = $this->import_users( $file, $form_data, false, false, $step, $row, ACUI_IMPORT_TIME_LIMIT, $total_rows, true );
        $log = ob_get_clean();

        if( !empty( $import_status['aborted'] ) ){
            if( $is_temporary_file )
                @unlink( $file );

            delete_transient( $batch_file_key );
            delete_transient( 'acui_import_log_accumulate' );

            wp_send_json_error( array( 'message' => wp_strip_all_tags( $log ) ) );
        }

        // Accumulate log across batches for Log tab
        if ( $step == 1 ) {
            set_transient( 'acui_import_log_accumulate', $log, HOUR_IN_SECONDS );
        } else {
            $accumulated = get_transient( 'acui_import_log_accumulate' );
            set_transient( 'acui_import_log_accumulate', ( $accumulated !== false ? $accumulated : '' ) . $log, HOUR_IN_SECONDS );
        }

        $next_row = $import_status['row'];
        $percentage = $total_rows ? min( 100, floor( ( $next_row / ( $total_rows + 1 ) ) * 100 ) ) : 100;

        // Results data from import_users() for live progress
        $results_data = isset( $import_status['results'] ) ? $import_status['results'] : array( 'created' => 0, 'updated' => 0, 'deleted' => 0 );
        $errors_count = isset( $import_status['errors_count'] ) ? $import_status['errors_count'] : 0;

        if( $import_status['done'] ){
            // Finalize
            $state = $this->get_batch_state();
            $this->delete_batch_state();

            $users_created = isset( $state['users_created'] ) ? $state['users_created'] : array();
            $users_updated = isset( $state['users_updated'] ) ? $state['users_updated'] : array();
            $users_ignored = isset( $state['users_ignored'] ) ? $state['users_ignored'] : array();
            $users_deleted = isset( $state['users_deleted'] ) ? $state['users_deleted'] : array();

            if( !is_array( $users_created ) ) $users_created = array();
            if( !is_array( $users_updated ) ) $users_updated = array();
            if( !is_array( $users_ignored ) ) $users_ignored = array();
            if( !is_array( $users_deleted ) ) $users_deleted = array();

            do_action( 'acui_after_import_users', $users_created, $users_updated, $users_deleted, $users_ignored );

            // Generate results HTML for the Log tab
            $errors_for_log = isset( $state['errors'] ) ? $state['errors'] : array();
            if( !is_array( $errors_for_log ) ) $errors_for_log = array();

            ob_start();
            ACUIHelper()->print_errors( $errors_for_log );
            $html_errors = ob_get_clean();

            ob_start();
            ACUIHelper()->print_results( $results_data, $errors_for_log );
            $html_summary = ob_get_clean();

            $full_log  = get_transient( 'acui_import_log_accumulate' );
            $html_rows = $full_log !== false ? $full_log : $log;

            // Save structured log for the Log tab (manual imports only)
            update_option( 'acui_last_import_log', array(
                'date'         => current_time( 'mysql' ),
                'html'         => $html_summary . $html_errors . $html_rows, // legacy fallback
                'html_rows'    => $html_rows,
                'html_errors'  => $html_errors,
                'html_summary' => $html_summary,
                'source'       => 'manual',
            ), false );
            delete_transient( 'acui_import_log_accumulate' );

            $batch_file_info = get_transient( $batch_file_key );
            ACUI_History::add_import( 'manual', ( is_array( $batch_file_info ) && !empty( $batch_file_info['name'] ) ) ? $batch_file_info['name'] : '', $results_data, $errors_for_log, count( $users_ignored ) );

            // Clean up file if it was our temporary one
            if( $is_temporary_file )
                @unlink( $file );

            delete_transient( $batch_file_key );

            wp_send_json_success( array(
                'step' => 'done',
                'percentage' => 100,
                'log' => $log,
                'results' => $results_data,
                'errors_count' => $errors_count,
                'addon_notice' => $this->get_no_email_addon_notice( $errors_for_log ) . apply_filters( 'acui_import_result_addon_notice', '', $results_data, $errors_for_log ),
                'recurring_notice' => $this->get_recurring_import_notice( $form_data, $results_data ),
                'review_notice' => ACUI_Review_Notice::get_html( $results_data, isset( $state['errors_totals'] ) ? $state['errors_totals'] : array() ),
            ) );
        }
        else{
            wp_send_json_success( array(
                'step' => $step + 1,
                'row' => $next_row,
                'percentage' => $percentage,
                'total_steps' => ceil( $total_rows / ACUI_IMPORT_BATCH_SIZE ),
                'log' => $log,
                'results' => $results_data,
                'errors_count' => $errors_count
            ) );
        }
    }

    function get_no_email_addon_notice( $errors ){
        if( function_exists( 'acui_ane_check_active' ) )
            return '';

        $rows_without_email = ACUIHelper()->count_errors_with_message( $errors, __( 'Email not specified', 'import-users-from-csv-with-meta' ) );

        if( !$rows_without_email )
            return '';

        return '<div class="notice notice-info inline acui-addon-notice" style="margin:0 0 16px;"><p>'
            . sprintf( _n( '%d row was skipped because it has no email.', '%d rows were skipped because they have no email.', $rows_without_email, 'import-users-from-csv-with-meta' ), $rows_without_email ) . ' '
            . sprintf( __( 'With the <a href="%s" target="_blank">Allow No Email addon</a> you can import users without an email address.', 'import-users-from-csv-with-meta' ), esc_url( ACUIHelper()->premium_url( 'allow-no-email-addon', 'import-result-no-email' ) ) )
            . '</p></div>';
    }

    function get_recurring_import_notice( $form_data, $results ){
        if( !isset( $form_data['acui_file_source'] ) || $form_data['acui_file_source'] !== 'path' )
            return '';

        if( ( (int) $results['created'] + (int) $results['updated'] ) === 0 )
            return '';

        if( function_exists( 'acui_ic_check_active' ) ){
            $text = __( 'Do you need to repeat this import? Create a recurring import task with the same file and it will run by itself.', 'import-users-from-csv-with-meta' );
            $button = '<a href="' . esc_url( admin_url( 'tools.php?page=acui&tab=cron-import&section=new_edit' ) ) . '" class="button">' . __( 'Create a recurring task', 'import-users-from-csv-with-meta' ) . '</a>';
        }
        else{
            $addon_button = '<a href="' . esc_url( ACUIHelper()->premium_url( 'recurring-import-addon', 'import-result-recurring' ) ) . '" target="_blank" class="button button-primary">' . __( 'See the Recurring Import addon', 'import-users-from-csv-with-meta' ) . '</a>';
            $advantages = '<ul class="acui-recurring-notice__list">'
                . '<li>' . __( 'Unlimited tasks: several files or URLs, not just one', 'import-users-from-csv-with-meta' ) . '</li>'
                . '<li>' . __( 'The columns mapped like in this assistant, so the file can keep its own column names and order', 'import-users-from-csv-with-meta' ) . '</li>'
                . '<li>' . __( 'Each task with its own schedule, role, users not present rules and file handling', 'import-users-from-csv-with-meta' ) . '</li>'
                . '<li>' . __( 'An email to you or your team when each run finishes, with your own subject and text', 'import-users-from-csv-with-meta' ) . '</li>'
                . '<li>' . __( 'A list to pause, edit, run or delete each task', 'import-users-from-csv-with-meta' ) . '</li>'
                . '</ul>';

            if( get_option( 'acui_cron_activated' ) ){
                $text = __( 'You already import one file automatically with the free recurring import. With the <strong>Recurring Import addon</strong> you get:', 'import-users-from-csv-with-meta' ) . $advantages;
                $button = $addon_button;
            }
            else{
                $text = __( 'Do you want this import to repeat by itself? The free <strong>recurring import</strong> does it for one file. If you need more, the <strong>Recurring Import addon</strong> adds:', 'import-users-from-csv-with-meta' ) . $advantages;
                $button = '<a href="' . esc_url( admin_url( 'tools.php?page=acui&tab=cron' ) ) . '" class="button">' . __( 'Set up the free recurring import', 'import-users-from-csv-with-meta' ) . '</a> ' . $addon_button;
            }
        }

        return '<div class="acui-recurring-notice"><span class="dashicons dashicons-update" aria-hidden="true"></span><div class="acui-recurring-notice__text">' . $text . '</div><div class="acui-recurring-notice__actions">' . $button . '</div></div>';
    }

    function get_file_formats_addon_url( $extension ){
        if( defined( 'ACUI_FFA_VERSION' ) ||!in_array( strtolower( $extension ), array( 'xlsx', 'xls', 'ods', 'xml' ), true ) )
            return '';

        return ACUIHelper()->premium_url( 'file-formats-addon', 'import-error-file-type' );
    }

    function get_batch_state_key(){
        return 'acui_batch_state' . ( $this->session_id ? '_' . $this->session_id : '' );
    }

    function save_batch_state( $columns, $headers, $headers_filtered, $positions, $errors, $errors_totals, $results, $users_created, $users_updated, $users_ignored, $roles_appeared, $users_deleted = array(), $resume_offset = 0 ){
        update_option( $this->get_batch_state_key(), array(
            'expires'          => time() + DAY_IN_SECONDS,
            'columns'          => $columns,
            'resume_offset'    => $resume_offset,
            'headers'          => $headers,
            'headers_filtered' => $headers_filtered,
            'positions'        => $positions,
            'errors'           => $errors,
            'errors_totals'    => $errors_totals,
            'results'          => $results,
            'users_created'    => $users_created,
            'users_updated'    => $users_updated,
            'users_ignored'    => $users_ignored,
            'roles_appeared'   => $roles_appeared,
            'users_deleted'    => $users_deleted,
        ), false );
    }

    function get_batch_state(){
        $state = get_option( $this->get_batch_state_key() );
        return is_array( $state ) ? $state : array();
    }

    function delete_batch_state(){
        delete_option( $this->get_batch_state_key() );
    }

    function delete_expired_batch_states(){
        global $wpdb;

        $option_names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( 'acui_batch_state' ) . '%' ) );

        foreach( $option_names as $option_name ){
            $state = get_option( $option_name );
            if( !is_array( $state ) || empty( $state['expires'] ) || $state['expires'] < time() )
                delete_option( $option_name );
        }
    }

    function import_users( $file, $form_data, $_is_cron = false, $_is_frontend = false, $step = 1, $initial_row = 0, $time_per_step = -1, $total_rows = 0, $is_batch = false ){
        if( !function_exists( 'wp_delete_user' ) ) {
            require_once( ABSPATH . 'wp-admin/includes/user.php' );
        }
        
        $time_start = microtime( true );

        if( $time_per_step == -1 || $time_per_step > ACUI_IMPORT_BATCH_SIZE ) // If it's not batch, or a large limit (legacy)
            @set_time_limit( 0 );

        global $errors, $errors_totals, $is_frontend, $is_cron;

        $is_frontend = $_is_frontend;
        $is_cron = $_is_cron;
        $is_backend = !$is_frontend && !$is_cron;
        $row = $initial_row;
        $limit = ($time_per_step > 0 && $time_per_step <= 100) ? ACUI_IMPORT_BATCH_SIZE : 0;

        $settings = $this->prepare_settings( $form_data );

        @ini_set( 'auto_detect_line_endings', TRUE );

        ACUIHelper()->maybe_disable_wordpress_core_emails();

        if( $step == 1 ){
            $columns = 0;
            $resume_offset = 0;

            $headers = array();
            $headers_filtered = array();
            $positions = array();

            $errors = array();
            $errors_totals = array( 'notices' => 0, 'warnings' => 0, 'errors' => 0 );
            
            $results = array( 'created' => 0, 'updated' => 0, 'deleted' => 0, 'ignored' => 0 );

            $users_created = array();
            $users_updated = array();
            $users_ignored = array();

            $roles_appeared = array();
            $users_deleted = array();

            $this->delete_expired_batch_states();
        }
        else{
            $state = $this->get_batch_state();

            if( empty( $state['resume_offset'] ) || !is_numeric( $state['resume_offset'] ) ){
                ACUIHelper()->maybe_enable_wordpress_core_emails();

                echo '<div class="wrap"><p>' . sprintf( __( 'Error, the data saved by the previous batch of this import could not be found, so the import has been stopped at row %d to avoid importing the same rows again. If you use a persistent object cache, check that it works for the background requests of WordPress.', 'import-users-from-csv-with-meta' ), $row ) . '</p></div>';

                return array( 'row' => $row, 'done' => true, 'aborted' => true, 'results' => array( 'created' => 0, 'updated' => 0, 'deleted' => 0, 'ignored' => 0 ), 'errors_count' => 1 );
            }

            $columns = isset( $state['columns'] ) ? $state['columns'] : 0;
            $resume_offset = $state['resume_offset'];

            $headers = isset( $state['headers'] ) ? $state['headers'] : array();
            if( !is_array( $headers ) ) $headers = array();
            $headers_filtered = isset( $state['headers_filtered'] ) ? $state['headers_filtered'] : array();
            $positions = isset( $state['positions'] ) ? $state['positions'] : array();

            $errors = isset( $state['errors'] ) ? $state['errors'] : array();
            if( !is_array( $errors ) ) $errors = array();
            $errors_totals = isset( $state['errors_totals'] ) ? $state['errors_totals'] : array();
            if( !is_array( $errors_totals ) ) $errors_totals = array( 'notices' => 0, 'warnings' => 0, 'errors' => 0 );

            $results = isset( $state['results'] ) ? $state['results'] : array();
            if( !is_array( $results ) ) $results = array( 'created' => 0, 'updated' => 0, 'deleted' => 0, 'ignored' => 0 );
            if( !isset( $results['ignored'] ) ) $results['ignored'] = 0;

            $users_created = isset( $state['users_created'] ) ? $state['users_created'] : array();
            $users_updated = isset( $state['users_updated'] ) ? $state['users_updated'] : array();
            $users_ignored = isset( $state['users_ignored'] ) ? $state['users_ignored'] : array();

            $roles_appeared = isset( $state['roles_appeared'] ) ? $state['roles_appeared'] : array();
            $users_deleted = isset( $state['users_deleted'] ) ? $state['users_deleted'] : array();
            if( !is_array( $users_created ) ) $users_created = array();
            if( !is_array( $users_updated ) ) $users_updated = array();
            if( !is_array( $users_ignored ) ) $users_ignored = array();
            if( !is_array( $users_deleted ) ) $users_deleted = array();
            if( !is_array( $roles_appeared ) ) $roles_appeared = array();
        }

        echo '<div class="wrap">';

        if( $step == 1 ){
            do_action( 'acui_before_import_users' );       

            echo '<h2>' . apply_filters( 'acui_log_main_title', __('Importing users','import-users-from-csv-with-meta') ) . '</h2>';

            echo apply_filters( "acui_log_header", "<h3>" . __('Ready to registers','import-users-from-csv-with-meta') . "</h3>" );
            echo apply_filters( "acui_log_header_first_row_explanation", "<p>" . __('First row represents the format of the sheet','import-users-from-csv-with-meta') . "</p>" );
        } else {
            ACUIHelper()->print_table_header_footer( $headers, false );
        }

        $file = apply_filters( 'acui_import_file_path', $file, $form_data );
        $delimiter = ACUIHelper()->detect_delimiter( $file );
        $manager = new SplFileObject( $file );
        if( $resume_offset > 0 )
            $manager->fseek( $resume_offset );

        if( $initial_row != 0 && !$columns ){
            $header_manager = new SplFileObject( $file );
            $header_data = $header_manager->fgetcsv( $delimiter, '"', ACUIHelper()->get_csv_escape() );
            if( is_array( $header_data ) && count( $header_data ) > 1 ){
                $headers = array();
                $headers_filtered = array();
                $positions = array();
                $this->read_first_row( $header_data, $headers, $positions, $headers_filtered );
                $columns = count( $header_data );
            }
            unset( $header_manager );
        }

        while( $data = $manager->fgetcsv( $delimiter, '"', ACUIHelper()->get_csv_escape() ) ):
            $row++;

            if( count( $data ) == 1 )
                $data = $data[0];
            
            if( $data == NULL ){
                break;
            }
            elseif( !is_array( $data ) ){
                echo apply_filters( 'acui_message_csv_file_bad_formed', __( 'CSV file seems to be badly formed. Please use LibreOffice to create and manage a CSV to be sure the format is correct', 'import-users-from-csv-with-meta') );
                break;
            }

            if( $row == 1 ){
                $columns = count( $data );
                $result = $this->read_first_row( $data, $headers, $positions, $headers_filtered );
                if( !$result )
                    break;
            }
            else{
                $this->prepare_array_of_data( $data );

                if( count( $data ) != $columns ):
                    $errors[] = ACUIHelper()->new_error( $row, __( 'Row does not have the same columns as the header, we are going to ignore this row', 'import-users-from-csv-with-meta') );
                    continue;
                endif;

                $result = $this->import_user( $row, $columns, $headers, $data, $positions, $form_data, $settings );

                if( empty( $result['role'] ) )
                    $result['role'] = array();

                $roles_appeared = array_values( array_unique( array_merge( $roles_appeared, $result['role'] ) ) );

                switch( $result['result'] ){
                    case 'created':
                        $results['created']++;
                        array_push( $users_created, $result['user_id'] );
                        break;

                    case 'updated':
                        $results['updated']++;
                        array_push( $users_updated, $result['user_id'] );
                        break;

                    case 'ignored':
                        $results['ignored']++;
                        if( !empty( $result['user_id'] ) )
                            array_push( $users_ignored, $result['user_id'] );
                        break;
                }
            }

            if( $limit > 0 && ($row - $initial_row) >= $limit + ($initial_row == 0 ? 1 : 0) ){
                $this->save_batch_state( $columns, $headers, $headers_filtered, $positions, $errors, $errors_totals, $results, $users_created, $users_updated, $users_ignored, $roles_appeared, $users_deleted, $manager->ftell() );

                if( $is_cron ){
                    as_enqueue_async_action( 'acui_cron_process_step', array( 'step' => $step + 1, 'initial_row' => $row, 'session_id' => $this->session_id, 'caller_can_promote_users' => isset( $form_data['caller_can_promote_users'] ) ? $form_data['caller_can_promote_users'] : null ) );
                }

                ACUIHelper()->print_table_end( false );
                echo '</div>';
                return array( 'row' => $row, 'done' => false, 'results' => $results, 'errors_count' => count( $errors ) );
            }

            if( $this->time_exceeded( $time_start, $time_per_step ) ){
                $this->save_batch_state( $columns, $headers, $headers_filtered, $positions, $errors, $errors_totals, $results, $users_created, $users_updated, $users_ignored, $roles_appeared, $users_deleted, $manager->ftell() );

                if( $is_cron ){
                    as_enqueue_async_action( 'acui_cron_process_step', array( 'step' => $step + 1, 'initial_row' => $row, 'session_id' => $this->session_id, 'caller_can_promote_users' => isset( $form_data['caller_can_promote_users'] ) ? $form_data['caller_can_promote_users'] : null ) );
                }
                ACUIHelper()->print_table_end( false );
                echo '</div>';
                return array( 'row' => $row, 'done' => false, 'results' => $results, 'errors_count' => count( $errors ) );
            }
        endwhile;

        $is_last_step = ($total_rows == 0) || ($row >= $total_rows + 1);

        if( $is_last_step || $time_per_step == -1 ){

            ACUIHelper()->print_table_end( true, $headers );

            if( !$is_batch ){
                ACUIHelper()->print_errors( $errors );
            }

            ACUIHelper()->maybe_enable_wordpress_core_emails();

            // delete all users that have not been imported
            $delete_users_flag = false;
            $delete_users_assign_posts = false;
            $change_role_not_present_flag = false;

            if( $settings['delete_users_not_present'] == 'yes' && current_user_can( 'delete_users' ) ){
                $delete_users_flag = true;
                $delete_users_assign_posts = $settings['delete_users_assign_posts'];
            }

            if( $is_cron && get_option( "acui_cron_delete_users" ) ){
                $delete_users_flag = true;
                $delete_users_assign_posts = get_option( "acui_cron_delete_users_assign_posts");
            }

            if( $is_backend && $settings['change_role_not_present'] == 'yes' && current_user_can( 'promote_users' ) ){
                $change_role_not_present_flag = true;
                $change_role_not_present_role = $settings['change_role_not_present_role'];
            }

            if( $is_cron && !empty( get_option( "acui_cron_change_role_not_present" ) ) ){
                $change_role_not_present_flag = true;
                $change_role_not_present_role = get_option( "acui_cron_change_role_not_present_role");
            }

            if( $is_frontend && !empty( get_option( "acui_frontend_change_role_not_present" ) ) && current_user_can( 'promote_users' ) ){
                $change_role_not_present_flag = true;
                $change_role_not_present_role = get_option( "acui_frontend_change_role_not_present_role");
            }

            if( $errors_totals['errors'] > 0 || $errors_totals['warnings'] > 0 ){ // if there is some problem of some kind importing we won't proceed with delete or changing role to users not present to avoid problems
                $delete_users_flag = false;
                $change_role_not_present_flag = false;
            }

            $users_registered = array_merge( $users_created, $users_updated, $users_ignored );
            $users_deleted = array();

            $exclude_roles = array_diff( array_keys( wp_roles()->roles ), array_keys( ACUIHelper()->get_editable_roles() ) ); // remove editable roles

            if ( !in_array( 'administrator', $exclude_roles  )){ // just to be sure
                $exclude_roles[] = 'administrator';
            }

            if( $delete_users_flag ):
                $args = array( 
                    'fields' => array( 'ID' ),
                    'role__not_in' => $exclude_roles,
                    'exclude' => apply_filters( 'acui_exclude_users_to_delete', array( get_current_user_id() ) ), // current user never cannot be deleted
                );

                if( $settings['delete_users_only_specified_role'] || ($settings['not_present_same_role'] == 'yes') ){
                    $args[ 'role__in' ] = empty( $roles_appeared ) ? array( '' ) : $roles_appeared;
                }

                if( $settings['not_present_only_imported'] === 'yes' ){
                    $args['meta_key'] = '_acui_imported';
                    $args['meta_value'] = '1';
                }

                $all_users = get_users( $args );
                $all_users_ids = array_map( function( $element ){ return intval( $element->ID ); }, $all_users );
                $users_to_remove = array_diff( $all_users_ids, $users_registered );

                $delete_users_assign_posts = ( get_userdata( $delete_users_assign_posts ) === false ) ? false : $delete_users_assign_posts;
                $results['deleted'] = count( $users_to_remove );

                foreach ( $users_to_remove as $user_id ) {
                    ( empty( $delete_users_assign_posts ) ) ? wp_delete_user( $user_id ) : wp_delete_user( $user_id, $delete_users_assign_posts );
                    array_push( $users_deleted, $user_id );
                }
            endif;

            if( $change_role_not_present_flag && !$delete_users_flag ):
                $args = array( 
                    'fields' => array( 'ID' ),
                    'role__not_in' => $exclude_roles,
                    'exclude' => apply_filters( 'acui_exclude_users_to_change_role', array( get_current_user_id() ) ),
                );

                if( $settings['not_present_same_role'] == 'yes' ){
                    $args[ 'role__in' ] = empty( $roles_appeared ) ? array( '' ) : $roles_appeared;
                }

                if( $settings['not_present_only_imported'] === 'yes' ){
                    $args['meta_key'] = '_acui_imported';
                    $args['meta_value'] = '1';
                }

                $all_users = get_users( $args );
                $all_users_ids = array_map( function( $element ){ return intval( $element->ID ); }, $all_users );
                $users_to_change_role = array_diff( $all_users_ids, $users_registered );
                
                foreach ( $users_to_change_role as $user_to_change_role ) {
                    $user_object = new WP_User( $user_to_change_role );
                    $user_object->set_role( $change_role_not_present_role );
                }
            endif;
            
            if( !$is_batch ){
                ACUIHelper()->print_results( $results, $errors );

                if( !$is_frontend )
                    ACUIHelper()->print_end_of_process();

                if( !$is_frontend && !$is_cron )
                    ACUIHelper()->execute_datatable();

                $this->delete_batch_state();
            }
            else{
                $this->save_batch_state( $columns, $headers, $headers_filtered, $positions, $errors, $errors_totals, $results, $users_created, $users_updated, $users_ignored, $roles_appeared, $users_deleted );
            }

            @ini_set( 'auto_detect_line_endings', FALSE );

            set_transient( 'acui_last_import_results', array( 'created' => $users_created, 'updated' => $users_updated, 'deleted' => $users_deleted, 'ignored' => $users_ignored ) );

            if( $time_per_step == -1 ) // Only call if not batch, batch calls it in ajax_import_users_batch
                do_action( 'acui_after_import_users', $users_created, $users_updated, $users_deleted, $users_ignored );

        }

        echo '</div>';

        return array(
            'row' => $row,
            'done' => true,
            'results' => isset( $results ) ? $results : array( 'created' => 0, 'updated' => 0, 'deleted' => 0, 'ignored' => 0 ),
            'errors_count' => isset( $errors ) ? count( $errors ) : 0,
        );
    }
}

global $acui_import;
$acui_import = new ACUI_Import();
$acui_import->hooks();
