<?php
/*
Plugin Name: Booking Package
Plugin URI:  https://saasproject.net/plans/
Description: Booking Package is a high-performance booking calendar system that anyone can easily use.
Version:     1.7.56
Author:      SAASPROJECT Booking Package
Author URI:  https://saasproject.net/
License:     GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: booking-package
Domain Path: /languages
*/
	
	if (!defined('ABSPATH')) {
		
		exit;
		
	}
	
	define("BOOKING_PACKAGE_EXTENSION_URL", "https://saasproject.net/api/1.7/");
	
	define('BOOKING_PACKAGE_UPGRRADE_URL', "https://saasproject.net/upgrade/");

	define('BOOKING_PACKAGE_MY_SUBSCRIPTION_URL', "https://saasproject.net/update-subscription/");
	
	define("BOOKING_PACKAGE_MAX_DEADLINE_TIME", 1440);

	if (!defined('BOOKING_PACKAGE_ENABLE_AI_AGENT')) {
		
		define('BOOKING_PACKAGE_ENABLE_AI_AGENT', false);
		
	}

	if (!defined('BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT')) {
		
		define('BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT', false);
		
	}
	
	class BOOKING_PACKAGE {
		
		public $db_version = "1.2.4";
		
		public $plugin_version = 0;
		
		public $table_name = null;
		
		public $plugin_name = 'booking-package';
		
		public $prefix = 'booking_package_';
		
		public $action_control = 'package_app_action';
		
		public $action_public = 'package_app_public_action';
		
		public $userRoleName = 'booking_package_' . 'member';
		
		public $addonName = 'Booking Package Addon';
		
		public $locale = 'en';
		
		public $pluginLocale = null;
		
		public $timezone = 'UTC';
		
		public $loaded_plugin = false;
		
		public $customizeClass = '';
		
		public $calendarScript = null;
		
		public $is_owner_site = 1;
		
		public $is_mobile = 0;
		
		public $shortcodes = 0;
		
		public $widget = false;
		
		public $schedule = null;
		
		private $setting = null;
		
		private $isExtensionsValid = null;
		
		public $setupWizardTestMode = 0;
		
		private $setupWizardInstance = null;
		
		private $aiAgent = null;
		
		private $enable_upgrade_banner = true;
		
		private $upgrade_banner_dismiss_cookie = 'bp_upgrade_banner_dismissed';
		
		private $upgrade_banner_dismiss_days = 7;
		
		public $currencies = array();
		
		public $groupOfInputField = 0;
		
		public $siteNetwork = 0;
		
		public $nonce = null;
		
		public $ajaxUrl = 'ajax';
		
		public $ajaxNonceFunction = 'check_ajax_referer';
		
		public $dubug_javascript = 0;
		
		public $multipleRooms = 0;
		
		public $expirationDateForTax = 0;
		
		public $limitNumberOfGuests = 0;
		
		public $stopService = 0;
		
		public $guestForDayOfTheWeekRates = 0;
		
		public $servicesExcludedGuestsInEmail = 0;
		
		public $newTaxesAndExtraCharges = 0;
		
		public $errorNumberOfCustomers = 0;
		
		public $messagingApp = 0;
		
		public $enabledStaff = 0;
		
		public $themes = 0;
		
		public $customizeLayouts = 0;
		
		public $maxBookingSlotsPerDay = 0;
		
		public $managementUsersV2 = 0;
		
		public $notificationsForUser = 0;
		
		public $guestLimitsPerTimeSlot = 0;
		
		public $install_addon = 0;
		
		public function __construct($shortcodes = 0, $widget = false) {
			
			require_once(plugin_dir_path( __FILE__ ) . 'lib/Setting.php');
			require_once(plugin_dir_path( __FILE__ ) . 'lib/Schedule.php');
			require_once(plugin_dir_path( __FILE__ ) . 'lib/CreditCard.php');
            require_once(plugin_dir_path( __FILE__ ) . 'lib/Html.php');
            require_once(plugin_dir_path( __FILE__ ) . 'lib/Database.php');
            require_once(plugin_dir_path( __FILE__ ) . 'lib/Schedule.php');
            require_once(plugin_dir_path( __FILE__ ) . 'lib/Ical.php');
            require_once(plugin_dir_path( __FILE__ ) . 'lib/Webhook.php');
            require_once(plugin_dir_path( __FILE__ ) . 'lib/Nonce.php');
			require_once(plugin_dir_path( __FILE__ ) . 'lib/SetupWizard.php');
			
            global $wpdb;
            $this->ajaxUrl = get_option($this->prefix . 'ajax_url', 'top');
            if ($this->ajaxUrl === 'ajax') {
            	
            	$this->ajaxUrl = 'top';
            	
            }
            
			$this->ajaxNonceFunction = get_option($this->prefix . 'ajax_nonce_function', 'check_ajax_referer');
            $this->setting = new booking_package_setting($this->prefix, $this->plugin_name, $this->userRoleName);
            $this->setting->setMessagingApp($this->messagingApp);
            $this->setting->setMaxBookingSlotsPerDay($this->maxBookingSlotsPerDay);
            $this->currencies = $this->setting->getCurrencies();
            $this->nonce = new booking_package_nonce($this->prefix, $this->plugin_name, $this->ajaxNonceFunction);
            $this->widget = $widget;
            #$this->schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName); 
			if ($shortcodes > 0) {
				
				$this->shortcodes = $shortcodes;
				
			}
			
			$monitorNumberOfShortcode = get_option($this->prefix . "monitorNumberOfShortcode", 1);
			if (intval($monitorNumberOfShortcode) == 1) {
				
				$this->shortcodes++;
				
			}
			
			$this->timezone = get_option('timezone_string', '');
			if (is_null($this->timezone) || strlen($this->timezone) == 0) {
				
				$this->timezone = 'UTC';
				
			}
			
			$plugin_headers = get_file_data(__FILE__, array('version' => 'Version', 'Page Name' => 'Page Name'));
			$this->plugin_version = $plugin_headers['version'];
			
			if (function_exists('register_activation_hook')) {
				
				register_activation_hook(__FILE__, array($this,'register_activation_hook'));
				
			}
			
			if (wp_get_schedule('booking_package_notification') === false) {
				
				$unixTime = date('U') + 60 * 60;
				$timeStamp = mktime(date('H', $unixTime), 0, 0, date('m', $unixTime), date('d', $unixTime), date('Y', $unixTime));
				wp_schedule_event($timeStamp, 'hourly', 'booking_package_notification');
				
			} else {
				
				$unixTime = wp_next_scheduled('booking_package_notification');
				if (intval(date('i', $unixTime)) > 0) {
					
					wp_clear_scheduled_hook('booking_package_notification');
					$timeStamp = mktime(date('H', $unixTime), 0, 0, date('m', $unixTime), date('d', $unixTime), date('Y', $unixTime));
					wp_schedule_event($timeStamp, 'hourly', 'booking_package_notification');
					
				}
				
			}
			
			if (function_exists('register_deactivation_hook')) {
				
				register_deactivation_hook(__FILE__, array($this, 'deactivation_event'));
				
			}
			
			if (isset($_GET['key']) && isset($_GET['calendar']) && isset($_GET['month']) && isset($_GET['day']) && isset($_GET['year'])) {
				
				$expire = date('U') + (30 * 24 * 3600);
				setcookie($this->prefix.'accountKey', intval($_GET['calendar']), $expire);
				
			}
			
			add_filter( 'locale', array($this, 'plugin_localized'));
			add_filter( 'load_textdomain_mofile', array($this, 'plugin_textdomain'), 10, 2);
			
			$textdomain = load_plugin_textdomain($this->plugin_name, false, dirname( plugin_basename( __FILE__ ) ) . '/languages');
			
			add_action('booking_package_notification', array($this, 'do_booking_notification'));
			add_action('wp_dashboard_setup', array($this, 'add_dashboard_widget'));
			add_action('admin_menu', array($this, 'add_pages'));
			add_action('profile_update', array($this, 'update_user_profile'));
			add_action('personal_options_update', array($this, 'update_user_profile'));
			add_action('user_register', array($this, 'regist_user'));
			add_action('delete_user', array($this, 'delete_user'));
			add_action('wp_before_admin_bar_render', array($this, 'admin_toolbar'));
			
			add_action('admin_bar_menu', array($this, 'admin_bar_menu'), 100);
			add_action('wp_ajax_'.$this->action_control, array($this, 'wp_ajax_booking_package'));
			//add_action('wp_ajax_nopriv_'.$this->action_control, array($this, 'wp_ajax_booking_package'));
			
			if ($this->ajaxUrl === 'admin-ajax') {
				
				add_action('wp_ajax_'.$this->action_public, array($this, 'wp_ajax_booking_package_for_public'));
				add_action('wp_ajax_nopriv_'.$this->action_public, array($this, 'wp_ajax_booking_package_for_public'));
				
			}
			
			add_action('rest_api_init', function () {
				register_rest_route('booking-package/v1', '/request', array(
					'methods'  => 'POST', 
					'callback' => array($this, 'wp_ajax_booking_package_for_public'),
					'permission_callback' => '__return_true', 
				));
			});
			
			add_action('widgets_init', array($this, 'register_widget'));
			add_action('login_enqueue_scripts', array($this, 'login_enqueue_scripts'));
			add_action('init', array($this, 'session_start'));
			add_filter('login_headerurl', array($this, 'login_headerurl'));
			add_filter('login_headertext', array($this, 'login_headertext'));
			add_action('wp_print_footer_scripts', array($this, 'add_footer_scripts'), 5);
			add_action('admin_post_booking-package-activate-subscription', array($this, 'activatePaidSubscription'));
			add_action('admin_post_install_booking_package_addon', array($this, 'handle_addon_auto_install'));
			add_action('admin_init', array($this, 'addPrivacyPolicyContent'));
			
			$this->setupWizardInstance = new booking_package_setup_wizard($this, $this->setting, $this->prefix, $this->plugin_name, $this->action_control, $this->currencies, $this->userRoleName, $this->setupWizardTestMode);
			$this->setupWizardInstance->registerHooks();
			
			$enablePublicAiAgent = (defined('BOOKING_PACKAGE_ENABLE_AI_AGENT') && BOOKING_PACKAGE_ENABLE_AI_AGENT === true);
			$enableAdminAiAgent = (defined('BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT') && BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT === true);
			if ($enablePublicAiAgent || $enableAdminAiAgent) {
				
				require_once(plugin_dir_path( __FILE__ ) . 'lib/AiAgentSchemas.php');
				require_once(plugin_dir_path( __FILE__ ) . 'lib/AiAgent.php');
				$this->aiAgent = new booking_package_AiAgent($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName, $this->setting);
				$this->aiAgent->registerHooks();
				
			}
			if (!$enablePublicAiAgent && function_exists('wp_next_scheduled') && function_exists('wp_clear_scheduled_hook') && wp_next_scheduled('booking_package_ai_logs_cleanup') !== false) {
				
				wp_clear_scheduled_hook('booking_package_ai_logs_cleanup');
				
			}
			
			if (is_admin() === false) {
				
				add_action('wp', array($this, 'disable_page_cache_for_booking'));
				add_shortcode('booking_package', array($this, 'booking_package_front_end'));
				add_filter('autoptimize_filter_js_exclude', array($this, 'exclude_js_from_autoptimize'));
				
			}
			
			add_filter('widget_text', 'do_shortcode');
			
			if (function_exists('wp_insert_site')) {
				
				add_action('wp_insert_site', array($this, 'wp_insert_site'));
				
			} else {
				
				add_action('wpmu_new_blog', array($this, 'wpmu_new_blog'), 10, 6);
				
			}
			
			if (function_exists('wp_delete_site')) {
				
				add_action('wp_delete_site', array($this, 'wp_delete_site'));
				
			} else {
				
				add_action('delete_blog', array($this, 'delete_blog'), 10, 2);
				
			}
			
			if (isset($_GET['ical'])) {
				
				add_action('init', array($this, 'ical_feeds'));
				
			}
			
			if ($this->ajaxUrl === 'top') {
				
				if (isset($_POST['plugin_name']) && $_POST['plugin_name'] === $this->plugin_name && isset($_POST['action']) && $_POST['action'] === $this->action_public) {
					
					if (empty($_POST['action']) || !is_scalar($_POST['action'])) {
						
						wp_die('Invalid Action', 400);
						
					}
					
					send_origin_headers();
					send_nosniff_header();
					nocache_headers();
					header('X-Robots-Tag: noindex');
					
					add_action('init', array($this, 'wp_ajax_booking_package_for_public'));
					
					/**
					send_origin_headers();
					header('Content-Type: text/html; charset=' . get_option('blog_charset'));
					header('X-Robots-Tag: noindex');
					
					if (empty( $_REQUEST['action']) || !is_scalar($_REQUEST['action'])) {
						wp_die('0', 400);
					}
					
					send_nosniff_header();
					nocache_headers();
					
					add_action('init', array($this, 'wp_ajax_booking_package_for_public'));
					**/
					
				}
				
			}
			
			if (isset($_GET['mode']) && isset($_GET['unique']) && $_GET['mode'] == 'booking-package-update-paid-subscription') {
				
				add_action('init', array($this, 'updatePaidSubscription'));
				
			}
			
			if (isset($_POST['mode']) && $_POST['mode'] == 'booking_package_getDownloadCSV') {
				
				add_action('admin_init', array($this, 'getDownloadCSV'));
				
			}
			
			if (isset($_POST['mode']) && $_POST['mode'] == 'booking_package_downloadSearchedCSV') {
				
				add_action('admin_init', array($this, 'downloadSearchedCSV'));
				
			}
			
		}
		
		public function session_start() {
			
			/**
			if (session_status() == PHP_SESSION_NONE) {
                
                session_start();
                session_write_close();
                
            }
            **/
			
		}
		
		public function addPrivacyPolicyContent() {
			
			if (!function_exists('wp_add_privacy_policy_content')) {

				return;

			}
			
			$retentionPeriod = intval(get_option($this->prefix . 'dataRetentionPeriod', 0));
			if ($retentionPeriod > 0) {
				
				$retentionText = sprintf(
					__('Booking records and associated customer personal data are retained for %d days according to the site administrator\'s Customer Data Retention Period setting, after which expired records are automatically deleted.', 'booking-package'),
					$retentionPeriod
				);
				
			} else {
				
				$retentionText = __('Booking records and associated customer personal data are retained indefinitely until deleted by the site administrator, unless a specific Customer Data Retention Period is configured in Booking Package settings.', 'booking-package');
				
			}
			
			$saveIpAddress = intval(get_option($this->prefix . 'saveIpAddress', 0));
			$ipPolicyText = '';
			if ($saveIpAddress === 1) {
				
				$ipPolicyText = '<p>' . esc_html__('To help prevent fraudulent or spam bookings, we also record your IP address when you submit a booking.', 'booking-package') . '</p>';
				
			}
			
			$content = '<h2>' . esc_html__('What personal data we collect through Booking Package', 'booking-package') . '</h2>'
				. '<p>' . esc_html__('When you make a booking on this site, we collect the personal information you enter in the booking form, such as your name, email address, phone number, postal address, and any additional custom fields configured by the site administrator, together with your booking schedule and selected services.', 'booking-package') . '</p>'
				. $ipPolicyText
				. '<h2>' . esc_html__('How long we retain your booking data', 'booking-package') . '</h2>'
				. '<p>' . esc_html($retentionText) . '</p>'
				. '<h2>' . esc_html__('Third-party online payment processors', 'booking-package') . '</h2>'
				. '<p>' . esc_html__('If you choose an online payment method (such as Stripe, PayPal, or another configured payment gateway), the data required to process and verify your payment (including transaction details and billing information) is transmitted to the respective payment provider and handled in accordance with their privacy policy.', 'booking-package') . '</p>'
				. '<h2>' . esc_html__('Your rights to access or delete your booking data', 'booking-package') . '</h2>'
				. '<p>' . esc_html__('You may contact the site administrator to request access to, correction of, or deletion of your personal data stored in booking records. Administrators can search, review, export, update, or permanently delete your booking records from the WordPress dashboard.', 'booking-package') . '</p>';
			
			wp_add_privacy_policy_content('Booking Package', wp_kses_post($content));
			
		}
		
		public function plugin_localized($locale) {
			
			$raw_locale = $locale;
			if (isset($_POST['locale']) === true) {

				$raw_locale = wp_unslash($_POST['locale']);

			} elseif (isset($_GET['locale']) === true) {

				$raw_locale = wp_unslash($_GET['locale']);

			}

			$this->locale = preg_replace('/[^a-zA-Z0-9_\-]/', '', $raw_locale);
			return $this->locale;
			
		}
		
		public function plugin_textdomain($mofile, $domain) {
			
			$locale = apply_filters('plugin_locale', determine_locale(), $domain);
			if ($this->plugin_name == $domain) {
				
				$this->pluginLocale = $locale;
				
			}
			
			return $mofile;
			
		}
		
		public function register_activation_hook() {
			
			$this->create_database();
			
		}
		/**
		public function booking_package_notification() {
			
			#wp_schedule_event(time(), 'hourly', 'booking_package_notification');
			
		}
		**/
		public function do_booking_notification() {
			
			$setting = $this->setting;
			$database = new booking_package_database($this->prefix, $this->db_version);
			$queries = $database->create();
            $schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
            $isExtensionsValid = $this->getExtensionsValid(false, true);
            if ($isExtensionsValid === true) {
				
				$calendarAccounts = $schedule->booking_notification();
				$setting->checkLatestInvoice();
				
            }

			$schedule->deleteCustomers();
			
		}
		
		public function create_database($activation = true){
			
			require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
			
			$database = new booking_package_database($this->prefix, $this->db_version);
			$queries = $database->create();
			if ($activation === true) {
				
				$setting = $this->setting;
				$setting->setPaidSubscription('activation');
				
			}
			
			$this->createFirstCalendar();
			
		}
		
		public function upgrader_process(){
			
			$key = $this->prefix . "version";
			$now_version = get_option($key, 0);
			if ($now_version == 0) {
				
				add_option($key, $this->plugin_version);
				
			}
			
		}
		
		public function update_database(){
			
			require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
			
			$this->setHomePath();
			$this->update_memberAccount();
			$setting = $this->setting;
			$setting->setOpensslAlgo('AES-128-ECB');
			$setting->setSubscribeSite(false);
			$setting->setSubscribeSite(true);
			$setting->updateEmailId();
			$installed_ver = get_option($this->prefix . "db_version");
			if (version_compare($this->db_version, $installed_ver, '>')) {
			#if ($installed_ver != $this->db_version) {
				
				$database = new booking_package_database($this->prefix, $this->db_version);
				$queries = $database->create();
				
				if (count($queries['tables']) === 0 && count($queries['columns']) === 0) {
					
					update_option($this->prefix."db_version", $this->db_version);
					if ($installed_ver < $this->db_version && $this->db_version == "0.1.7") {
						
						$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
						$schedule->changeMaxAccountScheduleDay();
						
					}
					
				}
				
				
			}
			
		}
		
		public function update_user_profile($user_id){
			
			#re_once(plugin_dir_path( __FILE__ ).'lib/Schedule.php');
            $schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
            $schedule->update_email($user_id);

		}
		
		public function regist_user($user_id){
			
			$setting = $this->setting;
			$isExtensionsValid = $this->getExtensionsValid(false, false);
			$memberSetting = $setting->getMemberSetting($isExtensionsValid);
			$find = false;
			if (user_can($user_id, 'subscriber') === true && intval($memberSetting['accept_subscribers_as_users']['value']) == 1) {
				
				$find = true;

			} else if (user_can($user_id, 'contributor') === true && intval($memberSetting['accept_contributors_as_users']['value']) == 1) {
				
				$find = true;

			}/** else if (user_can($user_id, 'author') === true && intval($memberSetting['accept_authors_as_users']['value']) == 1) {
				
				$find = true;

			}**/
			
			if ($find === true) {
				
				$user = get_user_by('id', $user_id);
				$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
				$schedule->find_users($user_id, 1, true);
				
			}
			
		}
		
		public function delete_user($user_id){
			
			#echo plugin_dir_path( __FILE__ );
            $schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
            $schedule->deleteForPluginUser($user_id);

		}
		
		public function login_enqueue_scripts() {
			
			if (isset($_GET['plugin']) && $_GET['plugin'] == 'booking-package') {
				
				$setting = $this->setting;
				$setting->getCss("front_end.css", plugin_dir_path( __FILE__ ));
				$front_end_url = $setting->getCssUrl("front_end.css");
	            wp_enqueue_style( 'front_end_url', $front_end_url['dirname'], array(), $front_end_url['v']);
	            
	            $isExtensionsValid = $this->getExtensionsValid(false, false);
				if ($isExtensionsValid === true) {
					
					$setting->getJavaScript("front_end.js", plugin_dir_path( __FILE__ ));
					$front_end_javascript_url = $setting->getJavaScriptUrl("front_end.js");
					wp_enqueue_script('front_end_javascript_url', $front_end_javascript_url['dirname'], array(), $front_end_javascript_url['v']);
					
				}
				
			}
			
		}
		
		public function login_headerurl() {
			
			if (isset($_GET['plugin']) && $_GET['plugin'] == 'booking-package') {
				
				return home_url();
				
			}
			
		}
		
		public function login_headertext() {
			
			if (isset($_GET['plugin']) && $_GET['plugin'] == 'booking-package') {
				
				return get_bloginfo('name');
				
			}
			
		}
		
		public function admin_toolbar(){
			
			global $wp_admin_bar;
			#var_dump($wp_admin_bar);
			#print "test";
			
		}
		
		public function admin_bar_menu($wp_admin_bar){
			
			$displayMenu = false;
			/**
			$roles = array('manage_categories', $this->prefix . 'manager', $this->prefix . 'editor');
			for ($i = 0; $i < count($roles); $i++) {
				
				if (current_user_can($roles[$i]) === true) {
					
					$displayMenu = true;
					break;
					
				}
				
			}
			 */
			
			if ($this->setting->verifyPermissionRules('admin_bar_menu') === true) {
				
				$displayMenu = true;
				
			}
			
			if ($displayMenu === true) {
				
				$title = '<span class="top_toolbar_icon"></span><span>Booking Package</span>';
				$plugin_top_bar = $this->plugin_name.'_top_bar';
				$args = array(
					"id" => $plugin_top_bar,
					"meta" => array(), 
					'title' => $title,
					'href' => admin_url("admin.php?page=".$this->plugin_name."/index.php")
				);
				$wp_admin_bar->add_node($args);
				
				$args = array(
					"id" => $plugin_top_bar."_report",
					"parent" => $plugin_top_bar, 
					"meta" => array(), 
					/** 'title' => __('Report & Booking', $this->plugin_name), **/
					'title' => __('Booked Customers', 'booking-package'),
					'href' => admin_url("admin.php?page=".$this->plugin_name."/index.php")
				);
				$wp_admin_bar->add_node($args);
				
				$args = array(
					"id" => $plugin_top_bar."_members",
					"parent" => $plugin_top_bar, 
					"meta" => array(), 
					'title' => __('Users', 'booking-package'),
					'href' => admin_url("admin.php?page=".$this->plugin_name."_members_page")
				);
				$wp_admin_bar->add_node($args);
				
				if (current_user_can('manage_network') === true || $this->setting->verifyPermissionRules('admin_bar_menu_general') === true) {
					
					$args = array(
						"id" => $plugin_top_bar."_schedule",
						"parent" => $plugin_top_bar, 
						"meta" => array(), 
						'title' => __('Calendar Accounts', 'booking-package'),
						'href' => admin_url("admin.php?page=".$this->plugin_name."_schedule_page")
					);
					$wp_admin_bar->add_node($args);
					
					$args = array(
						"id" => $plugin_top_bar."_setting",
						"parent" => $plugin_top_bar, 
						"meta" => array(), 
						'title' => __('General Settings', 'booking-package'),
						'href' => admin_url("admin.php?page=".$this->plugin_name."_setting_page")
					);
					$wp_admin_bar->add_node($args);
					
				}
				
			}
			
			
		}
		
		public function register_widget(){
			
			register_widget('booking_package_widget');
			
		}
		
		public function add_pages() {
			
			$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
			$setting = $this->setting;
			$response = $schedule->get_user();
			if ($response['status'] == 1 && intval($response['user']['user_toolbar']) != 1) {
				
				//$url = get_site_url();
				//header('Location:' . $url);
				//return null;
				
				wp_safe_redirect(get_site_url());
    			exit;
				
			}
			
			$schedule_page = null;
			$manager = $this->prefix . 'manager';
			$editor = $this->prefix . 'editor';
			$plugin_name = $this->plugin_name.'_admin';
			$manager_cap = 'edit_others_posts';
			$editor_cap = 'edit_others_posts';
			if (current_user_can('edit_others_posts') === true) {
				
				$manager_cap = 'edit_others_posts';
				$editor_cap = 'edit_others_posts';
				
				
			} else if (current_user_can($manager) === true && !is_null(get_role($manager))) {
				
				$manager_cap = $manager;
				$editor_cap = $manager;
				
			} else if (current_user_can($editor) === true && !is_null(get_role($editor))) {
				
				$manager_cap = 'edit_others_posts';
				$editor_cap = $editor;
				
			}
			
			add_menu_page($plugin_name, 'Booking Package', $editor_cap, __FILE__, array($this,'booking_package_booked_customers'), 'dashicons-calendar-alt', 26);
			add_submenu_page(__FILE__, $plugin_name, __('Booked Customers', 'booking-package'),  $editor_cap, __FILE__, array($this,'booking_package_booked_customers'));
			add_submenu_page(__FILE__, $plugin_name, __('Users', 'booking-package'),  $editor_cap, $this->plugin_name.'_members_page', array($this,'members_page'));
			$schedule_page = add_submenu_page(__FILE__, $plugin_name, __('Calendar Accounts', 'booking-package'),  $manager_cap, $this->plugin_name.'_schedule_page', array($this,'schedule_page'));
			add_submenu_page(__FILE__, $plugin_name, __('General Settings', 'booking-package'),  $manager_cap, $this->plugin_name.'_setting_page', array($this,'setting_page'));
			
			if (!is_null($schedule_page)) {
				
				add_action('load-'.$schedule_page, array($this, 'help_calendar_box'));
				
			}
			
		}
		
		public function add_dashboard_widget(){
			
			#var_dump(wp_get_current_user());
			#$userId = get_currentuserinfo();
			if ($this->setting->verifyPermissionRules('add_dashboard_widget') === true) {
				
				wp_add_dashboard_widget($this->plugin_name, 'Booking Package', array($this, 'dashboard_widget_function'));
			
				global $wp_meta_boxes;
				$normal_dashboard = $wp_meta_boxes['dashboard']['normal']['core'];
				$example_widget_backup = array($this->plugin_name => $normal_dashboard[$this->plugin_name]);
				unset($normal_dashboard[$this->plugin_name]);
				$sorted_dashboard = array_merge($example_widget_backup, $normal_dashboard);
				$wp_meta_boxes['dashboard']['normal']['core'] = $sorted_dashboard;
				
			}
			
		}
		
		public function dashboard_widget_function(){
			
			$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
			$calendarAccountList = $schedule->getCalendarAccountListData("`key`, `name`, `type`, `status`, `timezone`");
			$newCalendarAccountList = array();
			for ($i = 0; $i < count($calendarAccountList); $i++) {
				
				$newCalendarAccountList[$calendarAccountList[$i]['key']] = $calendarAccountList[$i];
				
			}
			
			$calendarAccountList = $newCalendarAccountList;
			$setting = $this->setting;
			$list = $setting->getList();
			$emailMessageList = $setting->getEmailMessage(array('enable'));
			$dateFormat = get_option($this->prefix."dateFormat", "0");
			$positionOfWeek = get_option($this->prefix."positionOfWeek", "before");
			
			$list['General'][$this->prefix . 'clock']['value'] = $this->changeTimeFormat($list['General'][$this->prefix . 'clock']['value']);
			
			$dictionary = $this->getDictionary("booking_package_booked_customers", $this->plugin_name);
			$localize_script = array(
				'url' => admin_url('admin-ajax.php'), 
				'action' => $this->action_control, 
				'nonce' => wp_create_nonce($this->action_control."_ajax"), 
				'prefix' => $this->prefix,
				'courseBool' => 0, 
				'courseName' => "", 
				'year' => date('Y'), 
				'month' => date('m'), 
				'day' => date('d'), 
				'locale' => get_locale(),
				'courseList' => array(), 
				'currency' => 'usd',
				'dateFormat' => $dateFormat,
				'positionOfWeek' => $positionOfWeek,
				'emailEnable' => $emailMessageList,
				'bookingBool' => 0,
				'calendarAccountList' => $calendarAccountList,
				'error_url' => BOOKING_PACKAGE_EXTENSION_URL,
				'debug' => $this->dubug_javascript,
				'clock' => $list['General']['booking_package_clock']['value'],
			);
			
			$p_v = "?p_v=" . $this->plugin_version;
			wp_enqueue_style( 'Control.css', plugin_dir_url( __FILE__ ) . 'css/Control.css', array(), $this->get_plugin_asset_version('css/Control.css') );
			wp_enqueue_style( 'Control_for_madia_css', plugin_dir_url( __FILE__ ) . 'css/Control_for_madia.css', array(), $this->get_plugin_asset_version('css/Control_for_madia.css') );
			wp_enqueue_script( 'Error_js', plugin_dir_url( __FILE__ ) . 'js/Error.js', array(), $this->get_plugin_asset_version('js/Error.js') );
			wp_enqueue_script( 'i18n_js', plugin_dir_url( __FILE__ ) . 'js/i18n.js', array(), $this->get_plugin_asset_version('js/i18n.js') );
			wp_enqueue_script( 'Confirm_js', plugin_dir_url( __FILE__ ) . 'js/Confirm.js', array(), $this->get_plugin_asset_version('js/Confirm.js') );
			wp_enqueue_script( 'XMLHttp_js', plugin_dir_url( __FILE__ ) . 'js/XMLHttp.js', array(), $this->get_plugin_asset_version('js/XMLHttp.js') );
			wp_enqueue_script( 'Calendar_js', plugin_dir_url( __FILE__ ) . 'js/Calendar.js', array(), $this->get_plugin_asset_version('js/Calendar.js') );
			wp_enqueue_script( 'Reservation_manage_js', plugin_dir_url( __FILE__ ) . 'js/Reservation_manage.js', array(), $this->get_plugin_asset_version('js/Reservation_manage.js') );
			wp_localize_script('Reservation_manage_js', 'schedule_data', $localize_script);
			wp_localize_script('Reservation_manage_js', $this->prefix . 'dictionary', $dictionary);
			
			print "<div id='booking_pacage_dashboard_widget'>";
			$dateFormat = intval(get_option($this->prefix . "dateFormat", 0));
			$positionOfWeek = get_option($this->prefix . "positionOfWeek", "before");
			$unixTime = date('U');
			$today = $schedule->dateFormat($dateFormat, $positionOfWeek, $unixTime, null, false, false, 'text');
			$this->customersList($today, $unixTime, $calendarAccountList, $schedule);
			
			$unixTime += 1440 * 60;
			$nextDay = $schedule->dateFormat($dateFormat, $positionOfWeek, $unixTime, null, false, false, 'text');
			$this->customersList($nextDay, $unixTime, $calendarAccountList, $schedule);
			
			print "</div>";
			
			?>
			<div id="blockPanel" class="edit_modal_backdrop hidden_panel"></div>
			<div id="dialogPanel" class="hidden_panel">
				<div class="blockPanel"></div>
				<div class="confirmPanel">
					<div class="subject"><?php _e("Title", 'booking-package'); ?></div>
					<div class="body"><?php _e("Message", 'booking-package'); ?></div>
					<div class="buttonPanel">
						<button id="dialogButtonYes" type="button" class="yesButton button button-primary"><?php _e("Yes", 'booking-package'); ?></button>
						<button id="dialogButtonNo" type="button" class="noButton button button-primary"><?php _e("No", 'booking-package'); ?></button>
					</div>
				</div>
			</div>
			<!--
			<div id="loadingPanel" class="loading_modal_backdrop hidden_panel"><img src="<?php print plugin_dir_url( __FILE__ ); ?>images/loading_0.gif"></div>
			-->
			<div id="loadingPanel" class="hidden_panel">
				<div class="loader">
					<svg viewBox="0 0 64 64" width="64" height="64">
						<circle id="spinner" cx="32" cy="32" r="28" fill="none"></circle>
					</svg>
				</div>
			</div>
			<?php
		}
		
		public function customersList($date, $unixTime, $calendarAccountList, $schedule){
			
			$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
			$dateFormat = get_option($this->prefix . "dateFormat", "0");
			$clock = get_option($this->prefix . "clock", '24hours');
			$clock = $this->changeTimeFormat($clock);
			$url = admin_url("admin.php?page=" . $this->plugin_name . "/index.php");
			print "<div class='title'>" . $date . "</div>";
			foreach ((array) $calendarAccountList as $key => $calendarAccount) {
				
				if ($calendarAccount['status'] === 'open') {
					
					$list = $schedule->getReservationUsersData($calendarAccount, date('n', $unixTime), date('j', $unixTime), date('Y', $unixTime));
					if (empty($list) === false) {
						
						print "<div class='calendarName'>" . esc_html( $calendarAccount['name'] ) . "</div>";
						print "<ul class=''>";
						for ($i = 0; $i < count($list); $i++) {
							
							$this->showCustomersList($list[$i], $url, $calendarAccount['type'], $schedule, $dateFormat, $clock);
							
						}
						print "</ul>";
						
					}
					
				}
				
			}
			
			date_default_timezone_set($this->getTimeZone());
			
		}
		
		public function showCustomersList($visitor, $url, $calendarType, $schedule, $dateFormat, $clock = '24hours'){
			
			$date = null;
			$visitor['date'] = array('month' => date('n', $visitor['scheduleUnixTime']), 'year' => date('Y', $visitor['scheduleUnixTime']));
			if ($calendarType == 'day') {
				
				$date = date('H:i', $visitor['scheduleUnixTime']) . ' ' . $visitor['courseName'];
				if ($clock == '12a.m.p.m') {
					
					$hour = intval(date('G', $visitor['scheduleUnixTime']));
					$print_am_pm = 'a.m.';
					if ($hour >= 12) {
						
						$print_am_pm = 'p.m.';
					
					}
					
					$date = sprintf(__('%s:%s ' . $print_am_pm, 'booking-package'), date('h', $visitor['scheduleUnixTime']), date('i', $visitor['scheduleUnixTime'])) . ' ' . $visitor['courseName'];

				} else if ($clock == '12ampm') {
					
					$hour = intval(date('G', $visitor['scheduleUnixTime']));
					$print_am_pm = 'am';
					if ($hour >= 12) {
						
						$print_am_pm = 'pm';
					
					}
					
					$date = sprintf(__('%s:%s ' . $print_am_pm, 'booking-package'), date('h', $visitor['scheduleUnixTime']), date('i', $visitor['scheduleUnixTime'])) . ' ' . $visitor['courseName'];

				} else if ($clock == '12AMPM') {
					
					$hour = intval(date('G', $visitor['scheduleUnixTime']));
					$print_am_pm = 'AM';
					if ($hour >= 12) {
						
						$print_am_pm = 'PM';
					
					}
					
					$date = sprintf(__('%s:%s ' . $print_am_pm, 'booking-package'), date('h', $visitor['scheduleUnixTime']), date('i', $visitor['scheduleUnixTime'])) . ' ' . $visitor['courseName'];

				}
				
			} else if ($calendarType == 'hotel') {
				
				$checkIn = $visitor['accommodationDetails']['checkIn'];
				$checkOut = $visitor['accommodationDetails']['checkOut'];
				$date = sprintf(__('Until %s', 'booking-package'), $schedule->dateFormat($dateFormat, date('w', $checkOut), $checkOut, null, false, true, 'text'));
			}
			
			$url .= "&key=" . intval($visitor['key']) . "&calendar=" . intval($visitor['accountKey']) . "&month=" . intval( date('n', $visitor['scheduleUnixTime']) ) . "&day=" . intval( date('j', $visitor['scheduleUnixTime']) ) . "&year=" . intval( date('Y', $visitor['scheduleUnixTime']) );
			$praivateData = $visitor['praivateData'];
			$name = array();
			for ($i = 0; $i < count($praivateData); $i++) {
				
				if (isset($praivateData[$i]['isName']) && $praivateData[$i]['isName'] == 'true') {
					
					array_push($name, $praivateData[$i]['value']);
					
				}
				
			}
			
			$name = strtoupper(implode(' ', $name));
			?>
			
			<li class=''>
				<div class='date'><?php print esc_html( $date ); ?></div>
				<div onClick='changeStatusForDashboard(this, <?php echo intval($visitor['key']); ?>, "<?php echo esc_js($visitor['cancellationToken']); ?>", <?php echo intval($visitor['accountKey']); ?>, "<?php echo esc_js($visitor['status']); ?>", <?php echo intval($visitor['date']['month']); ?>, 1, <?php echo intval($visitor['date']['year']); ?>)' class='status <?php echo esc_attr($visitor['status']); ?>'><?php echo esc_html(__(strtoupper($visitor['status']), 'booking-package')); ?></div>
    			<div class='name'><a href='<?php echo esc_url($url); ?>'><?php echo esc_html($name); ?></a></div>
			</li>
			
			<?php
		}
		
		public function set_nocache_constants() {
			
			if (!defined('DONOTCACHEPAGE')) {
				define('DONOTCACHEPAGE', true);
			}
			if (!defined('DONOTCACHEOBJECT')) {
				define('DONOTCACHEOBJECT', true);
			}
			if (!defined('DONOTCACHEDB')) {
				define('DONOTCACHEDB', true);
			}
			do_action('litespeed_control_set_nocache', 'booking-package');
			
		}
		
		public function disable_page_cache_for_booking() {
			
			global $post;
			if (is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'booking_package')) {
				
				$this->set_nocache_constants();
				nocache_headers();
				
			}
			
		}
		
		public function booking_package_front_end($atts) {
			
			if ($this->isSearchEngineBot() === true) {
				
				return '';
				
			}
			
			$this->set_nocache_constants();
			$this->loaded_plugin = true;
			$load_start_time = microtime(true);
			#$atts = extract(shortcode_atts(array('id' => 1, 'locale' => null, 'services' => null, 'initial_month' => null, 'initial_year' => null), $atts, "booking_package"));
			$atts = shortcode_atts(
				array(
					'id'            => 1,
					'locale'        => null,
					'services'      => null,
					'initial_month' => null,
					'initial_year'  => null
				), 
				$atts, 
				'booking_package'
			);
			
			
			$accountKey = intval($atts['id']);
			if ($accountKey <= 0) {
				
				$accountKey = 1;
				
			}
			
			$this->upgrader_process();
			
			if (isset($atts['services']) && !empty($atts['services'])) {
				
				$_REQUEST['services'] = $atts['services'];
				
			}
			
			$initial_month = isset($atts['initial_month']) ? intval($atts['initial_month']) : null;
			$initial_year  = isset($atts['initial_year']) ? intval($atts['initial_year']) : null;
			if ($initial_month === 0 || $initial_year === 0) {
				
				$initial_month = null;
				$initial_year = null;
				
			}
			
            $p_v = "?p_v=".$this->plugin_version;
			$fontFaceStyle = $this->getFontFaceStyle();
            wp_add_inline_style("booking_app_js_css", $fontFaceStyle);
            
            $this->update_database();
            
            
            /**
            $database = new booking_package_database($this->prefix, $this->db_version);
			$database->new_create();
            **/
            
            $setting = $this->setting;
            $schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
            
            $calendarAccount = $schedule->getCalendarAccount($accountKey);
			if ($calendarAccount === false) {
				
				echo '<div class="calendarNotFound" style="color: red; font-size: 2em; padding: 1em; text-align: center;">';
				echo 'The booking calendar was not found.';
				echo '</div>';
				return null;
				
			}
			
			$isExtensionsValid = $calendarAccount['isExtensionsValid'];
			$deleteKeys = array("googleCalendarID", "idForGoogleWebhook", "expirationForGoogleWebhook", "ical", "icalToken", "email_from", "email_from_title", "email_to", "email_to_title");
			for ($i = 0; $i < count($deleteKeys); $i++) {
				
				if (!empty($deleteKeys[$i]) && isset($calendarAccount[$deleteKeys[$i]])) {
					
					unset($calendarAccount[$deleteKeys[$i]]);
					
				}
				
			}
			
			date_default_timezone_set($calendarAccount['timezone']);
			if (empty($calendarAccount['courseTitle'])) {
				
				$calendarAccount['courseTitle'] = __('Service', 'booking-package');
				
			}
			
            $htmlElement = new booking_package_HTMLElement($this->prefix, $this->plugin_name, $this->currencies);
            $htmlElement->setManagementUsersV2($this->managementUsersV2);
            
			$list = $setting->getList();
			
			$setting->getCss("front_end.css", plugin_dir_path( __FILE__ ));
			$front_end_url = $setting->getCssUrl("front_end.css");
            wp_enqueue_style( 'front_end_url', $front_end_url['dirname'], array(), $front_end_url['v']);
			
			$member_login_error = 0;
			$member_form = '';
			$wq_login_form = '';
			$wp_register = '';
			$userId = 0;
			$activation_result = null;
			if (isset($_GET['k']) && isset($_GET['u']) && isset($_GET['mode']) && $_GET['mode'] == 'activation') {
				
				$key = sanitize_text_field(wp_unslash($_GET['k']));
				$user_login = sanitize_user(wp_unslash($_GET['u']));
				$activation_result = $schedule->setActivationUser($key, $user_login, 1);
				
			}
			
			$user = $schedule->get_user();
			if (intval($user['status']) == 1) {
				
				$user = apply_filters('booking_package_login_user_on_front_end_page_as_filter', $user);
				$memberSetting = $user['user'];
				
			} else {
				
				$memberSetting = $user['user'];
				if (isset($user['user']['message'])) {
					
					$member_login_error = $user['user']['message'];
					
				}
				
			}
			
			if (!is_null($activation_result)) {
				
				$memberSetting['activation'] = $activation_result;
				
			}
			do_action('booking_package_login_user_on_front_end_page_as_action', $user);
			
			if ($isExtensionsValid !== 1) {
				
				$memberSetting['function_for_member'] = 0;
				
			}
			
			$cancellationOfBooking = 0;
			if (isset($_GET['bookingID']) && isset($_GET['bookingToken'])) {
				
				$bookingDetailsResponse = $schedule->getBookingDetailsOnVisitor($_GET['bookingID'], $_GET['bookingToken']);
				if ($bookingDetailsResponse['status'] == 'success') {
					
					$myBookingDetails = $bookingDetailsResponse['details'];
					$myBookingDetails['courseTitle'] = $calendarAccount['courseTitle'];
					unset($myBookingDetails['iCalUIDforGoogleCalendar']);
					unset($myBookingDetails['iCalIDforGoogleCalendar']);
					unset($myBookingDetails['resultOfGoogleCalendar']);
					unset($myBookingDetails['resultModeOfGoogleCalendar']);
					unset($myBookingDetails['payToken']);
					unset($myBookingDetails['ipAddress']);
					
					
					$verifyCancellation = $schedule->verifyCancellation($myBookingDetails, $user['status']);
					if ($verifyCancellation['cancel'] == true) {
						
						$cancellationOfBooking = 1;
						
					}
					
					$myBookingDetails['praivateData'] = array();
					
				}
				
			}
			
			$query = null;
			if (isset($_GET['bookingID']) === true && isset($_GET['bookingToken']) === true) {
				
				unset($_GET['bookingID']);
				unset($_GET['bookingToken']);
				$query = http_build_query($_GET);
				
			}
			
			$permalink = get_permalink();
			$urlQuery = parse_url($_SERVER['REQUEST_URI']);
			if (isset($urlQuery['query'])) {
				
				$parse_permalink = parse_url($permalink);
				if (isset($parse_permalink['query'])) {
					
					if (empty($query) === true) {
						
						#$permalink .= '&' . $urlQuery['query'];
						
					} else {
						
						$permalink .= '&' . $query;
						
					}
					
				} else {
					
					if (empty($query) === true) {
						
						#$permalink .= '?' . $urlQuery['query'];
						
					} else {
						
						$permalink .= '?' . $query;
						
					}
					
				}
				
			}
			#var_dump($permalink);
			
			$login_url = wp_login_url($permalink);
			$dictionary = $this->getDictionary("booking_package_front_end", $this->plugin_name);
			$dictionary = $this->updateDictionary($calendarAccount, $dictionary);
			$member_form = $this->member_form($memberSetting, $member_login_error, $dictionary);
			
			ob_start();
			wp_login_form(array('form_id' => 'booking-package-loginform', 'redirect' => $permalink));
			$wq_login_form = ob_get_contents();
			ob_get_clean();
			
			#var_dump(get_locale());
			$formData = $setting->getForm($accountKey, true);
			foreach ($formData as $key => $field) {
				
				$formData[$key] = $setting->getTranslateFormField($field, $accountKey, get_locale(), 'form_field');
				
			}
			
			
			$guestsList = $setting->getGuestsList($accountKey, true);
			$courseList = $setting->getCourseList($accountKey);
			$target_users = 'users';
			if (isset($user['status']) && intval($user['status']) == 1) {
				
				$target_users = 'visitors';
				
			}
			
			if (count($guestsList) == 0) {
				
				$calendarAccount['guestsBool'] = 0;
				
			}
			
			for ($i = 0; $i < count($formData); $i++) {
				
				if (isset($formData[$i]['targetCustomers'])) {
					
					if ($target_users == 'users' && $formData[$i]['targetCustomers'] == 'users') {
						
						$formData[$i]['active'] = '';
						
					} else if ($target_users == 'visitors' && $formData[$i]['targetCustomers'] == 'visitors') {
						
						$formData[$i]['active'] = '';
						
					}
					
				}
				
			}
			
			$hasServices = null;
			if (isset($_REQUEST['services']) && intval($calendarAccount['courseBool']) == 1) {
				
				$hasServices = explode(',', sanitize_text_field($_REQUEST['services']));
				if ($isExtensionsValid === 0 || intval($calendarAccount['hasMultipleServices']) == 0) {
					
					$hasServices = array($hasServices[0]);
					
				}
				
				for ($i = 0; $i < count($hasServices); $i++) {
					
					$hasServices[$i] = intval($hasServices[$i]);
					
				}
				
				if (wp_get_referer()) {
					
					$referer_url = parse_url(wp_get_referer());
					$home_url = parse_url(get_home_url());
					if ($referer_url['host'] == $home_url['host']) {
						
						$calendarAccount['refererURL'] = wp_get_referer();
						
					}
					
				}
				
			}
			
			$countHasServices = 0;
			$countServices = 0;
			foreach ((array) $courseList as $key => $service) {
				
				$courseList[$key] = $setting->getTranslateService($service, $accountKey);
				$courseList[$key]['directlySelected'] = 0;
				$courseList[$key]['directlyOptions'] = array();
				if ($service['target'] == $target_users) {
					
					unset($courseList[$key]);
					
				}
				
				if ($service['active'] == 'true') {
					
					$countServices++;
					
				}
				
				if (is_array($hasServices) === true) {
					
					$calendarAccount['flowOfBooking'] = 'services';
					$isService = array_search(intval($service['key']), $hasServices);
					if ($isService !== false && $courseList[$key]['active'] == 'true') {
						
						$countHasServices++;
						$courseList[$key]['directlySelected'] = 1;
						
					} else {
						
						$courseList[$key]['active'] = '';
						
					}
					
				}
				
				if ($service['stopServiceUnderFollowingConditions'] != 'doNotStop') {
					
					if ($isExtensionsValid === 1) {
						
						$calendarAccount['hasMultipleServices'] = 0;
						
					} else {
						
						$courseList[$key]['stopServiceUnderFollowingConditions'] = 'doNotStop';
						
					}
					
				}
				
			}
			
			if (is_array($hasServices) === true && count($hasServices) != $countHasServices) {
				
				wp_die('<pre>' . sprintf(__('Not found services in the %s.', 'booking-package'), $calendarAccount['name']) . '</pre>');
				
			}
			
			if ($countServices == 0) {
				
				$calendarAccount['flowOfBooking'] = "calendar";
				
			}
			
			date_default_timezone_set($calendarAccount['timezone']);
			$schedule->deleteOldDaysInSchedules();
			$schedule->insertAccountSchedule(date('m'), date('d'), date('Y'), $accountKey);
			
			if ($calendarAccount['status'] == 'close' || $calendarAccount['status'] == 'closed') {
				
				return '<div id="calendarStatus">'.__('We do not accept reservations for this calendar.', 'booking-package').'</div>';
				
			}
			
			$dateFormat = get_option($this->prefix."dateFormat", "0");
			$positionOfWeek = get_option($this->prefix."positionOfWeek", "before");
			$courseBool = "false";
			if (intval($calendarAccount["courseBool"]) == 1) {
				
				$courseBool = "true";
				if ($countServices == 0 || $calendarAccount['flowOfBooking'] == 'services') {
					
					$courseBool = "false";
					
				}
				
			} else {
				
				$calendarAccount['flowOfBooking'] = "calendar";
				$calendarAccount['hasMultipleServices'] = 0;
				
			}
			
			if ($this->multipleRooms === 0) {
				
				$calendarAccount['multipleRooms'] = 0;
				
			}
			
			$safeCalendarAccount = $calendarAccount;
			$sensitive_keys = array(
				'email_from', 
				'email_to', 
				'icalToken', 
				'googleCalendarID', 
				'googleCalendarName', 
				'googleCalendarSync', 
			);
			
			foreach ($sensitive_keys as $skey) {
				
				unset($safeCalendarAccount[$skey]);
				
			}
			
			$locale = get_locale();
			$localize_script = $this->localizeScript("booking_package_front_end");
			$localize_script['uniqueID'] = $this->plugin_name . '-id-' . $accountKey;
			$localize_script['courseBool'] = $courseBool;
			$localize_script['courseName'] = $calendarAccount["courseTitle"];
			$localize_script['hasMultipleServices'] = $calendarAccount['hasMultipleServices'];
			$localize_script['accountKey'] = $accountKey;
			$localize_script['calendarAccount'] = $safeCalendarAccount;
			$localize_script['courseList'] = $courseList;
			$localize_script['guestsList'] = $guestsList;
			$localize_script['formData'] = $formData;
			$localize_script['enableFixCalendar'] = intval($calendarAccount['enableFixCalendar']);
			$localize_script['memberSetting'] = $memberSetting;
			$localize_script['cancellationOfBooking'] = $cancellationOfBooking;
			$localize_script['permalink'] = $permalink;
			
			if (isset($_GET['callback_stripe']) && isset($_GET['redirect_status']) && isset($_GET['payment_intent']) && isset($_GET['payment_intent_client_secret'])) {
				
				$redirect_status = sanitize_text_field( esc_html($_GET['redirect_status']) );
				$payment_intent = sanitize_text_field( esc_html($_GET['payment_intent']) );
				$payment_intent_client_secret = sanitize_text_field( esc_html($_GET['payment_intent_client_secret']) );
				if (intval($_GET['callback_stripe']) === 1) {
					
					$localize_script['callback_stripe'] = array('redirect_status' => $redirect_status, 'payment_intent' => $payment_intent, 'payment_intent_client_secret' => $payment_intent_client_secret);
					
				}
				
			}
			
			
			
			for ($i = 0; $i < count($localize_script['userFormFields']); $i++) {
				
				$localize_script['userFormFields'][$i] =  $setting->getTranslateFormField($localize_script['userFormFields'][$i], $accountKey, get_locale(), 'user_profile');
				
			}
			
			if (intval($calendarAccount['enableFixCalendar']) == 1) {
				
				$localize_script['month'] = intval($calendarAccount['monthForFixCalendar']) + 1;
				$localize_script['year'] = intval($calendarAccount['yearForFixCalendar']);
				
			}
			
			if (isset($myBookingDetails)) {
				
				$localize_script['myBookingDetails'] = $myBookingDetails;
				
			}
			
			if ($initial_month !== null && $initial_year !== null) {
				
				$localize_script['month'] = $initial_month;
				$localize_script['year'] = $initial_year;
				
			}
			
			$localize_script['googleReCAPTCHA'] = array('status' => false, 'locked' => false);
			$googleReCAPTCHA_active = get_option($this->prefix."googleReCAPTCHA_active", "0");
			if (intval($googleReCAPTCHA_active) == 1) {
				
				$localize_script['googleReCAPTCHA'] = array(
					'v' => get_option($this->prefix."googleReCAPTCHA_version", "v2"), 
					'key' => get_option($this->prefix."googleReCAPTCHA_site_key", "")
				);
				
				if (empty($localize_script['googleReCAPTCHA']['key'])) {
					
					$localize_script['googleReCAPTCHA']['status'] = false;
					$localize_script['googleReCAPTCHA']['locked'] = false;
					
				} else {
					
					$localize_script['googleReCAPTCHA']['status'] = true;
					$localize_script['googleReCAPTCHA']['locked'] = false;
					
				}
				
			}
			
			$localize_script['hCaptcha'] = array('status' => false, 'locked' => false);
			$hCaptcha_active = get_option($this->prefix."hCaptcha_active", "0");
			if (intval($hCaptcha_active) == 1) {
				
				$localize_script['hCaptcha'] = array(
					'key' => get_option($this->prefix."hCaptcha_site_key", ""),
					'theme' => get_option($this->prefix."hCaptcha_Theme", "light"),
					'size' => get_option($this->prefix."hCaptcha_Size", "normal"),
				);
				
				if (empty($localize_script['hCaptcha']['key'])) {
					
					$localize_script['hCaptcha']['status'] = false;
					$localize_script['hCaptcha']['locked'] = false;
					
				} else {
					
					$localize_script['hCaptcha']['status'] = true;
					$localize_script['hCaptcha']['locked'] = true;
					
				}
				
			}
			
			if ($isExtensionsValid === 1) {
				
				#$localize_script['taxes'] = $setting->getTaxes($accountKey, 'yes');
				$taxes = $setting->getTaxes($accountKey, 'yes');
				for ($i = 0; $i < count($taxes); $i++) {
					
					$localize_script['taxes'][$i] = $setting->getTranslateTax($taxes[$i], $calendarAccount['key']);
					
				}
				
			} else {
				
				$localize_script['taxes'] = array();
				
			}
			
			if ($calendarAccount['type'] === 'hotel') {
				
				$localize_script['hotelOptions'] = $setting->getOptionsForHotel($calendarAccount['key'], true, true);
				
			}
			
			$postPages = array(
				'servicesPostPage' => array('key' => 'servicesPage', 'page' => null), 
				'calendarPostPage' => array('key' => 'calenarPage', 'page' => null), 
				'schedulesPostPage' => array('key' => 'schedulesPage', 'page' => null), 
				'visitorDetailsPostPage' => array('key' => 'visitorDetailsPage', 'page' => null), 
				'confirmPostPage' => array('key' => 'confirmDetailsPage', 'page' => null),
				'thanksPostPage' => array('key' => 'thanksPage', 'page' => null),
			);
			
			if (!isset($calendarAccount['confirmDetailsPage'])) {
				
				$calendarAccount['confirmDetailsPage'] = null;
				
			}
			
			foreach ((array) $postPages as $key => $value) {
				
				if (!is_null($calendarAccount[$value['key']])) {
					
					$page = get_pages(array('include' => intval($calendarAccount[$value['key']])));
					if (!empty($page)) {
						
						$postPages[$key]['page'] = $page[0]->post_content;
						
					}
					
				}
				
			}
			
			$localize_script['redirectPage'] = null;
			if ($calendarAccount['redirectMode'] == 'page' && !empty($calendarAccount['redirectPage'])) {
				
				$page = get_pages(array('include' => intval($calendarAccount['redirectPage'])));
				if (!empty($page)) {
					
					$localize_script['redirectPage'] = get_page_link($calendarAccount['redirectPage']);
					
				}
				
			} else if ($calendarAccount['redirectMode'] == 'url' && !empty($calendarAccount['redirectURL'])) {
				
				$localize_script['redirectPage'] = $calendarAccount['redirectURL'];
				
			}
			
			$accountList = $schedule->getCalendarAccountListData("`key`, `name`, `expressionsCheck`, `type`, `courseTitle`, `includeChildrenInRoom`, `numberOfPeopleInRoom`");
			$localize_script['calendarAccountList'] = $accountList;
			$paymentMethod = explode(",", $calendarAccount['paymentMethod']);
			if ((count($paymentMethod) == 1 && strlen($paymentMethod[0]) == 0) || $isExtensionsValid === 0) {
				
				$paymentMethod = array('locally');
				
			}
			
			$calendarCurrency = (isset($localize_script['currency']) && is_string($localize_script['currency'])) ? strtolower(trim($localize_script['currency'])) : '';
			$new_paymentMethod = array();
			for ($i = 0; $i < count($paymentMethod); $i++) {
				
				if ($paymentMethod[$i] == 'stripe' || $paymentMethod[$i] == 'stripe_konbini' || $paymentMethod[$i] == 'stripe_paypay') {
					
					if (($paymentMethod[$i] == 'stripe_konbini' || $paymentMethod[$i] == 'stripe_paypay') && $calendarCurrency !== 'jpy') {
						
						continue;
						
					}
					
					$stripe_active = get_option($this->prefix . 'stripe_active', 0);
					$stripe_public_key = get_option($this->prefix . "stripe_public_key", null);
					$stripe_secret_key = get_option($this->prefix . "stripe_secret_key", null);
					if (!empty($stripe_public_key) && !empty($stripe_secret_key) && intval($stripe_active) === 1) {
						
						array_push($new_paymentMethod, $paymentMethod[$i]);
						$localize_script['stripe_active'] = 1;
						$localize_script['stripe_public_key'] = $stripe_public_key;
						if (is_ssl()) {
							
							wp_enqueue_script('stripe_checkout_v3_js', 'https://js.stripe.com/v3/');
							
						}
						
					} else {
						
						$localize_script['stripe_active'] = 0;
						
					}
					
				} else if ($paymentMethod[$i] == 'paypal') {
					
					$paypal_active = get_option($this->prefix . 'paypal_active', 0);
					$paypal_public_key = get_option($this->prefix . "paypal_client_id", null);
					$paypal_secret_key = get_option($this->prefix . "paypal_secret_key", null);
					if (!empty($paypal_public_key) && !empty($paypal_secret_key) && intval($paypal_active) === 1) {
						
						$localePayPal = 'locale=en_US';
						if ($this->locale == 'ja') {
							
							$localePayPal = 'locale=ja_JP';
							
						} else {
							
							if (strlen($this->locale) == 5) {
								
								$localePayPal = 'locale=' . $this->locale;
								
							}
							
						}
						
						array_push($new_paymentMethod, $paymentMethod[$i]);
						$localize_script['paypal_active'] = 1;
						$localize_script['paypal_mode'] = intval(get_option($this->prefix."paypal_live", 0));
						$localize_script['paypal_client_id'] = $paypal_public_key;
						#wp_enqueue_script('paypal_checkout_v3_js', 'https://www.paypalobjects.com/api/checkout.js');
						wp_enqueue_script('paypal_checkout_v4_js', 'https://www.paypal.com/sdk/js?client-id=' . $paypal_public_key . '&currency=' .  strtoupper($localize_script['currency']) . '&intent=capture&' . $localePayPal, array(), null);
						
					} else {
						
						$localize_script['paypal_active'] = 0;
						
					}
					
				} else if ($paymentMethod[$i] == 'locally') {
					
					array_push($new_paymentMethod, $paymentMethod[$i]);
					
				}
				
			}
			
			
			
			if (count($new_paymentMethod) == 0) {
				
				$new_paymentMethod = array('locally');
				
			}
			
			$localize_script['paymentMethod'] = $new_paymentMethod;
			
			if (!empty($localize_script['googleAnalytics'])) {
				
				wp_enqueue_script($this->prefix . 'googleAnalytics', 'https://www.googletagmanager.com/gtag/js?id=' . $localize_script['googleAnalytics'], array(), $this->plugin_version);
				
			} else {
				
				unset($localize_script['googleAnalytics']);
				
			}
			
			$howdy = "";
			if (isset($memberSetting['user_login'])) {
				
				#$howdy = sprintf(__('Hello, %s', 'booking-package'), $memberSetting['user_login']);
				$howdy = sprintf($dictionary['Hello, %s'], $memberSetting['user_login']);
				
			}
			
			$widgetClass = '';
			if ($this->widget === true) {
				
				$widgetClass = ' booking_package_widget';
				
			}
			
			$nonce_error_message = __('The AJAX failed or the nonce verification failed. ', 'booking-package') . ' ';
			$nonce_error_message .= __('If you encounter this error repeatedly, it is possible that access is being blocked by a security-related plugin.', 'booking-package') . ' ';
			$nonce_error_message .= __('Please try changing the values of "%s" and "%s" in Booking Package > General Settings.', 'booking-package');
			$general_settings_link = __('General Settings', 'booking-package');
			if ( $setting->verifyPermissionRules('booking_package_front_end') === true ) {
				
				$general_settings_link = '<a href="' . admin_url('admin.php') . '?page=booking-package_setting_page' . '">' . __('General Settings', 'booking-package') . '</a>';
				
			}
			
			$html = '<div id="booking-package-locale-' . $this->locale . '" class="start_booking_package' . $widgetClass . '" data-ID="' . $accountKey . '">';
			
			if ( is_ssl() === false && ( $localize_script['stripe_active'] ?? 0 ) === 1 ) {
				
				$localize_script['stripe_active'] = 0;
				unset($localize_script['stripe_public_key']);
				$localize_script['paymentMethod'] = array_values(array_diff(
					$localize_script['paymentMethod'],
					array('stripe', 'stripe_konbini', 'stripe_paypay')
				));
				if (count($localize_script['paymentMethod']) === 0) {
					
					$localize_script['paymentMethod'] = array('locally');
					
				}
				wp_dequeue_script('stripe_checkout_v3_js');
				$html .= '<div class="booking_package_nonce_error">An SSL connection is required to use Stripe payments.</div>';
				
			}
			
			
			$html .= '<div id="booking_package_json_format_error_panel" class="hidden_panel"><p></p><p></p></div>';
			$html .= '<div id="booking_package_nonce_error_panel" class="booking_package_nonce_error hidden_panel"><p>' . sprintf($nonce_error_message, '<b>' . __('Select the URL for AJAX on the public page', 'booking-package') . '</b>', '<b>' . __('Select a function to validate the value of a nonce with AJAX on the public page', 'booking-package') . '</b>') . '</p></div>';
			$html .= '<div id="booking-package-id-' . $accountKey . '" class="">';
			#$html .= $wp_register;
			$html .= '<div id="booking-package-memberActionPanel" class="hidden_panel">';
			if (isset($_GET[$this->prefix.'login_error'])) {
				
				$html .= "<div id='" . $this->prefix . "login_error' class='login_error'>" . esc_html($_GET[$this->prefix.'login_error']) . "</div>";
				
			}
			$html .= '<div class="userTopButtonPanel">';
			$html .= '<label class="displayName">' . $howdy . '</label>';
			$html .= '<div id="booking-package-register" class="register">' . $dictionary['Sign Up'] . '</div>';
			$html .= '<div id="booking-package-login" class="login">' . $dictionary['Sign In'] . '</div>';
			$html .= '<div id="booking-package-logout" class="logout hidden_panel">' . $dictionary['Sign Out'] . '</div>';
			$html .= '<div id="booking-package-edit" class="edit">' . $dictionary['Edit My Profile'] . '</div>';
			$html .= '<div id="booking-package-bookedHistory" class="edit">' . $dictionary['Booking History'] . '</div>';
			$html .= '</div>';
			$html .= $wq_login_form.$member_form . '</div>';
			
			$html .= $htmlElement->myBookingHistory_panel($dictionary);
			$html .= $htmlElement->myBookingDetails_panel($dictionary);
			$html .= $htmlElement->cancelBookingDetailsForVisitor_panel($dictionary);
			
			$html .= '<div id="booking-package" class="booking-package">';
			
			$html .= '	<div id="' . $this->prefix . 'navigationPage" class="navigationPage">';
			$html .= '		<div id="' . $this->prefix . 'schedulesPostPage" class="hidden_panel">' . $postPages['schedulesPostPage']['page'] . '</div>';
			$html .= '		<div id="' . $this->prefix . 'calendarPostPage" class="hidden_panel">' . $postPages['calendarPostPage']['page'] . '</div>';
			$html .= '		<div id="' . $this->prefix . 'servicesPostPage" class="hidden_panel">' . $postPages['servicesPostPage']['page'] . '</div>';
			$html .= '		<div id="' . $this->prefix . 'visitorDetailsPostPage" class="hidden_panel">' . $postPages['visitorDetailsPostPage']['page'] . '</div>';
			$html .= '		<div id="' . $this->prefix . 'confirmPostPage" class="hidden_panel">' . $postPages['confirmPostPage']['page'] . '</div>';
			$html .= '		<div id="' . $this->prefix . 'thanksPostPage" class="hidden_panel">' . $postPages['thanksPostPage']['page'] . '</div>';
			$html .= '	</div>';
			$html .= '<div id="booking-package_servicePage" class="hidden_panel"><div id="booking-package_serviceTitle" class="title borderColor">' . $dictionary['Please select a service'] . '</div><div class="list borderColor"></div></div>';
			$html .= '<div id="booking-package_serviceDetails" class="hidden_panel"><div class="title borderColor">' . $dictionary['Service Details'] . '</div><div class="list borderColor"></div></div>';
			#$html .= '<div id="bookingBlockPanel" class="hidden_panel"><img src="'.plugin_dir_url( __FILE__ ).'images/loading_0.gif"></img></div>';
			$html .= '<div id=""></div>';
			
			$html .= '	<div id="booking-package_calendarPage" class=""></div>';
			$html .= '	<div id="booking-package_durationStay" class="hidden_panel"></div>';
			$html .= '	<div id="booking-package_schedulePage" class="hidden_panel">';
			$html .= '		<div id="topPanel"></div>';
			$html .= '		<div id="daysListPanel"></div>';
			$html .= '		<div id="courseMainPanel"></div>';
			$html .= '		<div id="optionsMainPanel"></div>';
			$html .= '		<div id="scheduleMainPanel"></div>';
			$html .= '		<div id="blockPanel"></div>';
			$html .= '		<div id="bottomPanel">';
			$html .= '			<button id="returnToCalendarButton" class="return_button">' . $dictionary['Return'] . '</button>';
			$html .= '			<button id="returnToDayListButton" class="return_button hidden_panel">' . $dictionary['Return'] . '</button>';
			$html .= '			<button id="previous_available_day_button" class="hidden_panel"></button>';
			$html .= '			<button id="next_available_day_button" class="hidden_panel"></button>';
			$html .= '			<button id="nextButton" class="next_button hidden_panel">' . $dictionary['Next'] . '</button>';
			$html .= '		</div>';
			$html .= '	</div>';
			#$html .= '	<div id="booking-package_thanksPanel" class="hidden_panel"></div>';
			$html .= '	<div id="booking-package_inputFormPanel" class="hidden_panel"></div>';
			
			$html .= '</div>';
			
			$html .= '	<div id="booking_package_verificationCodePanel" class="hidden_panel">';
			$html .= '		<div id="booking_package_verificationCodeContent">';
			$html .= '			<span class="notifications">' . __('We sent a verification code to the following address.', 'booking-package') . '</span> ';
			$html .= '			<span class="address"></span>';
			$html .= '			<span>' . __('Please enter a verification code.', 'booking-package') . '</span>';
			$html .= '			<input type="text" maxlength="6" placeholder="123456" class="form_text">';
			$html .= '			<button class="booking_verification_button">' .$dictionary['Verify'] . '</button>';
			$html .= '		</div>';
			$html .= '	</div>';
			$html .= '</div>';
			$html .= '</div>';
			$html .= '	<div id="bookingBlockPanel" class="hidden_panel">';
			$html .= '		<div class="">';
			$html .= '			<div class="loader" class="hidden_panel">';
			$html .= '				<svg viewBox="0 0 64 64" width="64" height="64">';
			$html .= '					<circle id="spinner" cx="32" cy="32" r="28" fill="none"></circle>';
			$html .= '				</svg>';
			$html .= '			</div>';
			$html .= '		</div>';
			$html .= '	</div>';
			if ($localize_script['googleReCAPTCHA']['status'] === true) {
				
				if ($localize_script['googleReCAPTCHA']['v'] == 'v2') {
					
					#$html .= '<script src="https://www.google.com/recaptcha/api.js?render=explicit" asyn defer></script>';
					wp_enqueue_script('recaptcha_v2_js', 'https://www.google.com/recaptcha/api.js?render=explicit', array(), null);
					
				} else if ($localize_script['googleReCAPTCHA']['v'] == 'v3') {
					
					#$html .= '<script src="https://www.google.com/recaptcha/api.js?render=' . $localize_script['googleReCAPTCHA']['key'] . '" asyn defer></script>';
					wp_enqueue_script('recaptcha_v3_js', 'https://www.google.com/recaptcha/api.js?render=' . $localize_script['googleReCAPTCHA']['key'], array(), null);
					
				}
				
			}
			
			if ($localize_script['hCaptcha']['status'] === true) {
				
				#$html .= '<script src="https://hcaptcha.com/1/api.js?render=explicit" asyn defer></script>';
				wp_enqueue_script('hcaptcha_js', 'https://hcaptcha.com/1/api.js?render=explicit', array(), null);
				
			}
			
			$pluginDate = date('U');
			$load_end_time = microtime(true) - $load_start_time;
			$html .= '<!-- Load time: ' . $load_end_time . ' -->';
			$html .= '<div data-key="Loading_time" data-value="' . $load_end_time . '" data-plugin-version="' . $this->plugin_version . '" style="display: none;"></div>';
			
			if (empty($this->calendarScript)) {
				
				$this->calendarScript = array('dictionary' => $dictionary, 'localize_script' => $localize_script, 'style' => $this->getStyle($calendarAccount, $list));
				
			}
			
			$this->set_class_selector_in_footer($calendarAccount);

			if (defined('BOOKING_PACKAGE_ENABLE_AI_AGENT') && BOOKING_PACKAGE_ENABLE_AI_AGENT === true && $this->aiAgent instanceof booking_package_AiAgent) {
				$this->aiAgent->enqueueWebMcpFrontend(array($accountKey));
			}
			$html = apply_filters('booking_package_front_end_page', $html);
			
			return $html;
			
		}
		
		public function set_class_selector_in_footer($calendarAccount) {
			
			if (intval($calendarAccount['customizeButtonsBool']) === 1) {
				
				$customizeButtons = (array) $calendarAccount['customizeButtons'];
				$id = $this->plugin_name . '-id-' .  $calendarAccount['key'];
				$customizeClass = '';
				foreach ($customizeButtons as $key => $classObject) {
					
					$customizeClass .= (function($id, $key, $classObject) {
						
						$safe_key = preg_replace('/[^a-zA-Z0-9_\-]/', '', $key);
						$class = '#' . $id . ' .' . $safe_key . " {\n";
						foreach ((array) $classObject as $name => $value) {
							
							$safe_name  = preg_replace('/[^a-zA-Z0-9_\-]/', '', $name);
							$safe_value = wp_strip_all_tags($value);
							$class .= "\t" . $safe_name . ': ' . $safe_value . ";\n";
							
						}
						$class .= "}\n";
						return $class;
						
					})($id, $key, $classObject);
					
				}
				
				$this->customizeClass .= $customizeClass;
				#var_dump($customizeClass);
			}
			
			if (intval($calendarAccount['customizeLayoutsBool']) === 1) {
				
				$styles = array(
					'booking-package-locale-' . $this->locale => array(),
					'booking-package_calendarPage' => array(
						'calendarHeader' => array('background-color', 'color'),
						'calendar' => array('background-color', 'color', 'border-color'),
						'week_slot' => array('background-color', 'color'),
						'day_slot' => array('background-color', 'color'),
					),
					'booking-package_durationStay' => array(
						'bookingDetailsTitle' => array('background-color', 'color', 'border-color'),
						'row' => array('background-color', 'color', 'border-color'),
					),
					'booking-package_servicePage' => array(
						'title' => array('background-color', 'color', 'border-color'),
						'selectable_service_slot' => array('background-color', 'color', 'border-color'),
					),
					'booking-package_serviceDetails' => array(
						'title' => array('background-color', 'color', 'border-color'),
						'row' => array('background-color', 'color', 'border-color'),
					),
					'booking-package_schedulePage' => array(
						'topPanel' => array('background-color', 'color', 'border-color'),
						'selectable_day_slot' => array('background-color', 'color', 'border-color'),
						'selectable_service_slot' => array('background-color', 'color', 'border-color'),
						'selectable_time_slot' => array('background-color', 'color', 'border-color'),
						'selectPanelError' => array('background-color', 'color', 'border-color'),
						'bottomPanel' => array('background-color', 'color', 'border-color'),
						'bottomPanelForPositionInherit' => array('background-color', 'color', 'border-color'),
					),
					'booking-package_inputFormPanel' => array(
						'title_in_form' => array('background-color', 'color', 'border-color'),
						'row' => array('background-color', 'color', 'border-color'),
					),
					
					'booking-package-loginform' => array(
						'title_in_form' => array('background-color', 'color', 'border-color'),
						'row' => array('background-color', 'color', 'border-color'),
					),
					'booking-package-user-form' => array(
						'title_in_form' => array('background-color', 'color', 'border-color'),
						'row' => array('background-color', 'color', 'border-color'),
					),
					
					'booking-package-user-edit-form' => array(
						'title_in_form' => array('background-color', 'color', 'border-color'),
						'row' => array('background-color', 'color', 'border-color'),
					),
					
				);
				
				$customizeLayouts = $calendarAccount['customizeLayouts'];
				$customizeClass = '#booking-package-locale-' . $this->locale . " * {font-size: " . $customizeLayouts['general']['font-size'] . ";}\n";
				$customizeClass = '';
				
				foreach ($customizeLayouts as $id => $classNames) {
					
					if ($id === 'general') {
						
						foreach ($styles as $key => $classes) {
							
							
							$customizeClass .= (function($id, $classes, $classNames) {
								
								$className = '';
								$className = '#' . $id . " {\n";
								$styleNames = array('background-color', 'color', 'border-color', 'font-size');
								for ($i = 0; $i < count($styleNames); $i++) {
									
									$styleName = $styleNames[$i];
									$className .= "\t" . $styleName . ': ' . $classNames[$styleName] . ";\n";
									
								}
								$className .= "}\n";
								
								foreach ($classes as $key => $class) {
									
									$className .= '#' . $id . ' .' . $key . " {\n";
									for ($i = 0; $i < count($class); $i++) {
										
										$styleName = $class[$i];
										$className .= "\t" . $styleName . ': ' . $classNames[$styleName] . ";\n";
										
									}
									
									if ($id === 'booking-package_calendarPage' && $key === 'calendar') {
										
										$className .= "\t" . 'background-color: ' . $classNames['border-color'] . ";\n";
										
									}
									
									$className .= "}\n";
									
								}
								
								return $className;
								
							})($key, $classes, $classNames);
							
						}
						
					} else if ($id === 'calendar' || $id === 'bookingDetails' || $id === 'service' || $id === 'timeSlot' || $id == 'form') {
						
						$idName = array('booking-package_calendarPage');
						if ($id === 'calendar') {
							
							$idName = array('booking-package_calendarPage');
							
						} else if ($id === 'bookingDetails') {
							
							$idName = array('booking-package_durationStay', 'summaryListPanel');
							
						} else if ($id === 'service' /**|| $id === 'timeSlot'**/ ) {
							
							$idName = array('booking-package_schedulePage', 'booking-package_servicePage', 'booking-package_serviceDetails');
							
						} else if ($id === 'timeSlot') {
							
							$idName = array('scheduleMainPanel');
							
						} else if ($id == 'form') {
							
							$idName = array('booking-package_inputFormPanel', 'booking-package-user-form', 'booking-package-loginform', 'booking-package-user-edit-form');
							$customizeClass .= (function ($styles) {
								
								$styleLines = '';
								$ids = ['booking_package_verificationCodeContent', 'booking-package-loginform', 'booking-package-user-form', 'booking-package-user-edit-form', 'booking-package-loginform'];
								for ($i = 0; $i < count($ids); $i++) {
									
									$styleLines .= "#" . $ids[$i] . " .form_text {\n";
									foreach ($styles as $name => $value) {
										
										$styleLines .= "\t" . $name . ": " . $value . ";\n";
										
									}
									$styleLines .= "}\n";
									
								}
								
								return $styleLines;
								
							})($classNames['form_text']);
							
						}
						
						for ($i = 0; $i < count($idName); $i++) {
							
							foreach ($classNames as $name => $value) {
								
								$customizeClass .= '#' . $idName[$i] . ' .' . $name . " {\n";
								$customizeClass .= (function($styles) {
									
									$styleLines = '';
									foreach ($styles as $name => $value) {
										
										$styleLines .= "\t" . $name . ": " . $value . ";\n";
										
									}
									return $styleLines;
									
								})($value);
								$customizeClass .= "}\n";
								
							}
							
						}
						
					}
					
				}
				
				$this->customizeClass .= $customizeClass;
				#var_dump($customizeClass);
				
			}
			
		}
		
		public function exclude_js_from_autoptimize($exclude) {
			
			$bp_excludes = 'booking-package/js/, booking_package_load_plugin, booking_package_nonce_data, reservation_info, bookingPackageAiWebMcpConfig';
			if (empty($exclude)) {
				return $bp_excludes;
			}
			return $exclude . ', ' . $bp_excludes;
			
		}
		
		public function add_footer_scripts() {
			
			if ($this->loaded_plugin === true && !is_admin() && !empty($this->calendarScript)) {
				
				$setting = $this->setting;
				$pluginDate = date('U');
				$files = array(
					'booking-package-script-Error-js' => plugin_dir_url( __FILE__ ) . 'js/Error.js' . '?ver=' . $this->plugin_version . '&date=' . $pluginDate,
					'booking-package-script-i18n-js' =>  plugin_dir_url( __FILE__ ) . 'js/i18n.js' . '?ver=' . $this->plugin_version . '&date=' . $pluginDate,
					'booking-package-script-XMLHttp-js' =>  plugin_dir_url( __FILE__ ) . 'js/XMLHttp.js' . '?ver=' . $this->plugin_version . '&date=' . $pluginDate,
					'booking-package-script-Input-js' =>  plugin_dir_url( __FILE__ ) . 'js/Input.js' . '?ver=' . $this->plugin_version . '&date=' . $pluginDate,
					'booking-package-script-Calendar-js' =>  plugin_dir_url( __FILE__ ) . 'js/Calendar.js' . '?ver=' . $this->plugin_version . '&date=' . $pluginDate,
					'booking-package-script-Hotel-js' =>  plugin_dir_url( __FILE__ ) . 'js/Hotel.js' . '?ver=' . $this->plugin_version . '&date=' . $pluginDate,
					'booking-package-script-Member-js' =>  plugin_dir_url( __FILE__ ) . 'js/Member.js' . '?ver=' . $this->plugin_version . '&date=' . $pluginDate,
					'booking-package-script-Booking_app-js' =>  plugin_dir_url( __FILE__ ) . 'js/Booking_app.js' . '?ver=' . $this->plugin_version . '&date=' . $pluginDate,
					'booking-package-script-Reservation_manage-js' =>  plugin_dir_url( __FILE__ ) . 'js/Reservation_manage.js' . '?ver=' . $this->plugin_version . '&date=' . $pluginDate,
				);
				$ssl = 'https:';
				if (is_ssl() === false) {
					
					$ssl = 'http:';
					
				}
				$setting->getJavaScript("front_end.js", plugin_dir_path( __FILE__ ));
				$front_end_javascript_url = $setting->getJavaScriptUrl("front_end.js");
				$files['booking-package-script-front_end-js'] =  $ssl . $front_end_javascript_url['dirname'] . '?ver=' . $front_end_javascript_url['v'];
				$load_script = file_get_contents(plugin_dir_path( __FILE__ ) . 'js/Load_plugin.js');
				$html = '';
				
				$no_optimize_attrs = ' data-no-optimize="1" data-noptimize="1" data-no-minify="1" data-cfasync="false" nowprocket';
				foreach ($files as $id => $file_path) {
					
					$html .= '<script id="' . $id . '" src="' . $file_path . '" defer' . $no_optimize_attrs . '></script>';
					
				}
				
				$html .= '<link rel="stylesheet" id="booking_app_js_css" href="' . plugin_dir_url( __FILE__ ) . 'css/Booking_app.css' . '?plugin_v=' . $this->plugin_version . '" type="text/css" media="all">';
				$html .= '<link rel="stylesheet" id="Material_Icons" href="https://fonts.googleapis.com/css?family=Material+Icons" type="text/css" media="all">';
				$html .= '<style type="text/css">' . $this->customizeClass . "</style>\n";
				$html .= '<style type="text/css">' . $this->getFontFaceStyle() . "</style>\n";
				print $html;
				print $this->calendarScript['style'];
				
				$localize_script_output = $this->calendarScript['localize_script'];
				$nonce_payload = array(
					'nonce' => isset($localize_script_output['nonce']) ? $localize_script_output['nonce'] : '',
					'wp_rest_nonce' => isset($localize_script_output['wp_rest_nonce']) ? $localize_script_output['wp_rest_nonce'] : null,
				);
				$localize_script_output['nonce'] = '';
				$localize_script_output['wp_rest_nonce'] = null;
				
				print '<script type="application/json" id="booking_package_nonce_data">' . wp_json_encode($nonce_payload) . "</script>\n";
				print '<script id="booking_package_load_plugin"' . $no_optimize_attrs . ">\n";
				print "const textOfErrorContent = '" . esc_js( __('You cannot insert multiple shortcodes of the Booking Package on a single page.', 'booking-package') ) . "';\n";
				print "const textOfErrorID = '" . esc_js( __('The display of the calendar with ID %s has been canceled.', 'booking-package') ) . "';\n";
				print 'var ' . $this->prefix . 'dictionary = ' . wp_json_encode($this->calendarScript['dictionary']) . ";\n";
				print 'var reservation_info = ' . wp_json_encode($localize_script_output, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";\n";
				print "(function(){ var el = document.getElementById('booking_package_nonce_data'); if (el) { try { var d = JSON.parse(el.textContent); if (d.nonce) { reservation_info.nonce = d.nonce; } if (typeof d.wp_rest_nonce !== 'undefined') { reservation_info.wp_rest_nonce = d.wp_rest_nonce; } } catch(e) { console.error('[Booking Package][NONCE_PARSE_ERROR]', e); } } })();\n";
				print 'const booking_package_js_files = ' . wp_json_encode($files) . ";\n";
				print $load_script . "\n";
				print "</script>\n";
				
				/** 
				foreach ($files as $id => $file_path) {
					
					$html .= '<script id="' . $id . '" src="' . $file_path . '" asyn defer></script>';
					
				}
				
				$html .= '<link rel="stylesheet" id="booking_app_js_css" href="' . plugin_dir_url( __FILE__ ) . 'css/Booking_app.css' . '?plugin_v=' . $this->plugin_version . '" type="text/css" media="all">';
				$html .= '<link rel="stylesheet" id="Material_Icons" href="https://fonts.googleapis.com/css?family=Material+Icons" type="text/css" media="all">';
				$html .= '<style type="text/css">' . $this->customizeClass . "</style>\n";
				$html .= '<style type="text/css">' . $this->getFontFaceStyle() . "</style>\n";
				print $html;
				print $this->calendarScript['style'];
				print "<script id='booking_package_load_plugin'>\n";
				print "const textOfErrorContent = '" . esc_js( __('You cannot insert multiple shortcodes of the Booking Package on a single page.', 'booking-package') ) . "';\n";
				print "const textOfErrorID = '" . esc_js( __('The display of the calendar with ID %s has been canceled.', 'booking-package') ) . "';\n";
				print 'var ' . $this->prefix . 'dictionary = ' . wp_json_encode($this->calendarScript['dictionary']) . ";\n";
				print 'var reservation_info = ' . wp_json_encode($this->calendarScript['localize_script']) . ";\n";
				print 'const booking_package_js_files = ' . wp_json_encode($files) . ";\n";
				print $load_script . "\n";
				print "</script>\n";
				*/
			}
			
		}
		
		public function member_form($user = null, $member_login_error = 0, $dictionary = null) {
			
			$htmlElement = new booking_package_HTMLElement($this->prefix, $this->plugin_name, $this->currencies);	
			$htmlElement->setManagementUsersV2($this->managementUsersV2);
			$member_form = $htmlElement->member_form($user, $member_login_error, $dictionary);
			return $member_form;
			
		}
		
		public function booking_package_booked_customers() {
			
			$load_start_time = microtime(true);
			global $wpdb;
            
			$this->update_database();
			$this->upgrader_process();
			$this->databaseUpdateErrors('page=booking-package%2Findex.php', false);
            
			$setting = $this->setting;
			#$timeMin = date('U') - (7 * 24 * 60 * 60);
			
            $webhook = new booking_package_webhook($this->prefix, $this->plugin_name);
            $schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
            $schedule->deleteOldDaysInSchedules();
            $isExtensionsValid = $this->getExtensionsValid(true, false);
            $dictionary = $this->getDictionary("booking_package_booked_customers", $this->plugin_name);
            $localize_script = $this->localizeScript('booking_package_booked_customers');
			$localize_script['function_for_member'] = intval(get_option($this->prefix . 'function_for_member', 0));
            $localize_script['isExtensionsValid'] = 0;
            
			if ($this->isExtensionsValid === false) {
				
				$localize_script['function_for_member'] = 0;
				
			}
			
            $p_v = "?p_v=" . $this->plugin_version;
			wp_enqueue_style( 'Control.css', plugin_dir_url( __FILE__ ) . 'css/Control.css', array(), $this->get_plugin_asset_version('css/Control.css') );
			wp_enqueue_style( 'Control_for_madia_css', plugin_dir_url( __FILE__ ) . 'css/Control_for_madia.css', array(), $this->get_plugin_asset_version('css/Control_for_madia.css') );
			wp_enqueue_style('Material_Icons', 'https://fonts.googleapis.com/css?family=Material+Icons');
			$fontFaceStyle = $this->getFontFaceStyle();
            wp_add_inline_style("Control.css", $fontFaceStyle);
            wp_enqueue_script('Error_js', plugin_dir_url( __FILE__ ) . 'js/Error.js', array(), $this->get_plugin_asset_version('js/Error.js') );
			wp_enqueue_script('i18n_js', plugin_dir_url( __FILE__ ) . 'js/i18n.js', array(), $this->get_plugin_asset_version('js/i18n.js') );
			wp_enqueue_script('XMLHttp_js', plugin_dir_url( __FILE__ ) . 'js/XMLHttp.js', array(), $this->get_plugin_asset_version('js/XMLHttp.js') );
			wp_enqueue_script('Confirm_js', plugin_dir_url( __FILE__ ) . 'js/Confirm.js', array(), $this->get_plugin_asset_version('js/Confirm.js') );
			wp_enqueue_script('Input_js', plugin_dir_url( __FILE__ ) . 'js/Input.js', array(), $this->get_plugin_asset_version('js/Input.js') );
			wp_enqueue_script('Calendar_js', plugin_dir_url( __FILE__ ) . 'js/Calendar.js', array(), $this->get_plugin_asset_version('js/Calendar.js') );
			wp_enqueue_script('Hotel_js', plugin_dir_url( __FILE__ ) . 'js/Hotel.js', array(), $this->get_plugin_asset_version('js/Hotel.js') );
			wp_enqueue_script('Reservation_manage_js', plugin_dir_url( __FILE__ ) . 'js/Reservation_manage.js', array(), $this->get_plugin_asset_version('js/Reservation_manage.js') );
			wp_enqueue_script('Upgrade_js', plugin_dir_url( __FILE__ ) . 'js/Upgrade.js', array(), $this->get_plugin_asset_version('js/Upgrade.js') );
			
			wp_localize_script('Reservation_manage_js', $this->prefix.'dictionary', $dictionary);
			wp_localize_script('Reservation_manage_js', 'schedule_data', $localize_script);
			wp_enqueue_script('Reservation_manage_js');
			
			
			$updated_style = "display: none;";
			$control_panel_button_style = "display: none;";
			$user = wp_get_current_user();
			if (!empty($_POST) && $user->allcaps['manage_options'] === true) {
				
				if (check_admin_referer('booking_package_action', 'booking_package_nonce_field')) {
					
					
					
				}
				
			}
			
			$active = get_option("booking_package_active", 0);
			$booking_package_id = get_option("booking_package_id", "");
			$booking_package_path = get_option("booking_package_path", "");
			$booking_package_script_path = get_option("booking_package_script_path", "");
			$booking_package_serial = get_option("booking_package_serial", "");
			
			if (!empty($booking_package_script_path)) {
				
				$control_panel_button_style = "";
				
			}
			
			$update_class = "";
			
			$this->install_panel();
			if (is_null($this->setupWizardInstance) === false) {

				$this->setupWizardInstance->renderRelaunchBanner();

			}
			
			$subscriptionRenewalFailedText = $setting->subscriptionRenewalFailed('html', true);
			print $subscriptionRenewalFailedText;
			$showUpgradeBanner = $this->shouldShowUpgradeBanner();
			if ($showUpgradeBanner === true) {
				
				$this->upgradeBanner('booked_customers');
				
			}
			?>
			
			<style id="booking_pacage_booked_customers_style"></style>
			<div id='booking_pacage_booked_customers'>
				
				<div class="">
					<div class="top_bar">
						<?php
						echo '<div id="bp_booked_customers_upgrade_slot" class="hidden_panel">';
						if ($showUpgradeBanner === false) {
							
							$this->upgradeButton(true);
							
						}
						echo '</div>';
						?>
					</div>
					<div class="<?php print $update_class; ?>settings-error notice is-dismissible" id="res" style="<?php print $updated_style; ?>"></div>
					
					<div id="select_package" class="">
						<div id="calendarPage"></div>
						<div id="searchBookedCustomersPage" class="hidden_panel"></div>
					</div>
					
					<div id="editPanel" class="edit_modal hidden_panel">
						<button type="button" id="media_modal_close" class="media_modal_close">
							<span class="">
								<span class="material-icons">close</span>
							</span>
						</button>
						<div class="edit_modal_content">
							<div id="menu_panel" class="media_frame_menu">
								<div id="media_menu" class="media_menu"></div>
							</div>
							<div id="media_title" class="media_frame_title"><h1 id="edit_title"></h1></div>
							<div id="media_router" class="media_frame_router">
								<div class="reservation_table_row">
									<div id="reservation_users" class="media_menu_item active"><?php _e("Customers", 'booking-package'); ?></div>
									<div id="add_reservation" class="media_menu_item"><?php _e("Booking", 'booking-package'); ?></div>
								</div>
							</div>
							<div id="media_frame_reservation_content"></div>
							<div id="frame_toolbar" class="media_frame_toolbar">
								<div class="media_toolbar">
									<div id="buttonPanel" class="media_toolbar_primary" style="float: initial;">
										
										<div id="leftButtonPanel"></div>
										<div id="rightButtonPanel"></div>
										
									</div>
								</div>
							</div>
							
						</div>
						
					</div>
					
					<div id="blockPanel" class="edit_modal_backdrop hidden_panel"></div>
					
					<div id="dialogPanel" class="hidden_panel">
						<div class="blockPanel"></div>
						<div class="confirmPanel">
							<div class="subject"><?php _e("Title", 'booking-package'); ?></div>
							<div class="body"><?php _e("Message", 'booking-package'); ?></div>
							<div class="buttonPanel">
								<button id="dialogButtonYes" type="button" class="yesButton button button-primary"><?php _e("Yes", 'booking-package'); ?></button>
								<button id="dialogButtonNo" type="button" class="noButton button button-primary"><?php _e("No", 'booking-package'); ?></button>
							</div>
						</div>
					</div>
					
					<div id="selectOptionsPanel" class="hidden_panel">
						<div class="blockPanel"></div>
						<div class="confirmPanel">
							<div class="subject"><?php _e("Title", 'booking-package'); ?></div>
							<div class="body"><?php _e("Message", 'booking-package'); ?></div>
							<div class="buttonPanel">
								<button type="button" class="decisionButton button media-button button-primary button-large media-button-insert"><?php _e("Decision", 'booking-package'); ?></button>
								<!--
								<button id="dialogButtonYes" type="button" class="yesButton button button-primary"><?php _e("Yes", 'booking-package'); ?></button>
								<button id="dialogButtonNo" type="button" class="noButton button button-primary"><?php _e("No", 'booking-package'); ?></button>
								-->
							</div>
						</div>
					</div>
					
				<!-- /.wrap -->
				</div>	
				
				<div id="loadingPanel">
					<div class="loader">
						<svg viewBox="0 0 64 64" width="64" height="64">
							<circle id="spinner" cx="32" cy="32" r="28" fill="none"></circle>
						</svg>
					</div>
				</div>
				
				<div id="lookForUserPanel" class="hidden_panel">
					
					<div>
						<div class="titlePanel">
							<div class="title">
								<!-- Choose a schedule -->
								<?php _e('Looking for users', 'booking-package'); ?>
							</div>
							<div id="lookForUserPanel_return_button" class="material-icons closeButton" style="font-family: 'Material Icons' !important">close</div>
						</div>
						<div class="inputPanel">
							
						</div>
						<div class="buttonPanel">
							<input id='search_users_text' class='serch_users_text' type='text'>
							<button id='search_user_button' class='w3tc-button-save button-primary serch_user_button'><?php _e('Search', 'booking-package'); ?></button>
							<!--
							<button id="selectionScheduleResetButton" class="media-button button-primary button-large media-button-insert deleteButton" style="margin-right: 1em;">Reset</button>
							<button id="selectionScheduleButton" class="media-button button-primary button-large media-button-insert">Apply</button>
							-->
						</div>
					</div>
					
				</div>
				<div id="load_blockPanel" style="z-index: 16000;" class="edit_modal_backdrop hidden_panel"></div>
				
			</div>
			<?php
			$list = $setting->getList();
			print '<style type="text/css">' . $this->getCustomizeStatus(true, $list['General']) . '</style>';
			$load_end_time = microtime(true) - $load_start_time;
			echo '<!-- Load time: ' . $load_end_time . ' -->';
			
		}
		
		public function members_page(){
			
			$load_start_time = microtime(true);
            date_default_timezone_set($this->getTimeZone());
			$this->update_database();
			$this->upgrader_process();
            $this->databaseUpdateErrors('page=booking-package_members_page', false);
            
			$p_v = "?p_v=".$this->plugin_version;
			$setting = $this->setting;
            $schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
            $limit = get_option($this->prefix."read_member_limit", 10);
            #$limit = 1;
            $users = $schedule->get_users('users', 0, $limit, null);
			$localize_script = $this->localizeScript("member");
			$localize_script['action'] = $this->action_control;
			$localize_script['nonce'] = wp_create_nonce($this->action_control."_ajax");
			$localize_script['limit'] = $limit;
			
			$isExtensionsValid = $this->getExtensionsValid(true, false);
			if ($isExtensionsValid == true) {
				
				$localize_script['isExtensionsValid'] = 1;
				
			} else {
				
				$users = array();
				$localize_script['isExtensionsValid'] = 0;
				
			}
			
			$localize_script['userFunctions'] = $setting->getMemberSetting($isExtensionsValid);
			
			$accountList = $schedule->getCalendarAccountListData("`key`, `name`, `expressionsCheck`, `type`, `courseTitle`, `includeChildrenInRoom`, `numberOfPeopleInRoom`");
			$localize_script['calendarAccountList'] = $accountList;
			$emailEnableList = array();
			foreach ((array) $accountList as $key => $value) {
				
				$emailEnableList[intval($value['key'])] = $setting->getEmailMessageList($key);
				
			}
			$localize_script['emailEnableList'] = $emailEnableList;
			#$emailEnableList = $setting->getEmailMessageList($_POST['accountKey']);
			
			$memberSetting = $setting->getMemberSetting($isExtensionsValid);
			$swich_authority_by_hidden = "";
			if (intval($memberSetting['accept_subscribers_as_users']['value']) == 0 && intval($memberSetting['accept_contributors_as_users']['value']) == 0) {
				
				$swich_authority_by_hidden = " hidden_panel";
				
			}
			
			$subscriptionRenewalFailedText = $setting->subscriptionRenewalFailed('html', true);
			print $subscriptionRenewalFailedText;
			
			$dictionary = $this->getDictionary("user_management", $this->plugin_name);
			wp_enqueue_script('i18n_js', plugin_dir_url( __FILE__ ).'js/i18n.js', array(), $this->get_plugin_asset_version('js/i18n.js') );
			wp_enqueue_script('XMLHttp_js', plugin_dir_url( __FILE__ ).'js/XMLHttp.js', array(), $this->get_plugin_asset_version('js/XMLHttp.js') );
			wp_enqueue_script('Error_js', plugin_dir_url( __FILE__ ).'js/Error.js', array(), $this->get_plugin_asset_version('js/Error.js') );
			wp_enqueue_script('Calendar_js', plugin_dir_url( __FILE__ ).'js/Calendar.js', array(), $this->get_plugin_asset_version('js/Calendar.js') );
			wp_enqueue_script('Input_js', plugin_dir_url( __FILE__ ).'js/Input.js', array(), $this->get_plugin_asset_version('js/Input.js') );
			wp_enqueue_script('Hotel_js', plugin_dir_url( __FILE__ ).'js/Hotel.js', array(), $this->get_plugin_asset_version('js/Hotel.js') );
			wp_enqueue_script('Confirm_js', plugin_dir_url( __FILE__ ).'js/Confirm.js', array(), $this->get_plugin_asset_version('js/Confirm.js') );
			wp_enqueue_script('Reservation_manage', plugin_dir_url( __FILE__ ).'js/Reservation_manage.js', array(), $this->get_plugin_asset_version('js/Reservation_manage.js') );
			wp_enqueue_script('Upgrade_js', plugin_dir_url( __FILE__ ) . 'js/Upgrade.js', array(), $this->get_plugin_asset_version('js/Upgrade.js') );
			wp_enqueue_script('Member_js', plugin_dir_url( __FILE__ ).'js/Member_manage.js', array(), $this->get_plugin_asset_version('js/Member_manage.js') );
			wp_localize_script('Member_js', 'setting_data', $localize_script);
			wp_localize_script('Member_js', $this->prefix.'dictionary', $dictionary);
			if (defined('BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT') && BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT === true && $this->aiAgent instanceof booking_package_AiAgent) {
				$this->aiAgent->enqueueWebMcpAdmin($isExtensionsValid, 'users');
			}
			
			wp_enqueue_style('Control.css', plugin_dir_url( __FILE__ ).'css/Control.css', array(), $this->get_plugin_asset_version('css/Control.css') );
			wp_enqueue_style('Control_for_madia_css', plugin_dir_url( __FILE__ ).'css/Control_for_madia.css', array(), $this->get_plugin_asset_version('css/Control_for_madia.css') );
			wp_enqueue_style('Material_Icons', 'https://fonts.googleapis.com/css?family=Material+Icons');
            wp_add_inline_style("Control.css", $this->getFontFaceStyle() . "\n" . $this->getCustomizeStatus(true));
			$this->install_panel();
			if (is_null($this->setupWizardInstance) === false) {

				$this->setupWizardInstance->renderRelaunchBanner();

			}
			$showUpgradeBanner = $this->shouldShowUpgradeBanner();
			if ($showUpgradeBanner === true) {
				
				$this->upgradeBanner('users');
				
			}
			
			?>
			<div id="booking_pacage_users">
				
				
				<div id="tabFrame">
					<div style="overflow-x: auto;">
						<div id="menuList" class="menuList" style="grid-template-columns: auto;">
							<div id="usersLink" class="menuItem active hidden_panel" style="grid-column-start: 1;"><?php _e("Users", 'booking-package'); ?></div>
							<div id="formFieldsLink" class="menuItem hidden_panel" style="grid-column-start: 2;"><?php _e("Form Fields", 'booking-package'); ?></div>
							<div id="emailLink" class="menuItem hidden_panel"><?php _e("Notifications", 'booking-package'); ?></div>
							<div id="settingLink" class="menuItem hidden_panel" style="grid-column-start: 3;"><?php _e("Settings", 'booking-package'); ?></div>
						</div>
					</div>
					<div id="contentPanel" class="content">
						<div id="member_list" class="">
							
							<div class="actionButtonPanel">
								
								<div class="actionButtonPanelLeft">
									<input type="text" id="search_users_text" class="serch_users_text" placeholder="Keywords" />
									<button id="search_user_button" type="button" class="w3tc-button-save button-primary serch_user_button"><?php _e("Search", 'booking-package'); ?></button>
									<button id="clear_user_button" type="button" class="w3tc-button-save button-primary clear_user_button"><?php _e("Clear", 'booking-package'); ?></button>
								</div>
								<div class="actionButtonPanelRight">
									<button id="add_member" type="button" class="w3tc-button-save button-primary" style="margin-right: 10px;"><?php _e("Add New User", 'booking-package'); ?></button>
									<?php
									if ($showUpgradeBanner === false) {
										
										$this->upgradeButton(true);
										
									} else {
										
										echo '<span id="bp_legacy_upgrade_slot" class="bp-legacy-upgrade-slot"></span>';
										
									}
									?>
								</div>
							</div>
							
							<table id="member_list_table" class="wp-list-table widefat fixed striped">
								<thead>
									<tr>
										<th class="col-user-id">ID</th>
										<th class="col-user-login"><?php _e("Username", 'booking-package'); ?></th>
										<th class="col-user-email"><?php _e("Email", 'booking-package'); ?></th>
										<th class="col-user-registered"><?php _e("Registered", 'booking-package'); ?></th>
									</tr>
								</thead>
								<tbody id="member_list_tbody">
								<?php
									$users_data = array();
									foreach ((array) $users as $key => $user) {
										
										$priority_high = "";
										if (empty($user->status) || intval($user->status) == 0) {
											
											$priority_high = '<span class="material-icons priority_high">priority_high</span>';
											
										}
										$users_data['user_id_' . $user->ID] = $user;
										#print "<tr id='user_id_" . $user->ID . "' class='tr_user'><td><span class='userId'>" . $user->ID . "</span>".$priority_high."</td><td>" . $user->user_login . "</td><td>" . $user->user_email . "</td><td>" . $user->user_registered . "</td></tr>\n";
										print "<tr id='user_id_" . intval($user->ID) . "' class='tr_user'><td><span class='userId'>" . intval($user->ID) . "</span>" . $priority_high . "</td><td>" . esc_html($user->user_login) . "</td><td>" . esc_html($user->user_email) . "</td><td>" . esc_html($user->user_registered) . "</td></tr>\n";
										
									}
									
								?>
								</tbody>
							</table>
							
							<div class="page_action_panel">
								<select id="swich_authority" class="select_limit<?php echo $swich_authority_by_hidden; ?>">
									<option value="user">Booking Package</option>
									<?php
										if (intval($memberSetting['accept_subscribers_as_users']['value']) == 1) {
										
											print '<option value="subscriber">' . __("Subscriber", 'booking-package') . '</option>';
										
										}
										
										if (intval($memberSetting['accept_contributors_as_users']['value']) == 1) {
										
											print '<option value="contributor">' . __("Contributor", 'booking-package') . '</option>';
										
										}
										
									?>
								</select>
								
								<select id="member_limit" class="select_limit">
									<option value="10">10</option>
									<option value="20">20</option>
									<option value="30">30</option>
									<option value="40">40</option>
									<option value="50">50</option>
								</select>
								<button id="before_page" class="material-icons page_button w3tc-button-save button-primary">navigate_before</button>
								<button id="next_page" class="material-icons page_button w3tc-button-save button-primary">navigate_next</button>
								
							</div>
							
						</div>
						<div id="formFieldsPanel" class="hidden_panel">
							
						</div>
						
						<div id="emailPanel" class="hidden_panel">
							<div id="mailSettingPanel">
								<div id="mailSettingButtonPanel"></div>
								<div id="content_area"></div>
							</div>
						</div>
						
						<div id="userSettingPanel" class="hidden_panel">
							
						</div>
					</div>
					<!--
					<div id="editPanelForSchedule" class="edit_modal hidden_panel">
						<button type="button" id="media_modal_close_for_schedule" class="media_modal_close">
							<span class="media_modal_icon">
								<span class="screen_reader_text">Close</span>
							</span>
						</button>
						<div class="edit_modal_content">
							<div id="menu_panel_for_schedule" class="media_frame_menu">
								<div id="media_menu_for_schedule" class="media_menu"></div>
							</div>
							<div id="media_title_for_schedule" class="media_frame_title">
								<h1 id="edit_title_for_schedule"></h1>
							</div>
							<div id="media_router_for_schedule" class="media_frame_router">
								
							</div>
							
							<div id="email_edit_panel" class="media_left_zero hidden_panel">
								
								<div id="edit_email_message" class="mail_message_area_left">
									<div class="enablePanel">
										<div class="enableLabel"><?php _e("Notifications", 'booking-package'); ?></div>
										<div class="enableValuePanel">
											<label style="margin-right: 10px;"><input type="checkbox" id="mailEnable"/><?php _e("Email", 'booking-package'); ?></label>
											<label><input type="checkbox" id="smsEnable"/>
											<?php 
												$messaging = __("Messaging Services", 'booking-package'); 
												if ($this->messagingApp === 0) {
													
													$messaging = __("SMS", 'booking-package'); 
													
												}
												print $messaging;
												
											?>
											</label>
											
										</div>
									</div>
									<div class="emailFormatPanel">
										<div class="emailFormatLabel"><?php _e("Format", 'booking-package'); ?></div>
										<div class="emailFormatValuePanel">
											<label style="margin-right: 10px;"><input type="radio" id="emailFormatHtml" name="emailFormat" /> HTML</label>
											<label><input type="radio" id="emailFormatText" name="emailFormat" /> TEXT</label>
										</div>
									</div>
									
									<div class="enablePanel" id="field_notifyAdministrator">
										<div class="enableLabel"><?php _e("Notify the Administrator", 'booking-package'); ?></div>
										<div class="enableValuePanel">
											<label style="margin-right: 10px;"><input type="checkbox" id="notifyAdministrator"/><?php _e("Enabled", 'booking-package'); ?></label>
										</div>
									</div>
									
									<div class="enablePanel">
										<div class="enableLabel"><?php _e("Attach an iCalendar File in the Email", 'booking-package'); ?></div>
										<div class="enableValuePanel">
											<label style="margin-right: 10px;"><input type="checkbox" id="attachICalendar"/><?php _e("Enabled", 'booking-package'); ?></label>
										</div>
									</div>
									
									<div>
										<div class="menuTags">
											<div id="menuList" class="menuList">
												<div id="for_visitor" class="menuItem active"><?php _e("For Customer", 'booking-package'); ?></div>
												<div id="for_administrator" class="menuItem"><?php _e("For Administrator", 'booking-package'); ?></div>
											</div>
											
										</div>
										<div class="content">
											
											<div id="edit_visitor_message">
												<input type="text" id="subject" class="mail_subject" placeholder="Subject">
												<textarea name="emailContent" id="emailContent" class="message_body" placeholder="Message body"></textarea>
											</div>
											<div id="edit_administrator_message" class="hidden_panel">
												<input type="text" id="subjectForAdmin" class="mail_subject" placeholder="Subject">
												<textarea name="emailContent" id="emailContentForAdmin" class="message_body" placeholder="Message body"></textarea>
											</div>
											
										</div>
									</div>
									
									
								</div>
								<div id="mail_message_area_right" class="mail_message_area_right"></div>
								
							</div>
							
							<div id="frame_toolbar_for_schedule" class="media_frame_toolbar">
								<div class="media_toolbar">
									<div id="buttonPanel_for_schedule" class="media_toolbar_primary">
										
									</div>
								</div>
							</div>
							
						</div>
						
					</div>
					-->
					
				</div>
				
				<!--
				<div id="member_list">
					
					<div class="actionButtonPanel">
						
						<div class="actionButtonPanelLeft">
							<input type="text" id="search_users_text" class="serch_users_text" placeholder="Keywords" />
							<button id="search_user_button" type="button" class="w3tc-button-save button-primary serch_user_button"><?php _e("Search", 'booking-package'); ?></button>
							<button id="clear_user_button" type="button" class="w3tc-button-save button-primary clear_user_button"><?php _e("Clear", 'booking-package'); ?></button>
						</div>
						<div class="actionButtonPanelRight">
							<button id="add_member" type="button" class="w3tc-button-save button-primary" style="margin-right: 10px;"><?php _e("Add New User", 'booking-package'); ?></button>
							<?php
							if ($showUpgradeBanner === false) {
								
								$this->upgradeButton(true);
								
							}
							?>
						</div>
					</div>
					
					<table id="member_list_table" class="wp-list-table widefat fixed striped">
						<tbody id="member_list_tbody">
						<?php
							print "<tr><td>ID</td><td>" . __("Username", 'booking-package') . "</td><td>" . __("Email", 'booking-package') . "</td><td>" . __("Registered", 'booking-package') . "</td></tr>\n";
							$users_data = array();
							foreach ((array) $users as $key => $user) {
								
								$priority_high = "";
								if (empty($user->status) || intval($user->status) == 0) {
									
									$priority_high = '<span class="material-icons priority_high">priority_high</span>';
									
								}
								$users_data['user_id_' . $user->ID] = $user;
								print "<tr id='user_id_" . $user->ID . "' class='tr_user'><td><span class='userId'>" . $user->ID . "</span>".$priority_high."</td><td>" . $user->user_login . "</td><td>" . $user->user_email . "</td><td>" . $user->user_registered . "</td></tr>\n";
								
							}
							
						?>
						</tbody>
					</table>
					<div class="page_action_panel">
						<select id="swich_authority" class="select_limit<?php echo $swich_authority_by_hidden; ?>">
							<option value="user">Booking Package</option>
							<?php
								if (intval($memberSetting['accept_subscribers_as_users']['value']) == 1) {
								
									print '<option value="subscriber">' . __("Subscriber", 'booking-package') . '</option>';
								
								}
								
								if (intval($memberSetting['accept_contributors_as_users']['value']) == 1) {
								
									print '<option value="contributor">' . __("Contributor", 'booking-package') . '</option>';
								
								}
								
							?>
						</select>
						
						<select id="member_limit" class="select_limit">
							<option value="10">10</option>
							<option value="20">20</option>
							<option value="30">30</option>
							<option value="40">40</option>
							<option value="50">50</option>
						</select>
						<button id="before_page" class="material-icons page_button w3tc-button-save button-primary">navigate_before</button>
						<button id="next_page" class="material-icons page_button w3tc-button-save button-primary">navigate_next</button>
						
					</div>
					
				</div>
				-->
				
				<div id="editPanel" class="edit_modal hidden_panel">
					<button type="button" id="media_modal_close" class="media_modal_close">
						<span class="">
							<span class="material-icons">close</span>
						</span>
					</button>
					<div class="edit_modal_content">
						<div id="menu_panel" class="media_frame_menu hidden_panel">
							<div id="media_menu" class="media_menu"></div>
						</div>
						<div id="media_title" class="media_left_zero"><h1 id="edit_title"></h1></div>
						<div id='userDetails' class="hidden_panel">
							
							<div id="media_router" class="media_left_zero">
								<div class="reservation_table_row">
									<div id="booked_list" class="media_menu_item active"><?php _e("Booking History", 'booking-package'); ?></div>
									<div id="edit_user" class="media_menu_item"><?php _e("User", 'booking-package'); ?></div>
								</div>
							</div>
							<div id="media_frame_reservation_content" class="media_left_zero">
								<div id="reservation_usersPanel" class="hidden_panel"></div>
								<div id="user_detail_panel" class="hidden_panel">
									<table class="wp-list-table widefat fixed">
										<tbody>
											<tr>
												<th><?php _e("Username", 'booking-package'); ?></th>
												<td><div id="user_edit_login"></div></td>
											</tr>
											<tr id='profile_tr_input_field_user_email'>
												<th><?php _e("Email", 'booking-package'); ?></th>
												<td><input type="text" name="user_edit_email" id="user_edit_email" class="input"></td>
											</tr>
											<tr>
												<th><?php _e("Status", 'booking-package'); ?></th>
												<td>
													<label>
														<input type="checkbox" name="user_edit_status" id="user_edit_status" class="" value="1">
														<?php _e("Approved", 'booking-package'); ?>
													</label>
												</td>
											</tr>
											<tr id='profile_tr_input_field_user_pass'>
												<th><?php _e("Password", 'booking-package'); ?></th>
												<td>
													<div>
														<button id="user_edit_change_password_button" class="w3tc-button-save button-primary"><?php _e("Change Password", 'booking-package'); ?></button>
	                    								<input type="text" name="user_edit_pass" id="user_edit_pass" class="input hidden_panel" autocomplete="new-password">
													</div>
												</td>
											</tr>
										</tbody>
									</table>
									<div id='editCustomFormFieldPanel'>
										
									</div>
								</div>
								
							</div>
							
							
						</div>
						<div id="email_edit_panel" class="media_left_zero hidden_panel">
							
							<div id="edit_email_message" class="mail_message_area_left">
								<div class="enablePanel">
									<div class="enableLabel"><?php _e("Notifications", 'booking-package'); ?></div>
									<div class="enableValuePanel">
										<label style="margin-right: 10px;"><input type="checkbox" id="mailEnable"/><?php _e("Enabled", 'booking-package'); ?></label>
										<!-- <label><input type="checkbox" id="smsEnable"/> -->
									</div>
								</div>
								<div class="emailFormatPanel">
									<div class="emailFormatLabel"><?php _e("Format", 'booking-package'); ?></div>
									<div class="emailFormatValuePanel">
										<label style="margin-right: 10px;"><input type="radio" id="emailFormatHtml" name="emailFormat" /> HTML</label>
										<label><input type="radio" id="emailFormatText" name="emailFormat" /> TEXT</label>
									</div>
								</div>
								
								<div class="enablePanel" id="field_notifyAdministrator">
									<div class="enableLabel"><?php _e("Notify the Administrator", 'booking-package'); ?></div>
									<div class="enableValuePanel">
										<label style="margin-right: 10px;"><input type="checkbox" id="notifyAdministrator"/><?php _e("Enabled", 'booking-package'); ?></label>
									</div>
								</div>
								
								<div>
									<div class="menuTags">
										<div id="menuList" class="menuList">
											<div id="for_visitor" class="menuItem active"><?php _e("For Customer", 'booking-package'); ?></div>
											<div id="for_administrator" class="menuItem"><?php _e("For Administrator", 'booking-package'); ?></div>
										</div>
										
									</div>
									<div class="content" style="top: 147px;">
										
										<div id="edit_visitor_message">
											<input type="text" id="subject" class="mail_subject" placeholder="Subject">
											<textarea name="emailContent" id="emailContent" class="message_body" placeholder="Message body"></textarea>
										</div>
										<div id="edit_administrator_message" class="hidden_panel">
											<input type="text" id="subjectForAdmin" class="mail_subject" placeholder="Subject">
											<textarea name="emailContent" id="emailContentForAdmin" class="message_body" placeholder="Message body"></textarea>
										</div>
										
									</div>
								</div>
								
								
							</div>
							<div id="mail_message_area_right" class="mail_message_area_right"></div>
							
							
						</div>
						
						<div id="frame_toolbar" class="media_frame_toolbar media_left_zero">
							<div class="media_toolbar">
								<div id="buttonPanel" class="media_toolbar_primary hidden_panel" style="float: initial;">
									
									<div id="leftButtonPanel">
										<button id="beforButton" class="material-icons button media-button button-primary button-large media-button-insert">navigate_before</button>
										<button id="nextButton" class="material-icons button media-button button-primary button-large media-button-insert">navigate_next</button>
										<div id"positionOfBookedList"></div>
									</div>
									<div id="rightButtonPanel" style="float: none !important;">
										<button id="edit_user_button" class="w3tc-button-save button-primary"><?php _e("Update Profile", 'booking-package'); ?></button>
                						<button id="edit_user_delete_button"  class="w3tc-button-save button-primary deleteButton"><?php _e("Delete", 'booking-package'); ?></button>
									</div>
									
								</div>
								<div id="notificationButton" class="hidden_panel">
									
									<div style="float: right;">
										<button id="notification_save_button" class="w3tc-button-save button-primary"><?php _e("Save", 'booking-package'); ?></button>
									</div>
									
								</div>
							</div>
						</div>
						
					</div>
					
				</div>
				
				
				<div id="dialogPanel" class="hidden_panel">
					<div class="blockPanel"></div>
					<div class="confirmPanel">
						<div class="subject"><?php _e("Title", 'booking-package'); ?></div>
						<div class="body"><?php _e("Message", 'booking-package'); ?></div>
						<div class="buttonPanel">
							<button id="dialogButtonYes" type="button" class="yesButton button button-primary"><?php _e("Yes", 'booking-package'); ?></button>
							<button id="dialogButtonNo" type="button" class="noButton button button-primary"><?php _e("No", 'booking-package'); ?></button>
						</div>
					</div>
				</div>
				
				
				
				
				
				<div id="blockPanel" class="edit_modal_backdrop hidden_panel">
					<?php
						print $this->member_form();
					?>
				</div>
				<div id="loadingPanel">
					<div class="loader">
						<svg viewBox="0 0 64 64" width="64" height="64">
							<circle id="spinner" cx="32" cy="32" r="28" fill="none"></circle>
						</svg>
					</div>
				</div>
			</div>
			<?php
			wp_localize_script('Member_js', 'users_data', $users_data);
			$load_end_time = microtime(true) - $load_start_time;
			echo '<!-- Load time: ' . $load_end_time . ' -->';
			
		}
		
		public function schedule_page(){
			
			$load_start_time = microtime(true);
			date_default_timezone_set($this->getTimeZone());
			
			$this->update_database();
			$this->upgrader_process();
			$this->databaseUpdateErrors('page=booking-package_schedule_page', false);
			
			$setting = $this->setting;
			$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
			$schedule->deleteOldDaysInSchedules();
			$dictionary = $this->getDictionary("schedule_page", $this->plugin_name);
			$localize_script = $this->localizeScript('schedule_page');
			$isExtensionsValid = $this->getExtensionsValid(true, false);
			$localize_script['isExtensionsValid'] = ($isExtensionsValid === true || intval($isExtensionsValid) === 1) ? 1 : 0;
			$subscriptionRenewalFailedText = $setting->subscriptionRenewalFailed('html', true);
			print $subscriptionRenewalFailedText;
			
			$p_v = "?p_v=" . $this->plugin_version;
			wp_enqueue_style('wp-color-picker');
			wp_enqueue_style('booking_app_js_css.css', plugin_dir_url( __FILE__ ).'css/Booking_app.css', array(), $this->get_plugin_asset_version('css/Booking_app.css') );
			wp_enqueue_style('Control.css', plugin_dir_url( __FILE__ ).'css/Control.css', array(), $this->get_plugin_asset_version('css/Control.css') );
			wp_enqueue_style('Control_for_madia_css', plugin_dir_url( __FILE__ ).'css/Control_for_madia.css', array(), $this->get_plugin_asset_version('css/Control_for_madia.css') );
			wp_enqueue_style('Material_Icons', 'https://fonts.googleapis.com/css?family=Material+Icons');
			$fontFaceStyle = $this->getFontFaceStyle();
            wp_add_inline_style("Control.css", $fontFaceStyle);
            wp_enqueue_script('Error_js', plugin_dir_url( __FILE__ ).'js/Error.js', array(), $this->get_plugin_asset_version('js/Error.js') );
			wp_enqueue_script('i18n_js', plugin_dir_url( __FILE__ ).'js/i18n.js', array(), $this->get_plugin_asset_version('js/i18n.js') );
			wp_enqueue_script('XMLHttp_js', plugin_dir_url( __FILE__ ).'js/XMLHttp.js', array(), $this->get_plugin_asset_version('js/XMLHttp.js') );
			wp_enqueue_script('Confirm_js', plugin_dir_url( __FILE__ ).'js/Confirm.js', array(), $this->get_plugin_asset_version('js/Confirm.js') );
			wp_enqueue_script('Calendar_js', plugin_dir_url( __FILE__ ).'js/Calendar.js', array(), $this->get_plugin_asset_version('js/Calendar.js') );
			wp_enqueue_script('input_js', plugin_dir_url( __FILE__ ).'js/Input.js', array(), $this->get_plugin_asset_version('js/Input.js') );
			wp_enqueue_script('Upgrade_js', plugin_dir_url( __FILE__ ) . 'js/Upgrade.js', array(), $this->get_plugin_asset_version('js/Upgrade.js') );
			wp_enqueue_script('Customize_js', plugin_dir_url( __FILE__ ).'js/Customize.js', array(), $this->get_plugin_asset_version('js/Customize.js') );
			wp_enqueue_script('schedule_pange', plugin_dir_url( __FILE__ ).'js/Schedule.js', array(), $this->get_plugin_asset_version('js/Schedule.js') );
			wp_localize_script('schedule_pange', $this->prefix.'dictionary', $dictionary);
			wp_localize_script('schedule_pange', 'schedule_data', $localize_script);
			if (defined('BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT') && BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT === true && $this->aiAgent instanceof booking_package_AiAgent) {
				$this->aiAgent->enqueueWebMcpAdmin($isExtensionsValid);
			}
			wp_enqueue_script('jquery');
			wp_enqueue_script('wp-color-picker');
			wp_enqueue_script('jquery-ui-sortable');
			wp_enqueue_script('underscore');
			wp_enqueue_script('wp-util');
			$editor_settings = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
			wp_add_inline_script(
				'schedule_pange', 
				sprintf( 'var my_editor_settings = %s;', wp_json_encode( $editor_settings ) ),
				'after'
			);
			
			$help_editor_settings = wp_enqueue_code_editor(array('type' => 'application/x-httpd-php'));
			if ( $help_editor_settings !== false ) {
				
				$help_editor_settings['codemirror']['readOnly'] = 'nocursor';
				$help_editor_settings['codemirror']['lineNumbers'] = true;
				$help_editor_settings['codemirror']['mode'] = 'text/x-php';
				
				$help_init_script = sprintf(
					'jQuery(function($) {
						
						var cmInstances = [];
						var editorSettings = %s;
						editorSettings.codemirror.viewportMargin = Infinity;
						$(".booking-package-sample-code").each(function() {
							var editorObj = wp.codeEditor.initialize(this, editorSettings);
							if (editorObj && editorObj.codemirror) {
								cmInstances.push(editorObj.codemirror);
							}
						});
						
						$(document).on("click", ".contextual-help-tabs a", function() {
							
							setTimeout(function() {
								$.each(cmInstances, function(index, cm) {
									cm.refresh();
								});
							}, 50); 
							
						});
					});',
					wp_json_encode($help_editor_settings)
				);
				
				wp_add_inline_script('schedule_pange', $help_init_script, 'after');
				
			}
			$this->install_panel();
			
			if (is_null($this->setupWizardInstance) === false) {

				$this->setupWizardInstance->renderRelaunchBanner();

			}
			$showUpgradeBanner = $this->shouldShowUpgradeBanner();
			if ($showUpgradeBanner === true) {
				
				$this->upgradeBanner('calendar_accounts');
				
			}
			
			?>
			
			<div id="booking_package_calendar_accounts" style='display: none;'>
				
				<div class="">
					
					<div class="top_bar">
						
					</div>
					<!-- <div id="select_package" class="welcome-panel"><div>  -->
					<!-- <div id="select_package"></div> -->
					
					<div id="calendarAccountList">
						<div class="actionButtonPanel">
							<button id="add_new_calendar" type="button" class="w3tc-button-save button-primary" style="margin-right: 10px;"><?php _e("Add Booking Calendar", 'booking-package'); ?></button>
							<button id="create_clone" type="button" class="w3tc-button-save button-primary" style="margin-right: 10px;"><?php _e("Copy Booking Calendar", 'booking-package'); ?></button>
							<?php
								if ($showUpgradeBanner === false) {
									
									$this->upgradeButton(true);
									
								} else {
									
									echo '<span id="bp_legacy_upgrade_slot" class="bp-legacy-upgrade-slot"></span>';
									
								}
							?>
						</div>
						<table id="calendar_list_table" class="wp-list-table widefat fixed striped"></table>
						
					</div>
					<div id="tabFrame" class="hidden_panel">
						<!--
						<div class="actionButtonPanel">
							<button id="return_to_calendar_list" type="button" class="w3tc-button-save button-primary" style="margin-right: 10px;"><?php _e("Return", 'booking-package'); ?></button>
						</div>
						-->
						<div style="overflow-x: auto;">
							<div class="menuList">
								<div id='return_to_calendar_list' class='menuItem material-icons' style='padding-left: 0; color: #000; grid-column-start: 1; grid-column-end: 2;' title='Return'>menu_open</div>
								<div id="calendarLink" class="menuItem active"><?php _e("Schedules", 'booking-package'); ?></div>
								<div id="closedDaysLink" class="menuItem hidden_panel"><?php _e("Closing Days", 'booking-package'); ?></div>
								<div id="formLink" class="menuItem hidden_panel"><?php _e("Form Fields", 'booking-package'); ?></div>
								<div id="courseLink" class="menuItem hidden_panel"><?php _e("Services", 'booking-package'); ?></div>
								<div id="guestsLink" class="menuItem hidden_panel"><?php _e("Guests", 'booking-package'); ?></div>
								<div id="staffLink" class="menuItem hidden_panel"><?php _e("Staff", 'booking-package'); ?></div>
								<div id="optionsForHotelLink" class="menuItem hidden_panel"><?php _e('Options', 'booking-package'); ?></div>
								<div id="couponsLink" class="menuItem hidden_panel"><?php _e('Coupons', 'booking-package'); ?></div>
								<div id="taxLink" class="menuItem hidden_panel"><?php print __('Extra Charges', 'booking-package') . ' | ' . __('Taxes', 'booking-package'); ?></div>
								
								<div id="extraChargesLink" class="menuItem hidden_panel"><?php _e('Extra Charges', 'booking-package'); ?></div>
								<div id="taxesLink" class="menuItem hidden_panel"><?php _e('Taxes', 'booking-package'); ?></div>
								
								<div id="emailLink" class="menuItem hidden_panel"><?php _e("Notifications", 'booking-package'); ?></div>
								<div id="syncLink" class="menuItem hidden_panel"><?php _e("Sync", 'booking-package'); ?></div>
								<div id="customizeLink" class="menuItem hidden_panel"><?php _e("Customize", 'booking-package'); ?></div>
								<div id="settingLink" class="menuItem hidden_panel"><?php _e("Settings", 'booking-package'); ?></div>
							</div>
						</div>
						<div id="contentPanel" class="content">
							<div id="schedulePage"></div>
							<div id="closedDaysPanel" class="hidden_panel">
								<div id="holidaysCalendarPanel"></div>
							</div>
							<div id="formPanel" class="hidden_panel"></div>
							<div id="coursePanel" class="hidden_panel"></div>
							<div id="staffPanel" class="hidden_panel"></div>
							<div id="guestsPanel" class="hidden_panel"></div>
							<div id="optionsForHotelPanel" class="hidden_panel"></div>
							<div id="taxPanel" class="hidden_panel"></div>
							<div id="taxesPanel" class="hidden_panel"></div>
							<div id="extraChargesPanel" class="hidden_panel"></div>
							<div id="couponsPanel" class="hidden_panel"></div>
							<div id="emailPanel" class="hidden_panel">
								<div id="mailSettingPanel">
									<div id="mailSettingButtonPanel"></div>
									<div id="content_area"></div>
								</div>
							</div>
							<div id="syncPanel" class="hidden_panel"></div>
							<div id="customizePanel" class="hidden_panel"></div>
							<div id="settingPanel" class="hidden_panel"></div>
						</div>
						
					</div>
					
					<div id="calendarName" class="hidden_panel"></div>
					<div id="calendarTimeZone" class="hidden_panel"></div>
				</div>
				
				<div id="editPanelForSchedule" class="edit_modal hidden_panel">
					<button type="button" id="media_modal_close_for_schedule" class="media_modal_close">
						<span class="media_modal_icon">
							<span class="screen_reader_text">Close</span>
						</span>
					</button>
					<div class="edit_modal_content">
						<div id="menu_panel_for_schedule" class="media_frame_menu">
							<div id="media_menu_for_schedule" class="media_menu"></div>
						</div>
						<div id="media_title_for_schedule" class="media_frame_title">
							<h1 id="edit_title_for_schedule"></h1>
						</div>
						<div id="media_router_for_schedule" class="media_frame_router"></div>
						<div id='incompletelyDeletedScheduleAlertPanel' class='hidden_panel' role='alert'>
							<span class='material-icons bp-schedule-alert-icon' aria-hidden='true'>warning</span>
							<div class='bp-schedule-alert-message'>
								<?php 
									printf( __('This time slot is currently blocked and will not be automatically recreated. To allow recreation based on the "%s", use the \'Delete Instance\' option instead.', 'booking-package'), __('Weekly schedule templates', 'booking-package') );
								?>
							</div>
							<button type='button' class='bp-schedule-alert-close' aria-label='<?php echo esc_attr( __('Close', 'booking-package') ); ?>'>&times;</button>
						</div>
						<div id="media_frame_content_for_schedule">
							<!--
							<table id="time_slots_table" class="wp-list-table widefat fixed striped" style="border: 0;">
								<thead style="width: 100%; background: #fff; position: sticky; top: 0; left: 0; z-index: 1;">
									<tr>
										<td>No</td>
										<td><?php _e("Time", 'booking-package'); ?></td>
										<td id="deadlineTime"><?php _e("Booking Deadline", 'booking-package'); ?></td>
										<td><?php _e("Display Text", 'booking-package'); ?></td>
										<td><?php _e("Available Slots", 'booking-package'); ?></td>
										<td id="remainder_slots"><?php _e("Remaining Slots", 'booking-package'); ?></td>
										<td id="stop"><?php _e("Paused", 'booking-package'); ?></td>
										<td id="allScheduleDelete"><?php _e("Delete", 'booking-package'); ?></td>
									</tr>
								</thead>
								<tbody class='material-icons' style="width: 100%;">
									
									<?php
									
										for ($i = 0; $i < 300; $i++) {
											
											print '<tr id="time_slots_' . $i . '">';
											print	'<th>' . ( $i + 1 ) . '</th>';
											print	'<td id="time_slot_id_' . $i . '" class="timeTd">';
											print		'<div id="access_time_' . $i . '" class="noTime" data-select="' . $i . '">access_time</div>';
											print		'<div id="access_hour_' . $i . '" class="hidden_panel" data-select="' . $i . '"></div>';
											print		'<span id="access_colon_' . $i . '" class="hidden_panel"> : </span>';
											print		'<div id="access_min_' . $i . '" class="hidden_panel" data-select="' . $i . '"></div>';
											print	'</td>';
											print	'<td class="td_width_100_px"><div id="access_deadline_time_' . $i . '" class="noTime" data-select="' . $i . '">access_time</div></td>';
											print	'<td><input id="access_display_text_' . $i . '" class="regular-text title_text_box" type="text"></td>';
											print	'<td class="td_width_50_px"><div id="access_available_' . $i . '" class="noPerson" data-select="' . $i . '">person_add</div></td>';
											print	'<td class="td_width_50_px"><div id="access_remainder_' . $i . '" class="noPerson" data-select="' . $i . '">person_add</div></td>';
											print	'<td class="td_width_50_px"><input id="access_stop_' . $i . '" data-key="' . $i . '" name="check_' . $i . '" type="checkbox" value="true"></td>';
											print	'<td class="td_width_50_px"><input id="access_delete_' . $i . '" name="check_' . $i . '" type="checkbox" value="true"></td>';
											print '</tr>';
											
										}
									
									?>
									
									
								</tbody>
								
							</table>
							-->
						</div>
						
						<div id="edit_schedule_for_hotel" class="media_left_zero hidden_panel">
							
							<table id="scheduleEditTable" class="table_option wp-list-table widefat fixed striped" style="border: 0px;">
								<tr class="">
									<td class="">Date</td>
									<td class="">State</td>
									<td class="">Charges</td>
									<td class="">Rooms</td>
								</tr>
								
							</table>
							
						</div>
						
						<div id="email_edit_panel" class="media_left_zero hidden_panel">
							
							<div id="edit_email_message" class="mail_message_area_left">
								<div class="enablePanel">
									<div class="enableLabel"><?php _e("Notifications", 'booking-package'); ?></div>
									<div class="enableValuePanel">
										<label style="margin-right: 10px;"><input type="checkbox" id="mailEnable"/><?php _e("Email", 'booking-package'); ?></label>
										<label><input type="checkbox" id="smsEnable"/>
										<?php 
											$messaging = __("Messaging Services", 'booking-package'); 
											if ($this->messagingApp === 0) {
												
												$messaging = __("SMS", 'booking-package'); 
												
											}
											print $messaging;
											
										?>
										</label>
										
									</div>
								</div>
								<div class="emailFormatPanel">
									<div class="emailFormatLabel"><?php _e("Format", 'booking-package'); ?></div>
									<div class="emailFormatValuePanel">
										<label style="margin-right: 10px;"><input type="radio" id="emailFormatHtml" name="emailFormat" /> HTML</label>
										<label><input type="radio" id="emailFormatText" name="emailFormat" /> TEXT</label>
									</div>
								</div>
								
								<div class="enablePanel" id="field_notifyAdministrator">
									<div class="enableLabel"><?php _e("Notify the Administrator", 'booking-package'); ?></div>
									<div class="enableValuePanel">
										<label style="margin-right: 10px;"><input type="checkbox" id="notifyAdministrator"/><?php _e("Enabled", 'booking-package'); ?></label>
									</div>
								</div>
								
								<div class="enablePanel">
									<div class="enableLabel"><?php _e("Attach an iCalendar File in the Email", 'booking-package'); ?></div>
									<div class="enableValuePanel">
										<label style="margin-right: 10px;"><input type="checkbox" id="attachICalendar"/><?php _e("Enabled", 'booking-package'); ?></label>
									</div>
								</div>
								
								<div>
									<div class="menuTags">
										<div id="menuList" class="menuList">
											<div id="for_visitor" class="menuItem active"><?php _e("For Customer", 'booking-package'); ?></div>
											<div id="for_administrator" class="menuItem"><?php _e("For Administrator", 'booking-package'); ?></div>
											<div id="for_icalendar" class="menuItem"><?php _e("For iCalendar", 'booking-package'); ?></div>
										</div>
										
									</div>
									<div class="content">
										
										<div id="edit_visitor_message">
											<input type="text" id="subject" class="mail_subject" placeholder="Subject">
											<textarea name="emailContent" id="emailContent" class="message_body" placeholder="Message body"></textarea>
										</div>
										<div id="edit_administrator_message" class="hidden_panel">
											<input type="text" id="subjectForAdmin" class="mail_subject" placeholder="Subject">
											<textarea name="emailContent" id="emailContentForAdmin" class="message_body" placeholder="Message body"></textarea>
										</div>
										<div id="edit_icalendar_message" class="hidden_panel">
											<input type="text" id="subjectForIcalendar" class="icalendar_subject" placeholder="Summary">
											<input type="text" id="locationForIcalendar" class="icalendar_location" placeholder="Location">
											<textarea name="emailContent" id="contentForIcalendar" class="icalendar_body" placeholder="Message body"></textarea>
											
										</div>
									</div>
								</div>
								
								
							</div>
							<div id="mail_message_area_right" class="mail_message_area_right"></div>
							
						</div>
						
						<div id="frame_toolbar_for_schedule" class="media_frame_toolbar">
							<div class="media_toolbar">
								<div id="buttonPanel_for_schedule" class="media_toolbar_primary">
									
								</div>
							</div>
						</div>
						
					</div>
					
				</div>
				
				<div id="blockPanel" class="edit_modal_backdrop hidden_panel"></div>
				
				<div id="deletePublishedSchedulesPanel" class="hidden_panel">
					
					<div>
						<div class="titlePanel">
							<div class="title"><?php echo __("Select a Date", 'booking-package'); ?></div>
							<div id="deletePublishedSchedulesPanel_return_button" class="material-icons closeButton" style="font-family: 'Material Icons' !important">close</div>
						</div>
						
						<div class="inputPanel" style="border-width: 0; margin-bottom: 0;">
							<table>
								<tr>
									<th><label><?php echo __("Period", 'booking-package'); ?></label></th>
									<td>
										<label>
											<input id="period_all" name="period" type="radio" value="period_all"><?php echo __("All", 'booking-package'); ?>
										</label>
										<label>
											<input id="period_after" name="period" type="radio" value="period_after" checked="checked"><?php echo __("From the Specified Date", 'booking-package'); ?>
										</label>
										<label>
											<input id="period_within" name="period" type="radio" value="period_within"><?php echo __("Within the Specified Date", 'booking-package'); ?>
										</label>
									</td>
								</tr>
								<tr>
									<th><label><?php echo __("Date", 'booking-package'); ?></label></th>
									<td>
										<label id="period_after_date">
											<?php
												
												if ($this->locale != 'ja') {
													
													print '<span class="from">' . __("From:", 'booking-package') . '</span>';
													
												}
												
											?>
											<!-- <span class="from"><?php echo __("From:", 'booking-package'); ?></span> -->
											<select id="deletePublishedSchedules_from_month">
												<option value="1"><?php echo __("January", 'booking-package'); ?></option>
												<option value="2"><?php echo __("February", 'booking-package'); ?></option>
												<option value="3"><?php echo __("March", 'booking-package'); ?></option>
												<option value="4"><?php echo __("April", 'booking-package'); ?></option>
												<option value="5"><?php echo __("May", 'booking-package'); ?></option>
												<option value="6"><?php echo __("June", 'booking-package'); ?></option>
												<option value="7"><?php echo __("July", 'booking-package'); ?></option>
												<option value="8"><?php echo __("August", 'booking-package'); ?></option>
												<option value="9"><?php echo __("September", 'booking-package'); ?></option>
												<option value="10"><?php echo __("October", 'booking-package'); ?></option>
												<option value="11"><?php echo __("November", 'booking-package'); ?></option>
												<option value="12"><?php echo __("December", 'booking-package'); ?></option>
											</select>
											<select id="deletePublishedSchedules_from_day">
											<?php
												
												for ($i = 1; $i < 32; $i++) {
													
													echo '<option value="'.$i.'">'.$i.'</option>';
													
												}
												
											?>
											</select>
											<select id="deletePublishedSchedules_from_year">
											<?php
												
												$year = date('Y');
												for ($i = 0; $i < 2; $i++) {
													
													echo '<option value="'.$year.'">'.$year.'</option>';
													$year++;
													
												}
												
											?>
											</select>
											<?php
												
												if ($this->locale == 'ja') {
													
													print '<span class="from">' . __("From:", 'booking-package') . '</span>';
													
												}
												
											?>
											</label>
											<label id="period_within_date" class="hidden_panel">
											<?php
												
												if ($this->locale != 'ja') {
													
													print '<span class="to">' . __("To:", 'booking-package') . '</span>';
													
												}
												
											?>
											
											<select id="deletePublishedSchedules_to_month">
												<option value="1"><?php echo __("January", 'booking-package'); ?></option>
												<option value="2"><?php echo __("February", 'booking-package'); ?></option>
												<option value="3"><?php echo __("March", 'booking-package'); ?></option>
												<option value="4"><?php echo __("April", 'booking-package'); ?></option>
												<option value="5"><?php echo __("May", 'booking-package'); ?></option>
												<option value="6"><?php echo __("June", 'booking-package'); ?></option>
												<option value="7"><?php echo __("July", 'booking-package'); ?></option>
												<option value="8"><?php echo __("August", 'booking-package'); ?></option>
												<option value="9"><?php echo __("September", 'booking-package'); ?></option>
												<option value="10"><?php echo __("October", 'booking-package'); ?></option>
												<option value="11"><?php echo __("November", 'booking-package'); ?></option>
												<option value="12"><?php echo __("December", 'booking-package'); ?></option>
											</select>
											<select id="deletePublishedSchedules_to_day">
											<?php
												
												for ($i = 1; $i < 32; $i++) {
													
													echo '<option value="'.$i.'">'.$i.'</option>';
													
												}
												
											?>
											</select>
											<select id="deletePublishedSchedules_to_year">
											<?php
												
												$year = date('Y');
												for ($i = 0; $i < 2; $i++) {
													
													echo '<option value="'.$year.'">'.$year.'</option>';
													$year++;
													
												}
												
											?>
											</select>
											<?php
												
												if ($this->locale == 'ja') {
													
													print '<span class="to">' . __("To:", 'booking-package') . '</span>';
													
												}
												
											?>
										</label>
										<p id="deletePublishedSchedules_freePlan" class="hidden_panel freePlan extensionsValid">
											<?php echo __("Paid plan subscription required.", 'booking-package'); ?>
										</p>
									</td>
								</tr>
			                	<tr>
			                		<th><label><?php echo __("Action", 'booking-package'); ?></label></th>
			                		<td>
			                			<label><input id="action_delete" type="radio" name="type" value="delete" checked="checked"><?php echo __("Delete", 'booking-package'); ?></label>
			                			<label><input id="action_stop" type="radio" name="type" value="stop"><?php echo __("Pause", 'booking-package'); ?></label>
			                		</td>
			                	</tr>
			                	<tr>
			                		<th><label><?php echo __("Deletion Type", 'booking-package'); ?></label></th>
			                		<td>
			                			<label><input id="delete_incomplete" type="radio" name="deletionType" value="incomplete" checked="checked"><?php echo __("Delete and Block Slot", 'booking-package'); ?></label>
			                			<label><input id="delete_perfect" type="radio" name="deletionType" value="perfect"><?php echo __("Delete Instance", 'booking-package'); ?></label>
			                		</td>
			                	</tr>
			                </table>
			            </div>
			            <div class="inputPanel">
			            	
			            </div>
			            <div class="buttonPanel">
			                <button id="deletePublishedSchedulesButton" class="media-button button-primary button-large media-button-insert deleteButton"><?php echo __("Delete", 'booking-package'); ?></button>
			            </div>
			        </div>
					
				</div>
				
				<div id="cssPanelInLayouts" class="hidden_panel">
					
					<div>
						<div class="titlePanel">
							<div class="title"><?php echo __("CSS", 'booking-package'); ?></div>
							<div id="closeCssPanelButton" class="material-icons closeButton" style="font-family: 'Material Icons' !important">close</div>
						</div>
						<div class="inputPanel" style="border-width: 0; margin-bottom: 0;"></div>
						<div class="buttonPanel">
							<button id='saveCssPanelButton' class='media-button button-primary button-large media-button-insert'><?php echo __("Apply", 'booking-package'); ?></button>
						</div>
					</div>
					
				</div>
				
				<div id="calendarPanelForBookingDate" class="hidden_panel">
					
					<div>
						
						<div class="titlePanel">
							<div class="title"><?php echo __("Select a Date", 'booking-package'); ?></div>
							<div id="calendarPanelForBookingDate_return_button" class="material-icons closeButton" style="font-family: 'Material Icons' !important">close</div>
						</div>
						<div class="inputPanel" style="border-width: 0; margin-bottom: 0;">
							
						</div>
						<div class="inputPanel" style="border-width: 0;">
							<span><?php echo __("Time", 'booking-package'); ?>: </span>
							<span>
								<select id="saveForBookingTime">
									<?php
										
										for ($i = 0; $i < 24; $i++) {
											
											echo '<option value="' . sprintf('%02d', $i) . '">' . sprintf('%02d', $i) . ':00' . '</option>';
											
										}
									
									?>
								</select>
							</span>
						</div>
						<div class="inputPanel" style="border-width: 0;">
							<span><?php echo __("Publication Date", 'booking-package'); ?>: </span>
							<span id="setPublicationDate"></span>
						</div>
						<div class="inputPanel" style="border-width: 0; padding-bottom: 1em;">
							<span><?php echo __("The publication date applies to the front-end calendar.", 'booking-package'); ?></span>
						</div>
						<div class="buttonPanel">
							<?php
								
								if ($isExtensionsValid !== true) {
									
									print "<span class='extensionsValid extensionsValid--inline'>" . __("Paid plan subscription required.", 'booking-package') . "</span>";
									
								}
								
							?>
							<button id='deleteForBookingDate' class='media-button button-primary button-large media-button-insert'><?php echo __("Clear", 'booking-package'); ?></button>
							<button id='saveForBookingDate' class='media-button button-primary button-large media-button-insert'><?php echo __("Save", 'booking-package'); ?></button>
						</div>
					</div>
					
				</div>
				
				<div id="loadSchedulesPanel" class="hidden_panel">
					
					<div>
						
						<div class="titlePanel">
							<div class="title"><?php echo __("Set Up Time Slots", 'booking-package'); ?></div>
							<div id="loadSchedulesPanel_return_button" class="material-icons closeButton" style="font-family: 'Material Icons' !important">close</div>
						</div>
						
						<div class="inputPanel" style="border-width: 0; margin-bottom: 0;">
							
							<div class="labelTitle" style="border-top: 0;"><?php echo __("Time", 'booking-package'); ?></div>
							<div>
								<span class="fromPanel">
									<span class="bp-time-range-item">
									<?php
										if ($this->locale != 'ja') {
											
											print '<span class="from">' . __("From:", 'booking-package') . '</span>';
											
										}
									?>
									<input type="time" id="read_from_on_time" value="00:00" min="00:00" max="23:59" pattern="[0-9]{2}:[0-9]{2}" required>
									<?php
										if ($this->locale == 'ja') {
											
											print '<span class="from">' . __("From:", 'booking-package') . '</span>';
											
										}
									?>
									</span>
									<span class="bp-time-range-item">
									<?php
										if ($this->locale != 'ja') {
											
											print '<span class="to">' . __("To:", 'booking-package') . '</span>';
											
										}
									?>
									<input type="time" id="read_to_on_time" value="00:00" min="00:00" max="23:59" pattern="[0-9]{2}:[0-9]{2}" required>
									<?php
										if ($this->locale == 'ja') {
											
											print '<span class="to">' . __("To:", 'booking-package') . '</span>';
											
										}
									?>
									</span>
								</span>
							</div>
							<div class="labelTitle"><?php echo __("Interval", 'booking-package'); ?></div>
							<div>
								<select id="interval_min_on_time" data-interval="5">
								<?php
									
									for ($i = 1; $i <= 120; $i += 1) { echo '<option value="'.$i.'">' . sprintf(__('%s min', 'booking-package'), $i) . '</option>'; }
									
								?>
								</select>
							</div>
							<div class="labelTitle"><?php echo __("Booking Deadline", 'booking-package'); ?></div>
							<div>
								<select id="load_deadline_time_on_time">
								<?php
									
									for ($i = 0; $i <= BOOKING_PACKAGE_MAX_DEADLINE_TIME; $i += 30) { echo '<option value="'.$i.'">' . sprintf(__('%s min before', 'booking-package'), $i) . '</option>'; }
									
								?>
								</select>
							</div>
							<div class="labelTitle"><?php echo __("Available Slots", 'booking-package'); ?></div>
							<div>
								<select id="load_capacity">
								<?php
									
									for ($i = 1; $i <= 300; $i++) { echo '<option value="'.$i.'">' . $i . '</option>'; }
									
								?>
								</select>
							</div>
							
						</div>
						
						<div class="buttonPanel">
							<button id="readSchedulesButton" class="media-button button-primary button-large media-button-insert"><?php echo __("Apply", 'booking-package'); ?></button>
						</div>
						
					</div>
					
				</div>
				
				<div id="createClonePanel" class="hidden_panel">
					<div>
						<div class="titlePanel">
							<div class="title"><?php echo __("Select a calendar", 'booking-package'); ?></div>
							<div id="createClonePanel_return_button" class="material-icons closeButton" style="font-family: 'Material Icons' !important">close</div>
						</div>
						<div class="inputPanel" style="border-width: 0; margin-bottom: 0;">
							<table>
								<tr>
									<th><label><?php echo __("Calendar", 'booking-package') . ':'; ?></label></th>
									<td>
										<select id="selectedClone">
										<?php
										
										
										?>
										</select>
									</td>
								</tr>
								<tr>
									<th><label><?php echo __("Target", 'booking-package') . ':'; ?></label></th>
									<td>
										<label><input type="checkbox" name="target" class="target" value="schedules" checked="checked"> <?php echo __("Schedules", 'booking-package'); ?></label>
										<label><input type="checkbox" name="target" class="target" value="form" checked="checked"> <?php echo __("Form Fields", 'booking-package'); ?></label>
										<label><input type="checkbox" name="target" class="target" value="services" checked="checked"> <?php echo __("Services", 'booking-package'); ?></label>
										<label><input type="checkbox" name="target" class="target" value="guests" checked="checked"> <?php echo __("Guests", 'booking-package'); ?></label>
										<label><input type="checkbox" name="target" class="target" value="taxes" checked="checked"> <?php echo __("Surcharge and Tax", 'booking-package'); ?></label>
										<label><input type="checkbox" name="target" class="target" value="emails" checked="checked"> <?php echo __("Notifications", 'booking-package'); ?></label>
									</td>
								</tr>
							</table>
						</div>
						<div class="buttonPanel">
							<button id="createCloneButton" class="media-button button-primary button-large media-button-insert"><?php echo __("Create", 'booking-package'); ?></button>
						</div>
					</div>
				</div>
				
				<div id="selectionSchedule" class="hidden_panel">
					
					<div>
						<div class="titlePanel">
							<div class="title"><?php echo __("Add a Time Slot", 'booking-package'); ?></div>
							<div id="selectionSchedule_return_button" class="material-icons closeButton" style="font-family: 'Material Icons' !important">close</div>
						</div>
						<div class="inputPanel" style="border-width: 0; margin-bottom: 0;">
							<div id="selectionSchedule_hours" class="selectBlock">
								<div data-key="time" class="items">
									<?php echo __("Time", 'booking-package'); ?>: 
									<span><input type="time" id="change_booking_time" value="00:00" min="00:00" max="23:59" pattern="[0-9]{2}:[0-9]{2}" required style="cursor: pointer;"></span>
									<div id="saved_time_slot_notice" class="hidden_panel">
										<?php echo __("The time of a saved time slot cannot be changed.", 'booking-package'); ?>
									</div>
								</div>
								<!--
								<div data-key="time" class="selectPanel closed">
									
									<input type="time" id="change_booking_time" value="00:00" min="00:00" max="23:59" pattern="[0-9]{2}:[0-9]{2}" required>
									
								</div>
								-->
							</div>
							<div id="selectionSchedule_deadline" class="selectBlock">
								<div data-key="deadline" class="items"><?php echo __("Booking Deadline", 'booking-package'); ?>: <span>7</span></div>
								<div data-key="deadline" class="selectPanel closed">
									
									<?php
									
									for ($i = 0; $i <= BOOKING_PACKAGE_MAX_DEADLINE_TIME; $i += 30) { echo '<span class="selectItem" data-key="deadline" data-value="' . $i . '">' . sprintf('%02d', $i) . '</span>'; }
									
									?>
									
								</div>
							</div>
							<div id="selectionSchedule_capacitys" class="selectBlock">
								<div data-key="capacitys" class="items"><?php echo __("Available Slots", 'booking-package'); ?>: <span>7</span></div>
								<div data-key="capacitys" class="selectPanel closed">
									
									<?php
									
									for ($i = 0; $i <= 300; $i++) { echo '<span class="selectItem" data-key="capacitys" data-value="' . $i . '">' . sprintf('%02d', $i) . '</span>'; }
									
									?>
									
								</div>
							</div>
							<div id="selectionSchedule_remainders" class="selectBlock">
								<div data-key="remainders" class="items"><?php echo __("Remaining Slots", 'booking-package'); ?>: <span>7</span></div>
								<div data-key="remainders" class="selectPanel closed">
									
									<?php
									
									for ($i = 0; $i <= 300; $i++) { echo '<span class="selectItem" data-key="remainders" data-value="' . $i . '">' . sprintf('%02d', $i) . '</span>'; }
									
									?>
									
								</div>
							</div>
						</div>
						<div class="buttonPanel">
							<button id="selectionScheduleResetButton" class="media-button button-primary button-large media-button-insert deleteButton"><?php echo __("Reset", 'booking-package'); ?></button>
							<button id="selectionScheduleButton" class="media-button button-primary button-large media-button-insert"><?php echo __("Apply", 'booking-package'); ?></button>
						</div>
					</div>
					
				</div>
				
				<!--
				<div id="selectionSchedule" class="hidden_panel">
					
					<div>
						<div class="titlePanel">
							<div class="title"><?php echo __("Add a Time Slot", 'booking-package'); ?></div>
							<div id="selectionSchedule_return_button" class="material-icons closeButton" style="font-family: 'Material Icons' !important">close</div>
						</div>
						<div class="inputPanel" style="border-width: 0; margin-bottom: 0;">
							<div id="selectionSchedule_hours" class="selectBlock">
								<div data-key="hours" class="items"><?php echo __("Hours", 'booking-package'); ?>: <span>7</span></div>
								<div data-key="hours" class="selectPanel closed">
									
									<?php
									
									for ($i = 0; $i < 24; $i++) { echo '<span class="selectItem" data-key="hours" data-value="' . $i . '">' . sprintf('%02d', $i) . '</span>'; }
									
									?>
									
								</div>
							</div>
							<div id="selectionSchedule_minutes" class="selectBlock">
								<div data-key="minutes" class="items"><?php echo __("Minutes", 'booking-package'); ?>: <span>7</span></div>
								<div data-key="minutes" class="selectPanel closed">
									
									<?php
									
									for ($i = 0; $i < 60; $i++) { echo '<span class="selectItem" data-key="minutes" data-value="' . $i . '">' . sprintf('%02d', $i) . '</span>'; }
									
									?>
									
								</div>
							</div>
							<div id="selectionSchedule_deadline" class="selectBlock">
								<div data-key="deadline" class="items"><?php echo __("Booking Deadline", 'booking-package'); ?>: <span>7</span></div>
								<div data-key="deadline" class="selectPanel closed">
									
									<?php
									
									for ($i = 0; $i <= BOOKING_PACKAGE_MAX_DEADLINE_TIME; $i += 30) { echo '<span class="selectItem" data-key="deadline" data-value="' . $i . '">' . sprintf('%02d', $i) . '</span>'; }
									
									?>
									
								</div>
							</div>
							<div id="selectionSchedule_capacitys" class="selectBlock">
								<div data-key="capacitys" class="items"><?php echo __("Available Slots", 'booking-package'); ?>: <span>7</span></div>
								<div data-key="capacitys" class="selectPanel closed">
									
									<?php
									
									for ($i = 0; $i <= 300; $i++) { echo '<span class="selectItem" data-key="capacitys" data-value="' . $i . '">' . sprintf('%02d', $i) . '</span>'; }
									
									?>
									
								</div>
							</div>
							<div id="selectionSchedule_remainders" class="selectBlock">
								<div data-key="remainders" class="items"><?php echo __("Remaining Slots", 'booking-package'); ?>: <span>7</span></div>
								<div data-key="remainders" class="selectPanel closed">
									
									<?php
									
									for ($i = 0; $i <= 300; $i++) { echo '<span class="selectItem" data-key="remainders" data-value="' . $i . '">' . sprintf('%02d', $i) . '</span>'; }
									
									?>
									
								</div>
							</div>
						</div>
						<div class="buttonPanel">
							<button id="selectionScheduleResetButton" class="media-button button-primary button-large media-button-insert deleteButton"><?php echo __("Reset", 'booking-package'); ?></button>
							<button id="selectionScheduleButton" class="media-button button-primary button-large media-button-insert"><?php echo __("Apply", 'booking-package'); ?></button>
						</div>
					</div>
					
				</div>
				-->
				
				<div id="load_blockPanel" style="z-index: 16000;"></div>
				
				<div id="timeSelectPanel" class="hidden_panel">
					<div class="blockPanel"></div>
					
					<div id="selectPanelForConfirm" class="selectPanel">
						<div id="arror"></div>
						<div class="subject"><?php _e("Title", 'booking-package'); ?></div>
						<div id="confirm_body" class="body"></div>
						<div class="buttonPanel scheduleButtonPanel">
							<button id="dialogButtonReset" type="button" class="yesButton button button-primary" style="width: 70px; margin: 0;"><?php _e("Reset", 'booking-package'); ?></button>
							<button id="dialogButtonDone" type="button" class="noButton button button-primary" style="width: 70px; margin: 0;"><?php _e("Close", 'booking-package'); ?></button>
						</div>
					</div>
					
				</div>
				
				<div id="dialogPanel" class="hidden_panel">
					<div class="blockPanel"></div>
					<div class="confirmPanel">
						<div class="subject"><?php _e("Title", 'booking-package'); ?></div>
						<div class="body"><?php _e("Message", 'booking-package'); ?></div>
						<div class="buttonPanel">
							<button id="dialogButtonYes" type="button" class="yesButton button button-primary"><?php _e("Yes", 'booking-package'); ?></button>
							<button id="dialogButtonNo" type="button" class="noButton button button-primary"><?php _e("No", 'booking-package'); ?></button>
						</div>
					</div>
				</div>
				
				<div id="copyAndPasteOnCalendarSetting" class="hidden_panel">
					<a href="https://booking-package.saasproject.net/how-does-the-booking-calendar-show-on-the-page/" target="_blank">
						<?php _e('Copy the shortcode and paste it onto your page content.', 'booking-package'); ?>
					</a>
				</div>
				
				
				<div id="loadingPanel" class="">
					<div class="loader">
						<svg viewBox="0 0 64 64" width="64" height="64">
							<circle id="spinner" cx="32" cy="32" r="28" fill="none"></circle>
						</svg>
					</div>
				</div>
				
				<select id="timezone_choice" class="hidden_panel">
					<?php
						echo wp_timezone_choice($this->getTimeZone());
					?>
				</select>
				
			</div>	
			
			
			<?php
			
			$load_end_time = microtime(true) - $load_start_time;
			echo '<!-- Load time: ' . $load_end_time . ' -->';
			
		}
		
		public function setting_page(){
			
			$timeZone = $this->getTimeZone();
			$load_start_time = microtime(true);
			$this->update_database();
			$this->upgrader_process();
			$this->databaseUpdateErrors('page=booking-package_setting_page', true);
			$setting = $this->setting;
			$booking_sync = $setting->getBookingSyncList();
			$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
			date_default_timezone_set($timeZone);
			$isExtensionsValid = $this->getExtensionsValid(true, false);
			$dictionary = $this->getDictionary("setting_page", $this->plugin_name);
			$localize_script = $this->localizeScript("setting_page");
			$p_v = "?p_v=" . $this->plugin_version;
			wp_enqueue_style('wp-color-picker');
			wp_enqueue_style( 'setting_page', plugin_dir_url( __FILE__ ).'css/Control.css', array(), $this->get_plugin_asset_version('css/Control.css') );
			wp_enqueue_style( 'control_for_madia_css', plugin_dir_url( __FILE__ ).'css/Control_for_madia.css', array(), $this->get_plugin_asset_version('css/Control_for_madia.css') );
			wp_enqueue_style('Material_Icons', 'https://fonts.googleapis.com/css?family=Material+Icons');
			$fontFaceStyle = $this->getFontFaceStyle();
            wp_add_inline_style("Control.css", $fontFaceStyle);
            
            $dateFormat = $localize_script['list']['General'][$this->prefix . 'dateFormat']['value'];
            $positionOfWeek = $localize_script['list']['General'][$this->prefix . 'positionOfWeek']['value'];
            $subscriptions = $this->getSubscriptions();
			foreach ((array) $subscriptions as $key => $value) {
				
				if ($key == 'expiration_date_for_subscriptions' && strlen($value) > 0) {
					
					#$localize_script['expiration_date'] = date('F d, Y H:i', $value);
					$localize_script['expiration_date'] = $schedule->dateFormat($dateFormat, $positionOfWeek, $value, '', true, false, 'text') . ' ' . $timeZone;
					
				}
				
				if ($value == '0') {
					
					$value = null;
					
				}
				
				$localize_script[$key] = $value;
				
			}
			
			if ($isExtensionsValid == true) {
				
				$localize_script['isExtensionsValid'] = 1;
				
			} else {
				
				$localize_script['isExtensionsValid'] = 0;
				
			}
			
			if (isset($_GET['tab']) === true) {
				
				$localize_script['tab'] = sanitize_text_field($_GET['tab']);
				
			}
			
			$memberSetting = $setting->getMemberSetting($isExtensionsValid);
			$localize_script['memberSetting'] = $memberSetting;
			$country = get_option($this->prefix . 'country' , 'US');
			if (strtolower($country) != 'jp') {
				
				unset($localize_script['list']['General'][$this->prefix . 'characterCodeOfDownloadFile']);
				unset($localize_script['list']['Stripe'][$this->prefix . 'stripe_konbini_expiration_date']);
				
			}
			
			$front_end_css = $setting->getCss("front_end.css", plugin_dir_path( __FILE__ ));
			$front_end_javascript = "";
			$front_end_javascript = $setting->getJavaScript("front_end.js", plugin_dir_path( __FILE__ ));
			$localize_script['javascriptForUser'] = 1;
			
			$subscriptionRenewalFailedText = $setting->subscriptionRenewalFailed('html', true);
			print $subscriptionRenewalFailedText;
			
			#wp_enqueue_script( array( 'jquery-ui-sortable' ));
			wp_enqueue_script('Error_js', plugin_dir_url( __FILE__ ).'js/Error.js', array(), $this->get_plugin_asset_version('js/Error.js') );
			wp_enqueue_script('i18n_js', plugin_dir_url( __FILE__ ).'js/i18n.js', array(), $this->get_plugin_asset_version('js/i18n.js') );
			wp_enqueue_script('XMLHttp_js', plugin_dir_url( __FILE__ ).'js/XMLHttp.js', array(), $this->get_plugin_asset_version('js/XMLHttp.js') );
			wp_enqueue_script('input_js', plugin_dir_url( __FILE__ ).'js/Input.js', array(), $this->get_plugin_asset_version('js/Input.js') );
			wp_enqueue_script('Confirm_js', plugin_dir_url( __FILE__ ).'js/Confirm.js', array(), $this->get_plugin_asset_version('js/Confirm.js') );
			wp_enqueue_script('Calendar_js', plugin_dir_url( __FILE__ ).'js/Calendar.js', array(), $this->get_plugin_asset_version('js/Calendar.js') );
			wp_enqueue_script('Upgrade_js', plugin_dir_url( __FILE__ ) . 'js/Upgrade.js', array(), $this->get_plugin_asset_version('js/Upgrade.js') );
			wp_enqueue_script('setting_page', plugin_dir_url( __FILE__ ).'js/setting.js', array('jquery', 'underscore'), $this->get_plugin_asset_version('js/setting.js') );
			wp_localize_script('setting_page', $this->prefix.'dictionary', $dictionary);
			wp_localize_script('setting_page', 'setting_data', $localize_script);
			
			wp_enqueue_script('jquery');
			wp_enqueue_script('wp-color-picker');
			wp_enqueue_script('jquery-ui-sortable');
			wp_enqueue_script('underscore');
			wp_enqueue_script('wp-util');
			$editor_settings = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
			wp_add_inline_script(
				'setting_page', 
				sprintf( 'var my_editor_settings = %s;', wp_json_encode( $editor_settings ) ),
				'after'
			);
			$this->install_panel();
			if (is_null($this->setupWizardInstance) === false) {
				
				$this->setupWizardInstance->renderRelaunchBanner();
				
			}
			?>
				
				<div id="booking_package_general_settings">
					
					<div id="tabFrame">
						<div style="overflow-x: auto;">
<?php
$enablePublicAiAgent = (defined('BOOKING_PACKAGE_ENABLE_AI_AGENT') && BOOKING_PACKAGE_ENABLE_AI_AGENT === true);
$enableAdminAiAgent = (defined('BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT') && BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT === true);
$aiAgentTabEnabled = (($enablePublicAiAgent || $enableAdminAiAgent) && $this->aiAgent instanceof booking_package_AiAgent);
$menuColOffset = $aiAgentTabEnabled ? 1 : 0;
?>
							<div id="menuList" class="menuList" style="grid-template-columns: auto;">
								<div id="settingLink" class="menuItem active hidden_panel" style="grid-column-start: 1;"><?php _e("Settings", 'booking-package'); ?></div>
<?php if ($aiAgentTabEnabled) : ?>
								<div id="aiAgentLink" class="menuItem hidden_panel" style="grid-column-start: 2;"><?php esc_html_e("AI Agent", 'booking-package'); ?></div>
<?php endif; ?>
								<div id="holidayLink" class="menuItem hidden_panel" style="grid-column-start: <?php echo 2 + $menuColOffset; ?>;"><?php _e("Closing Days", 'booking-package'); ?></div>
								<div id="nationalHolidayLink" class="menuItem hidden_panel" style="grid-column-start: <?php echo 3 + $menuColOffset; ?>;"><?php _e("Public Holidays", 'booking-package'); ?></div>
								<div id="blockEmailListsLink" class="menuItem hidden_panel" style="grid-column-start: <?php echo 4 + $menuColOffset; ?>;"><?php _e("Blocks List", 'booking-package'); ?></div>
								<div id="memberLink" class="menuItem hidden_panel" style="grid-column-start: <?php echo 5 + $menuColOffset; ?>;"><?php _e("Users", 'booking-package'); ?></div>
								<div id="syncLink" class="menuItem hidden_panel" style="grid-column-start: <?php echo 6 + $menuColOffset; ?>;"><?php _e("Sync", 'booking-package'); ?></div>
								<div id="cssLink" class="menuItem hidden_panel" style="grid-column-start: <?php echo 7 + $menuColOffset; ?>;">CSS</div>
								<div id="javascriptLink" class="menuItem hidden_panel" style="grid-column-start: <?php echo 8 + $menuColOffset; ?>;">JavaScript</div>
								<div id="subscriptionLink" class="menuItem hidden_panel" style="grid-column-start: <?php echo 9 + $menuColOffset; ?>;"><?php _e("Paid Subscription", 'booking-package'); ?></div>
							</div>
						</div>
						<div id="contentPanel" class="content">
							<div id="settingPanel" class="hidden_panel">
								<div id="setting_table"></div>
								<div class="bottomButtonPanel"><button id="save_setting" type="button" class="w3tc-button-save button-primary"><?php _e("Save Changes", 'booking-package'); ?></button></div>
							</div>
							<div id="holidayPanel" class="hidden_panel">
								<div class="title"><?php _e("Closing Days", 'booking-package'); ?></div>
								<div id="holidaysCalendarPanel"></div>
							</div>
							<div id="nationalHolidayPanel" class="hidden_panel">
								<div class="title"><?php _e("Public Holidays", 'booking-package'); ?></div>
								<div id="nationalHolidaysCalendarPanel"></div>
							</div>
							<div id="blockEmailListsPanel" class="hidden_panel">
								<div class="title"><?php _e("Blocks List", 'booking-package'); ?></div>
								<p class="description"><?php _e("Add email addresses or IP addresses (IPv4, IPv6, or CIDR such as 203.0.113.0/24) to prevent unwanted or spam bookings from the booking form. Bookings created by administrators in the dashboard are not affected.", 'booking-package'); ?></p>
								<p class="description"><?php _e('Note: To record and view customer IP addresses on bookings, enable "Record Client IP Address on Bookings" in the Setting tab.', 'booking-package'); ?></p>
								<div class="addValuePanel">
									<select id="<?php print $this->prefix; ?>blockType">
										<option value="email"><?php _e("Email", 'booking-package'); ?></option>
										<option value="ip"><?php _e("IP Address", 'booking-package'); ?></option>
									</select>
									<input id="<?php print $this->prefix; ?>newEmail" type="text" class="regular-text" placeholder="<?php _e("Email address or IP address / CIDR (e.g. 203.0.113.0/24)", 'booking-package'); ?>">
									<button id="<?php print $this->prefix; ?>addBlockEmail" class="w3tc-button-save button-primary"><?php _e("Add", 'booking-package'); ?></button>
								</div>
								<table class="wp-list-table widefat fixed striped">
									<tbody id="blockEmailListsTable"></tbody>
								</table>
							</div>
							<div id="memberPanel" class="hidden_panel">
								<div id="member_table">
									<div class="title"><?php _e("Users", 'booking-package'); ?></div>
									<table class="form-table">
										<tr valign="top">
											<th scope="row"><?php _e("Allow User Accounts", 'booking-package'); ?></th>
											<td>
												<div class="valuePanel">
													<div class="extensionsValid"><?php _e("Paid plan subscription required.", 'booking-package'); ?></div>
													<label>
														<input data-value="1" id="function_for_member" type="checkbox" value="1">
														<span class="radio_title"><?php _e("Enabled", 'booking-package'); ?></span>
													</label>
												</div>
											</td>
										</tr>
										
										<tr valign="top">
											<th scope="row"><?php _e("Reject bookings from non-registered users", 'booking-package'); ?></th>
											<td>
												<div class="valuePanel">
													<div class="extensionsValid"><?php _e("Paid plan subscription required.", 'booking-package'); ?></div>
													<label>
														<input data-value="1" id="reject_non_membder" type="checkbox" value="1">
														<span class="radio_title"><?php _e("Enabled", 'booking-package'); ?></span>
													</label>
												</div>
											</td>
										</tr>
										
										<tr valign="top">
											<th scope="row"><?php _e("Enable customer registration", 'booking-package'); ?></th>
											<td>
												<div class="valuePanel">
													<div class="extensionsValid"><?php _e("Paid plan subscription required.", 'booking-package'); ?></div>
													<label>
														<input data-value="1" id="visitors_registration_for_member" type="checkbox" value="1">
														<span class="radio_title"><?php _e("Enabled", 'booking-package'); ?></span>
													</label>
												</div>
											</td>
										</tr>
										
										<tr valign="top">
											<th scope="row"><?php _e("Send email verification for registration and profile updates", 'booking-package'); ?></th>
											<td>
												<div class="valuePanel">
													<div class="extensionsValid"><?php _e("Paid plan subscription required.", 'booking-package'); ?></div>
													<label>
														<input data-value="1" id="check_email_for_member" type="checkbox" value="1">
														<span class="radio_title"><?php _e("Enabled", 'booking-package'); ?></span>
													</label>
												</div>
											</td>
										</tr>
										
										<tr valign="top">
											<th scope="row"><?php _e("Accept subscribers as users", 'booking-package'); ?></th>
											<td>
												<div class="valuePanel">
													<div class="extensionsValid"><?php _e("Paid plan subscription required.", 'booking-package'); ?></div>
													<label>
														<input data-value="1" id="accept_subscribers_as_users" type="checkbox" value="1">
														<span class="radio_title"><?php _e("Enabled", 'booking-package'); ?></span>
													</label>
												</div>
											</td>
										</tr>
										
										<tr valign="top">
											<th scope="row"><?php _e("Accept contributors as users", 'booking-package'); ?></th>
											<td>
												<div class="valuePanel">
													<div class="extensionsValid"><?php _e("Paid plan subscription required.", 'booking-package'); ?></div>
													<label>
														<input data-value="1" id="accept_contributors_as_users" type="checkbox" value="1">
														<span class="radio_title"><?php _e("Enabled", 'booking-package'); ?></span>
													</label>
												</div>
											</td>
										</tr>
										<!--
										<tr valign="top">
											<th scope="row">Accept authors as users</th>
											<td>
												<div class="valuePanel">
													<div class="extensionsValid"><?php _e("Paid plan subscription required.", 'booking-package'); ?></div>
													<label>
														<input data-value="1" id="accept_authors_as_users" type="checkbox" value="1">
														<span class="radio_title">Enabled</span>
													</label>
												</div>
											</td>
										</tr>
										-->
										<tr valign="top">
											<th scope="row"><?php _e("Show Toolbar", 'booking-package'); ?></th>
											<td>
												<div class="valuePanel">
													<div class="extensionsValid"><?php _e("Paid plan subscription required.", 'booking-package'); ?></div>
													<label>
														<input data-value="1" id="user_toolbar" type="checkbox" value="1">
														<span class="radio_title"><?php _e("Enabled", 'booking-package'); ?></span>
													</label>
												</div>
											</td>
										</tr>
										
										
										<tr valign="top">
											<th scope="row"><?php _e("Enable \"Lost Password\" feature", 'booking-package'); ?></th>
											<td>
												<div class="valuePanel">
													<div class="extensionsValid"><?php _e("Paid plan subscription required.", 'booking-package'); ?></div>
													<label>
														<input data-value="1" id="lost_password" type="checkbox" value="1">
														<span class="radio_title"><?php _e("Enabled", 'booking-package'); ?></span>
													</label>
												</div>
											</td>
										</tr>
										
									</table>
									
									<div class="bottomButtonPanel">
										<button id="save_member_setting_button" type="button" class="w3tc-button-save button-primary"><?php _e("Save Changes", 'booking-package'); ?></button>
									</div>
									
								</div>
								
								
							</div>
							
							<div id="syncPanel" class="hidden_panel">
								<div id="bookingSync_table"></div>
								<div><button id="save_bookingSync" type="button" class="w3tc-button-save button-primary"><?php _e("Save Changes", 'booking-package'); ?></button></div>
							</div>
							<div id="cssPanel" class="hidden_panel">
								
								<div class="title">CSS</div>
								<div style="padding-bottom: 1em;"><?php _e("Change the front-end page design by defining CSS.", 'booking-package'); ?></div>
								<textarea id="css_textarea" rows="50" style=""><?php print esc_textarea( $front_end_css ); ?></textarea>
								<div class="bottomButtonPanel"><button id="save_css" type="button" class="w3tc-button-save button-primary"><?php _e("Save Changes", 'booking-package'); ?></button></div>
								
							</div>
							
							<div id="javascriptPanel" class="hidden_panel">
								
								<div class="title">JavaScript</div>
								<textarea id="javascript_booking_package" rows="50" style=""><?php print esc_textarea( $front_end_javascript ); ?></textarea>
								<div class="bottomButtonPanel"><button id="save_javascript" type="button" class="w3tc-button-save button-primary"><?php _e("Save Changes", 'booking-package'); ?></button></div>
								
							</div>
							<div id="subscriptionPanel" class="hidden_panel"></div>
<?php
if ($aiAgentTabEnabled) :
	$aiAgentSettings = $this->aiAgent->getSettings();
	$aiAgentCalendarAdminUrl = admin_url('admin.php?page=' . $this->plugin_name . '_schedule_page');
	$aiAgentModeReadOnly = __('Read-only', 'booking-package');
	$aiAgentModeBookingEnabled = __('Booking Enabled', 'booking-package');
	$aiAgentLabels = array(
		'enableAiAgent'         => __('Enable AI Agent Integration', 'booking-package'),
		'publicRead'            => __('Public Read Access', 'booking-package'),
		'publicBooking'         => __('Public Booking Creation', 'booking-package'),
		'adminRead'             => __('Admin Read Access', 'booking-package'),
		'enableWebMcp'          => __('Enable WebMCP (In-Browser AI)', 'booking-package'),
		'originTrialToken'      => __('Chrome Origin Trial Token (WebMCP)', 'booking-package'),
		'calendarAccounts'      => __('Calendar Accounts', 'booking-package'),
		'accessMode'            => __('AI Agent Access Mode', 'booking-package'),
		'modeReadOnly'          => $aiAgentModeReadOnly,
		'modeBookingEnabled'    => $aiAgentModeBookingEnabled,
		'modeReadOnlyOrBooking' => sprintf(
			/* translators: 1: Read-only mode label, 2: Booking Enabled mode label */
			__('%1$s or %2$s', 'booking-package'),
			$aiAgentModeReadOnly,
			$aiAgentModeBookingEnabled
		),
		'tabRest'               => __('REST API / OpenAPI (ChatGPT, etc.)', 'booking-package'),
		'tabRestShort'          => __('REST API / OpenAPI', 'booking-package'),
		'tabMcp'                => __('Claude / Antigravity / Codex (MCP)', 'booking-package'),
		'promptTabAvailability' => __('1. Check Availability', 'booking-package'),
		'promptTabTestBooking'  => __('2. Run a Test Booking', 'booking-package'),
		'promptTabAdminList'    => __('3. Inspect Reservations', 'booking-package'),
		'appPasswordsPath'      => __('Users > Profile > Application Passwords', 'booking-package'),
	);
	/** @var array<string, mixed> $aiAgentOverview */
	$aiAgentOverview = array();
	/** @var array<string, mixed> $aiAgentHealth */
	$aiAgentHealth = array();
	/** @var array<int, array<string, mixed>> $aiAgentCalendars */
	$aiAgentCalendars = array();
	$aiAgentTotalCalendars = 0;
	$aiAgentActiveCalendars = 0;
	$aiAgentBookingEnabledCalendars = 0;
	$aiAgentHasHealthWarning = false;
	$aiAgentPrereqConfigJson = '';
	$aiAgentMcpAdapterOrgUrl = 'https://wordpress.org/plugins/mcp-adapter/';
	$aiAgentMcpAdapterSearchUrl = admin_url('plugin-install.php?s=mcp-adapter&tab=search&type=term');
	$aiAgentMcpAdapterPluginName = 'MCP Adapter';
	$aiAgentMcpAdapterSearchLabel = __('Search in WordPress Plugins', 'booking-package');
	/* translators: 1: Plugin name (MCP Adapter), 2: WordPress.org plugin link, 3: WordPress admin plugin search link */
	$aiAgentMcpAdapterInstallTemplate = __('Install and activate the official plugin %1$s (%2$s | %3$s).', 'booking-package');
	$aiAgentMcpAdapterInstallHtml = sprintf(
		esc_html($aiAgentMcpAdapterInstallTemplate),
		'<strong>' . esc_html($aiAgentMcpAdapterPluginName) . '</strong>',
		'<a href="' . esc_url($aiAgentMcpAdapterOrgUrl) . '" target="_blank" rel="noopener noreferrer">' . esc_html($aiAgentMcpAdapterOrgUrl) . '</a>',
		'<a href="' . esc_url($aiAgentMcpAdapterSearchUrl) . '">' . esc_html($aiAgentMcpAdapterSearchLabel) . '</a>'
	);
	$aiAgentMissingPublic = array();
	$aiAgentMissingConnectMcp = array();
	$aiAgentMissingConnectWebMcp = array();
	$aiAgentMissingTestBooking = array();
	$aiAgentMissingAdminList = array();
	$aiAgentConnectBlockedRest = false;
	$aiAgentConnectBlockedMcp = false;
	$aiAgentConnectBlockedWebMcp = false;
	$aiAgentPromptBlockedPublic = false;
	$aiAgentPromptBlockedTestBooking = false;
	$aiAgentPromptBlockedAdminList = false;
	$aiAgentConnectPrereqHeading = __('Required settings before connecting', 'booking-package');
	$aiAgentPromptPrereqHeading = __('Required settings before using this template', 'booking-package');

	if ($enablePublicAiAgent) {
		$aiAgentOverview = $this->aiAgent->getAdminSetupOverview();
		$aiAgentHealth = $aiAgentOverview['health'];
		$aiAgentCalendars = $aiAgentOverview['calendars'];
		$aiAgentTotalCalendars = intval($aiAgentOverview['totalCalendars']);
		$aiAgentActiveCalendars = intval($aiAgentOverview['activeCalendars']);
		$aiAgentHasHealthWarning = !empty($aiAgentOverview['hasHealthWarning']);
		$aiAgentBookingEnabledCalendars = 0;
		foreach ($aiAgentCalendars as $aiCalCheck) {
			$checkStatus = isset($aiCalCheck['status']) ? (string) $aiCalCheck['status'] : 'closed';
			$checkMode = isset($aiCalCheck['aiAgentMode']) ? (string) $aiCalCheck['aiAgentMode'] : 'disabled';
			if ($checkStatus === 'open' && $checkMode === 'booking_enabled') {
				$aiAgentBookingEnabledCalendars++;
			}
		}

		/* translators: %s: Step 1 setting name */
		$aiAgentEnableStep1Template = __('Enable "%s" in Step 1.', 'booking-package');
		/* translators: 1: AI Agent Access Mode label, 2: Target access mode(s), 3: Calendar Accounts screen name */
		$aiAgentCalendarModeTemplate = __('Set "%1$s" to %2$s on at least one Open calendar in %3$s.', 'booking-package');
		$aiAgentPrereqMessages = array(
			'enable_ai_agent'  => sprintf($aiAgentEnableStep1Template, $aiAgentLabels['enableAiAgent']),
			'public_read'      => sprintf($aiAgentEnableStep1Template, $aiAgentLabels['publicRead']),
			'public_booking'   => sprintf($aiAgentEnableStep1Template, $aiAgentLabels['publicBooking']),
			'admin_read'       => sprintf($aiAgentEnableStep1Template, $aiAgentLabels['adminRead']),
			'webmcp_enabled'   => sprintf($aiAgentEnableStep1Template, $aiAgentLabels['enableWebMcp']),
			'calendar_any'     => sprintf($aiAgentCalendarModeTemplate, $aiAgentLabels['accessMode'], $aiAgentLabels['modeReadOnlyOrBooking'], $aiAgentLabels['calendarAccounts']),
			'calendar_booking' => sprintf($aiAgentCalendarModeTemplate, $aiAgentLabels['accessMode'], $aiAgentLabels['modeBookingEnabled'], $aiAgentLabels['calendarAccounts']),
			'abilities_api'    => __('WordPress Abilities API is not available in this environment (required for MCP).', 'booking-package'),
			'https_public'     => __('Enable HTTPS on this site so external AI chats can connect to the OpenAPI URL.', 'booking-package'),
			'https_mcp'        => __('Enable HTTPS on this site (required for MCP clients and WordPress Application Passwords).', 'booking-package'),
		);

		$aiAgentPrereqConfig = array(
			'env' => array(
				'activeCalendars'         => $aiAgentActiveCalendars,
				'bookingEnabledCalendars' => $aiAgentBookingEnabledCalendars,
				'abilitiesApi'            => !empty($aiAgentHealth['abilitiesApi']),
				'mcpAdapterDetected'      => !empty($aiAgentHealth['mcpAdapterDetected']),
				'httpsEnabled'            => !empty($aiAgentHealth['httpsEnabled']),
			),
			'messages' => $aiAgentPrereqMessages,
			'mcpAdapter' => array(
				'pluginName'  => $aiAgentMcpAdapterPluginName,
				'orgUrl'      => $aiAgentMcpAdapterOrgUrl,
				'searchUrl'   => $aiAgentMcpAdapterSearchUrl,
				'searchLabel' => $aiAgentMcpAdapterSearchLabel,
				'template'    => $aiAgentMcpAdapterInstallTemplate,
			),
		);
		$aiAgentEncodedPrereq = wp_json_encode($aiAgentPrereqConfig);
		if (is_string($aiAgentEncodedPrereq)) {
			$aiAgentPrereqConfigJson = $aiAgentEncodedPrereq;
		}

		$aiAgentMissingPublic = array();
		if (empty($aiAgentSettings['ai_agent_enabled'])) {
			$aiAgentMissingPublic[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['enable_ai_agent']);
		}
		if (empty($aiAgentSettings['ai_agent_public_read'])) {
			$aiAgentMissingPublic[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['public_read']);
		}
		if ($aiAgentActiveCalendars <= 0) {
			$aiAgentMissingPublic[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['calendar_any']);
		}
		if (empty($aiAgentHealth['httpsEnabled'])) {
			$aiAgentMissingPublic[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['https_public']);
		}

		$aiAgentMissingConnectMcp = array();
		if (empty($aiAgentSettings['ai_agent_enabled'])) {
			$aiAgentMissingConnectMcp[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['enable_ai_agent']);
		}
		if (empty($aiAgentHealth['abilitiesApi'])) {
			$aiAgentMissingConnectMcp[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['abilities_api']);
		}
		if (empty($aiAgentHealth['mcpAdapterDetected'])) {
			$aiAgentMissingConnectMcp[] = array('type' => 'mcp_adapter', 'text' => '');
		}
		if (empty($aiAgentHealth['httpsEnabled'])) {
			$aiAgentMissingConnectMcp[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['https_mcp']);
		}

		$aiAgentMissingConnectWebMcp = array();
		if (empty($aiAgentSettings['ai_agent_enabled'])) {
			$aiAgentMissingConnectWebMcp[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['enable_ai_agent']);
		}
		if (empty($aiAgentSettings['ai_agent_public_read'])) {
			$aiAgentMissingConnectWebMcp[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['public_read']);
		}
		if (empty($aiAgentSettings['ai_agent_webmcp_enabled'])) {
			$aiAgentMissingConnectWebMcp[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['webmcp_enabled']);
		}
		if ($aiAgentActiveCalendars <= 0) {
			$aiAgentMissingConnectWebMcp[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['calendar_any']);
		}

		$aiAgentMissingTestBooking = array();
		if (empty($aiAgentSettings['ai_agent_enabled'])) {
			$aiAgentMissingTestBooking[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['enable_ai_agent']);
		}
		if (empty($aiAgentSettings['ai_agent_public_read'])) {
			$aiAgentMissingTestBooking[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['public_read']);
		}
		if (empty($aiAgentSettings['ai_agent_public_booking'])) {
			$aiAgentMissingTestBooking[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['public_booking']);
		}
		if ($aiAgentBookingEnabledCalendars <= 0) {
			$aiAgentMissingTestBooking[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['calendar_booking']);
		}
		if (empty($aiAgentHealth['abilitiesApi'])) {
			$aiAgentMissingTestBooking[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['abilities_api']);
		}
		if (empty($aiAgentHealth['mcpAdapterDetected'])) {
			$aiAgentMissingTestBooking[] = array('type' => 'mcp_adapter', 'text' => '');
		}
		if (empty($aiAgentHealth['httpsEnabled'])) {
			$aiAgentMissingTestBooking[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['https_mcp']);
		}

		$aiAgentMissingAdminList = array();
		if (empty($aiAgentSettings['ai_agent_enabled'])) {
			$aiAgentMissingAdminList[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['enable_ai_agent']);
		}
		if (empty($aiAgentSettings['ai_agent_admin_read'])) {
			$aiAgentMissingAdminList[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['admin_read']);
		}
		if (empty($aiAgentHealth['abilitiesApi'])) {
			$aiAgentMissingAdminList[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['abilities_api']);
		}
		if (empty($aiAgentHealth['mcpAdapterDetected'])) {
			$aiAgentMissingAdminList[] = array('type' => 'mcp_adapter', 'text' => '');
		}
		if (empty($aiAgentHealth['httpsEnabled'])) {
			$aiAgentMissingAdminList[] = array('type' => 'text', 'text' => $aiAgentPrereqMessages['https_mcp']);
		}

		$aiAgentConnectBlockedRest = !empty($aiAgentMissingPublic);
		$aiAgentConnectBlockedMcp = !empty($aiAgentMissingConnectMcp);
		$aiAgentConnectBlockedWebMcp = !empty($aiAgentMissingConnectWebMcp);
		$aiAgentPromptBlockedPublic = !empty($aiAgentMissingPublic);
		$aiAgentPromptBlockedTestBooking = !empty($aiAgentMissingTestBooking);
		$aiAgentPromptBlockedAdminList = !empty($aiAgentMissingAdminList);
	}
?>
							<div id="aiAgentPanel" class="hidden_panel"<?php if ($aiAgentPrereqConfigJson !== '') : ?> data-bp-ai-prereq-config="<?php echo esc_attr($aiAgentPrereqConfigJson); ?>"<?php endif; ?>>
								<div class="title"><?php esc_html_e("AI Agent", 'booking-package'); ?></div>
<?php if ($enablePublicAiAgent) : ?>
								<p class="description"><?php esc_html_e("Let AI assistants such as ChatGPT, Claude, and browser AI check availability and create bookings on your site. Follow the 3 steps below to get started.", 'booking-package'); ?></p>
<?php else : ?>
								<p class="description"><?php esc_html_e("Manage the Dashboard AI Assistant used in Calendar Accounts and Users screens for AI-assisted configuration.", 'booking-package'); ?></p>
<?php endif; ?>

<?php if ($enableAdminAiAgent) : ?>
<?php
	$adminCloudSettings = $this->aiAgent->getAdminCloudSettings();
	$adminDefaultEngine = (string) $adminCloudSettings['defaultEngine'];
	$adminCloudProviders = $adminCloudSettings['providers'];
?>
								<!-- Dashboard AI Assistant Setting -->
								<section class="bp-ai-step bp-ai-admin-step" aria-labelledby="bp_ai_admin_section_title">
									<div class="bp-ai-step-header">
										<span class="bp-ai-step-badge"><?php esc_html_e("Dashboard AI", 'booking-package'); ?></span>
										<h3 id="bp_ai_admin_section_title" class="bp-ai-step-title"><?php esc_html_e("Dashboard AI Assistant", 'booking-package'); ?></h3>
									</div>
									<p class="bp-ai-step-desc"><?php esc_html_e("Configure Cloud AI providers (Gemini API, OpenAI API, Anthropic Claude API) or local browser AI for the Dashboard AI Assistant on Calendar Accounts and Users screens. API keys must be obtained from each developer platform (separate from consumer chat plans).", 'booking-package'); ?></p>
									<table class="form-table bp-ai-basic-table">
										<tr valign="top">
											<th scope="row"><?php esc_html_e("Enable Dashboard AI Assistant", 'booking-package'); ?></th>
											<td>
												<div class="valuePanel">
													<label>
														<input id="<?php echo esc_attr($this->prefix . 'ai_agent_admin_assistant_enabled'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_admin_assistant_enabled']); ?>>
														<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
													</label>
													<p class="description"><?php esc_html_e("Enables bulk configuration assistance and admin WebMCP tools on the Calendar Accounts and Users screens for administrators, WordPress editors, and Booking Package managers.", 'booking-package'); ?></p>
												</div>
											</td>
										</tr>
										<tr valign="top">
											<th scope="row"><label for="<?php echo esc_attr($this->prefix . 'ai_agent_admin_default_engine'); ?>"><?php esc_html_e("Default AI Engine", 'booking-package'); ?></label></th>
											<td>
												<div class="valuePanel">
													<select id="<?php echo esc_attr($this->prefix . 'ai_agent_admin_default_engine'); ?>" class="bp-ai-cloud-engine-select">
														<option value="auto" <?php selected('auto', $adminDefaultEngine); ?>><?php esc_html_e("Auto (Cloud AI first, then Local Browser AI)", 'booking-package'); ?></option>
														<option value="cloud_gemini" <?php selected('cloud_gemini', $adminDefaultEngine); ?>><?php esc_html_e("Cloud AI: Google Gemini API", 'booking-package'); ?></option>
														<option value="cloud_openai" <?php selected('cloud_openai', $adminDefaultEngine); ?>><?php esc_html_e("Cloud AI: OpenAI API", 'booking-package'); ?></option>
														<option value="cloud_claude" <?php selected('cloud_claude', $adminDefaultEngine); ?>><?php esc_html_e("Cloud AI: Anthropic Claude API", 'booking-package'); ?></option>														
														<option value="local" <?php selected('local', $adminDefaultEngine); ?>><?php esc_html_e("Local Browser AI", 'booking-package'); ?></option>
													</select>
													<p class="description"><?php esc_html_e("Preferred AI engine selected automatically when opening the Dashboard AI Assistant modal.", 'booking-package'); ?></p>
												</div>
											</td>
										</tr>
<?php foreach ($adminCloudProviders as $providerKey => $providerData) :
	$keyInputId = $this->prefix . 'ai_agent_admin_' . $providerKey . '_api_key';
	$clearInputId = $this->prefix . 'ai_agent_admin_' . $providerKey . '_api_key_clear';
	$statusSpanId = $this->prefix . 'ai_agent_admin_' . $providerKey . '_api_key_status';
	$modelInputId = $this->prefix . 'ai_agent_admin_' . $providerKey . '_model';
	$isConfigured = !empty($providerData['configured']);
?>
										<tr valign="top">
											<th scope="row">
<?php if (!empty($providerData['consoleUrl']) && !empty($providerData['consoleLabel'])) : ?>
												<a href="<?php echo esc_url($providerData['consoleUrl']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($providerData['consoleLabel']); ?> &#8599;</a><?php if (!empty($providerData['apiLabel'])) : ?> (<?php echo esc_html($providerData['apiLabel']); ?>)<?php endif; ?>
<?php else : ?>
												<?php echo esc_html($providerData['label']); ?>
<?php endif; ?>
											</th>
											<td>
												<div class="valuePanel bp-ai-cloud-provider-fields">
													<div class="bp-ai-cloud-field-line">
														<label class="bp-ai-cloud-sublabel" for="<?php echo esc_attr($keyInputId); ?>"><?php esc_html_e("API Key", 'booking-package'); ?></label>
														<div class="bp-ai-cloud-key-row">
															<input id="<?php echo esc_attr($keyInputId); ?>" type="password" value="" autocomplete="new-password" placeholder="<?php echo esc_attr($providerData['placeholder']); ?>" class="regular-text bp-ai-cloud-key-input">
															<span id="<?php echo esc_attr($statusSpanId); ?>" class="bp-ai-badge bp-ai-cloud-status-badge <?php echo $isConfigured ? 'bp-ai-badge-success' : 'bp-ai-badge-muted'; ?>">
																<?php echo esc_html($isConfigured ? __('Configured', 'booking-package') : __('Not configured', 'booking-package')); ?>
															</span>
															<label class="bp-ai-cloud-clear-label">
																<input id="<?php echo esc_attr($clearInputId); ?>" type="checkbox" value="1">
																<span><?php esc_html_e("Clear", 'booking-package'); ?></span>
															</label>
														</div>

													</div>													
													<div class="bp-ai-cloud-field-line">
														<label class="bp-ai-cloud-sublabel" for="<?php echo esc_attr($modelInputId); ?>"><?php esc_html_e("Model", 'booking-package'); ?></label>
														<input id="<?php echo esc_attr($modelInputId); ?>" type="text" value="<?php echo esc_attr($providerData['model']); ?>" placeholder="<?php echo esc_attr($providerData['defaultModel']); ?>" class="regular-text bp-ai-cloud-model-input">
														<p class="description"><?php echo esc_html(sprintf(__('Default: %s', 'booking-package'), $providerData['defaultModel'])); ?></p>
													</div>
												</div>
											</td>
										</tr>
<?php endforeach; ?>
									</table>

<?php if (!$enablePublicAiAgent) : ?>
									<div class="bottomButtonPanel">
										<button id="save_ai_agent_setting" type="button" class="w3tc-button-save button-primary"><?php esc_html_e("Save Changes", 'booking-package'); ?></button>
										<span id="ai_agent_save_status" class="bp-ai-agent-save-status" aria-live="polite"></span>
										<a href="<?php echo esc_url($aiAgentCalendarAdminUrl); ?>" class="button button-secondary bp-ai-manage-cal-link"><?php
											echo esc_html(sprintf(
												/* translators: %s: Calendar Accounts screen name */
												__('Open %s', 'booking-package'),
												$aiAgentLabels['calendarAccounts']
											));
										?></a>
									</div>
<?php endif; ?>
								</section>
<?php endif; ?>

<?php
if ($enablePublicAiAgent) :
	$aiAgentRestBaseUrl = (string) $aiAgentHealth['restApiBaseUrl'];
	$aiAgentRestBaseTrimmed = untrailingslashit($aiAgentRestBaseUrl);
	$aiAgentOpenApiUrl = isset($aiAgentOverview['openapiUrl']) ? (string) $aiAgentOverview['openapiUrl'] : ($aiAgentRestBaseTrimmed . '/openapi.json');
	$aiAgentMcpUrl = (string) $aiAgentOverview['mcpServerUrl'];
	$aiAgentSiteName = (string) $aiAgentOverview['siteName'];
	$aiAgentBookingPageUrl = (string) $aiAgentOverview['bookingPageUrl'];
	$aiAgentAppPassUrl = admin_url('profile.php#application-passwords-section');
	$aiAgentCurrentUser = wp_get_current_user();
	$aiAgentCurrentUserLogin = ($aiAgentCurrentUser instanceof WP_User) ? (string) $aiAgentCurrentUser->user_login : '';
	$aiAgentMcpSnippet = wp_json_encode(
		array(
			'url'     => $aiAgentMcpUrl,
			'headers' => array(
				'Authorization' => 'Basic <base64(username:application_password)>',
			),
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
	);
	if (!is_string($aiAgentMcpSnippet)) {
		$aiAgentMcpSnippet = '';
	}
	$aiAgentPromptAvailability = sprintf(
		/* translators: 1: Site name, 2: OpenAPI / AI Agent URL */
		__('Check booking availability and plans on "%1$s" using the Booking Package AI Agent OpenAPI schema & guide at %2$s. First list the available calendars, then inspect services (including service sub-options), guest types with min/max ranges and prices, and open dates/time slots for the next 7 days and summarize what is available.', 'booking-package'),
		$aiAgentSiteName,
		$aiAgentOpenApiUrl
	);
	$aiAgentPromptTestBooking = sprintf(
		/* translators: 1: Site name */
		__('Using an MCP client connected to "%1$s", help me place a test booking. First discover the available calendars, services (including any service sub-options in services[].options), guest types with their selectable min/max ranges and prices, hotel options (for hotel calendars), payment methods, required customer fields, and open time slots or dates. Do not auto-select any service, service option, guest count, hotel option, or dummy customer details on my behalf-present all choices with their selectable ranges and ask me to pick each item and provide the required details before calling bookings/prepare. Then show the prepared quote with total pricing and wait for my explicit confirmation before finalizing.', 'booking-package'),
		$aiAgentSiteName
	);
	$aiAgentPromptAdminList = sprintf(
		/* translators: 1: Site name */
		__('Using an MCP client connected to "%1$s" with my WordPress Application Password, call the MCP tool booking-package/list-bookings to list the upcoming reservations on "%1$s" for the next 7 days including dates, start times, services, and booking status, and let me know if any need status updates or schedule adjustments.', 'booking-package'),
		$aiAgentSiteName
	);
	$aiAgentPromptEndUser = sprintf(
		/* translators: 1: Site name, 2: Booking page URL, 3: OpenAPI / AI Agent URL */
		__("Check Availability with AI (ChatGPT, etc.) on %1\$s\nCopy and paste the prompt below into your AI assistant to check open dates, services, and prices, then complete your reservation on our booking page (or via a WebMCP-enabled browser / Claude in Chrome):\n\n\"Please check available booking dates, plans, and prices on %1\$s.\nAI Agent OpenAPI URL: %3\$s\nBooking page: %2\$s\nPlease list the available calendars, services (including any service sub-options), guest types with their selectable min/max number ranges and prices, hotel options (if applicable), and open slots for my preferred dates. Do not guess my choices or fill in personal details automatically. Once I decide, guide me to complete my reservation on the booking page (or confirm the summary and total price first if booking actions are connected).\"", 'booking-package'),
		$aiAgentSiteName,
		$aiAgentBookingPageUrl,
		$aiAgentOpenApiUrl
	);
?>
								<!-- Step 1: Enable AI Agent & Check Calendars -->
								<section class="bp-ai-step" aria-labelledby="bp_ai_step_1_title">
									<div class="bp-ai-step-header">
										<span class="bp-ai-step-badge"><?php esc_html_e("Step 1", 'booking-package'); ?></span>
										<h3 id="bp_ai_step_1_title" class="bp-ai-step-title"><?php esc_html_e("Enable AI Agent & Check Calendars", 'booking-package'); ?></h3>
									</div>
									<p class="bp-ai-step-desc"><?php esc_html_e("Turn on AI Agent access for your site and choose what visitors' AI assistants and administrators are allowed to do. All options are opt-in and disabled by default.", 'booking-package'); ?></p>

									<!-- Block 1: Common Settings -->
									<div id="bp_ai_agent_group_common" class="bp-ai-settings-group">
										<h4 class="bp-ai-settings-group-title"><?php esc_html_e("Common Settings", 'booking-package'); ?></h4>
										<table class="form-table bp-ai-basic-table">
											<tr valign="top">
												<th scope="row"><?php echo esc_html($aiAgentLabels['enableAiAgent']); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_enabled'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_enabled']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php esc_html_e("Master switch to activate AI Agent endpoints and WordPress Abilities on this site.", 'booking-package'); ?></p>
													</div>
												</td>
											</tr>
										</table>
									</div>

									<!-- Block 2: Public Visitors & Users -->
									<div id="bp_ai_agent_group_public" class="bp-ai-settings-group">
										<h4 class="bp-ai-settings-group-title"><?php esc_html_e("Public Visitors & Users", 'booking-package'); ?></h4>
										<table class="form-table bp-ai-basic-table">
											<tr valign="top">
												<th scope="row"><?php echo esc_html($aiAgentLabels['publicRead']); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_public_read'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_public_read']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php esc_html_e("Allows visitors' AI assistants and public REST endpoints to check services and open time slots on enabled calendars.", 'booking-package'); ?></p>
													</div>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php echo esc_html($aiAgentLabels['publicBooking']); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_public_booking'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_public_booking']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php esc_html_e("Allows visitors and logged-in users to prepare quotes and finalize bookings via AI Agent after explicit confirmation.", 'booking-package'); ?></p>
													</div>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php esc_html_e("User Self-Service", 'booking-package'); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_member_self_service'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_member_self_service']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php esc_html_e("Allows authenticated logged-in users to view and cancel their own bookings via AI Agent (no refunds; standard cancellation rules apply).", 'booking-package'); ?></p>
													</div>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php echo esc_html($aiAgentLabels['enableWebMcp']); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_webmcp_enabled'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_webmcp_enabled']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php
															echo esc_html(sprintf(
																/* translators: %s: Public Read Access setting label */
																__('Registers WebMCP tools on front-end booking pages when "%s" is enabled so WebMCP-capable browsers and in-browser AI assistants can check availability and create public bookings.', 'booking-package'),
																$aiAgentLabels['publicRead']
															));
														?></p>
													</div>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php echo esc_html($aiAgentLabels['originTrialToken']); ?></th>
												<td>
													<div class="valuePanel">
														<input id="<?php echo esc_attr($this->prefix . 'ai_agent_webmcp_origin_trial_token'); ?>" type="text" class="regular-text" value="<?php echo esc_attr($aiAgentSettings['ai_agent_webmcp_origin_trial_token']); ?>" placeholder="<?php esc_attr_e('Paste WebMCP Origin Trial token (optional)', 'booking-package'); ?>">
														<p class="description">
															<?php
															echo sprintf(
																/* translators: %s: Link to Chrome Origin Trials */
																esc_html__('Automatically outputs a <meta http-equiv="origin-trial"> tag in <head> to enable WebMCP in standard Chrome 149+ browsers and cloud Chrome assistants (such as ChatGPT). You can paste either the raw token or the full <meta> tag; only the token value will be extracted and saved. Register your origin at %s.', 'booking-package'),
																'<a href="' . esc_url('https://developer.chrome.com/origintrials/') . '" target="_blank" rel="noopener noreferrer">' . esc_html('Chrome Origin Trials') . '</a>'
															);
															?>
														</p>
													</div>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php esc_html_e("Accept Agent Payment Tokens", 'booking-package'); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_accept_agent_payment_tokens'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_accept_agent_payment_tokens']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php esc_html_e("Allows AI agents to submit single-use agent payment tokens (Stripe SPT or Agent Network Tokens) when a paid plan and Stripe are active. When disabled, online bookings require browser checkout.", 'booking-package'); ?></p>
													</div>
												</td>
											</tr>
										</table>

										<!-- Calendar AI Agent Mode Overview -->
										<div class="bp-ai-calendar-section" id="bp_ai_agent_calendar_status">
											<div class="bp-ai-calendar-header">
												<div class="bp-ai-calendar-heading-group">
													<h4 class="bp-ai-subsection-title"><?php esc_html_e("Calendar AI Agent Status", 'booking-package'); ?></h4>
													<span class="bp-ai-badge <?php echo $aiAgentActiveCalendars > 0 ? 'bp-ai-badge-success' : 'bp-ai-badge-warning'; ?>">
														<?php
														echo esc_html(sprintf(
															/* translators: 1: Active calendar count, 2: Total calendar count */
															__('%1$d of %2$d calendars enabled', 'booking-package'),
															$aiAgentActiveCalendars,
															$aiAgentTotalCalendars
														));
														?>
													</span>
												</div>
												<a href="<?php echo esc_url($aiAgentCalendarAdminUrl); ?>" class="button button-secondary bp-ai-manage-cal-link"><?php
													echo esc_html(sprintf(
														/* translators: %s: Calendar Accounts screen name */
														__('Open %s', 'booking-package'),
														$aiAgentLabels['calendarAccounts']
													));
												?></a>
											</div>

											<?php if ($aiAgentActiveCalendars === 0) : ?>
											<div id="bp_ai_agent_zero_calendars_notice" class="bp-ai-alert bp-ai-alert-warning" role="alert">
												<div class="bp-ai-alert-content">
													<strong><?php esc_html_e("Action Required: No calendars are enabled for AI Agent.", 'booking-package'); ?></strong>
													<p>
														<?php
														if ($aiAgentTotalCalendars === 0) {
															echo esc_html(sprintf(
																/* translators: 1: Calendar Accounts screen name, 2: AI Agent Access Mode label, 3: Read-only or Booking Enabled label */
																__('Create a calendar in %1$s and set its "%2$s" to %3$s.', 'booking-package'),
																$aiAgentLabels['calendarAccounts'],
																$aiAgentLabels['accessMode'],
																$aiAgentLabels['modeReadOnlyOrBooking']
															));
														} else {
															echo esc_html(sprintf(
																/* translators: 1: Calendar Accounts screen name, 2: AI Agent Access Mode label, 3: Read-only or Booking Enabled label */
																__('Open %1$s, edit a calendar, set its Status to Open, and change "%2$s" to %3$s.', 'booking-package'),
																$aiAgentLabels['calendarAccounts'],
																$aiAgentLabels['accessMode'],
																$aiAgentLabels['modeReadOnlyOrBooking']
															));
														}
														?>
													</p>
												</div>
											</div>
											<?php endif; ?>

											<?php if (!empty($aiAgentCalendars)) : ?>
											<div class="bp-ai-calendar-list-wrap">
												<ul class="bp-ai-calendar-list">
													<?php foreach ($aiAgentCalendars as $aiCal) :
														$calKey = isset($aiCal['calendarKey']) ? intval($aiCal['calendarKey']) : 0;
														$calName = (isset($aiCal['name']) && trim((string) $aiCal['name']) !== '')
															? (string) $aiCal['name']
															: sprintf(__('Calendar #%d', 'booking-package'), $calKey);
														$calType = (isset($aiCal['type']) && $aiCal['type'] === 'hotel')
															? __('Hotel', 'booking-package')
															: __('Day', 'booking-package');
														$calStatus = isset($aiCal['status']) ? (string) $aiCal['status'] : 'closed';
														$calMode = isset($aiCal['aiAgentMode']) ? (string) $aiCal['aiAgentMode'] : 'disabled';
														$isOpen = ($calStatus === 'open');
														if ($calMode === 'booking_enabled' && $isOpen) {
															$modeBadgeClass = 'bp-ai-badge-success';
															$modeLabel = __('ON: Booking Enabled', 'booking-package');
														} elseif ($calMode === 'read_only' && $isOpen) {
															$modeBadgeClass = 'bp-ai-badge-info';
															$modeLabel = __('ON: Read-only', 'booking-package');
														} elseif ($calMode !== 'disabled' && !$isOpen) {
															$modeBadgeClass = 'bp-ai-badge-warning';
															$modeLabel = __('OFF: Calendar Closed', 'booking-package');
														} else {
															$modeBadgeClass = 'bp-ai-badge-muted';
															$modeLabel = __('OFF: Disabled', 'booking-package');
														}
													?>
													<li class="bp-ai-calendar-item">
														<div class="bp-ai-calendar-item-info">
															<span class="bp-ai-calendar-name"><?php echo esc_html($calName); ?></span>
															<span class="bp-ai-calendar-meta">
																<?php
																echo esc_html(sprintf(
																	'#%1$d | %2$s | %3$s',
																	$calKey,
																	$calType,
																	$isOpen ? __('Open', 'booking-package') : __('Closed', 'booking-package')
																));
																?>
															</span>
														</div>
														<span class="bp-ai-badge <?php echo esc_attr($modeBadgeClass); ?>"><?php echo esc_html($modeLabel); ?></span>
													</li>
													<?php endforeach; ?>
												</ul>
											</div>
											<p class="description bp-ai-calendar-footnote"><?php
												echo esc_html(sprintf(
													/* translators: 1: Calendar Accounts screen name, 2: AI Agent Access Mode label */
													__('To turn a calendar ON or OFF for AI Agent, go to %1$s, click the calendar, and edit "%2$s".', 'booking-package'),
													$aiAgentLabels['calendarAccounts'],
													$aiAgentLabels['accessMode']
												));
											?></p>
											<?php endif; ?>
										</div>
									</div>

									<!-- Block 3: Administrators — MCP -->
									<div id="bp_ai_agent_group_admin" class="bp-ai-settings-group">
										<h4 class="bp-ai-settings-group-title"><?php esc_html_e("Administrators — MCP", 'booking-package'); ?></h4>
										<table class="form-table bp-ai-basic-table">
											<tr valign="top">
												<th scope="row"><?php echo esc_html($aiAgentLabels['adminRead']); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_admin_read'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_admin_read']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php esc_html_e("Allows authenticated administrator/manager/editor clients to inspect calendar context, availability, and reservation lists.", 'booking-package'); ?></p>
													</div>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php esc_html_e("Include Customer PII in Admin Context", 'booking-package'); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_admin_include_pii'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_admin_include_pii']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php esc_html_e("Opt-in setting reserved for authenticated admin tools. Public read tools never expose customer PII.", 'booking-package'); ?></p>
													</div>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php esc_html_e("Admin Booking Write & Status/Cancel", 'booking-package'); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_admin_booking_write'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_admin_booking_write']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php esc_html_e("Allows authenticated administrator/manager/staff clients to create bookings, update booking status, and cancel or refund bookings (role and paid-plan checks apply).", 'booking-package'); ?></p>
													</div>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php esc_html_e("Calendar Settings Write Access", 'booking-package'); ?></th>
												<td>
													<div class="valuePanel">
														<label>
															<input id="<?php echo esc_attr($this->prefix . 'ai_agent_admin_settings_write'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_admin_settings_write']); ?>>
															<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
														</label>
														<p class="description"><?php esc_html_e("Allow authorized AI clients to change calendar settings such as schedules, regular holidays, services, and guests where supported.", 'booking-package'); ?></p>
													</div>
												</td>
											</tr>
										</table>
									</div>

									<!-- Block 4: Audit Logs (Collapsible) -->
									<details id="bp_ai_agent_audit_logs" class="bp-ai-details bp-ai-audit-details">
										<summary class="bp-ai-details-summary">
											<span class="bp-ai-details-title"><?php esc_html_e("Audit Logs", 'booking-package'); ?></span>
											<span class="bp-ai-details-hint"><?php esc_html_e("Log retention, IP anonymization & read-only operation logging", 'booking-package'); ?></span>
										</summary>
										<div class="bp-ai-details-body">
											<table class="form-table">
												<tr valign="top">
													<th scope="row"><?php esc_html_e("Audit Log Retention Period", 'booking-package'); ?></th>
													<td>
														<div class="valuePanel">
															<select id="<?php echo esc_attr($this->prefix . 'ai_agent_log_retention_days'); ?>">
																<?php
																$retentionChoices = array(7, 14, 30, 60, 90, 180, 365);
																foreach ($retentionChoices as $retentionDay) :
																?>
																<option value="<?php echo esc_attr((string) $retentionDay); ?>" <?php selected(intval($aiAgentSettings['ai_agent_log_retention_days']), $retentionDay); ?>><?php echo esc_html(sprintf(__('%d days', 'booking-package'), $retentionDay)); ?></option>
																<?php endforeach; ?>
															</select>
															<p class="description"><?php esc_html_e("Automatically deletes AI Agent audit log entries older than the selected number of days.", 'booking-package'); ?></p>
														</div>
													</td>
												</tr>
												<tr valign="top">
													<th scope="row"><?php esc_html_e("Anonymize Client IP in Audit Logs", 'booking-package'); ?></th>
													<td>
														<div class="valuePanel">
															<label>
																<input id="<?php echo esc_attr($this->prefix . 'ai_agent_anonymize_ip'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_anonymize_ip']); ?>>
																<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
															</label>
															<p class="description"><?php esc_html_e("Masks client IP addresses with wp_privacy_anonymize_ip() before storing AI Agent audit logs.", 'booking-package'); ?></p>
														</div>
													</td>
												</tr>
												<tr valign="top">
													<th scope="row"><?php esc_html_e("Log Read-Only Operations", 'booking-package'); ?></th>
													<td>
														<div class="valuePanel">
															<label>
																<input id="<?php echo esc_attr($this->prefix . 'ai_agent_log_readonly'); ?>" type="checkbox" value="1" <?php checked(1, $aiAgentSettings['ai_agent_log_readonly']); ?>>
																<span class="radio_title"><?php esc_html_e("Enabled", 'booking-package'); ?></span>
															</label>
															<p class="description"><?php esc_html_e("Also records successful read-only and prepare-booking calls in the audit log (write calls and errors are always logged).", 'booking-package'); ?></p>
														</div>
													</td>
												</tr>
											</table>
										</div>
									</details>

									<div class="bottomButtonPanel">
										<button id="save_ai_agent_setting" type="button" class="w3tc-button-save button-primary"><?php esc_html_e("Save Changes", 'booking-package'); ?></button>
										<span id="ai_agent_save_status" class="bp-ai-agent-save-status" aria-live="polite"></span>
									</div>
								</section>

								<!-- Step 2: Connect Your AI -->
								<section class="bp-ai-step" aria-labelledby="bp_ai_step_2_title">
									<div class="bp-ai-step-header">
										<span class="bp-ai-step-badge"><?php esc_html_e("Step 2", 'booking-package'); ?></span>
										<h3 id="bp_ai_step_2_title" class="bp-ai-step-title"><?php esc_html_e("Connect Your AI", 'booking-package'); ?></h3>
									</div>
									<p class="bp-ai-step-desc"><?php esc_html_e("Choose the AI tool you plan to use. Each tool has its own recommended connection method.", 'booking-package'); ?></p>

									<div class="bp-ai-tabs" role="tablist" aria-label="<?php esc_attr_e('AI Tool Connection Guides', 'booking-package'); ?>">
										<button type="button" id="bp_ai_tab_chatgpt" class="bp-ai-tab-btn is-active" role="tab" aria-selected="true" aria-controls="bp_ai_panel_chatgpt" data-ai-tab="chatgpt">
											<?php echo esc_html($aiAgentLabels['tabRest']); ?>
										</button>
										<button type="button" id="bp_ai_tab_mcp" class="bp-ai-tab-btn" role="tab" aria-selected="false" aria-controls="bp_ai_panel_mcp" data-ai-tab="mcp">
											<?php echo esc_html($aiAgentLabels['tabMcp']); ?>
										</button>
										<button type="button" id="bp_ai_tab_webmcp" class="bp-ai-tab-btn" role="tab" aria-selected="false" aria-controls="bp_ai_panel_webmcp" data-ai-tab="webmcp">
											<?php esc_html_e("Browser AI (WebMCP)", 'booking-package'); ?>
										</button>
									</div>

									<!-- Tab Panel 1: REST API / OpenAPI -->
									<div id="bp_ai_panel_chatgpt" class="bp-ai-tab-panel is-active" role="tabpanel" aria-labelledby="bp_ai_tab_chatgpt">
										<div class="bp-ai-panel-top">
											<span class="bp-ai-badge bp-ai-badge-success"><?php esc_html_e("Public Read-Only | No Login Required", 'booking-package'); ?></span>
											<p class="bp-ai-panel-lead"><?php esc_html_e("Share this single URL (/agent/openapi.json) with a web-browsing-enabled AI chat to check public availability, services, and prices (read-only, no login required). It is also the entry point for developers and external apps that build a custom REST API integration.", 'booking-package'); ?></p>
										</div>

										<div class="bp-ai-alert bp-ai-alert-warning bp-ai-prompt-prereq-alert" role="alert" data-bp-ai-prereq-scope="connect_rest" data-bp-ai-prereq-role="alert"<?php echo !$aiAgentConnectBlockedRest ? ' hidden' : ''; ?>>
											<div class="bp-ai-alert-content">
												<strong><?php echo esc_html($aiAgentConnectPrereqHeading); ?></strong>
												<ul class="bp-ai-warning-list">
													<?php foreach ($aiAgentMissingPublic as $missingItem) : ?>
													<li><?php echo esc_html($missingItem['text']); ?></li>
													<?php endforeach; ?>
												</ul>
											</div>
										</div>

										<div class="bp-ai-alert bp-ai-alert-warning bp-ai-admin-unavailable">
											<div class="bp-ai-alert-content">
												<strong><?php esc_html_e("Not available for administrator tasks", 'booking-package'); ?></strong>
												<p><?php
													echo esc_html(sprintf(
														/* translators: %s: MCP tab label */
														__('Pasting /agent/openapi.json into a regular AI chat cannot pass your WordPress credentials, so it cannot be used by administrators to list reservations, cancel bookings, or manage schedules. For administrator operations, use the "%s" tab instead.', 'booking-package'),
														$aiAgentLabels['tabMcp']
													));
												?></p>
											</div>
										</div>

										<div class="bp-ai-subcard bp-ai-subcard-highlight">
											<div class="bp-ai-subcard-header">
												<h4 class="bp-ai-mini-title"><?php esc_html_e("Single AI Agent OpenAPI URL", 'booking-package'); ?></h4>
												<span class="bp-ai-badge bp-ai-badge-success"><?php esc_html_e("Regular Chat | Read-Only", 'booking-package'); ?></span>
											</div>
											<p class="bp-ai-subcard-desc"><?php esc_html_e("This one URL contains the complete OpenAPI 3.1.0 endpoint specification and built-in AI booking rules and capabilities.", 'booking-package'); ?></p>
											<div class="bp-ai-field-group bp-ai-prereq-lock-target<?php echo $aiAgentConnectBlockedRest ? ' bp-ai-prompt-blocked' : ''; ?>" data-bp-ai-prereq-scope="connect_rest" data-bp-ai-prereq-role="lock">
												<label class="bp-ai-field-label" for="bp_ai_openapi_url"><?php esc_html_e("AI Agent OpenAPI URL (/agent/openapi.json)", 'booking-package'); ?></label>
												<div class="bp-ai-copy-row">
													<input id="bp_ai_openapi_url" type="text" readonly class="bp-ai-copy-input" value="<?php echo esc_attr($aiAgentOpenApiUrl); ?>"<?php echo $aiAgentConnectBlockedRest ? ' disabled aria-disabled="true"' : ''; ?>>
													<button type="button" class="button button-secondary bp-ai-copy-btn" data-copy-target="bp_ai_openapi_url"<?php echo $aiAgentConnectBlockedRest ? ' disabled aria-disabled="true"' : ''; ?>><?php esc_html_e("Copy", 'booking-package'); ?></button>
												</div>
												<span class="bp-ai-copy-feedback" aria-live="polite"></span>
											</div>
										</div>

										<div class="bp-ai-subcard">
											<div class="bp-ai-subcard-header">
												<h4 class="bp-ai-mini-title"><?php esc_html_e("1. Public Availability (No Login Needed)", 'booking-package'); ?></h4>
												<span class="bp-ai-badge bp-ai-badge-success"><?php esc_html_e("Availability | Read-Only", 'booking-package'); ?></span>
											</div>
											<ul class="bp-ai-checklist">
												<li>
													<strong><?php esc_html_e("Regular AI Chat:", 'booking-package'); ?></strong>
													<?php esc_html_e("Simply paste the URL above into any web-browsing-enabled AI conversation (or copy a ready-made prompt from Step 3) to check available dates, services, and prices without signing in.", 'booking-package'); ?>
												</li>
												<li>
													<strong><?php esc_html_e("Completing a Booking:", 'booking-package'); ?></strong>
													<?php esc_html_e("After checking availability in chat, complete the reservation on your booking page.", 'booking-package'); ?>
												</li>
												<li>
													<strong><?php esc_html_e("Browser AI Tools:", 'booking-package'); ?></strong>
													<?php esc_html_e("WebMCP-capable browsers and browser-control assistants such as Claude in Chrome can also check availability and create new bookings directly on your public booking page.", 'booking-package'); ?>
												</li>
											</ul>
										</div>

										<div class="bp-ai-subcard">
											<div class="bp-ai-subcard-header">
												<h4 class="bp-ai-mini-title"><?php esc_html_e("2. Custom REST API Integration (Developers & Automation Tools)", 'booking-package'); ?></h4>
												<span class="bp-ai-badge bp-ai-badge-info"><?php esc_html_e("Developers | Advanced", 'booking-package'); ?></span>
											</div>
											<p class="bp-ai-subcard-desc"><?php esc_html_e("Developers and automation tools can call the REST endpoints described in the OpenAPI schema from their own apps or scripts. User and administrator endpoints require HTTP Basic authentication (a WordPress username and an Application Password) sent by your own code.", 'booking-package'); ?></p>
											<p class="description">
												<?php esc_html_e("Create a dedicated Application Password under", 'booking-package'); ?>
												<a href="<?php echo esc_url($aiAgentAppPassUrl); ?>"><?php echo esc_html($aiAgentLabels['appPasswordsPath']); ?></a>.
												<?php esc_html_e("It is separate from your normal WordPress login password and can be revoked or regenerated at any time.", 'booking-package'); ?>
											</p>
											<p class="description">
												<?php esc_html_e("Legacy backward-compatible guide endpoint:", 'booking-package'); ?>
												<code><?php echo esc_html($aiAgentRestBaseTrimmed); ?></code>
											</p>
										</div>
									</div>

									<!-- Tab Panel 2: MCP Clients -->
									<div id="bp_ai_panel_mcp" class="bp-ai-tab-panel" role="tabpanel" aria-labelledby="bp_ai_tab_mcp" hidden>
										<div class="bp-ai-panel-top">
											<span class="bp-ai-badge bp-ai-badge-info"><?php esc_html_e("MCP Client | WordPress Application Password", 'booking-package'); ?></span>
											<p class="bp-ai-panel-lead"><?php esc_html_e("Best for MCP-compatible tools such as Claude Web, Claude Desktop, Antigravity CLI, and Codex CLI. Sign in as an administrator to inspect reservations (list bookings), change booking statuses, cancel or refund bookings, and create, update, or delete schedule slots-while also supporting public booking and user self-service via WordPress Abilities.", 'booking-package'); ?></p>
										</div>

										<div class="bp-ai-alert bp-ai-alert-info">
											<div class="bp-ai-alert-content">
												<strong><?php esc_html_e("Claude Web & Claude Desktop", 'booking-package'); ?></strong>
												<p><?php esc_html_e("Both Claude Web and Claude Desktop can connect to the WordPress MCP Server URL below through a custom connector (as can Antigravity CLI and Codex CLI). Administrators can inspect reservations, change statuses, cancel or refund bookings, and manage schedules, while public booking and user self-service are also supported. Generate the Authorization header with the tool below.", 'booking-package'); ?></p>
											</div>
										</div>

										<div class="bp-ai-alert bp-ai-alert-warning bp-ai-prompt-prereq-alert" role="alert" data-bp-ai-prereq-scope="connect_mcp" data-bp-ai-prereq-role="alert"<?php echo !$aiAgentConnectBlockedMcp ? ' hidden' : ''; ?>>
											<div class="bp-ai-alert-content">
												<strong><?php echo esc_html($aiAgentConnectPrereqHeading); ?></strong>
												<ul class="bp-ai-warning-list">
													<?php foreach ($aiAgentMissingConnectMcp as $missingItem) : ?>
													<li>
														<?php if ($missingItem['type'] === 'mcp_adapter') : ?>
															<?php echo $aiAgentMcpAdapterInstallHtml; ?>
														<?php else : ?>
															<?php echo esc_html($missingItem['text']); ?>
														<?php endif; ?>
													</li>
													<?php endforeach; ?>
												</ul>
											</div>
										</div>

										<div class="bp-ai-field-group bp-ai-prereq-lock-target<?php echo $aiAgentConnectBlockedMcp ? ' bp-ai-prompt-blocked' : ''; ?>" data-bp-ai-prereq-scope="connect_mcp" data-bp-ai-prereq-role="lock">
											<label class="bp-ai-field-label" for="bp_ai_mcp_server_url"><?php esc_html_e("WordPress MCP Server URL", 'booking-package'); ?></label>
											<div class="bp-ai-copy-row">
												<input id="bp_ai_mcp_server_url" type="text" readonly class="bp-ai-copy-input" value="<?php echo esc_attr($aiAgentMcpUrl); ?>"<?php echo $aiAgentConnectBlockedMcp ? ' disabled aria-disabled="true"' : ''; ?>>
												<button type="button" class="button button-secondary bp-ai-copy-btn" data-copy-target="bp_ai_mcp_server_url"<?php echo $aiAgentConnectBlockedMcp ? ' disabled aria-disabled="true"' : ''; ?>><?php esc_html_e("Copy", 'booking-package'); ?></button>
											</div>
											<span class="bp-ai-copy-feedback" aria-live="polite"></span>
										</div>

										<div class="bp-ai-subcard bp-ai-basic-tool" id="bp_ai_basic_tool">
											<div class="bp-ai-subcard-header">
												<h4 class="bp-ai-mini-title"><?php esc_html_e("Basic Authorization Header Generator", 'booking-package'); ?></h4>
												<span class="bp-ai-badge bp-ai-badge-success"><?php esc_html_e("Runs in your browser only", 'booking-package'); ?></span>
											</div>
											<p class="bp-ai-subcard-desc"><?php esc_html_e("Enter your WordPress username and an Application Password to generate the Authorization header value (Basic + Base64 of username:application_password).", 'booking-package'); ?></p>
											<div class="bp-ai-field-group">
												<label class="bp-ai-field-label" for="bp_ai_basic_username"><?php esc_html_e("WordPress Username", 'booking-package'); ?></label>
												<input id="bp_ai_basic_username" type="text" class="bp-ai-copy-input" autocomplete="off" autocapitalize="off" spellcheck="false" value="<?php echo esc_attr($aiAgentCurrentUserLogin); ?>">
											</div>
											<div class="bp-ai-field-group">
												<label class="bp-ai-field-label" for="bp_ai_basic_password"><?php esc_html_e("Application Password", 'booking-package'); ?></label>
												<div class="bp-ai-copy-row bp-ai-basic-row">
													<input id="bp_ai_basic_password" type="password" class="bp-ai-copy-input" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="xxxx xxxx xxxx xxxx xxxx xxxx" value="">
													<button type="button" id="bp_ai_basic_toggle" class="button button-secondary bp-ai-copy-btn" data-show-label="<?php esc_attr_e("Show", 'booking-package'); ?>" data-hide-label="<?php esc_attr_e("Hide", 'booking-package'); ?>" aria-controls="bp_ai_basic_password"><?php esc_html_e("Show", 'booking-package'); ?></button>
												</div>
											</div>
											<div class="bp-ai-field-group">
												<label class="bp-ai-field-label" for="bp_ai_basic_output"><?php esc_html_e("Authorization Header Value", 'booking-package'); ?></label>
												<div class="bp-ai-copy-row bp-ai-basic-row">
													<input id="bp_ai_basic_output" type="text" readonly class="bp-ai-copy-input" autocomplete="off" value="">
													<button type="button" class="button button-secondary bp-ai-copy-btn" data-copy-target="bp_ai_basic_output"><?php esc_html_e("Copy", 'booking-package'); ?></button>
													<button type="button" id="bp_ai_basic_clear" class="button button-secondary bp-ai-clear-btn"><?php esc_html_e("Clear", 'booking-package'); ?></button>
												</div>
												<span class="bp-ai-copy-feedback" aria-live="polite"></span>
											</div>
											<p class="description bp-ai-basic-note"><?php esc_html_e("Privacy: encoding happens entirely in your browser memory. The username, password, and generated value are never sent to the server, saved to the database or browser storage, or written to the console.", 'booking-package'); ?></p>
										</div>

										<div class="bp-ai-subcard bp-ai-claude-guide">
											<div class="bp-ai-subcard-header">
												<h4 class="bp-ai-mini-title"><?php esc_html_e("Connect Claude (Web / Desktop) with a Custom Connector", 'booking-package'); ?></h4>
											</div>
											<ol class="bp-ai-ordered-list">
												<li><?php esc_html_e("Add a custom connector in Claude (Web or Desktop).", 'booking-package'); ?></li>
												<li><strong><?php esc_html_e("Server URL:", 'booking-package'); ?></strong> <?php esc_html_e("paste the WordPress MCP Server URL shown above.", 'booking-package'); ?></li>
												<li><strong><?php esc_html_e("Sign-in method:", 'booking-package'); ?></strong> <code>API Key</code></li>
												<li><strong><?php esc_html_e("Send as:", 'booking-package'); ?></strong> <code>Authorization (no prefix)</code></li>
												<li><strong><?php esc_html_e("API Key:", 'booking-package'); ?></strong> <?php esc_html_e("paste the generated value, including the leading \"Basic \" and the space (for example: Basic dXNlcjpwYXNz).", 'booking-package'); ?></li>
											</ol>
											<div class="bp-ai-alert bp-ai-alert-warning">
												<div class="bp-ai-alert-content">
													<strong><?php esc_html_e("Choose \"Authorization (no prefix)\"", 'booking-package'); ?></strong>
													<p><?php esc_html_e("If \"Send as\" is left on the default (such as Bearer), the connection fails with a 401 error. Select the option without a prefix. Labels in Claude may change after Claude updates.", 'booking-package'); ?></p>
												</div>
											</div>
										</div>

										<div class="bp-ai-mcp-steps">
											<h4 class="bp-ai-mini-title"><?php esc_html_e("Connect with a WordPress Application Password", 'booking-package'); ?></h4>
											<div class="bp-ai-alert bp-ai-alert-info">
												<div class="bp-ai-alert-content">
													<strong><?php esc_html_e("No Server-Level Basic Auth Needed", 'booking-package'); ?></strong>
													<p><?php esc_html_e("You do NOT need to configure server-wide Basic Authentication or edit .htaccess. Just create a dedicated Application Password in WordPress under Users > Profile (separate from your normal login password, and removable or regenerable at any time).", 'booking-package'); ?></p>
												</div>
											</div>
											<ol class="bp-ai-ordered-list">
												<li>
													<?php esc_html_e("Open your WordPress Profile page to generate an Application Password:", 'booking-package'); ?>
													<a href="<?php echo esc_url($aiAgentAppPassUrl); ?>"><?php echo esc_html($aiAgentLabels['appPasswordsPath']); ?></a>
												</li>
												<li><?php esc_html_e("Encode username:application_password with Base64 and pass it in the Authorization header.", 'booking-package'); ?></li>
												<li><?php esc_html_e("Register the URL above as an HTTP / Streamable MCP server in your client settings:", 'booking-package'); ?></li>
											</ol>
											<div class="bp-ai-code-wrap bp-ai-prereq-lock-target<?php echo $aiAgentConnectBlockedMcp ? ' bp-ai-prompt-blocked' : ''; ?>" data-bp-ai-prereq-scope="connect_mcp" data-bp-ai-prereq-role="lock">
												<pre id="bp_ai_mcp_config_example" class="bp-ai-code-block"><?php echo esc_html($aiAgentMcpSnippet); ?></pre>
												<button type="button" class="button button-secondary bp-ai-copy-btn bp-ai-copy-btn-sm" data-copy-target="bp_ai_mcp_config_example"<?php echo $aiAgentConnectBlockedMcp ? ' disabled aria-disabled="true"' : ''; ?>><?php esc_html_e("Copy Example", 'booking-package'); ?></button>
												<span class="bp-ai-copy-feedback" aria-live="polite"></span>
											</div>
											<p class="description"><?php
												echo esc_html(sprintf(
													/* translators: %s: REST API / OpenAPI tab short label */
													__('Tip: If your MCP client only supports OAuth or no authentication, use the single OpenAPI URL (/agent/openapi.json) in the "%s" tab instead.', 'booking-package'),
													$aiAgentLabels['tabRestShort']
												));
											?></p>
										</div>
									</div>

									<!-- Tab Panel 3: Browser AI (WebMCP) -->
									<div id="bp_ai_panel_webmcp" class="bp-ai-tab-panel" role="tabpanel" aria-labelledby="bp_ai_tab_webmcp" hidden>
										<div class="bp-ai-panel-top">
											<span class="bp-ai-badge bp-ai-badge-success"><?php esc_html_e("Automatic | No URL Setup Needed", 'booking-package'); ?></span>
											<p class="bp-ai-panel-lead"><?php esc_html_e("For WebMCP-capable browsers and browser-control AI assistants (such as Claude in Chrome). Visitors can check open dates/time slots and create new bookings directly on your public booking page with no extra URL or password setup.", 'booking-package'); ?></p>
										</div>

										<div class="bp-ai-alert bp-ai-alert-warning bp-ai-prompt-prereq-alert" role="alert" data-bp-ai-prereq-scope="connect_webmcp" data-bp-ai-prereq-role="alert"<?php echo !$aiAgentConnectBlockedWebMcp ? ' hidden' : ''; ?>>
											<div class="bp-ai-alert-content">
												<strong><?php echo esc_html($aiAgentConnectPrereqHeading); ?></strong>
												<ul class="bp-ai-warning-list">
													<?php foreach ($aiAgentMissingConnectWebMcp as $missingItem) : ?>
													<li><?php echo esc_html($missingItem['text']); ?></li>
													<?php endforeach; ?>
												</ul>
											</div>
										</div>

										<ul class="bp-ai-checklist">
											<li><?php
												echo esc_html(sprintf(
													/* translators: 1: Enable AI Agent Integration label, 2: Public Read Access label, 3: Enable WebMCP label, 4: Public Booking Creation label */
													__('Turn on "%1$s", "%2$s", and "%3$s" (plus optionally "%4$s") in Step 1.', 'booking-package'),
													$aiAgentLabels['enableAiAgent'],
													$aiAgentLabels['publicRead'],
													$aiAgentLabels['enableWebMcp'],
													$aiAgentLabels['publicBooking']
												));
											?></li>
											<li><?php
												echo esc_html(sprintf(
													/* translators: %s: AI Agent Access Mode label */
													__('Ensure at least one calendar is Open and has its "%s" enabled.', 'booking-package'),
													$aiAgentLabels['accessMode']
												));
											?></li>
											<li>
												<?php
												echo sprintf(
													/* translators: 1: Link to Chrome Origin Trials, 2: Chrome Origin Trial Token (WebMCP) setting label */
													esc_html__('To enable WebMCP in standard Chrome 149+ browsers and cloud Chrome assistants (such as ChatGPT), obtain a WebMCP token at %1$s and paste it into "%2$s" in Step 1.', 'booking-package'),
													'<a href="' . esc_url('https://developer.chrome.com/origintrials/') . '" target="_blank" rel="noopener noreferrer">' . esc_html('Chrome Origin Trials') . '</a>',
													esc_html($aiAgentLabels['originTrialToken'])
												);
												?>
											</li>
											<li><?php
												echo esc_html(sprintf(
													/* translators: 1: Public Read Access setting label, 2: Enable WebMCP setting label */
													__('When "%1$s" and "%2$s" are turned on, Booking Package automatically exposes discovery metadata (/agent/openapi.json) and registers WebMCP tools on front-end booking pages so WebMCP browsers and tools like Claude in Chrome can check availability and complete new public bookings.', 'booking-package'),
													$aiAgentLabels['publicRead'],
													$aiAgentLabels['enableWebMcp']
												));
											?></li>
										</ul>
									</div>
								</section>

								<!-- Step 3: Ready-to-Use Prompt Templates -->
								<section class="bp-ai-step" aria-labelledby="bp_ai_step_3_title">
									<div class="bp-ai-step-header">
										<span class="bp-ai-step-badge"><?php esc_html_e("Step 3", 'booking-package'); ?></span>
										<h3 id="bp_ai_step_3_title" class="bp-ai-step-title"><?php esc_html_e("Ready-to-Use Prompt Templates", 'booking-package'); ?></h3>
									</div>
									<p class="bp-ai-step-desc"><?php esc_html_e("Your site name and Unified AI Agent OpenAPI URL are pre-filled below. Copy a prompt and paste it directly into your AI assistant.", 'booking-package'); ?></p>

									<h4 class="bp-ai-subsection-title"><?php esc_html_e("For Administrators & Testing", 'booking-package'); ?></h4>
									<div class="bp-ai-prompt-tabs-wrap">
										<div class="bp-ai-tabs" role="tablist" aria-label="<?php esc_attr_e('Administrator Prompt Templates', 'booking-package'); ?>">
											<button type="button" id="bp_ai_prompt_tab_availability" class="bp-ai-tab-btn is-active" role="tab" aria-selected="true" aria-controls="bp_ai_prompt_panel_availability" data-ai-tab="prompt-availability">
												<?php echo esc_html($aiAgentLabels['promptTabAvailability']); ?>
											</button>
											<button type="button" id="bp_ai_prompt_tab_test_booking" class="bp-ai-tab-btn" role="tab" aria-selected="false" aria-controls="bp_ai_prompt_panel_test_booking" data-ai-tab="prompt-test-booking">
												<?php echo esc_html($aiAgentLabels['promptTabTestBooking']); ?>
											</button>
											<button type="button" id="bp_ai_prompt_tab_admin_list" class="bp-ai-tab-btn" role="tab" aria-selected="false" aria-controls="bp_ai_prompt_panel_admin_list" data-ai-tab="prompt-admin-list">
												<?php echo esc_html($aiAgentLabels['promptTabAdminList']); ?>
											</button>
										</div>

										<!-- Prompt Tab Panel 1: Check Availability -->
										<div id="bp_ai_prompt_panel_availability" class="bp-ai-tab-panel is-active" role="tabpanel" aria-labelledby="bp_ai_prompt_tab_availability">
											<div class="bp-ai-prompt-card-header">
												<span class="bp-ai-prompt-card-title"><?php echo esc_html($aiAgentLabels['promptTabAvailability']); ?></span>
												<span class="bp-ai-badge bp-ai-badge-success"><?php esc_html_e("Public | Standard Chat OK", 'booking-package'); ?></span>
											</div>
											<p class="bp-ai-prompt-card-desc"><?php esc_html_e("Works in standard ChatGPT chat (GET) or any AI tool to check calendars, plans, and open time slots without signing in.", 'booking-package'); ?></p>
											<div class="bp-ai-alert bp-ai-alert-warning bp-ai-prompt-prereq-alert" role="alert" data-bp-ai-prereq-scope="prompt_public" data-bp-ai-prereq-role="alert"<?php echo !$aiAgentPromptBlockedPublic ? ' hidden' : ''; ?>>
												<div class="bp-ai-alert-content">
													<strong><?php echo esc_html($aiAgentPromptPrereqHeading); ?></strong>
													<ul class="bp-ai-warning-list">
														<?php foreach ($aiAgentMissingPublic as $missingItem) : ?>
														<li><?php echo esc_html($missingItem['text']); ?></li>
														<?php endforeach; ?>
													</ul>
												</div>
											</div>
											<div class="bp-ai-prompt-body bp-ai-prereq-lock-target<?php echo $aiAgentPromptBlockedPublic ? ' bp-ai-prompt-blocked' : ''; ?>" data-bp-ai-prereq-scope="prompt_public" data-bp-ai-prereq-role="lock">
												<textarea id="bp_ai_prompt_availability" class="bp-ai-prompt-box" rows="6" readonly<?php echo $aiAgentPromptBlockedPublic ? ' disabled aria-disabled="true"' : ''; ?>><?php echo esc_textarea($aiAgentPromptAvailability); ?></textarea>
												<div class="bp-ai-prompt-actions">
													<button type="button" class="button button-secondary bp-ai-copy-btn" data-copy-target="bp_ai_prompt_availability"<?php echo $aiAgentPromptBlockedPublic ? ' disabled aria-disabled="true"' : ''; ?>><?php esc_html_e("Copy Prompt", 'booking-package'); ?></button>
													<span class="bp-ai-copy-feedback" aria-live="polite"></span>
												</div>
											</div>
										</div>

										<!-- Prompt Tab Panel 2: Run a Test Booking -->
										<div id="bp_ai_prompt_panel_test_booking" class="bp-ai-tab-panel" role="tabpanel" aria-labelledby="bp_ai_prompt_tab_test_booking" hidden>
											<div class="bp-ai-prompt-card-header">
												<span class="bp-ai-prompt-card-title"><?php echo esc_html($aiAgentLabels['promptTabTestBooking']); ?></span>
												<span class="bp-ai-badge bp-ai-badge-info"><?php esc_html_e("MCP Client", 'booking-package'); ?></span>
											</div>
											<p class="bp-ai-prompt-card-desc"><?php esc_html_e("For an MCP client connected to this site. Verifies option discovery without auto-selecting choices, quote preparation, and human-confirmed booking.", 'booking-package'); ?></p>
											<div class="bp-ai-alert bp-ai-alert-warning bp-ai-prompt-prereq-alert" role="alert" data-bp-ai-prereq-scope="prompt_test_booking" data-bp-ai-prereq-role="alert"<?php echo !$aiAgentPromptBlockedTestBooking ? ' hidden' : ''; ?>>
												<div class="bp-ai-alert-content">
													<strong><?php echo esc_html($aiAgentPromptPrereqHeading); ?></strong>
													<ul class="bp-ai-warning-list">
														<?php foreach ($aiAgentMissingTestBooking as $missingItem) : ?>
														<li>
															<?php if ($missingItem['type'] === 'mcp_adapter') : ?>
																<?php echo $aiAgentMcpAdapterInstallHtml; ?>
															<?php else : ?>
																<?php echo esc_html($missingItem['text']); ?>
															<?php endif; ?>
														</li>
														<?php endforeach; ?>
													</ul>
												</div>
											</div>
											<div class="bp-ai-prompt-body bp-ai-prereq-lock-target<?php echo $aiAgentPromptBlockedTestBooking ? ' bp-ai-prompt-blocked' : ''; ?>" data-bp-ai-prereq-scope="prompt_test_booking" data-bp-ai-prereq-role="lock">
												<textarea id="bp_ai_prompt_test_booking" class="bp-ai-prompt-box" rows="6" readonly<?php echo $aiAgentPromptBlockedTestBooking ? ' disabled aria-disabled="true"' : ''; ?>><?php echo esc_textarea($aiAgentPromptTestBooking); ?></textarea>
												<div class="bp-ai-prompt-actions">
													<button type="button" class="button button-secondary bp-ai-copy-btn" data-copy-target="bp_ai_prompt_test_booking"<?php echo $aiAgentPromptBlockedTestBooking ? ' disabled aria-disabled="true"' : ''; ?>><?php esc_html_e("Copy Prompt", 'booking-package'); ?></button>
													<span class="bp-ai-copy-feedback" aria-live="polite"></span>
												</div>
											</div>
										</div>

										<!-- Prompt Tab Panel 3: Inspect Reservations -->
										<div id="bp_ai_prompt_panel_admin_list" class="bp-ai-tab-panel" role="tabpanel" aria-labelledby="bp_ai_prompt_tab_admin_list" hidden>
											<div class="bp-ai-prompt-card-header">
												<span class="bp-ai-prompt-card-title"><?php echo esc_html($aiAgentLabels['promptTabAdminList']); ?></span>
												<span class="bp-ai-badge bp-ai-badge-info"><?php esc_html_e("Admin | MCP", 'booking-package'); ?></span>
											</div>
											<p class="bp-ai-prompt-card-desc"><?php esc_html_e("Connect an MCP client (Claude, Antigravity, Codex) with your WordPress Application Password to inspect booked reservations with booking-package/list-bookings and perform admin management tasks (status updates, cancellations, or schedule changes).", 'booking-package'); ?></p>
											<div class="bp-ai-alert bp-ai-alert-warning bp-ai-prompt-prereq-alert" role="alert" data-bp-ai-prereq-scope="prompt_admin_list" data-bp-ai-prereq-role="alert"<?php echo !$aiAgentPromptBlockedAdminList ? ' hidden' : ''; ?>>
												<div class="bp-ai-alert-content">
													<strong><?php echo esc_html($aiAgentPromptPrereqHeading); ?></strong>
													<ul class="bp-ai-warning-list">
														<?php foreach ($aiAgentMissingAdminList as $missingItem) : ?>
														<li>
															<?php if ($missingItem['type'] === 'mcp_adapter') : ?>
																<?php echo $aiAgentMcpAdapterInstallHtml; ?>
															<?php else : ?>
																<?php echo esc_html($missingItem['text']); ?>
															<?php endif; ?>
														</li>
														<?php endforeach; ?>
													</ul>
												</div>
											</div>
											<div class="bp-ai-prompt-body bp-ai-prereq-lock-target<?php echo $aiAgentPromptBlockedAdminList ? ' bp-ai-prompt-blocked' : ''; ?>" data-bp-ai-prereq-scope="prompt_admin_list" data-bp-ai-prereq-role="lock">
												<textarea id="bp_ai_prompt_admin_list" class="bp-ai-prompt-box" rows="6" readonly<?php echo $aiAgentPromptBlockedAdminList ? ' disabled aria-disabled="true"' : ''; ?>><?php echo esc_textarea($aiAgentPromptAdminList); ?></textarea>
												<div class="bp-ai-prompt-actions">
													<button type="button" class="button button-secondary bp-ai-copy-btn" data-copy-target="bp_ai_prompt_admin_list"<?php echo $aiAgentPromptBlockedAdminList ? ' disabled aria-disabled="true"' : ''; ?>><?php esc_html_e("Copy Prompt", 'booking-package'); ?></button>
													<span class="bp-ai-copy-feedback" aria-live="polite"></span>
												</div>
											</div>
										</div>
									</div>

									<div class="bp-ai-enduser-card">
										<div class="bp-ai-prompt-card-header">
											<h4 class="bp-ai-subsection-title"><?php esc_html_e("For Your Website Visitors (End-User Guidance Template)", 'booking-package'); ?></h4>
											<span class="bp-ai-badge bp-ai-badge-info"><?php esc_html_e("Share on Booking Page / FAQ", 'booking-package'); ?></span>
										</div>
										<p class="bp-ai-prompt-card-desc"><?php esc_html_e("Website visitors cannot see this WordPress admin screen. Paste the message below onto your booking page or FAQ so visitors can check availability and plans in a web-browsing-enabled AI chat, then complete the booking on your booking page (or through a WebMCP-capable browser / Claude in Chrome).", 'booking-package'); ?></p>
										<div class="bp-ai-alert bp-ai-alert-warning bp-ai-prompt-prereq-alert" role="alert" data-bp-ai-prereq-scope="prompt_end_user" data-bp-ai-prereq-role="alert"<?php echo !$aiAgentPromptBlockedPublic ? ' hidden' : ''; ?>>
											<div class="bp-ai-alert-content">
												<strong><?php echo esc_html($aiAgentPromptPrereqHeading); ?></strong>
												<ul class="bp-ai-warning-list">
													<?php foreach ($aiAgentMissingPublic as $missingItem) : ?>
													<li><?php echo esc_html($missingItem['text']); ?></li>
													<?php endforeach; ?>
												</ul>
											</div>
										</div>
										<div class="bp-ai-prompt-body bp-ai-prereq-lock-target<?php echo $aiAgentPromptBlockedPublic ? ' bp-ai-prompt-blocked' : ''; ?>" data-bp-ai-prereq-scope="prompt_end_user" data-bp-ai-prereq-role="lock">
											<textarea id="bp_ai_prompt_end_user" class="bp-ai-prompt-box bp-ai-prompt-box-lg" rows="6" readonly<?php echo $aiAgentPromptBlockedPublic ? ' disabled aria-disabled="true"' : ''; ?>><?php echo esc_textarea($aiAgentPromptEndUser); ?></textarea>
											<div class="bp-ai-prompt-actions">
												<button type="button" class="button button-primary bp-ai-copy-btn" data-copy-target="bp_ai_prompt_end_user"<?php echo $aiAgentPromptBlockedPublic ? ' disabled aria-disabled="true"' : ''; ?>><?php esc_html_e("Copy Visitor Guide", 'booking-package'); ?></button>
												<span class="bp-ai-copy-feedback" aria-live="polite"></span>
											</div>
										</div>
										<p class="description bp-ai-calendar-footnote"><?php esc_html_e("If you have multiple booking pages, replace the Booking page URL above with the specific page containing your [booking_package] shortcode.", 'booking-package'); ?></p>
									</div>
								</section>

								<!-- Developer & Environment Details (Always Visible) -->
								<section id="bp_ai_agent_dev_details" class="bp-ai-details bp-ai-dev-details<?php echo $aiAgentHasHealthWarning ? ' has-warning' : ''; ?>">
									<div class="bp-ai-dev-details-header">
										<span class="bp-ai-details-title"><?php esc_html_e("Developer & Environment Details", 'booking-package'); ?></span>
										<?php if ($aiAgentHasHealthWarning) : ?>
										<span class="bp-ai-badge bp-ai-badge-error"><?php esc_html_e("Action Needed", 'booking-package'); ?></span>
										<?php elseif (!$aiAgentHealth['mcpAdapterDetected']) : ?>
										<span class="bp-ai-badge bp-ai-badge-info"><?php esc_html_e("REST Ready | MCP Adapter Optional", 'booking-package'); ?></span>
										<?php else : ?>
										<span class="bp-ai-badge bp-ai-badge-success"><?php esc_html_e("All Checks Passed", 'booking-package'); ?></span>
										<?php endif; ?>
									</div>
									<div class="bp-ai-details-body">
										<?php if ($aiAgentHasHealthWarning) : ?>
										<div id="bp_ai_agent_health_warning" class="bp-ai-alert bp-ai-alert-error" role="alert">
											<div class="bp-ai-alert-content">
												<strong><?php esc_html_e("Environment Warning Detected", 'booking-package'); ?></strong>
												<ul class="bp-ai-warning-list">
													<?php if (!$aiAgentHealth['httpsEnabled']) : ?>
													<li><?php esc_html_e("HTTPS is disabled. External AI clients and WordPress Application Passwords require HTTPS.", 'booking-package'); ?></li>
													<?php endif; ?>
													<?php if (!$aiAgentHealth['abilitiesApi']) : ?>
													<li><?php esc_html_e("WordPress Abilities API was not detected. MCP abilities require WordPress Abilities API support (public REST endpoints remain available).", 'booking-package'); ?></li>
													<?php endif; ?>
												</ul>
											</div>
										</div>
										<?php endif; ?>

										<table class="form-table bp-ai-agent-health-table">
											<tr valign="top">
												<th scope="row"><?php esc_html_e("WordPress Version", 'booking-package'); ?></th>
												<td><?php echo esc_html($aiAgentHealth['wordpressVersion']); ?></td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php esc_html_e("Abilities API", 'booking-package'); ?></th>
												<td>
													<span class="bp-ai-badge <?php echo $aiAgentHealth['abilitiesApi'] ? 'bp-ai-badge-success' : 'bp-ai-badge-error'; ?>">
														<?php echo $aiAgentHealth['abilitiesApi'] ? esc_html__("Available", 'booking-package') : esc_html__("Not available", 'booking-package'); ?>
													</span>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php esc_html_e("Official MCP Adapter", 'booking-package'); ?></th>
												<td>
													<span class="bp-ai-badge <?php echo $aiAgentHealth['mcpAdapterDetected'] ? 'bp-ai-badge-success' : 'bp-ai-badge-muted'; ?>">
														<?php echo $aiAgentHealth['mcpAdapterDetected'] ? esc_html__("Detected", 'booking-package') : esc_html__("Not detected", 'booking-package'); ?>
													</span>
													<?php if (!$aiAgentHealth['mcpAdapterDetected']) : ?>
													<p class="description">
														<?php echo $aiAgentMcpAdapterInstallHtml; ?>
													</p>
													<?php endif; ?>
												</td>
											</tr>
											<tr valign="top">
												<th scope="row"><?php esc_html_e("HTTPS Status", 'booking-package'); ?></th>
												<td>
													<span class="bp-ai-badge <?php echo $aiAgentHealth['httpsEnabled'] ? 'bp-ai-badge-success' : 'bp-ai-badge-error'; ?>">
														<?php echo $aiAgentHealth['httpsEnabled'] ? esc_html__("Enabled (HTTPS)", 'booking-package') : esc_html__("Disabled (HTTP)", 'booking-package'); ?>
													</span>
												</td>
											</tr>
										</table>
										<p class="description bp-ai-agent-hosting-note"><?php echo esc_html__('If external AI clients cannot connect, check your hosting provider\'s overseas IP restrictions, WAF, or REST API security settings.', 'booking-package'); ?></p>
									</div>
								</section>
<?php endif; ?>
							</div>
<?php endif; ?>
							
						</div>
					</div>
					
					
					<div id="editPanel" class="edit_modal hidden_panel">
						<button type="button" id="media_modal_close" class="media_modal_close">
							<span class="">
								<span class="material-icons">close</span>
							</span>
						</button>
						<div class="edit_modal_content">
							<div id="media_title" class="media_left_zero"><h1 id="edit_title"></h1></div>
							<div id="media_router" class="media_left_zero">
								<div class="table_row">
									
								</div>
							</div>
							<div id="media_frame_content" class="media_left_zero content_top_48">
								
							</div>
							<div id="frame_toolbar" class="media_frame_toolbar media_left_zero">
								<div class="media_toolbar">
									<div class="media_toolbar_primary">
										<button id="mail_message_save_button" type="button" class="button media-button button-primary button-large media-button-insert"><?php _e("Save", 'booking-package'); ?></button>
									</div>
								</div>
							</div>
							
						</div>
						
					</div>
					
					<div id="blockPanel" class="edit_modal_backdrop hidden_panel"></div>
					
					<div id="dialogPanel" class="hidden_panel">
						<div class="blockPanel"></div>
						<div class="confirmPanel">
							<div class="subject"><?php _e("Title", 'booking-package'); ?></div>
							<div class="body"><?php _e("Message", 'booking-package'); ?></div>
							<div class="buttonPanel">
								<button id="dialogButtonYes" type="button" class="yesButton button button-primary"><?php _e("Yes", 'booking-package'); ?></button>
								<button id="dialogButtonNo" type="button" class="noButton button button-primary"><?php _e("No", 'booking-package'); ?></button>
							</div>
						</div>
					</div>
					
					<div id="google_calendar_api" class="hidden_panel">
						
						<div>
							
						</div>
						
					</div>
					<!--
					<div id="loadingPanel" class="loading_modal_backdrop hidden_panel"><img src="<?php print plugin_dir_url( __FILE__ ); ?>images/loading_0.gif"></div>
					-->
					<div id="loadingPanel" class="">
						<div class="loader">
							<svg viewBox="0 0 64 64" width="64" height="64">
								<circle id="spinner" cx="32" cy="32" r="28" fill="none"></circle>
							</svg>
						</div>
					</div>
					<select id="timezone_choice" class="hidden_panel">
						<?php
							echo wp_timezone_choice($this->getTimeZone());
						?>
					</select>
					
					<?php
						$this->upgradeButton(false);
					?>
					
				</div>
				
				
				
			<?php
			
			$load_end_time = microtime(true) - $load_start_time;
			echo '<!-- Load time: ' . $load_end_time . ' -->';
			
		}
		
		public function get_plugin_asset_version($relative_path) {
			
			$file_path = plugin_dir_path(__FILE__) . $relative_path;
			if (file_exists($file_path)) {
				
				return $this->plugin_version . '.' . filemtime($file_path);
				
			}
			
			return $this->plugin_version;
			
		}
		
		public function databaseUpdateErrors($path = '', $retry = true) {
			
			if (array_key_exists('updateDatabaseTable', $_POST) === true && intval($_POST['updateDatabaseTable']) === 1) {
				
				if (check_admin_referer($this->prefix . "_databaseUpdateErrors", 'booking_package_nonce') !== false) {
					
					$database = new booking_package_database($this->prefix, $this->db_version);
					$queries = $database->create();
					
				}
				
			}
			
			$queries = get_option('_' . $this->prefix . 'databaseUpdateErrors', null);
			if (is_null($queries)) {
				
				$queries = array('tables' => array(), 'columns' => array(), 'indexes' => array());
				
			} else {
				
				$queries = json_decode($queries, true);
				if (!is_array($queries)) {
					$queries = array('tables' => array(), 'columns' => array(), 'indexes' => array());
				}
				
			}
			
			$hasTableErrors = !empty($queries['tables']) && is_array($queries['tables']);
			$hasColumnErrors = !empty($queries['columns']) && is_array($queries['columns']);
			$hasIndexErrors = !empty($queries['indexes']) && is_array($queries['indexes']);
			if ($hasTableErrors || $hasColumnErrors || $hasIndexErrors) {
				
				print '<div id="booking_package_databaseUpdateErrors">';
				print '<div class="title">Table updates in the database have failed</div>';
				print '<p>Please execute the following queries using a database client tool such as phpMyAdmin:</p>';
				print '<div class="queries">';
				if ($hasTableErrors) {
					foreach ((array) $queries['tables'] as $key => $value) {
						
						print '<code id="tables_' . esc_attr( $key ) . '" class="query">' . esc_html( $value ) . '</code><span id="copy_tables_' . esc_attr( $key )  . '" title="Copy" class="material-icons copy_icon">content_copy</span>';
						
					}
				}
				
				if ($hasColumnErrors) {
					foreach ((array) $queries['columns'] as $key => $value) {
						
						print '<code id="columns_' . esc_attr( $key )  . '" class="query">' . esc_html( $value ) . '</code><span id="copy_columns_' . esc_attr( $key )  . '" title="Copy" class="material-icons copy_icon">content_copy</span>';
						
					}
				}

				if ($hasIndexErrors) {
					foreach ((array) $queries['indexes'] as $key => $value) {
						
						print '<code id="indexes_' . esc_attr( $key )  . '" class="query">' . esc_html( $value ) . '</code><span id="copy_indexes_' . esc_attr( $key )  . '" title="Copy" class="material-icons copy_icon">content_copy</span>';
						
					}
				}
				
				print '</div>';
				if ($retry === true) {
					
					$admin_url = admin_url() . 'admin.php?' . $path;
					print '<form method="POST" action="' . $admin_url . '">';
					print '<input type="hidden" name="updateDatabaseTable" value="1" >';
					wp_nonce_field($this->prefix . "_databaseUpdateErrors", 'booking_package_nonce');
					print '<input type="submit" value="' . __('Retry', 'booking-package') . '" class="media-button button-primary button-large media-button-insert deleteButton">';
					print '</form>';
					
				}
				
				print '<p> Last Update: ' . esc_html( $queries['lastUpdate'] ) . '</p>';
				print '</div>';
				
			}
			
		}
		
		public function update_data($key, $value) {
			
			if (get_option($key) === false) {
							
				add_option($key, $value);
					
			} else {
				
				update_option($key, $value);
				
			}
			
		}
		
		public function wp_ajax_booking_package_for_public($request = null) {
			
			#error_log('REST API Params: ' . print_r($request->get_params(), true));
			if ($request instanceof WP_REST_Request) {
				
				$params = $request->get_params();
				foreach ($params as $key => $value) {
					
					if (!isset($_POST[$key])) {
						
						$_POST[$key] = $value;
						
					}
					
				}
				
			}
			
			$mode  = isset($_POST['mode']) ? sanitize_text_field(wp_unslash($_POST['mode'])) : '';
			$nonce = isset($_POST['booking_package_nonce']) ? sanitize_text_field(wp_unslash($_POST['booking_package_nonce'])) : '';
			
			$verify_nonce = false;
			$action_name  = $this->action_public . '_ajax';
			#var_dump($action_name);
			switch ($this->ajaxNonceFunction) {
				case 'check_ajax_referer':
					$verify_nonce = check_ajax_referer($action_name, 'booking_package_nonce', false);
					break;
				case 'wp_verify_nonce':
					$verify_nonce = wp_verify_nonce($nonce, $action_name);
					break;
				case 'custom_nonce_validation':
					if ($this->nonce->verify($nonce, $action_name)) {
						$verify_nonce = 1;
					}
					break;
			}
			
			if ($verify_nonce === 1 || $verify_nonce === 2 || $verify_nonce === true) {
				
				$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
				
				date_default_timezone_set($this->getTimeZone());
				if (isset($_POST['accountKey'])) {
					$account_key = sanitize_text_field(wp_unslash($_POST['accountKey']));
					$calendarAccount = $schedule->getCalendarAccount($account_key);
						
					if (isset($calendarAccount['timezone']) && $calendarAccount['timezone'] !== 'none') {
						if (date_default_timezone_set($calendarAccount['timezone'])) {
							$this->timezone = $calendarAccount['timezone'];
						}
					}
				}
				
				$response = $schedule->requestAjaxFrontEnd($this->prefix, $mode);
				wp_send_json($response);
					
			} else {
				
				wp_send_json(array(
					'status'        => 'error',
					'mode'          => $mode,
					'message'       => __("The nonce has been invalidated. Please reload the page.", 'booking-package'),
					'received_nonce'=> $nonce,
					'verify_nonce'  => $verify_nonce
				), 403);
				
			}
			
		}
		
		public function wp_ajax_booking_package() {
			
			$_POST['mode'] = ( isset($_POST['mode']) && is_string($_POST['mode']) ) ? sanitize_text_field( esc_html($_POST['mode']) ) : '';
			if ($this->setting->verifyPermissionRules($_POST['mode']) === false) {
				
				print json_encode( array( 'status'  => 'error', 'message' => __('You do not have permission to access this page.', 'booking-package') ) );
				wp_die();
				
			}
			
			if (isset($_POST['nonce']) && check_ajax_referer($this->action_control . "_ajax", 'nonce')) {
				
				$response = $this->selectedMode();
				if ($this->getPhpVersion() <= 5.4) {
					
					print json_encode($response);
					
				} else {
					
					print json_encode($response, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
					
				}
				
			}
			
			wp_die();
			
		}
		
		
		
		public function selectedMode(){
			
			$mode = isset($_POST['mode']) ? sanitize_text_field($_POST['mode']) : '';
			$response = array('status' => 'error', 'mode' => $mode );
			$setting = $this->setting;
			if ($setting->verifyPermissionRules($mode) === false) {
				
				return array('status' => 'error', 'mode' => $mode, 'message' => __('You do not have permission to access this page.', 'booking-package') );
				wp_die();
				
			}
			
			$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
			date_default_timezone_set($this->getTimeZone());
        	if (isset($_POST['accountKey'])) {
        		
        		$calendarAccount = $schedule->getCalendarAccount($_POST['accountKey']);
        		if (isset($calendarAccount['timezone']) && $calendarAccount['timezone'] != 'none') {
        			
        			if (date_default_timezone_set($calendarAccount['timezone'])) {
        				
        				$this->timezone = $calendarAccount['timezone'];
        				
        			}
        			
        		}
        		
        	}
        	
        	if ($_POST['mode'] == 'getUsersBookedList') {
        		
        		$response = $schedule->getUsersBookedList($_POST['user_id'], $_POST['locale'], $_POST['offset'], false);
        		
        	}
			
			if ($_POST['mode'] == 'createUser') {
				
				$response = $schedule->createUser(1, null);
				
			}
			
			if ($_POST['mode'] == 'updateUser') {
				
				$response = $schedule->updateUser(1, null);
				
			}
			
			if ($_POST['mode'] == 'getMembers') {
				
				$response = $schedule->get_users($_POST['authority'] ,$_POST['offset'], $_POST['number']);
				
			}
			
			if ($_POST['mode'] == 'deleteUser') {
				
				$response = $schedule->deleteUser(1);
				
			}
			
			if ($_POST['mode'] == 'getRegularHolidays') {
				
				$startOfWeek = get_option('start_of_week', 0);
				$response = $schedule->getRegularHolidays($_POST['month'], $_POST['year'], $_POST['accountKey'], $startOfWeek, false);
				
			}
			
			if ($_POST['mode'] == 'updateRegularHolidays') {
				
				$response = $schedule->updateRegularHolidays();
				
			}
			
			if ($_POST['mode'] == 'setting') {
				
				$response = $setting->update($_POST);
				$response['status'] = 'success';
				
			}
			
			if ($_POST['mode'] == 'updateMemberSetting') {
				
				$response = $setting->updateMemberSetting();
				
			}
			
			$enablePublicAiAgent = (defined('BOOKING_PACKAGE_ENABLE_AI_AGENT') && BOOKING_PACKAGE_ENABLE_AI_AGENT === true);
			$enableAdminAiAgent = (defined('BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT') && BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT === true);
			if ($_POST['mode'] == 'updateAiAgentSetting' && ($enablePublicAiAgent || $enableAdminAiAgent)) {
				
				$updatedSettings = array();
				$adminCloudStatus = null;
				if ($enableAdminAiAgent && ($this->aiAgent instanceof booking_package_AiAgent)) {
					$adminCloudResult = $this->aiAgent->saveAdminAiSettings($_POST);
					if (isset($adminCloudResult['settings']) && is_array($adminCloudResult['settings'])) {
						$updatedSettings = array_merge($updatedSettings, $adminCloudResult['settings']);
					}
					if (isset($adminCloudResult['cloudStatus']) && is_array($adminCloudResult['cloudStatus'])) {
						$adminCloudStatus = $adminCloudResult['cloudStatus'];
					}
				}
				if ($enablePublicAiAgent) {
					$boolOptionKeys = array(
						'ai_agent_enabled',
						'ai_agent_public_read',
						'ai_agent_admin_read',
						'ai_agent_admin_include_pii',
						'ai_agent_public_booking',
						'ai_agent_member_self_service',
						'ai_agent_admin_booking_write',
						'ai_agent_admin_settings_write',
						'ai_agent_webmcp_enabled',
						'ai_agent_anonymize_ip',
						'ai_agent_log_readonly',
						'ai_agent_accept_agent_payment_tokens',
					);
					foreach ($boolOptionKeys as $optKey) {
						if (array_key_exists($optKey, $_POST)) {
							$val = (intval($_POST[$optKey]) === 1) ? 1 : 0;
							update_option($this->prefix . $optKey, $val);
							if ($optKey === 'ai_agent_admin_settings_write') {
								update_option($this->prefix . 'ai_agent_admin_schedule_write', $val);
							}
							$updatedSettings[$optKey] = $val;
						}
					}
					if (array_key_exists('ai_agent_log_retention_days', $_POST)) {
						$allowedRetentionDays = array(7, 14, 30, 60, 90, 180, 365);
						$retentionDays = intval($_POST['ai_agent_log_retention_days']);
						if (!in_array($retentionDays, $allowedRetentionDays, true)) {
							$retentionDays = 90;
						}
						update_option($this->prefix . 'ai_agent_log_retention_days', $retentionDays);
						$updatedSettings['ai_agent_log_retention_days'] = $retentionDays;
					}
					if (array_key_exists('ai_agent_webmcp_origin_trial_token', $_POST)) {
						$rawOriginTrialToken = is_string($_POST['ai_agent_webmcp_origin_trial_token'])
							? wp_unslash($_POST['ai_agent_webmcp_origin_trial_token'])
							: '';
						$sanitizedOriginTrialToken = booking_package_AiAgent::sanitizeOriginTrialToken($rawOriginTrialToken);
						update_option($this->prefix . 'ai_agent_webmcp_origin_trial_token', $sanitizedOriginTrialToken);
						$updatedSettings['ai_agent_webmcp_origin_trial_token'] = $sanitizedOriginTrialToken;
					}
				}
				$response = array(
					'status'   => 'success',
					'settings' => $updatedSettings,
				);
				if ($adminCloudStatus !== null) {
					$response['cloudStatus'] = $adminCloudStatus;
				}
				
			}
			
			if ($_POST['mode'] == 'refreshToken') {
				
				if (isset($_POST['accountKey'])) {
					
					$response = $schedule->refreshIcalToken($_POST['accountKey']);
					
				} else {
					
					$response = $setting->refreshToken($_POST['key']);
					
				}
				
			}
			
			if ($_POST['mode'] == 'getIcalToken') {
				
				$response = $schedule->getIcalToken($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateIcalToken') {
				
				$response = $schedule->updateIcalToken($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'getCourseList') {
				
				$response = $setting->getCourseList($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == $this->prefix.'addCourse') {
				
				$response = $setting->addCourse($_POST);
				
			}
			
			if ($_POST['mode'] == $this->prefix.'updateCourse') {
				
				$response = $setting->updateCourse($_POST);
				
			}
			
			if ($_POST['mode'] == 'getCouponsList') {
				
				$response = $setting->getCouponsList($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'addCoupons') {
				
				$response = $setting->addCoupons($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'deleteCouponsItem') {
				
				$response = $setting->deleteCouponsItem($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateCoupons') {
				
				$response = $setting->updateCoupons($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'getStaffList') {
				
				$response = $setting->getStaffList($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'addStaff') {
				
				$response = $setting->addStaff($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateStaff') {
				
				$response = $setting->updateStaff($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'deleteStaffItem') {
				
				$response = $setting->deleteStaffItem($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'changeStaffRank') {
				
				$response = $setting->changeStaffRank($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'getGuestsList') {
				
				$response = $setting->getGuestsList($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateGuests') {
				
				$setting->setGuestForDayOfTheWeekRates($this->guestForDayOfTheWeekRates);
				$response = $setting->updateGuests($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'addGuests') {
				
				$response = $setting->addGuests($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'deleteGuestsItem') {
				
				$response = $setting->deleteGuestsItem($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'changeGuestsRank') {
				
				$response = $setting->changeGuestsRank($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'getOptionsForHotel') {
				
				$response = $setting->getOptionsForHotel($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'addOptionsForHotel') {
				
				$response = $setting->addOptionsForHotel($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateOptionsForHotel') {
				
				$response = $setting->updateOptionsForHotel($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'deleteOptionsForHotel') {
				
				$response = $setting->deleteOptionsForHotel($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'changeOptionsForHotelRank') {
				
				$response = $setting->changeOptionsForHotelRank($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'copyCourse') {
				
				$response = $setting->copyCourse($_POST);
				
			}
			
			if ($_POST['mode'] == 'deleteCourse') {
				
				$response = $setting->deleteCourse($_POST);
				
			}
			
			if ($_POST['mode'] == 'changeCourseRank') {
				
				$response = $setting->changeCourseRank($_POST);
				
			}
			
			if ($_POST['mode'] == 'addUserInput') {
				
				$response = $setting->updateUserInputFields($_POST['mode']);
				
			}
			
			if ($_POST['mode'] == 'editUserInput') {
				
				$response = $setting->updateUserInputFields($_POST['mode']);
				
			}
			
			if ($_POST['mode'] == 'deleteUserInput') {
				
				$response = $setting->updateUserInputFields($_POST['mode']);
				
			}
			
			if ($_POST['mode'] == 'changedOrderUserInput') {
				
				$response = $setting->updateUserInputFields($_POST['mode']);
				
			}
			
			if ($_POST['mode'] == 'getUserInputFields') {
				
				$response = $setting->getUserInputFields();
				
			}
			
			if ($_POST['mode'] == 'getForm') {
				
				$response = $setting->getForm($_POST['accountKey'], false);
				
			}
			
			if ($_POST['mode'] == 'addForm') {
				
				$response = $setting->addForm($_POST);
				
			}
			
			if ($_POST['mode'] == 'updateForm') {
				
				$response = $setting->updateForm($_POST);
				
			}
			
			if ($_POST['mode'] == 'deleteFormItem') {
				
				$response = $setting->deleteFormItem($_POST);
				
			}
			
			if ($_POST['mode'] == 'changeFormRank') {
				
				$response = $setting->changeFormRank($_POST);
				
			}
			
			if ($_POST['mode'] == 'updataEmailMessageForUser') {
				
				$response = $setting->updataEmailMessageForUser();
				
			}
			
			if ($_POST['mode'] == 'updataEmailMessageForCalendarAccount') {
				
				$response = $setting->updataEmailMessageForCalendarAccount();
				
			}
			
			if ($_POST['mode'] == 'getUpgradeSubscriptionDetails') {
				
				$plugin_headers = get_file_data(__FILE__, array('version' => 'Version', 'Page Name' => 'Page Name'));
				$response = $setting->getUpgradeSubscriptionDetails($plugin_headers);
				
			}
			
			if ($_POST['mode'] == 'getSubscriptionData') {
				
				$response = $setting->getSubscriptionData($_POST['type']);
				
			}
			
			if ($_POST['mode'] == 'deletePaidSubscription') {
				
				$response = $setting->deletePaidSubscription();
				
			}
			
			if ($_POST['mode'] == 'resetSubscription') {
				
				$response = $setting->resetSubscription();
				
			}
			
			if ($_POST['mode'] == 'getEmailForUser') {
				
				$response = $setting->getEmailForUser();
				
			}
			
			if ($_POST['mode'] == 'getEmailMessageList' && isset($_POST['accountKey'])) {
				
				$response = $setting->getEmailMessageList($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'getTemplateSchedule') {
				
				$response = $schedule->getTemplateSchedule($_POST['weekKey']);
				
			}
			
			if ($_POST['mode'] == 'getRangeOfSchedule') {
				
				$response = $schedule->getRangeOfSchedule($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateRangeOfSchedule') {
				
				$response = $schedule->updateRangeOfSchedule($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'getPublishedTimeSlots') {
				
				$response = $schedule->getPublishedTimeSlots();
				
			}
			
			if ($_POST['mode'] == 'deletePublishedSchedules') {
				
				$response = $schedule->deletePublishedSchedules(intval($_POST['accountKey']), $_POST['type']);
				
			}
			
			if ($_POST['mode'] == 'resetCustomizeLabels') {
				
				$calendarAccount = $schedule->getCalendarAccount($_POST['accountKey']);
				$schedule->resetCustomizeLabels($calendarAccount);
				$response = $schedule->getCalendarAccountListData();
				
			}
			
			if ($_POST['mode'] == 'updateCustomizeLabels') {
				
				$customizeLabels = json_decode(stripslashes($_POST['customizeLabels']), true);
				$calendarAccount = $schedule->getCalendarAccount($_POST['accountKey']);
				$schedule->updateCustomize($calendarAccount, 'customizeLabels', $customizeLabels);
				$response = $schedule->getCalendarAccountListData();
				
			}
			
			if ($_POST['mode'] == 'resetCustomizeButtons') {
				
				$calendarAccount = $schedule->getCalendarAccount($_POST['accountKey']);
				$schedule->resetCustomizeButtons($calendarAccount);
				$response = $schedule->getCalendarAccountListData();
				
			}
			
			if ($_POST['mode'] == 'updateCustomizeButtons') {
				
				$customizeButtons = json_decode(stripslashes($_POST['customizeButtons']), true);
				$calendarAccount = $schedule->getCalendarAccount($_POST['accountKey']);
				$schedule->updateCustomize($calendarAccount, 'customizeButtons', $customizeButtons);
				$response = $schedule->getCalendarAccountListData();
				
			}
			
			if ($_POST['mode'] == 'resetCustomizeLayouts') {
				
				$calendarAccount = $schedule->getCalendarAccount($_POST['accountKey']);
				$schedule->resetCustomizeLayouts($calendarAccount);
				$response = $schedule->getCalendarAccountListData();
				
			}
			
			if ($_POST['mode'] == 'updateCustomizeLayouts') {
				
				$customizeLayouts = json_decode(stripslashes($_POST['customizeLayouts']), true);
				$calendarAccount = $schedule->getCalendarAccount($_POST['accountKey']);
				$schedule->updateCustomize($calendarAccount, 'customizeLayouts', $customizeLayouts);
				$response = $schedule->getCalendarAccountListData();
				
			}
			
			if ($_POST['mode'] == 'changeCustomizeTheme') {
				
				$calendarAccount = $schedule->getCalendarAccount($_POST['accountKey']);
				$theme = $schedule->changeCustomizeTheme($calendarAccount, $_POST['selectedTheme']);
				$calendarAccounts = $schedule->getCalendarAccountListData();
				for ($i = 0; $i < count($calendarAccounts); $i++) {
					
					if ($calendarAccounts[$i]['key'] == $_POST['accountKey']) {
						
						$calendarAccounts[$i]['customizeLayouts'] = $theme;
						break;
						
					}
					
				}
				return $calendarAccounts;
				
			}
			
			if ($_POST['mode'] == 'getCalendarAccountListData') {
				
				$response = $schedule->getCalendarAccountListData();
				
			}
			
			if ($_POST['mode'] == 'addCalendarAccount') {
				
				$addedCalendarAccount = $schedule->addCalendarAccount();
				$calendarAccount = $schedule->getCalendarAccount($addedCalendarAccount['accountKey']);
				$setting->getEmailMessageList($addedCalendarAccount['accountKey'], $calendarAccount['name']);
				$response = $addedCalendarAccount['getCalendarAccountListData'];
				
			}
			
			if ($_POST['mode'] == 'updateCalendarAccount') {
				
				$response = $schedule->updateCalendarAccount();
				
			}
			
			if ($_POST['mode'] == 'updateAccountFunction') {
				
				$response = $schedule->updateAccountFunction($_POST['accountKey'], $_POST['name'], $_POST['value']);
				
			}
			
			if ($_POST['mode'] == 'deleteCalendarAccount') {
				
				$response = $schedule->deleteCalendarAccount();
				
			}
			
			if ($_POST['mode'] == 'createCloneCalendar') {
				
				$response = $schedule->createCloneCalendar();
				
			}
			
			if ($_POST['mode'] == 'getAccountScheduleData') {
				
				if (isset($_POST['createSchedules']) && intval($_POST['createSchedules']) == 1) {
					
					$schedule->insertAccountSchedule(date('n'), date('j'), date('Y'), $_POST['accountKey']);
					
				}
				$response = $schedule->getAccountScheduleData(true);
				
			}
			
			if ($_POST['mode'] == 'updateAccountTemplateSchedule') {
				
				$list = $schedule->updateAccountTemplateSchedule();
				#$response['templateSchedules'] = $list;
				$response['status'] = 'success';
				$response['list'] = $list;
				
			}
			
			if ($_POST['mode'] == 'deletePerfectPublicSchedule') {
				
				$schedule->deletePerfectPublicSchedule();
				$response['status'] = 'success';
				
			}
			
			if ($_POST['mode'] == 'addAccountSchedule') {
				
				$schedule->addAccountSchedule();
				$response['status'] = 'success';
				
			}
			
			if ($_POST['mode'] == 'updateAccountSchedule') {
				
				$list = $schedule->updateAccountSchedule();
				$response['status'] = 'success';
				
			}
			
			if ($_POST['mode'] == $this->prefix.'getReservationData') {
				
				if (isset($_POST['accountKey'])) {
					
					$calendarAccount = $schedule->getCalendarAccount($_POST['accountKey']);
					if (isset($_POST['createSchedules']) && intval($_POST['createSchedules']) == 1) {
						
						$schedule->insertAccountSchedule(date('n'), date('j'), date('Y'), $_POST['accountKey']);
						
					}
					$expire = date('U') + (30 * 24 * 3600);
					setcookie($this->prefix.'accountKey', $_POST['accountKey'], $expire);
					$response = $schedule->getReservationData($_POST['month'], $_POST['day'], $_POST['year']);
					$form_fields = $setting->getForm($_POST['accountKey'], true);
					for ($i = 0; $i < count($form_fields); $i++) {
						
						$form_fields[$i] = $setting->getTranslateFormField($form_fields[$i], intval($_POST['accountKey']), get_locale(), 'form_field');
						
						
					}
					$response['formData'] = $form_fields;
					#$response['formData'] = $setting->getForm($_POST['accountKey'], true);
					
					$services = $setting->getCourseList($_POST['accountKey']);
					for ($i = 0; $i < count($services); $i++) {
						
						if ($services[$i]['active'] === 'true') {
							
							$services[$i] = $setting->getTranslateService($services[$i], intval($_POST['accountKey']));
							
						}
						
					}
					$response['courseList'] = $services;
					#$response['courseList'] = $setting->getCourseList($_POST['accountKey']);
					$response['locale'] = get_locale();
					$response['account'] = $calendarAccount;
					if (($response['account']['type'] == 'day' && intval($response['account']['guestsBool']) == 1) || $response['account']['type'] == 'hotel') {
						
						#$response['guestsList'] = $setting->getGuestsList($_POST['accountKey'], true);
						$guests = $setting->getGuestsList($_POST['accountKey'], true);
						if (count($guests) === 0) {
							
							$response['account']['guestsBool'] = 0;
							
						}
						
						$response['guestsList'] = $guests;
						
					} else {
						
						$response['guestsList'] = array();
						
					}
					
					if ($response['account']['type'] == 'hotel') {
						
						$response['hotelOptions'] = $setting->getOptionsForHotel($_POST['accountKey'], true, true);
						
					}
					
					#$response['taxes'] = $setting->getTaxes($_POST['accountKey'], 'yes');
					$taxes = $setting->getTaxes($_POST['accountKey'], 'yes');
					for ($i = 0; $i < count($taxes); $i++) {
						
						$response['taxes'][$i] = $setting->getTranslateTax($taxes[$i], $calendarAccount['key']);
						
					}
					$emailEnableList = $setting->getEmailMessageList($_POST['accountKey']);
					$response['emailEnableList'] = $emailEnableList['emailMessageList'];
					
				} else {
					
					$response = $schedule->getReservationData($_POST['month'], $_POST['day'], $_POST['year']);
					
				}
				
			}
			
			if ($_POST['mode'] == 'sendBooking') {
				
				$response = $schedule->sendBooking(true);
				$response['guestsList'] = $setting->getGuestsList($_POST['accountKey'], true);
				$response['account'] = $schedule->getCalendarAccount($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'deleteBookingData') {
				
				$bookingDetailsOnVisitor = $schedule->getBookingDetailsOnVisitor($_POST['key'], $_POST['token']);
				if ($bookingDetailsOnVisitor['status'] == 'error') {
					
					$response = $bookingDetailsOnVisitor;
					
				} else {
					
					$myBookingDetails = $bookingDetailsOnVisitor['details'];
					$response = $schedule->deleteBookingData($_POST['key'], $myBookingDetails['accountKey'], false, true, $_POST['sendEmail']);
					$response['guestsList'] = $setting->getGuestsList($_POST['accountKey'], true);
					$response['account'] = $schedule->getCalendarAccount($_POST['accountKey']);
					
				}
	    		
			}
			
			if ($_POST['mode'] == 'updateBooking') {
				
				$response = $schedule->updateBooking(true);
				$response['guestsList'] = $setting->getGuestsList($_POST['accountKey'], true);
				$response['account'] = $schedule->getCalendarAccount($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateStatus') {
				
				$response = $schedule->updateStatus($_POST['key'], $_POST['token'], $_POST['newStatus'], true);
				if (intval($_POST['reload']) == 1) {
					$response['guestsList'] = $setting->getGuestsList($_POST['accountKey'], true);
					$response['account'] = $schedule->getCalendarAccount($_POST['accountKey']);
				}
					
			}
			
			if ($_POST['mode'] == 'lookingForSubscription') {
				
				$response = $setting->lookingForSubscription( sanitize_text_field($_POST['customer_id_for_subscriptions']), sanitize_text_field($_POST['subscriptions_id_for_subscriptions']) );
				
			}
			
			if ($_POST['mode'] == 'getTaxes') {
				
				$response = $setting->getTaxes($_POST['accountKey'], 'no');
				
			}
			
			if ($_POST['mode'] == 'addTaxes') {
				
				$response = $setting->addTaxes($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'addTax') {
				
				$response = $setting->addTax($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'addExtraCharge') {
				
				$response = $setting->addExtraCharge($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'deleteTax') {
				
				$response = $setting->deleteTax($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'deleteExtraCharge') {
				
				$response = $setting->deleteExtraCharge($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateTax') {
				
				$response = $setting->updateTax($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateExtraCharge') {
				
				$response = $setting->updateExtraCharge($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateTaxes') {
				
				$response = $setting->updateTaxes($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'deleteTaxes') {
				
				$response = $setting->deleteTaxes($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'changeTaxesRank') {
				
				$response = $setting->changeTaxesRank($_POST['accountKey']);
				
			}
			
			if ($_POST['mode'] == 'updateCss') {
				
				$response = $setting->updateCss('front_end.css');
				
			}
			
			if ($_POST['mode'] == 'updateJavaScript') {
				
				$response = $setting->updateJavaScript('front_end.js');
				
			}
			
			if ($_POST['mode'] == 'getBlockEmailLists') {
				
				$response = $setting->getBlockEmailLists($schedule);
				
			}
			
			if ($_POST['mode'] == 'addBlockEmail') {
				
				if (isset($_POST['type']) && !is_string($_POST['type'])) {
					
					$response = array('status' => 'error', 'message' => __('Invalid block type.', 'booking-package'));
					
				} else {
					
					$blockType = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : 'auto';
					$blockValue = (isset($_POST['email']) && is_string($_POST['email'])) ? wp_unslash($_POST['email']) : '';
					$response = $setting->addBlockEmail($blockValue, $schedule, $blockType);
					
				}
				
			}
			
			if ($_POST['mode'] == 'deleteBlockEmail') {
				
				if (!isset($_POST['key']) || !is_scalar($_POST['key']) || !is_numeric($_POST['key']) || intval($_POST['key']) <= 0) {
					
					$response = array('status' => 'error', 'message' => __('Invalid block list key.', 'booking-package'));
					
				} else {
					
					$deleteKey = intval($_POST['key']);
					$response = $setting->deleteBlockEmail($deleteKey, $schedule);
					
				}
				
			}
			
			if (is_null($this->setupWizardInstance) === false && $this->setupWizardInstance->isWizardMode($mode)) {
				
				$response = $this->setupWizardInstance->handleAjax($mode, $schedule);
				
			}
			
			if ($_POST['mode'] == 'searchBookedCustomers') {
				
				$response = $schedule->searchBookedCustomers();
				
			}
			
			#print json_encode($response);
			return $response;
			
		}
		
		public function getDownloadCSV() {
			
			$setting = $this->setting;
			if ($setting->verifyPermissionRules($this->prefix . 'getDownloadCSV') === false) {
				
				wp_die(__('You are not allowed to access this part of the site.'), 403);
				
			}
			
			$nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
			if (!wp_verify_nonce( $nonce, $this->action_control . "_download")) {
				
				wp_die('Security check', 403); 
				
			} else {
				
				global $wpdb;
				$characterCodeOfDownloadFile = get_option($this->prefix . "characterCodeOfDownloadFile", "UTF-8");
				if (ob_get_length()) {
					
					ob_end_clean();
					
				}
				
				nocache_headers();
				header("Content-Type: application/octet-stream");
				header("Content-Disposition: attachment; filename=\"List.csv\"");
				$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
				$data = $schedule->getDownloadCSV();
				$str = $data['csv'];
				if ($characterCodeOfDownloadFile != 'UTF-8' && function_exists('mb_convert_encoding')) {
					
					$str = mb_convert_encoding($data['csv'], $characterCodeOfDownloadFile, 'UTF-8');
					
				}
				
				echo $str;
				die();
				
			}
			
		}
		
		public function downloadSearchedCSV() {
			
			$setting = $this->setting;
			if ($setting->verifyPermissionRules('getDownloadSearchedCSV') === false) {
				
				wp_die(__('You are not allowed to access this part of the site.'), 403);
				
			}
			
			$nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
			if (!wp_verify_nonce($nonce, $this->action_control . "_download")) {
				
				wp_die('Security check', 403);
				
			} else {
				
				$characterCodeOfDownloadFile = get_option($this->prefix . "characterCodeOfDownloadFile", "UTF-8");
				if (ob_get_length()) {
					
					ob_end_clean();
					
				}
				
				nocache_headers();
				header("Content-Type: application/octet-stream");
				header("Content-Disposition: attachment; filename=\"SearchedList.csv\"");
				$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
				$data = $schedule->getDownloadSearchedCSV();
				$str = isset($data['csv']) ? $data['csv'] : '';
				if ($characterCodeOfDownloadFile != 'UTF-8' && function_exists('mb_convert_encoding')) {
					
					$str = mb_convert_encoding($str, $characterCodeOfDownloadFile, 'UTF-8');
					
				}
				
				echo $str;
				die();
				
			}
			
		}
		
		public function install_panel() {
				
			if ($this->install_addon === 0 || has_filter('booking_package_apply_free_plan_limits')) {
				return;
			}

			$screen = get_current_screen();
			if (!$screen || strpos($screen->id, 'booking-package') === false) {
				return;
			}

			if ($this->getExtensionsValid(false, false) !== true) {
				return;
			}
			$redirect_url = admin_url("admin.php?page=" . $this->plugin_name . "_setting_page&tab=subscriptionLink");
			echo '<div class="notice notice-warning" style="padding: 15px 20px; border-left: 4px solid #2271b1; background: #fff; margin: 15px 0;">';
			echo '<h3 style="margin-top: 0; color: #1d2327;">' . esc_html( sprintf( __('Official "%s" Required', 'booking-package'), $this->addonName ) ) . '</h3>';
			echo '<p style="font-size: 14px; line-height: 1.6;">' . esc_html( sprintf( __('Features including online payments, fee calculations, and notifications have moved to "%s". Please install and activate the add-on to continue using these features.', 'booking-package'), $this->addonName ) ) . '</p>';
			echo $this->render_addon_install_form($redirect_url);
			echo '</div>';
		}
		
		public function enqueue_addon_install_script() {
			
			$handle = 'booking_package_download_addon';
			$script_relative_path = 'js/Upgrade.js';
			
			if (!wp_script_is($handle, 'registered')) {
				
				wp_register_script(
					$handle, 
					plugin_dir_url(__FILE__) . $script_relative_path, 
					array(), 
					$this->get_plugin_asset_version($script_relative_path), 
					true
				);
				
				$localize_data = array(
					'download_url'     => 'https://saasproject.net/api/download/booking-package-addon.zip',
					'text_downloading' => sprintf( __('Downloading %s...', 'booking-package'), $this->addonName ),
					'text_installing'  => __('Installing and activating add-on...', 'booking-package'),
					'text_completed'   => __('Completed! Redirecting...', 'booking-package'),
					'text_failed'      => __('Installation failed.', 'booking-package'),
				);
				
				wp_localize_script($handle, 'booking_package_install_addon_data', $localize_data);
				
			}
			
			wp_enqueue_script($handle);
			
		}
		
		public function render_addon_install_form($redirect_url) {
			
			$addon_file = 'booking-package-addon/index.php';
			$is_installed = file_exists(WP_PLUGIN_DIR . '/' . $addon_file);
			$download_url = 'https://saasproject.net/api/download/booking-package-addon.zip';
			$action_url = admin_url('admin-post.php');
			
			if (!$is_installed) {
				
				$this->enqueue_addon_install_script();
				
			}
			
			echo '<form id="booking-package-addon-addon-form" method="post" action="' . esc_url($action_url) . '" enctype="multipart/form-data">';
			wp_nonce_field('install_booking_package_addon', 'addon_nonce');
			echo '<input type="hidden" name="action" value="install_booking_package_addon">';
			echo '<input type="hidden" name="redirect_to" value="' . esc_attr($redirect_url) . '">';
			
			if (!$is_installed) {
				
				echo '<button type="button" id="booking-package-addon-install-btn" class="button button-primary button-hero" style="font-weight: bold;">' . esc_html(__('Install and Activate Add-on', 'booking-package')) . '</button>';
				echo '<div id="booking-package-addon-install-status" style="margin-top: 12px; font-size: 13px; color: #2271b1; display: none;"></div>';
				
				echo '<div id="booking-package-addon-manual-fallback" style="margin-top: 15px; display: none; padding-top: 12px; border-top: 1px solid #dcdcde;">';
				echo '<p style="margin: 0 0 8px; font-size: 13px; color: #d63638;">' . esc_html(__('Automatic download failed. Please download the ZIP file below and select it to install:', 'booking-package')) . '</p>';
				echo '<p style="margin: 0 0 10px;">';
				echo '<a href="' . esc_url($download_url) . '" class="button" target="_blank" rel="noopener noreferrer">' . esc_html( sprintf( __('1. Download %s (ZIP)', 'booking-package'), $this->addonName ) ) . '</a>';
				echo '</p>';
				echo '<input type="file" name="pluginzip" accept=".zip" required style="margin-right: 8px;">';
				echo '<button type="submit" class="button button-primary">' . esc_html(__('2. Upload and Activate', 'booking-package')) . '</button>';
				echo '</div>';
				
			} else {
				
				echo '<button type="submit" class="button button-primary button-hero" style="font-weight: bold;">' . esc_html(__('Activate Add-on', 'booking-package')) . '</button>';
				
			}
			
			echo '</form>';
			
			if (!$is_installed) {
				echo '<script>';
				echo 'document.addEventListener("DOMContentLoaded", function() {';
				echo '    if (typeof Add_on !== "undefined") {';
				echo '        new Add_on();';
				echo '    }';
				echo '});';
				echo '</script>';
			}
			
		}

		public function handle_addon_auto_install() {
			
			$is_ajax = !empty($_POST['is_ajax']);
			if ($this->install_addon !== 1 || !current_user_can('install_plugins') || !current_user_can('activate_plugins')) {
				
				if ($is_ajax) {
					
					wp_send_json_error(array('message' => __('Permission denied.', 'booking-package')), 403);
					
				}
				
				wp_die(__('Permission denied.', 'booking-package'), '', array('response' => 403));
				
			}
			
			check_admin_referer('install_booking_package_addon', 'addon_nonce');
			require_once(ABSPATH . 'wp-admin/includes/plugin.php');
			$addon_slug = 'booking-package-addon';
			$addon_file = $addon_slug . '/index.php';
			$addon_plugin_path = WP_PLUGIN_DIR . '/' . $addon_file;
			$redirect_url = !empty($_POST['redirect_to']) ? esc_url_raw(wp_unslash($_POST['redirect_to'])) : wp_get_referer();
			if (empty($redirect_url)) {
				
				$redirect_url = admin_url("admin.php?page=" . $this->plugin_name . "_setting_page&tab=subscriptionLink");
				
			}

			if (file_exists($addon_plugin_path)) {
				
				if (!is_plugin_active($addon_file)) {
					
					activate_plugin($addon_file);
					
				}
				
				$final_url = add_query_arg(array('addon_activated' => 'true'), $redirect_url);
				if ($is_ajax) {
					
					wp_send_json_success(array('redirect_url' => $final_url));
					
				}
				
				wp_safe_redirect($final_url);
				exit;
				
			}

			if (empty($_FILES['pluginzip']['name'])) {
				
				$msg = __('No plugin ZIP file was uploaded.', 'booking-package');
				if ($is_ajax) {
					
					wp_send_json_error(array('message' => $msg), 400);
					
				}
				
				wp_die(esc_html($msg));
				
			}

			require_once(ABSPATH . 'wp-admin/includes/file.php');
			require_once(ABSPATH . 'wp-admin/includes/class-wp-upgrader.php');
			require_once(ABSPATH . 'wp-admin/includes/plugin-install.php');
			WP_Filesystem();

			try {
				
				ob_start();

				$temp_file = wp_tempnam('booking-package-addon.zip');
				if (!move_uploaded_file($_FILES['pluginzip']['tmp_name'], $temp_file)) {
					
					$temp_file = $_FILES['pluginzip']['tmp_name'];
					
				}

				$skin = new Automatic_Upgrader_Skin();
				$upgrader = new Plugin_Upgrader($skin);

				$result = $upgrader->install($temp_file, array('overwrite_package' => true));

				if (file_exists($temp_file) && $temp_file !== $_FILES['pluginzip']['tmp_name']) {
					
					@unlink($temp_file);
					
				}
				
				ob_end_clean();

				if (is_wp_error($result)) {
					
					if ($is_ajax) {
						
						wp_send_json_error(array('message' => $result->get_error_message()), 500);
						
					}
					
					wp_die($result->get_error_message());
					
				}
				
			} catch (\Throwable $e) {
				
				if (ob_get_length()) {
					
					ob_end_clean();
					
				}
				
				if ($is_ajax) {
					
					wp_send_json_error(array('message' => $e->getMessage()), 500);
					
				}
				
				wp_die($e->getMessage());
				
			}
			
			if (file_exists($addon_plugin_path)) {
				
				if (function_exists('wp_clean_plugins_cache')) {
					
					wp_clean_plugins_cache();
					
				} else {
					
					wp_cache_delete('plugins', 'plugins');
					
				}
				
				$activate_result = activate_plugin($addon_file);
				if (is_wp_error($activate_result)) {
					
					if ($is_ajax) {
						
						wp_send_json_error(array('message' => $activate_result->get_error_message()), 500);
						
					}
					
					wp_die($activate_result->get_error_message());
					
				}
				
				$final_url = add_query_arg(array('addon_installed' => 'true'), $redirect_url);
				if ($is_ajax) {
					
					wp_send_json_success(array('redirect_url' => $final_url));
					
				}
				
				wp_safe_redirect($final_url);
				exit;
				
			} else {
				
				$msg = __('Failed to activate the add-on plugin.', 'booking-package');
				if ($is_ajax) {
					
					wp_send_json_error(array('message' => $msg), 500);
					
				}
				
				wp_die(esc_html($msg));
				
			}
			
		}
	
		public function activatePaidSubscription() {
			
			if ($this->setting->verifyPermissionRules('activatePaidSubscription') === false) {
				
				wp_die(__('Permission denied.', 'booking-package'), '', array('response' => 403));
				
			}
			
			$nonce = isset($_REQUEST['activate_nonce']) ? sanitize_text_field($_REQUEST['activate_nonce']) : '';
			if (!wp_verify_nonce($nonce, 'booking-package-activate-subscription-action')) {
				
				wp_die(__('Invalid security token.', 'booking-package'), '', array('response' => 403));
				
			}
			
			if (isset($_REQUEST['mode']) && $_REQUEST['mode'] == 'booking-package-activate-subscription' && isset($_REQUEST['customer_id_for_subscriptions']) && isset($_REQUEST['subscriptions_id_for_subscriptions'])) {
				
				$customer_id = sanitize_text_field($_REQUEST['customer_id_for_subscriptions']);
				$subscription_id = sanitize_text_field($_REQUEST['subscriptions_id_for_subscriptions']);
				
				update_option('_' . $this->prefix . 'customer_id_for_subscriptions', $customer_id);
				update_option('_' . $this->prefix . 'id_for_subscriptions', $subscription_id);
				if (isset($_REQUEST['customer_email_for_subscriptions'])) {
					
					update_option('_' . $this->prefix . 'customer_email_for_subscriptions', sanitize_email($_REQUEST['customer_email_for_subscriptions']));
					
				}
				
				/**
				if (has_filter('booking_package_setting_activate_paid_subscription')) {

					apply_filters('booking_package_setting_activate_paid_subscription', $customer_id, $subscription_id);

				} else if ($this->install_addon === 0) {
					
					$setting = $this->setting;
					$setting->lookingForSubscription($customer_id, $subscription_id);

				}
				 */
				
				$this->setting->lookingForSubscription($customer_id, $subscription_id);
				
				$setting_page_url = admin_url("admin.php?page=" . $this->plugin_name . "_setting_page&tab=subscriptionLink");
				
				require_once(ABSPATH . 'wp-admin/includes/plugin.php');
				$addon_file = 'booking-package-addon/index.php';
				if ($this->install_addon === 1 && !is_plugin_active($addon_file) && !has_filter('booking_package_apply_free_plan_limits')) {
					
					echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '">';
					echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
					echo '<title>' . esc_html( sprintf( __('%s Required', 'booking-package'), $this->addonName ) ) . '</title>';
					wp_admin_css('buttons', true);
					echo '</head><body class="wp-core-ui" style="background: #f0f0f1; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0;">';
					echo '<div style="max-width: 600px; background: #fff; padding: 30px 35px; border-left: 4px solid #2271b1; box-shadow: 0 1px 3px rgba(0,0,0,0.13); border-radius: 4px;">';
					echo '<h2 style="margin-top: 0; color: #1d2327; font-size: 20px;">' . esc_html( sprintf( __('Official "%s" Required', 'booking-package'), $this->addonName) ) . '</h2>';
					echo '<p style="font-size: 14px; line-height: 1.7; color: #3c434a; margin-bottom: 24px;">' . esc_html( sprintf( __('Features including online payments, fee calculations, and notifications have moved to "%s". Please install and activate the add-on to continue using these features.', 'booking-package'), $this->addonName ) ) . '</p>';
					$this->render_addon_install_form($setting_page_url);
					echo '</div>';
					wp_print_scripts('booking_package_download_addon');
					echo '</body></html>';
					die();
					
				}
				
				header('Location: ' . $setting_page_url);
				die();
				
			}
			
		}
		
		public function updatePaidSubscription() {
			
			if (is_user_logged_in() === false || $this->setting->verifyPermissionRules('updatePaidSubscription') === false ) {
				
				wp_die(__('Permission denied.', 'booking-package'), '', array('response' => 403));
				
			}
			
			$nonce = isset($_GET['update_nonce']) ? sanitize_text_field($_GET['update_nonce']) : '';
            if (!wp_verify_nonce($nonce, 'booking-package-update-subscription-action')) {
                
                wp_die(__('Invalid security token.', 'booking-package'), '', array('response' => 403));
                
            }
			
			$unique = isset($_GET['unique']) ? sanitize_text_field(wp_unslash($_GET['unique'])) : '';
			$setting = $this->setting;
			$setting->updatePaidSubscription($unique);
			
			header('Location: ' . admin_url("admin.php?page=" . $this->plugin_name . "_setting_page" . "&tab=subscriptionLink"));
			die();
			
		}
		
		private function getExtensionsValid($validate = false, $countExpiration = false) {
			
			$setting = $this->setting;
			$setting->validateWpSite($validate);
			if (is_null($this->isExtensionsValid)) {
				
				$this->isExtensionsValid = $setting->getSiteStatus();
				if ($this->isExtensionsValid === true) {
					
					$this->setting->updateRolesOfPlugin();
					
				} else {
					
					$this->setting->deleteRolesOfPlugin();
					
				}
				
			}
			
			return $this->isExtensionsValid;
			
		}
		
		public function getSubscriptions() {
			
			$setting = $this->setting;
			$subscriptions = $setting->getSubscriptionData('get');
			unset($subscriptions["status"]);
			/**
			var_dump($subscriptions);
			foreach((array) $subscriptions as $key => $value){

				$subscriptions[$key] = 0;

			}
			**/
			return $subscriptions;

		}
		
		public function upgradeButton($display = true){
			
			$isExtensionsValid = $this->getExtensionsValid(true, false);
			if ($isExtensionsValid === true) {
				
				return null;
				
			}
			
			if ($this->is_owner_site == 0) {
				
				return false;
				
			}
			
			$hidden_class = '';
			if ($display === false) {
				
				$hidden_class = ' class="hidden_panel"';
				
			}
			echo '<form id="booking_package_paid_subscription" action="' . esc_url(BOOKING_PACKAGE_UPGRRADE_URL) . '" method="post" style="" ' . $hidden_class . '>';
			echo '<input id="upgradeSubmit" type="submit" class="media-button button-primary button-large media-button-insert" value="' . __('Get a Paid Subscription', 'booking-package') . '">';
			echo '</form>';
			
		}
		
		private function shouldShowUpgradeBanner(){
			
			if ($this->enable_upgrade_banner !== true) {
				
				return false;
				
			}
			if (isset($_COOKIE[$this->upgrade_banner_dismiss_cookie]) && (string) $_COOKIE[$this->upgrade_banner_dismiss_cookie] === '1') {
				
				return false;
				
			}
			return true;
			
		}
		
		public function upgradeBanner($target = ''){
			
			$isExtensionsValid = $this->getExtensionsValid(true, false);
			if ($isExtensionsValid === true) {
				
				return null;
				
			}
			
			if ($this->is_owner_site == 0) {
				
				return false;
				
			}
			
			$dismissMaxAge = max(1, intval($this->upgrade_banner_dismiss_days)) * DAY_IN_SECONDS;
			$dismissLabel = __('Hide for 7 days', 'booking-package');
			echo '<div id="bp_upgrade_banner" class="bp-upgrade-banner" data-dismiss-cookie="' . esc_attr($this->upgrade_banner_dismiss_cookie) . '" data-dismiss-max-age="' . esc_attr((string) $dismissMaxAge) . '" data-target="' . esc_attr($target) . '">';
			echo '<div class="bp-upgrade-banner__content">';
			echo '<div class="bp-upgrade-banner__text">';
			echo '<strong class="bp-upgrade-banner__title">' . esc_html( __('Upgrade to a Paid Subscription', 'booking-package') ) . '</strong>';
			echo '<span class="bp-upgrade-banner__desc">' . esc_html( __('Access Stripe & PayPal payments, multi-tier pricing, and advanced service, guest, and option controls.', 'booking-package') ) . '</span>';
			echo '</div>';
			echo '</div>';
			echo '<div class="bp-upgrade-banner__actions">';
			echo '<form id="booking_package_paid_subscription" action="' . esc_url(BOOKING_PACKAGE_UPGRRADE_URL) . '" method="post">';
			echo '<input id="upgradeSubmit" type="submit" class="button button-primary bp-upgrade-banner__button" value="' . esc_attr( __('Get a Paid Subscription', 'booking-package') ) . '">';
			echo '</form>';
			echo '<button type="button" id="bp_upgrade_banner_dismiss" class="bp-upgrade-banner__dismiss" aria-label="' . esc_attr($dismissLabel) . '" title="' . esc_attr($dismissLabel) . '">' . esc_html($dismissLabel) . '</button>';
			echo '</div>';
			echo '</div>';
			
		}
		
		public function ical_feeds(){
			
			$id = 'all';
			if(isset($_GET['id'])) {
				
				$id = intval($_GET['id']);
				
			}
			
			if (!isset($_GET['site'])) {
				
				$_GET['site'] = false;
				
			}
			
			$ical = new booking_package_iCal($this->prefix, $this->plugin_name, $this->currencies);
			$valid = $ical->isValid($_GET['ical'], $_GET['site'], $id);
			if ($valid !== false) {
				
				die();
				
			}
			
		}
		
		public function localizeScript($mode) {
            
            if (isset($_GET['debug']) && intval($_GET['debug']) == 1) {
            	
            	$this->dubug_javascript = 1;
            	
            }
            
            $siteToken = get_option('_' . $this->prefix . 'siteToken', false);
            if ($siteToken === false) {
				
				$siteToken = wp_generate_password(40, false);
				add_option('_' . $this->prefix . 'siteToken', $siteToken);
				
			}
            
            $schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
            $setting = $this->setting;
            $locale = get_locale();
            $clockFormat = get_option($this->prefix . "clock", "24");
            $dateFormat = get_option($this->prefix . "dateFormat", "0");
			$positionOfWeek = get_option($this->prefix . "positionOfWeek", "before");
			$positionTimeDate = get_option($this->prefix . "positionTimeDate", "dateTime");
            
            $javascriptFileslist = array();
            $dir = plugin_dir_path( __FILE__ ).'js/';
			if ($handle = opendir($dir)) {
				
				while (($file = readdir($handle)) !== false) {
					
					if (filetype($path = $dir.$file) == "file") {
						
						array_push($javascriptFileslist, $file);
						
					}
					
				}
				
			}
            
            $startOfWeek = get_option('start_of_week', 0);
            $currencies = $setting->getCurrencies();
            $numberFormatter = 0;
            if (class_exists('NumberFormatter') === true) {
            	
            	$numberFormatter = 1;
            	
            }
            
            $localize_script = array();
			if ($mode == 'booking_package_booked_customers') {
				
				$dashboardRequest = array('status' => 0);
				if (isset($_GET['key']) && isset($_GET['calendar']) && isset($_GET['month']) && isset($_GET['day']) && isset($_GET['year'])) {
					
					$dashboardRequest = array(
						'status' => 1, 
						'key' => intval($_GET['key']), 
						'calendar' => intval($_GET['calendar']), 
						'month' => intval($_GET['month']), 
						'day' => intval($_GET['day']), 
						'year' => intval($_GET['year'])
					);
					
				}
				
				
				$list = $setting->getList();
				$courseList = $setting->getCourseList();
				$emailMessageList = $setting->getEmailMessage(array('enable'));
				//$formData = $setting->getForm();
				
				$courseBool = get_option($this->prefix . "courseBool", "false");
				$courseName = get_option($this->prefix . "courseName", "false");
				
				$mobile = 0;
				if (wp_is_mobile() === true) {
					
					$mobile = 1;
					
				}
				
				$list['General'][$this->prefix . 'clock']['value'] = $this->changeTimeFormat($list['General'][$this->prefix . 'clock']['value']);
				
				$calendarAccountList = $schedule->getCalendarAccountListData();
				if (is_array($calendarAccountList)) {
					foreach ($calendarAccountList as &$calendarAccount) {
						unset(
							$calendarAccount['icalToken'],
							$calendarAccount['googleCalendarID'],
							$calendarAccount['idForGoogleWebhook']
						);
					}
					unset($calendarAccount);
				}
				
				$localize_script = array(
					'url' => admin_url('admin-ajax.php'), 
					'action' => $this->action_control, 
					'nonce' => wp_create_nonce($this->action_control."_ajax"), 
					'nonce_download' => wp_create_nonce($this->action_control."_download"), 
					'prefix' => $this->prefix,
					'courseBool' => $courseBool, 
					'courseName' => $courseName, 
					'year' => date('Y'), 
					'month' => date('m'), 
					'day' => date('d'), 
					'locale' => $locale,
					'courseList' => $courseList, 
					'country' => $list['General']['booking_package_country']['value'],
					'currency' => $list['General']['booking_package_currency']['value'],
					'currencies' => $currencies,
					'clock' => $list['General']['booking_package_clock']['value'],
					'dateFormat' => $dateFormat,
					'positionOfWeek' => $positionOfWeek,
					'positionTimeDate' => $positionTimeDate,
					'formData' => array(),
					'calendarAccountList' => $calendarAccountList, 
					'is_mobile' => $this->is_mobile,
					'dashboardRequest' => $dashboardRequest,
					'bookingBool' => 1,
					'emailEnable' => $emailMessageList,
					'javascriptFileslist' => $javascriptFileslist,
					'startOfWeek' => $startOfWeek,
					'debug' => $this->dubug_javascript,
					'today' => date('Ymd'),
					'guestForDayOfTheWeekRates' => $this->guestForDayOfTheWeekRates,
					'numberFormatter' => $numberFormatter,
					'mobile' => $mobile,
					'upgradeButton' => 1,
				);
				
			} else if ($mode == 'schedule_page') {
				
				$this->setting->setGuestForDayOfTheWeekRates($this->guestForDayOfTheWeekRates);
				$courseData = $setting->getCourseData();
				$formInputType = $setting->getFormInputType();
				$guestsInputType = $setting->guestsInputType();
				$couponsInputType = $setting->couponsInputType();
				$emailMessageList = $setting->getEmailMessage();
				$taxes = $setting->getTaxesData();
				
				if ($this->stopService == 0) {
					
					unset($courseData['stopService']);
					
				}
				
				if ($this->groupOfInputField == 0) {
					
					unset($formInputType['groupId']);
					
				}
				
				if ($this->expirationDateForTax == 0) {
					
					unset($taxes['expirationDate']);
					
				}
				
				$taxColumns = array();
				$extraChargeColumns = array();
				foreach ($taxes as $key => $tax) {
					
					if ($tax['gen'] === 'both' || intval($tax['gen']) === 2) {
						
						if ($tax['type'] === 'both' || $tax['type'] === 'tax') {
							
							$taxColumns[$key] = $tax;
							
						}
						
						if ($tax['type'] === 'both' || $tax['type'] === 'surcharge') {
							
							if ($key === 'scope') {
								
								if (array_key_exists('bookingEachGuests', $tax['valueList'])) {
									
									$tax['name'] = __('Range of extra charge', 'booking-package');
									unset($tax['valueList']['bookingEachGuests']);
									
								}
								
							}
							$extraChargeColumns[$key] = $tax;
							
						}
						
					}
					
				}
				$taxColumns['value']['name'] = __('Fixed tax amount', 'booking-package');
				$extraChargeColumns['value']['name'] = __('Extra Charge', 'booking-package');
				
				$schedule->deleteOldDaysInSchedules();
				$timestamp = $schedule->getTimestamp();
				$courseBool = get_option($this->prefix . "courseBool", "false");
				$elementForCalendarAccount = $setting->getElementForCalendarAccount();
				$country = get_option($this->prefix . 'country' , 'US');
				if (strtolower($country) != 'jp') {
					
					unset($elementForCalendarAccount['paymentMethod']['valueList']['stripe_konbini']);
					unset($elementForCalendarAccount['paymentMethod']['valueList']['stripe_paypay']);
					
				}
				
				if ($this->messagingApp === 0) {
					
					unset($elementForCalendarAccount['messagingService']);
					
				}
				
				if ($this->multipleRooms == 0) {
					
					unset($elementForCalendarAccount['multipleRooms']);
					
				}
				
				if ($this->limitNumberOfGuests == 0) {
					
					unset($elementForCalendarAccount['minimum_guests']);
					unset($elementForCalendarAccount['maximum_guests']);
					
				}
				
				
				$pages = get_pages(array('meta_key' => 'booking-package', 'meta_value' => 'front-end'));
				
				$insertCustomPages = array(0 => array('key' => 0, 'name' => __('Disabled', 'booking-package')));
				foreach ((array) $pages as $key => $value) {
					
					$insertCustomPages[$value->ID] = array('key' => $value->ID, 'name' => $value->post_title);
					
				}
				for ($i = 0; $i < count($elementForCalendarAccount['insertCustomPage']['valueList']); $i++) {
					
					$elementForCalendarAccount['insertCustomPage']['valueList'][$i]['valueList'] = $insertCustomPages;
					
				}
				$elementForCalendarAccount['redirect_Page']['valueList'][1]['valueList'] = $insertCustomPages;
				
				$defaultEmail = array(
					'email_to' => get_option($this->prefix . "email_to", ''),
					'email_from' => get_option($this->prefix . "email_from", ''),
					'email_from_title' => get_option($this->prefix . "email_title_from", ''),
				);
				
				$localize_script = array(
					'url' => admin_url('admin-ajax.php'), 
					'action' => $this->action_control, 
					'nonce' => wp_create_nonce($this->action_control."_ajax"), 
					'prefix' => $this->prefix,
					'courseBool' => $courseBool, 
					'year' => date('Y'), 
					'month' => date('m'), 
					'locale' => $locale, 
					'clockFormat' => $clockFormat,
					'dateFormat' => $dateFormat, 
					'positionOfWeek' => $positionOfWeek,
					'positionTimeDate' => $positionTimeDate,
					'list' => array(), 
					'formInputType' => $formInputType, 
					'courseData' => $courseData,
					'taxesData' => $taxes,
					'optionsForHotelData' => $setting->getOptionsForHotelData(),
					'elementForCalendarAccount' => $elementForCalendarAccount, 
					'guestsInputType' => $guestsInputType,
					'couponsInputType' => $couponsInputType,
					'is_mobile' => $this->is_mobile,
					'javascriptFileslist' => $javascriptFileslist,
					'timestamp' => $timestamp,
					'startOfWeek' => $startOfWeek,
					'currency' => get_option($this->prefix."currency", "usd"),
					'currencies' => $currencies,
					'timezone' => get_option($this->prefix . "timezone", "UTC"),
					'debug' => $this->dubug_javascript,
					'defaultEmail' => $defaultEmail,
					'siteToken' => $siteToken,
					'servicesExcludedGuestsInEmail' => $this->servicesExcludedGuestsInEmail,
					'newTaxesAndExtraCharges' => $this->newTaxesAndExtraCharges,
					'taxColumns' => $taxColumns,
					'extraChargeColumns' => $extraChargeColumns,
					'enabledStaff' => $this->enabledStaff,
					'themes' => $this->themes,
					'customizeLayouts' => $this->customizeLayouts,
					'numberFormatter' => $numberFormatter,
				);
				
			} else if ($mode == 'setting_page') {
				
				$list = $setting->getList();
				if ($this->messagingApp === 0) {
					
					unset($list['Messaging Services']);
					
				}
				
				
				$booking_sync = $setting->getBookingSyncList();
				$member_setting = $setting->getMemberSetting(true);
				$emailMessageList = $setting->getEmailMessage();
				#$courseList = $setting->getCourseList();
				#$courseData = $setting->getCourseData();
				#$formInputType = $setting->getFormInputType();
				$countries = json_decode(file_get_contents(plugin_dir_path( __FILE__ ).'lib/Countries_with_Regional_Codes.json'), true);
				$list['General'][$this->prefix.'country']['valueList'] = $countries;
				ksort($list["General"][$this->prefix . "currency"]["valueList"]);
				if (isset($booking_sync['Google_Calendar'])) {
					
					$booking_sync['Google_Calendar']['parse_url'] = parse_url(get_home_url());
					
				}
				
				$timezone = get_option($this->prefix . "timezone", null);
				if (is_null($timezone)) {
					
					$timezone = get_option('timezone_string', 'UTC');
					$list['General'][$this->prefix . 'timezone']['value'] = $timezone;
					
				} else {
					
					$list['General'][$this->prefix . 'timezone']['value'] = $timezone;
					
				}
				
				$list['General'][$this->prefix . 'clock']['value'] = $this->changeTimeFormat($list['General'][$this->prefix . 'clock']['value']);
				$booking_sync['iCal']['booking_package_ical_token']['home'] = get_home_url();
				if (is_null($booking_sync['iCal']['booking_package_ical_token']['value']) === true || strlen($booking_sync['iCal']['booking_package_ical_token']['value']) == 0) {
					
					$tokenResponse = $setting->refreshToken("booking_package_ical_token");
					$booking_sync['iCal']['booking_package_ical_token']['value'] = $tokenResponse['token'];
					
				}
				
				$return_url = admin_url() . '?' . http_build_query(
					array(
						'mode' => 'booking-package-update-paid-subscription',
						'unique' => get_option('_' . $this->prefix . 'unique', false),
						'update_nonce' => wp_create_nonce('booking-package-update-subscription-action'),
					)
				);
				
				$localize_script = array(
					'url' => admin_url('admin-ajax.php'), 
					'action' => $this->action_control, 
					'nonce' => wp_create_nonce($this->action_control."_ajax"), 
					'prefix' => $this->prefix,
					'locale' => $locale,
					'list' => $list, 
					'bookingSyncList' => $booking_sync, 
					'memberSetting' => $member_setting,
					"extension_url" => BOOKING_PACKAGE_EXTENSION_URL, 
					'dateFormat' => $dateFormat, 
					'positionOfWeek' => $positionOfWeek,
					'positionTimeDate' => $positionTimeDate,
					/**
					'courseData' => $courseData, 
					'courseList' => $courseList, 
					'formInputType' => $formInputType, 
					'formData' => $formData, 
					'emailMessageList' => $emailMessageList,
					**/
					'is_mobile' => $this->is_mobile,
					'javascriptFileslist' => $javascriptFileslist,
					'regularHolidays' => $schedule->getRegularHolidays(date('m'), date('Y'), 'share', $startOfWeek, false),
					'nationalHolidays' => $schedule->getRegularHolidays(date('m'), date('Y'), 'national', $startOfWeek, false),
					'startOfWeek' => $startOfWeek,
					'is_owner_site' => $this->is_owner_site,
					'siteToken' => $siteToken,
					'return_url' => $return_url,
					'debug' => $this->dubug_javascript,
					'subscription_status' => $setting->getSubscriptionStatus(),
					'subscriptionLink' => admin_url("admin.php?page=" . $this->plugin_name . "_setting_page" . "&tab=subscriptionLink"),
					'numberFormatter' => $numberFormatter,
					'my_subscription_url' => BOOKING_PACKAGE_MY_SUBSCRIPTION_URL,
				);
				
			} else if ($mode == 'booking_package_front_end') {
				
				$list = $setting->getList();
				$courseList = $setting->getCourseList();
				$emailMessageList = $setting->getEmailMessage(array('enable'));
				$installed_ver = get_option($this->prefix . "db_version");
				//$formData = $setting->getForm();
				
				$courseBool = get_option($this->prefix . "courseBool", "false");
				$courseName = get_option($this->prefix . "courseName", "false");
				$autoWindowScroll = get_option($this->prefix . "autoWindowScroll", 1);
				$list['General'][$this->prefix . 'clock']['value'] = $this->changeTimeFormat($list['General'][$this->prefix . 'clock']['value']);
				
				$url = get_home_url();
				if (substr($url, -1) !== '/') {
					
					$url .= '/';
					
				}
				
				if ($this->ajaxUrl === 'ajax') {
					
					$url = plugins_url() . '/booking-package/ajax.php';
					
				} else if ($this->ajaxUrl === 'rest_url') {
					
					$url = rest_url( 'booking-package/v1/request' );
					
				} else if ($this->ajaxUrl === 'admin-ajax') {
					
					$url = admin_url('admin-ajax.php');
					
				}
				
				$nonce = wp_create_nonce($this->action_public . "_ajax");
				if ($this->ajaxNonceFunction === 'custom_nonce_validation') {
					
					$nonce = $this->nonce->create($this->action_public . "_ajax");
					
				}
				$wp_rest_nonce = null;
				if (is_user_logged_in() && $this->ajaxUrl === 'rest_url' ) {
					
					$wp_rest_nonce = wp_create_nonce('wp_rest');
					
				}
				
				$localize_script = array(
					'url' => $url, 
					'action' => $this->action_public, 
					'wp_rest_nonce' => $wp_rest_nonce,
					'nonce' => $nonce, 
					'prefix' => $this->prefix,
					'plugin_name' => $this->plugin_name,
					'courseBool' => $courseBool, 
					'year' => date('Y'), 
					'month' => date('m'), 
					'day' => date('d'), 
					'courseList' => $courseList, 
					'country' => $list['General']['booking_package_country']['value'],
					'currency' => $list['General']['booking_package_currency']['value'],
					'currencies' => $currencies,
					'clock' => $list['General']['booking_package_clock']['value'],
					'headingPosition' => $list['Design']['booking_package_headingPosition']['value'],
					'googleAnalytics' => $list['General']['booking_package_googleAnalytics']['value'],
					'dateFormat' => $dateFormat,
					'positionOfWeek' => $positionOfWeek,
					'positionTimeDate' => $positionTimeDate,
					'formData' => array(),
					'locale' => $locale,
					'is_mobile' => $this->is_mobile,
					'javascriptFileslist' => $javascriptFileslist,
					'startOfWeek' => $startOfWeek,
					'bookedList' => 'userBookingDetails',
					'permalink' => get_permalink(),
					'debug' => $this->dubug_javascript,
					'plugin_v' => $this->plugin_version,
					'today' => date('Ymd'),
					'autoWindowScroll' => intval($autoWindowScroll),
					'pluginLocale' => $this->pluginLocale,
					'guestForDayOfTheWeekRates' => $this->guestForDayOfTheWeekRates,
					'errorNumberOfCustomers' => $this->errorNumberOfCustomers,
					'd_v' => $installed_ver,
					'locale_id' => 'booking-package-locale-' . $this->locale,
					'numberFormatter' => $numberFormatter,
					'managementUsersV2' => intval($this->managementUsersV2),
					'userFormFields' => $setting->getUserInputFields(),
					'ajaxUrl' => $this->ajaxUrl, 
				);
				
			} else if ($mode == 'member') {
				
				$list = $setting->getList();
				$localize_script = array(
					'url' => admin_url('admin-ajax.php'), 
					#'url' => plugin_dir_url( __FILE__ ).'ajax.php',
					'action' => $this->action_control, 
					'nonce' => wp_create_nonce($this->action_control."_ajax"), 
					'prefix' => $this->prefix,
					'javascriptFileslist' => $javascriptFileslist,
					'currency' => $list['General']['booking_package_currency']['value'],
					'currencies' => $currencies,
					'clock' => $list['General']['booking_package_clock']['value'],
					'startOfWeek' => $startOfWeek,
					'debug' => $this->dubug_javascript,
					'dateFormat' => $dateFormat,
					'positionOfWeek' => $positionOfWeek,
					'positionTimeDate' => $positionTimeDate,
					'bookedList' => 1,
					'locale' => $locale,
					'numberFormatter' => $numberFormatter,
					'managementUsersV2' => intval($this->managementUsersV2),
					'inputType' => $setting->getFormInputTypeForUser(),
					'userFormFields' => $setting->getUserInputFields(),
					'notificationsForUser' => $this->notificationsForUser,
					'upgradeButton' => 1,
				);
				
				
				
			}
			
			if ($this->managementUsersV2 === 0 && isset($localize_script['userFormFields'])) {
				
				$formFields = $localize_script['userFormFields'];
				$updateFormFields = array();
				for ($i = 0; $i < count($formFields); $i++) {
					
					if ($formFields[$i]['id'] === 'user_login' || $formFields[$i]['id'] === 'user_email' || $formFields[$i]['id'] === 'user_pass') {
						
						array_push($updateFormFields, $formFields[$i]);
						
					}
					
				}
				$localize_script['userFormFields'] = $updateFormFields;
				
			}
			
			$localize_script['referer_field'] = esc_attr(wp_unslash($_SERVER['REQUEST_URI']));
			
			return $localize_script;
			
		}
		
		public function deactivation_event(){
			
			require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
			
			wp_clear_scheduled_hook('retry_to_send_to_server');
			wp_clear_scheduled_hook('booking_package_notification');
			wp_clear_scheduled_hook('booking_package_ai_logs_cleanup');
			
			$setting = $this->setting;
			$setting->setPaidSubscription('deactivation');
			
			$database = new booking_package_database($this->prefix, $this->db_version);
			
		}
		
		public function help_calendar_box() {
			
			require_once(plugin_dir_path( __FILE__ ) . 'lib/Documents.php');
			$document = new booking_package_documents($this->prefix, $this->plugin_name);
			
			$screen = get_current_screen();
			
			if ( ! $screen ) {
				return;
			}
			
			$content = $document->displayBookingCalendar();
			$screen->add_help_tab(array(
				'id' => $this->prefix . 'displayBookingCalendar',
				'title' => __('How to Display the Booking Calendar', 'booking-package'),
				'content' => $content,
			));
			
			$content = $document->weeklyScheduleTemplates();
			$screen->add_help_tab(array(
				'id' => $this->prefix . 'weeklyScheduleTemplates',
				'title' => __('Weekly Schedule Templates', 'booking-package'),
				'content' => $content,
			));
			
			$content = $document->bulkScheduleRegistration();
			$screen->add_help_tab(array(
				'id' => $this->prefix . 'bulkScheduleRegistration',
				'title' => __('Bulk Schedule Registration', 'booking-package'),
				'content' => $content,
			));
			
			$content = $document->serviceAndGuestPricing();
			$screen->add_help_tab(array(
				'id' => $this->prefix . 'serviceAndGuestPricing',
				'title' => __('Service and Guest Pricing Calculation', 'booking-package'),
				'content' => $content,
			));
			
			$content = $document->emailSendingSettings();
			$screen->add_help_tab(array(
				'id' => $this->prefix . 'emailSendingSettings',
				'title' => __('Email Sending Settings', 'booking-package'),
				'content' => $content,
			));
			
			$content = $document->dynamicTextModification();
			$screen->add_help_tab(array(
				'id' => $this->prefix . 'dynamicTextModification',
				'title' => __('Dynamic Text Modification', 'booking-package'),
				'content' => $content,
			));
			
			$content = $document->reminderNotificationTime();
			$screen->add_help_tab(array(
				'id' => $this->prefix . 'reminderNotificationTime',
				'title' => __('Dynamic Override of Reminder Notification Time', 'booking-package'),
				'content' => $content,
			));
			
			$content = $document->cancellationLimitTime();
			$screen->add_help_tab(array(
				'id' => $this->prefix . 'cancellationLimitTime',
				'title' => __('Dynamic Override of Cancellation Limit Time', 'booking-package'),
				'content' => $content,
			));
			
			$content = $document->numberOfAvailableDaysFromToday();
			$screen->add_help_tab(array(
				'id' => $this->prefix . 'numberOfAvailableDaysFromToday',
				'title' => sprintf(__('Dynamic Override of "%s" on Frontend', 'booking-package'), __('Number of Available Days From Today', 'booking-package')),
				'content' => $content,
			));
			
			$content = $document->videos();
			$screen->add_help_tab(array(
				'id'    => $this->prefix . 'videos',
				'title'   => __('Videos', 'booking-package'), 
				'content' => $content,
			));
			
			
			
		}
		
		private function update_memberAccount() {
			
			if (is_null(get_role($this->userRoleName))) {
				
				$roleArray = array('read' => true, 'level_0' => true, 'booking_package' => true);
				$object = add_role($this->userRoleName, 'Booking Package User', $roleArray);
				
			} else {
				
				$object = get_role($this->userRoleName);
				
			}
			
		}
		
		public function createFirstCalendar(){
			
			$siteName = get_bloginfo('name');
			$email = get_bloginfo('admin_email');
			$options = array('email_from' => $email, 'email_to' => $email, 'email_title_from' => $siteName);
			foreach ($options as $key => $value) {
				
				if (get_option($this->prefix . $key, false) === false) {
					
					add_option($this->prefix . $key, $value);
					
				}
				
			}
			
		}
		
		public function setHomePath(){
			
			if (function_exists('get_home_path')) {
				
				$key = $this->prefix."home_path";
				if (get_option($key) === false) {
								
					add_option($key, get_home_path());
						
				} else {
					
					update_option($key, get_home_path());
					
				}
				
			}
			
		}
		
		public function getFontFaceStyle(){
			
			$url = plugin_dir_url( __FILE__ );
			
			#$style = "<style>\n";
			$style = "	@font-face {\n";
			$style .= "		font-family: 'Material Icons';\n";
			$style .= "		font-style: normal;\n";
			$style .= "		font-weight: 400;\n";
			$style .= "		src: url(".$url."iconfont/MaterialIcons-Regular.eot);\n";
			$style .= "		src: local('Material Icons'),\n";
			$style .= "			local('MaterialIcons-Regular'),\n";
			$style .= "			url(".$url."iconfont/MaterialIcons-Regular.woff2) format('woff2'),\n";
			$style .= "			url(".$url."iconfont/MaterialIcons-Regular.woff) format('woff'),\n";
			$style .= "			url(".$url."iconfont/MaterialIcons-Regular.ttf) format('truetype');\n";
			$style .= "	}\n";
			#$style .= "</style>\n";
			return $style;
			
		}
		
		public function getCustomizeStatus($admin, $list = array()) {
			
			$approvedColor = '#98c878';
			$pendingColor = '#f06767';
			$canceledColor = '#f0c267';
			
			$styles = '';
			if ($admin === true) {
				
				$styles .= ":root {--bp-status-approved: " . $approvedColor . "; --bp-status-pending: " . $pendingColor . "; --bp-status-canceled: " . $canceledColor . ";}\n";
				$styles .= "#reservation_usersPanel .approvedLabel {background-color: #e6f4ea !important; background-color: color-mix(in srgb, " . $approvedColor . " 18%, #ffffff) !important; border-color: #c3e2cb !important; border-color: color-mix(in srgb, " . $approvedColor . " 42%, #ffffff) !important; color: #155724 !important; color: color-mix(in srgb, " . $approvedColor . " 72%, #000000) !important;}\n";
				$styles .= "#reservation_usersPanel .pendingLabel {background-color: #f8d7da !important; background-color: color-mix(in srgb, " . $pendingColor . " 18%, #ffffff) !important; border-color: #f1b7bd !important; border-color: color-mix(in srgb, " . $pendingColor . " 42%, #ffffff) !important; color: #721c24 !important; color: color-mix(in srgb, " . $pendingColor . " 72%, #000000) !important;}\n";
				$styles .= "#reservation_usersPanel .canceledLabel {background-color: #fff3cd !important; background-color: color-mix(in srgb, " . $canceledColor . " 18%, #ffffff) !important; border-color: #f5dfa2 !important; border-color: color-mix(in srgb, " . $canceledColor . " 42%, #ffffff) !important; color: #856404 !important; color: color-mix(in srgb, " . $canceledColor . " 72%, #000000) !important;}\n";
				
			} else {
				
				$styles .= "#booking-package_myBookingHistoryTable .approvedLabel {background-color: #e6f4ea; background-color: color-mix(in srgb, " . $approvedColor . " 18%, #ffffff); border-color: #c3e2cb; border-color: color-mix(in srgb, " . $approvedColor . " 42%, #ffffff); color: #155724; color: color-mix(in srgb, " . $approvedColor . " 72%, #000000);}\n";
				$styles .= "#booking-package_myBookingHistoryTable .pendingLabel {background-color: #f8d7da; background-color: color-mix(in srgb, " . $pendingColor . " 18%, #ffffff); border-color: #f1b7bd; border-color: color-mix(in srgb, " . $pendingColor . " 42%, #ffffff); color: #721c24; color: color-mix(in srgb, " . $pendingColor . " 72%, #000000);}\n";
				$styles .= "#booking-package_myBookingHistoryTable .canceledLabel {background-color: #fff3cd; background-color: color-mix(in srgb, " . $canceledColor . " 18%, #ffffff); border-color: #f5dfa2; border-color: color-mix(in srgb, " . $canceledColor . " 42%, #ffffff); color: #856404; color: color-mix(in srgb, " . $canceledColor . " 72%, #000000);}\n";
				
			}
			
			return $styles;
			
		}
		
		public function getStyle($calendarAccount, $list) {
			
			$statusStyle = $this->getCustomizeStatus(false, $list['General']);
			if (intval($calendarAccount['customizeLayoutsBool']) === 1) {
				
				return '<style type="text/css">' . $statusStyle . '</style>';
				
			}
			
			$style = '<style type="text/css">';
			$style .= $statusStyle;
			$style .= "#booking-package-memberActionPanel { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; font-size: ".$list['Design']['booking_package_fontSize']['value']."}\n";
			$style .= "#booking-package_myBookingHistory, #booking-package_myBookingDetailsFroVisitor { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; font-size: ".$list['Design']['booking_package_fontSize']['value']."}\n";
			$style .= "#booking-package_myBookingHistoryTable th, #booking-package_myBookingHistoryTable td { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; font-size: ".$list['Design']['booking_package_fontSize']['value']."}\n";
			$style .= "#booking-package_myBookingDetails { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; font-size: ".$list['Design']['booking_package_fontSize']['value']."}\n";
			$style .= "#booking-package { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; font-size: ".$list['Design']['booking_package_fontSize']['value']."}\n";
			$style .= "#booking-package button { font-size: ".$list['Design']['booking_package_fontSize']['value']."}\n";
			$style .= "#booking-package_durationStay { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_durationStay .bookingDetailsTitle { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_calendarPage { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_scheduleMainPanel { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_courseMainPanel { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage .topPanel { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage .topPanelNoAnimation { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage .daysListPanel { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage .daysListPanelNoAnimation { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage .bottomPanel { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#bottomPanel { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage .selectedDate { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage .courseListPanel { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			
			
			$style .= "#booking-package-loginform { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package-loginform .title_in_form { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package-user-form { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package-user-form .title_in_form { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			
			$style .= "#booking-package-user-edit-form { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package-user-edit-form .title_in_form { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			
			$style .= "#booking-package_inputFormPanel { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_inputFormPanel .title_in_form { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_myBookingDetails .selectedDate { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			
			$style .= "#booking-package_calendarPage .calendar { background-color: ".$list['Design']['booking_package_borderColor']['value']."; }\n";
			$style .= "#booking-package_calendarPage .week_slot { background-color: ".$list['Design']['booking_package_calendarBackgroundColorWithSchedule']['value']."; }\n";
			$style .= "#booking-package_calendarPage .day_slot { background-color: ".$list['Design']['booking_package_calendarBackgroundColorWithSchedule']['value']."; }\n";
			
			$style .= "#booking-package_calendarPage .closingDay { background-color: ".$list['Design']['booking_package_calendarBackgroundColorWithNoSchedule']['value']."; }\n";
			$style .= "#booking-package_calendarPage .pastDay { background-color: ".$list['Design']['booking_package_calendarBackgroundColorWithNoSchedule']['value']."; }\n";
			
			$style .= "#booking-package .selectable_service_slot { background-color: ".$list['Design']['booking_package_scheduleAndServiceBackgroundColor']['value']."; }\n";
			$style .= "#booking-package .selectable_service_slot:hover { background-color: ".$list['Design']['booking_package_mouseHover']['value']."; }\n";
			$style .= "#booking-package .selectable_time_slot { background-color: ".$list['Design']['booking_package_scheduleAndServiceBackgroundColor']['value']."; }\n";
			$style .= "#booking-package .selectable_time_slot:hover { background-color: ".$list['Design']['booking_package_mouseHover']['value']."; }\n";
			
			$style .= "#booking-package_schedulePage .selectable_day_slot { background-color: ".$list['Design']['booking_package_scheduleAndServiceBackgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage .selectPanelError { background-color: ".$list['Design']['booking_package_scheduleAndServiceBackgroundColor']['value']."; }\n";
			$style .= "#booking-package_schedulePage .selectPanelActive { background-color: ".$list['Design']['booking_package_backgroundColorOfSelectedLabel']['value']."; }\n";
			$style .= "#booking-package_schedulePage .selected_day_slot { background-color: ".$list['Design']['booking_package_backgroundColorOfSelectedLabel']['value']."; }\n";
			$style .= "#booking-package_schedulePage .selected_service_slot { background-color: ".$list['Design']['booking_package_backgroundColorOfSelectedLabel']['value']."; }\n";
			$style .= "#booking-package_schedulePage .selectedTimeSlotPanel { background-color: ".$list['Design']['booking_package_backgroundColorOfSelectedLabel']['value']."; }\n";
			
			$style .= "#booking-package_schedulePage .selectable_day_slot:hover { background-color: ".$list['Design']['booking_package_mouseHover']['value']."; }\n";
			$style .= "#booking-package_servicePage { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			$style .= "#booking-package_servicePage .title { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			
			$style .= "#booking-package_servicePage .selectable_day_slot { background-color: ".$list['Design']['booking_package_scheduleAndServiceBackgroundColor']['value']."; }\n";
			$style .= "#booking-package_servicePage .selectPanelError { background-color: ".$list['Design']['booking_package_scheduleAndServiceBackgroundColor']['value']."; }\n";
			$style .= "#booking-package_servicePage .selectPanelActive { background-color: ".$list['Design']['booking_package_backgroundColorOfSelectedLabel']['value']."; }\n";
			$style .= "#booking-package_servicePage .selectable_day_slot:hover { background-color: ".$list['Design']['booking_package_mouseHover']['value']."; }\n";
			
			$style .= "#booking-package_serviceDetails { background-color: ".$list['Design']['booking_package_backgroundColor']['value']."; }\n";
			
			$style .= "#booking-package_calendarPage .pointer:hover { background-color: ".$list['Design']['booking_package_mouseHover']['value']."; }\n";
			$style .= "#booking-package_calendarPage .holidayPanel { background-color: ".$list['Design']['booking_package_backgroundColorOfRegularHolidays']['value']." !important; }\n";
			#$style .= "#booking-package_calendarPage .nationalHoliday { background-color: ".$list['Design']['booking_package_backgroundColorOfNationalHolidays']['value']."; }\n";
			
			$styleList = array(
				"#booking-package .selectable_service_slot",
				"#booking-package .selectable_time_slot",
				"#booking-package_calendarPage .calendar", 
				/**
				"#booking-package_calendarPage .week_slot", 
				"#booking-package_calendarPage .day_slot", 
				**/
				"#booking-package_schedulePage .courseListPanel",
				"#booking-package_schedulePage .selectable_day_slot", 
				"#booking-package_schedulePage .selectPanelError", 
				"#booking-package_schedulePage .daysListPanel", 
				"#booking-package_schedulePage .topPanel", 
				"#booking-package_schedulePage .topPanelNoAnimation", 
				"#booking-package_schedulePage .bottomPanel",
				"#booking-package_schedulePage .bottomPanelForPositionInherit",
				"#booking-package_servicePage .selectable_day_slot", 
				"#booking-package_servicePage .selectPanelError", 
				"#booking-package_servicePage .daysListPanel", 
				"#booking-package_servicePage .topPanel", 
				"#booking-package_servicePage .topPanelNoAnimation", 
				"#booking-package_servicePage .bottomPanel",
				"#booking-package-loginform .title_in_form",
				"#booking-package-user-form .title_in_form",
				"#booking-package-user-edit-form .title_in_form",
				"#booking-package_inputFormPanel .title_in_form",
				"#booking-package_myBookingDetails .selectedDate",
				"#booking-package-loginform .row",
				"#booking-package-user-form .row",
				"#booking-package-user-edit-form .row",
				"#booking-package_inputFormPanel .row",
				"#booking-package_myBookingDetails .row",
				"#booking-package_durationStay .row",
				"#booking-package_myBookingDetailsFroVisitor .row",
				"#booking-package_durationStay .bookingDetailsTitle",
				"#booking-package_serviceDetails .row",
				"#booking-package_serviceDetails .borderColor",
				"#booking-package_servicePage .borderColor",
			);
			for ($i = 0; $i < count($styleList); $i++) {
				
				$style .= $styleList[$i]." { border-color: ".$list['Design']['booking_package_borderColor']['value']."; }\n";
				
			}
			
			$style .= "</style>";
			
			return $style;
			
		}
		
		public function getPhpVersion(){
			
			$v = explode('.', phpversion());
			$phpV = $v[0].".".$v[1];
			return floatval($phpV);
			
		}
		
		public function create_dir() {
			
			$upload_dir = wp_upload_dir();
            $dirname = $upload_dir['basedir'] . '/' . $this->plugin_name;
            if (!file_exists($dirname)) {
            	
            	wp_mkdir_p($dirname);
            	#file_put_contents($dirname . '/test.css', "test");
            	
            }
			
		}
		
		public function wp_insert_site($data){
			
			if (function_exists('get_sites') && class_exists('WP_Site_Query')) {
				
				include_once(ABSPATH . 'wp-admin/includes/plugin.php');
				include_once(ABSPATH . 'wp-includes/ms-functions.php');
				if (is_plugin_active_for_network('booking-package/index.php') === true) {
					
					switch_to_blog($data->id);
					$this->create_database(false);
					$site = "http://" . $data->domain . $data->path;
					if (is_ssl()) {
						
						$site = "https://" . $data->domain . $data->path;
						
					}
					
					$timezone = $this->getTimeZone();
					$setting = $this->setting;
					restore_current_blog();
					
				}
				
			}
			
		}
		
		public function wpmu_new_blog($blog_id, $user_id, $domain, $path, $site_id, $meta){
			
			#var_dump($param);
			if (function_exists('get_sites') && class_exists('WP_Site_Query')) {
				
				include_once(ABSPATH . 'wp-admin/includes/plugin.php');
				include_once(ABSPATH . 'wp-includes/ms-functions.php');
				if (is_plugin_active_for_network('booking-package/index.php') === true) {
					
					switch_to_blog($blog_id);
					$this->create_database();
					restore_current_blog();
					
				}
				
			}
			
		}
		
		public function wp_delete_site($old_site){
			
			if (function_exists('get_sites') && class_exists('WP_Site_Query')) {
				
				include_once(ABSPATH . 'wp-admin/includes/plugin.php');
				include_once(ABSPATH . 'wp-includes/ms-functions.php');
				if (is_plugin_active_for_network('booking-package/index.php') === true) {
					
					switch_to_blog($old_site->id);
					$database = new booking_package_database($this->prefix, null);
					$database->uninstall(true);
					restore_current_blog();
					
				}
				
			}
			
		}
		
		public function delete_blog($blog_id, $drop) {
			
			if (function_exists('get_sites') && class_exists('WP_Site_Query')) {
				
				include_once(ABSPATH . 'wp-admin/includes/plugin.php');
				include_once(ABSPATH . 'wp-includes/ms-functions.php');
				if (is_plugin_active_for_network('booking-package/index.php') === true) {
					
					switch_to_blog($blog_id);
					$database = new booking_package_database($this->prefix, null);
					$database->uninstall(true);
					restore_current_blog();
					
				}
				
			}
			
		}
		
		public function getTimeZone() {
			
			$timezone = get_option($this->prefix . "timezone", null);
			if (is_null($timezone)) {
				
				$timezone = get_option('timezone_string', 'UTC');
				if (is_null($timezone) || strlen($timezone) == 0) {
					
					$timezone = 'UTC';
					
				}
				
				add_option($this->prefix . "timezone", sanitize_text_field($timezone));
				
			}
			$this->timezone = $timezone;
			return $timezone;
			
		}
		
		public function changeTimeFormat($timeFormat) {
			
			if (!is_numeric($timeFormat)) {
				
				return $timeFormat;
				
			}
			
			if (intval($timeFormat) == 12) {
				
				$timeFormat = '12a.m.p.m';
				
			} else if (intval($timeFormat) == 24) {
				
				$timeFormat = '24hours';
				
			}
			
			return $timeFormat;
			
		}
		
		public function isSearchEngineBot() {
			
			$bots = array('Googlebot', 'Bingbot', 'DuckDuckBot', 'YandexBot', 'Baiduspider', );
			$user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
			foreach ($bots as $bot) {
				
				if (stripos($user_agent, $bot) !== false) {
					
					return true;
					
				}
				
			}
			
			return false;
			
		}
		
		public function updateDictionary($calendarAccount, $dictionary) {
			
			if (intval($calendarAccount['customizeLabelsBool']) === 1) {
				
				$customizeLabels = $calendarAccount['customizeLabels'];
				#var_dump($customizeLabels);
				foreach ($customizeLabels as $key => $label) {
					
					if (array_key_exists($key, $dictionary) === true) {
						
						$dictionary[$key] = $label;
						
					}
					
				}
				
			}
			
			return $dictionary;
			
		}
		
		public function getDictionary($mode, $pluginName){
			
			$dictionary = array(
				'Book Now' => __('Book Now', 'booking-package'),
				'Verify' => __('Verify', 'booking-package'),
				'Error' => __('Error', 'booking-package'),
				'Next' => __('Next', 'booking-package'),
				'Service' => __('Service', 'booking-package'),
				'Add' => __('Add', 'booking-package'),
				'Delete' => __('Delete', 'booking-package'),
				'Edit' => __('Edit', 'booking-package'),
				'Change' => __('Change', 'booking-package'),
				'Copy' => __('Copy', 'booking-package'),
				'Calendar' => __('Calendar', 'booking-package'),
				'Return' => __('Return', 'booking-package'),
				'Save' => __('Save', 'booking-package'),
				'Cancel' => __('Cancel', 'booking-package'),
				'Close' => __('Close', 'booking-package'),
				'Update' => __('Update', 'booking-package'),
				'Help' => __('Help', 'booking-package'),
				'Price' => __('Price', 'booking-package'),
				'Attention' => __('Attention', 'booking-package'),
				'Warning' => __('Warning', 'booking-package'),
				'Booking' => __('Booking', 'booking-package'),
				'January' => __('January', 'booking-package'),
				'February' => __('February', 'booking-package'),
				'March' => __('March', 'booking-package'),
				'April' => __('April', 'booking-package'),
				'May' => __('May', 'booking-package'),
				'June' => __('June', 'booking-package'),
				'July' => __('July', 'booking-package'),
				'August' => __('August', 'booking-package'),
				'September' => __('September', 'booking-package'),
				'October' => __('October', 'booking-package'),
				'November' => __('November', 'booking-package'),
				'December' => __('December', 'booking-package'),
				'Jan' => __('Jan', 'booking-package'),
				'Feb' => __('Feb', 'booking-package'),
				'Mar' => __('Mar', 'booking-package'),
				'Apr' => __('Apr', 'booking-package'),
				'Jun' => __('Jun', 'booking-package'),
				'Jul' => __('Jul', 'booking-package'),
				'Aug' => __('Aug', 'booking-package'),
				'Sep' => __('Sep', 'booking-package'),
				'Oct' => __('Oct', 'booking-package'),
				'Nov' => __('Nov', 'booking-package'),
				'Dec' => __('Dec', 'booking-package'),
				'Sunday' => __('Sunday', 'booking-package'),
				'Monday' => __('Monday', 'booking-package'),
				'Tuesday' => __('Tuesday', 'booking-package'),
				'Wednesday' => __('Wednesday', 'booking-package'),
				'Thursday' => __('Thursday', 'booking-package'),
				'Friday' => __('Friday', 'booking-package'),
				'Saturday' => __('Saturday', 'booking-package'),
				'Sun' => __('Sun', 'booking-package'),
				'Mon' => __('Mon', 'booking-package'),
				'Tue' => __('Tue', 'booking-package'),
				'Wed' => __('Wed', 'booking-package'),
				'Thu' => __('Thu', 'booking-package'),
				'Fri' => __('Fri', 'booking-package'),
				'Sat' => __('Sat', 'booking-package'),
				'Booking Date' => __('Booking Date', 'booking-package'),
				'Booking date' => __('Booking Date', 'booking-package'),
				'Arrival (Check-in)' => __('Arrival (Check-in)', 'booking-package'),
				'Departure (Check-out)' => __('Departure (Check-out)', 'booking-package'),
				'Arrival' => __('Arrival', 'booking-package'),
				'Departure' => __('Departure', 'booking-package'),
				'Check-in' => __('Check-in', 'booking-package'),
				'Check-out' => __('Check-out', 'booking-package'),
				'%s guest' => __('%s guest', 'booking-package'),
				'%s guests' => __('%s guests', 'booking-package'),
				'Guests' => __('Guests', 'booking-package'),
				'Total Number of Guests' => __('Total Number of Guests', 'booking-package'),
				'Total Length of Stay' => __('Total Length of Stay', 'booking-package'),
				'Total number of nights' => __('Total number of nights', 'booking-package'),
				'Additional fees' => __('Additional fees', 'booking-package'),
				'Room charges' => __('Room charges', 'booking-package'),
				'Option charges' => __('Option charges', 'booking-package'),
				'Accommodation fees' => __('Accommodation fees', 'booking-package'),
				'Subtotal' => __('Subtotal', 'booking-package'),
				'Total Number of Options' => __('Total Number of Options', 'booking-package'),
				'Total Amount' => __('Total Amount', 'booking-package'),
				'Summary' => __('Summary', 'booking-package'),
				'%s night %s days' => __('%s night %s days', 'booking-package'),
				'%s nights %s days' => __('%s nights %s days', 'booking-package'),
				'night' => __('night', 'booking-package'),
				'nights' => __('nights', 'booking-package'),
				'Night' => __('Night', 'booking-package'),
				'Nights' => __('Nights', 'booking-package'),
				'room' => __('room', 'booking-package'),
				'rooms' => __('rooms', 'booking-package'),
				'Options' => __('Options', 'booking-package'),
				'Title' => __('Title', 'booking-package'),
				'Closed' => __('Closed', 'booking-package'),
				'Booking Details' => __('Booking Details', 'booking-package'),
				'Submission date' => __('Submission date', 'booking-package'),
				'Clear' => __('Clear', 'booking-package'),
				'person' => __('person', 'booking-package'),
				'people' => __('people', 'booking-package'),
				'Select a Date' => __('Select a Date', 'booking-package'),
				'Get a Paid Subscription' => __('Get a Paid Subscription', 'booking-package'),
				'Paid plan subscription required.' => __('Paid plan subscription required.', 'booking-package'),
				'%s Slots Left' => __('%s Slots Left', 'booking-package'),
				'An unknown cause of error occurred' => __('An unknown cause of error occurred', 'booking-package'),
				'Status' => __('Status', 'booking-package'),
				'approved' => __("approved", 'booking-package'),
				'pending' => __('pending', 'booking-package'),
				'canceled' => __('canceled', 'booking-package'),
				'Taxes' => __('Taxes', 'booking-package'),
				'Can we really cancel your booking?' => __('Can we really cancel your booking?', 'booking-package'),
				'We have canceled your booking.' => __('We have canceled your booking.', 'booking-package'),
				'Surcharge and Tax' => __('Surcharge and Tax', 'booking-package'),
				'Surcharge' => __('Surcharge', 'booking-package'),
				'Extra Charges' => __('Extra Charges', 'booking-package'),
				'Tax' => __('Tax', 'booking-package'),
				'Select' => __('Select', 'booking-package'),
				'Unselected' => __('Unselected', 'booking-package'),
				'%s:%s a.m.' => __('%s:%s a.m.', 'booking-package'),
				'%s:%s p.m.' => __('%s:%s p.m.', 'booking-package'),
				'%s:%s am' => __('%s:%s am', 'booking-package'),
				'%s:%s pm' => __('%s:%s pm', 'booking-package'),
				'%s:%s AM' => __('%s:%s AM', 'booking-package'),
				'%s:%s PM' => __('%s:%s PM', 'booking-package'),
				'Update status' => __('Update status', 'booking-package'),
				'Add a new room' => __('Add a new room', 'booking-package'),
				'Enabled' => __('Enabled', 'booking-package'),
				'Disabled' => __('Disabled', 'booking-package'),
				'Remaining' => __('Remaining', 'booking-package'),
				'The required total number of people must be %s or less.' => __('The required total number of people must be %s or less.', 'booking-package'),
				'The required total number of people must be %s or more.' => __('The required total number of people must be %s or more.', 'booking-package'),
				'The total number of people must be %s or less.' => __('The total number of people must be %s or less.', 'booking-package'),
				'The total number of people must be %s or more.' => __('The total number of people must be %s or more.', 'booking-package'),
				'%s to %s' => __('%s to %s', 'booking-package'),
				'From %s to %s' => __('From %s to %s', 'booking-package'),
				'Coupons' => __('Coupons', 'booking-package'),
				'Coupon code' => __('Coupon code', 'booking-package'),
				'Coupon' => __('Coupon', 'booking-package'),
				'Discount' => __('Discount', 'booking-package'),
				'Apply' => __('Apply', 'booking-package'),
				' to ' => __(' to ', 'booking-package'),
				'Booking failed. Please try again.' => __('Booking failed. Please try again.', 'booking-package'), 
				'Processing...' => __('Processing...', 'booking-package'),
				'Pay Locally' => __('Pay Locally', 'booking-package'),
				'Pay with %s' => __('Pay with %s', 'booking-package'), 
				'Pay with Credit Card' => __('Pay with Credit Card', 'booking-package'),
				'Pay with Stripe' => __('Pay with Credit Card', 'booking-package'),
				'Pay with PayPal' => __('Pay with PayPal', 'booking-package'),
				'Pay at Convenience Store' => __('Pay at Convenience Store', 'booking-package'),
				'Pay at Convenience Store (via Stripe)' => __('Pay at Convenience Store', 'booking-package'),
				'Usernames can only contain lowercase letters (a-z) and numbers.' => __('Usernames can only contain lowercase letters (a-z) and numbers.', 'booking-package'),
				'Please enter a valid email address.' => __('Please enter a valid email address.', 'booking-package'),
				'Please enter a valid password.' => __('Please enter a valid password.', 'booking-package'),
				'Deprecated' => __('Deprecated', 'booking-package'),
				'The total number of guests must be %s or less.' => __('The total number of guests must be %s or less.', 'booking-package'),
				'Range of booking options' => __('Range of booking options', 'booking-package'),
				'Per each booking date' => __('Per each booking date', 'booking-package'),
				'Per booking process' => __('Per booking process', 'booking-package'),
				'"%s"' => __('"%s"', 'booking-package'),
				'"%s" and "%s"' => __('"%s" and "%s"', 'booking-package'),
				'Please fill in your details' => __('Please fill in your details', 'booking-package'),
				'Please confirm your details' => __('Please confirm your details', 'booking-package'),
				'Booking Completed' => __('Booking Completed', 'booking-package'),
				'Select Payment Method' => __('Select Payment Method', 'booking-package'),
				'Payment Method' => __('Payment Method', 'booking-package'),
				'Credit Card' => __('Credit Card', 'booking-package'),
				'Convenience Store' => __('Convenience Store', 'booking-package'), 
				'Sign In' => __('Sign In', 'booking-package'),
				'Sign Out' => __('Sign Out', 'booking-package'),
				'Create Account' => __('Create Account', 'booking-package'),
				'Edit My Profile' => __('Edit My Profile', 'booking-package'),
				'Booking History' => __('Booking History', 'booking-package'),
				'Please select a service' => __('Please select a service', 'booking-package'),
				'Service Details' => __('Service Details', 'booking-package'),
				'Hello, %s' => __('Hello, %s', 'booking-package'),
				'Sign Up' => __('Sign Up', 'booking-package'),
				'Register' => __('Register', 'booking-package'),
				'Cancel Booking' => __('Cancel Booking', 'booking-package'),
				'Next Page' => __('Next Page', 'booking-package'),
				'Change Password' => __('Change Password', 'booking-package'),
				'Update Profile' => __('Update Profile', 'booking-package'),
				'Username' => __('Username', 'booking-package'),
				'Email' => __('Email', 'booking-package'),
				'Password' => __('Password', 'booking-package'),
				'Custom Fields' => __('Custom Fields', 'booking-package'),
				'Local Payment' => __('Local Payment', 'booking-package'),
				'Type' => __('Type', 'booking-package'),
				'Please select at least one guest.' => __('Please select at least one guest.', 'booking-package'),
			);
			
			
			if ($mode == "booking_package_booked_customers") {
				
				$dictionary['Download CSV'] = __("Download CSV", 'booking-package');
				$dictionary['Timezone'] = __("Timezone", 'booking-package');
				$dictionary['Booking'] = __("Booking", 'booking-package');
				$dictionary['There are no time slots.'] = __('There are no time slots.', 'booking-package');
				$dictionary['There are no customers.'] = __('There are no customers.', 'booking-package');
				$dictionary['This booking was paid via %s. Will the payment be refunded to the customer?'] = __('This booking was paid via %s. Will the payment be refunded to the customer?', 'booking-package');
				$dictionary['Will emails be sent to both customers and admins?'] = __('Will emails be sent to both customers and admins?', 'booking-package');
				$dictionary['Are you sure you want to delete this booking?'] = __('Are you sure you want to delete this booking?', 'booking-package');
				$dictionary['Please create a service.'] = __('Please create a service.', 'booking-package');
				$dictionary['The user was not found.'] = __('The user was not found.', 'booking-package');
				$dictionary['Payment Method'] = __('Payment Method', 'booking-package');
				$dictionary['Payment ID'] = __('Payment ID', 'booking-package');
				$dictionary['Search Bookings'] = __('Search Bookings', 'booking-package');
				$dictionary['Search'] = __('Search', 'booking-package');
				$dictionary['Clear'] = __('Clear', 'booking-package');
				$dictionary['Calendar'] = __('Calendar', 'booking-package');
				$dictionary['Service'] = __('Service', 'booking-package');
				$dictionary['Amount'] = __('Amount', 'booking-package');
				$dictionary['Payment'] = __('Payment', 'booking-package');
				$dictionary['Back to Calendar'] = __('Back to Calendar', 'booking-package');
				$dictionary['All Calendars'] = __('All Calendars', 'booking-package');
				$dictionary['Current Calendar'] = __('Current Calendar', 'booking-package');
				$dictionary['Search by name, email, username, IP address, or booking ID'] = __('Search by name, email, username, IP address, or booking ID', 'booking-package');
				$dictionary['ID'] = __('ID', 'booking-package');
				$dictionary['Time'] = __('Time', 'booking-package');
				$dictionary['Booking Date'] = __('Booking Date', 'booking-package');
				$dictionary['Calendar / Service'] = __('Calendar / Service', 'booking-package');
				$dictionary['Customer'] = __('Customer', 'booking-package');
				$dictionary['Amount / Payment'] = __('Amount / Payment', 'booking-package');
				$dictionary['Status'] = __('Status', 'booking-package');
				$dictionary['Details'] = __('Details', 'booking-package');
				$dictionary['No matching bookings found.'] = __('No matching bookings found.', 'booking-package');
				$dictionary['Previous'] = __('Previous', 'booking-package');
				$dictionary['Next'] = __('Next', 'booking-package');
				$dictionary['Page %s of %s'] = __('Page %s of %s', 'booking-package');
				$dictionary['%s results found'] = __('%s results found', 'booking-package');
				$dictionary['All Statuses'] = __('All Statuses', 'booking-package');
				$dictionary['Approved'] = __('Approved', 'booking-package');
				$dictionary['Pending'] = __('Pending', 'booking-package');
				$dictionary['Canceled'] = __('Canceled', 'booking-package');
				$dictionary['Local Payment'] = __('Local Payment', 'booking-package');
				$dictionary['IP Address'] = __('IP Address', 'booking-package');
				$dictionary['Form Fields'] = __('Form Fields', 'booking-package');
				$dictionary['Guests'] = __('Guests', 'booking-package');
				$dictionary['Date'] = __('Date', 'booking-package');
				
			} else if ($mode == "schedule_page") {
				
				$dictionary['General'] = __('General', 'booking-package');
				$dictionary['Form'] = __('Form', 'booking-package');
				$dictionary['User'] = __('User', 'booking-package');
				$dictionary['Themes'] = __('Themes', 'booking-package');
				$dictionary['Charges'] = __('Charges', 'booking-package');
				$dictionary['Published'] = __("Published", 'booking-package');
				$dictionary['Publication Date'] = __("Publication Date", 'booking-package');
				$dictionary['Paused'] = __("Paused", 'booking-package');
				$dictionary['Delete Instance'] = __("Delete Instance", 'booking-package');
				$dictionary['Set the Publication Date'] = __("Set the Publication Date", 'booking-package');
				$dictionary['Publication'] = __("Publication", 'booking-package');
				$dictionary['Period'] = __("Period", 'booking-package');
				$dictionary['Data Range'] = __("Data Range", 'booking-package');
				$dictionary['Every %s'] = __('Every %s', 'booking-package');
				$dictionary['Time'] = __('Time', 'booking-package');
				$dictionary['hour'] = __('hour', 'booking-package');
				$dictionary['hours'] = __('hours', 'booking-package');
				$dictionary['minutes'] = __('minutes', 'booking-package');
				$dictionary['Email Address'] = __('Email Address', 'booking-package');
				$dictionary['Booking Deadline'] = __('Booking Deadline', 'booking-package');
				$dictionary['Remaining'] = __('Remaining', 'booking-package');
				$dictionary['Available Slots'] = __('Available Slots', 'booking-package');
				$dictionary['Remaining Slots'] = __('Remaining Slots', 'booking-package');
				$dictionary['Available Rooms'] = __('Available Rooms', 'booking-package');
				$dictionary['Remaining Rooms'] = __('Remaining Rooms', 'booking-package');
				$dictionary['%s min before'] = __('%s min before', 'booking-package');
				$dictionary['%s min'] = __('%s min', 'booking-package');
				$dictionary['Choose %s'] = __('Choose %s', 'booking-package');
				$dictionary['Select Booking Calendar Type'] = __('Select Booking Calendar Type', 'booking-package');
				$dictionary['Do you delete the "%s"?'] = __('Do you delete the "%s"?', 'booking-package');
				$dictionary['Status'] = __('Status', 'booking-package');
				$dictionary['Shortcode'] = __('Shortcode', 'booking-package');
				$dictionary['Name'] = __('Name', 'booking-package');
				$dictionary['Description'] = __('Description', 'booking-package');
				$dictionary['Active'] = __('Active', 'booking-package');
				$dictionary['Price'] = __('Price', 'booking-package');
				$dictionary['Duration Time'] = __('Duration Time', 'booking-package');
				$dictionary['Value'] = __('Value', 'booking-package');
				$dictionary['Required'] = __('Required', 'booking-package');
				$dictionary['Type'] = __('Type', 'booking-package');
				$dictionary['Options'] = __('Options', 'booking-package');
				$dictionary['Update Order'] = __('Update Order', 'booking-package');
				$dictionary['Do you copy the "%s"?'] = __('Do you copy the "%s"?', 'booking-package');
				$dictionary['Do you delete the "%s"?'] = __('Do you delete the "%s"?', 'booking-package');
				$dictionary['Disable'] = __('Disable', 'booking-package');
				$dictionary['Enable'] = __('Enable', 'booking-package');
				$dictionary['New'] = __('New', 'booking-package');
				$dictionary['Approved'] = __('Approved', 'booking-package');
				$dictionary['Pending'] = __('Pending', 'booking-package');
				$dictionary['Updated'] = __('Updated', 'booking-package');
				$dictionary['Reminder'] = __('Reminder', 'booking-package');
				$dictionary['Canceled'] = __('Canceled', 'booking-package');
				$dictionary['Deleted'] = __('Deleted', 'booking-package');
				$dictionary['Subject'] = __('Subject', 'booking-package');
				$dictionary['Content'] = __('Content', 'booking-package');
				$dictionary['Date'] = __('Date', 'booking-package');
				$dictionary['Maximum number of people staying in one room'] = __('Maximum number of people staying in one room', 'booking-package');
				$dictionary['Include children in the maximum number of people in the room'] = __('Include children in the maximum number of people in the room', 'booking-package');
				$dictionary['Exclude'] = __('Exclude', 'booking-package');
				$dictionary['Include'] = __('Include', 'booking-package');
				$dictionary['Warning'] = __('Warning', 'booking-package');
				$dictionary['Time Slot Bookings'] = __('Time Slot Bookings', 'booking-package');
				$dictionary['Multi-night Bookings'] = __('Multi-night Bookings', 'booking-package');
				$dictionary['Time Slot Bookings (e.g., hair salon, hospital)'] = __('Time Slot Bookings (e.g., hair salon, hospital)', 'booking-package');
				$dictionary['Multi-night Bookings (e.g., accommodations like hotels)'] = __('Multi-night Bookings (e.g., accommodations like hotels)', 'booking-package');
				$dictionary['[%s] is inserting "%s"'] = __('[%s] is inserting "%s"', 'booking-package');
				$dictionary['Number of Available Days From Today'] = __('Number of Available Days From Today', 'booking-package');
				$dictionary['Unavailable days from today'] = __('Unavailable days from today', 'booking-package');
				$dictionary['Refresh Token'] = __('Refresh Token', 'booking-package');
				$dictionary['Cancellation URL'] = __('Cancellation URL', 'booking-package');
				$dictionary['Received URL'] = __('Received URL', 'booking-package');
				$dictionary['Customer details'] = __('Customer details', 'booking-package');
				$dictionary['URL of customer details for administrator'] = __('URL of customer details for administrator', 'booking-package');
				$dictionary['Public Holiday'] = __('Public Holiday', 'booking-package');
				$dictionary['Open'] = __('Open', 'booking-package');
				$dictionary['Surcharges'] = __('Surcharges', 'booking-package');
				$dictionary['Payment Method'] = __('Payment Method', 'booking-package');
				$dictionary['Stop'] = __('Stop', 'booking-package');
				$dictionary['You can use the following shortcodes in the content editor.'] = __('You can use the following shortcodes in the content editor.', 'booking-package');
				$dictionary['Weekly Schedule Templates'] = __('Weekly Schedule Templates', 'booking-package');
				$dictionary['Select Multiple Days'] = __('Select Multiple Days', 'booking-package');
				$dictionary['Multiple Days'] = __('Multiple Days', 'booking-package');
				$dictionary['Add Time Slots'] = __('Add Time Slots', 'booking-package');
				$dictionary['Coupon name'] = __('Coupon name', 'booking-package');
				$dictionary['Add New Item'] = __('Add New Item', 'booking-package');
				$dictionary['Select All Time Slots'] = __('Select All Time Slots', 'booking-package');
				$dictionary['Specify the Time Slots for Each Day of the Week'] = __ ('Specify the Time Slots for Each Day of the Week', 'booking-package');
				$dictionary['This schedule has not been perfectly deleted.'] = __('This schedule has not been perfectly deleted.', 'booking-package');
				$dictionary['Delete the schedules perfectly'] = __('Delete the schedules perfectly', 'booking-package');
				$dictionary['Discount value'] = __('Discount value', 'booking-package');
				$dictionary['Booking date and time'] = __('Booking date and time', 'booking-package');
				$dictionary['Booking date'] = __('Booking date', 'booking-package');
				$dictionary['Booking time'] = __('Booking time', 'booking-package');
				$dictionary['Booking title'] = __('Booking title', 'booking-package');
				$dictionary['Timezone'] = __("Timezone", 'booking-package');
				$dictionary['Schedules'] = __("Schedules", 'booking-package');
				$dictionary['Number of rooms available'] = __("Number of rooms available", 'booking-package');
				$dictionary['Last %s Days'] = __("Last %s Days", 'booking-package');
				$dictionary['%s or %s'] = __("%s or %s", 'booking-package');
				$dictionary['You changed to a value less than the current "%s".'] = __('You changed to a value less than the current "%s".', 'booking-package');
				$dictionary['Services'] = __('Services', 'booking-package');
				$dictionary['Closing Days'] = __('Closing Days', 'booking-package');
				$dictionary['Form Fields'] = __('Form Fields', 'booking-package');
				$dictionary['Services excluded guests'] = __('Services excluded guests', 'booking-package');
				$dictionary['Services excluded guests and costs'] = __('Services excluded guests and costs', 'booking-package');
				$dictionary['Per all booking days'] = __('Per all booking days', 'booking-package');
				$dictionary['Per day'] = __('Per day', 'booking-package');
				$dictionary['Per one booking'] = __('Per one booking', 'booking-package');
				$dictionary['Per one booking for all guests'] = __('Per one booking for all guests', 'booking-package');
				$dictionary['Tax rate'] = __('Tax rate', 'booking-package');
				$dictionary['Fixed tax amount'] = __('Fixed tax amount', 'booking-package');
				$dictionary['Taxation method'] = __("Taxation method", 'booking-package');
				$dictionary['Excluding tax'] = __("Excluding tax", 'booking-package');
				$dictionary['Including tax'] = __("Including tax", 'booking-package');
				$dictionary['Display format: %s'] = __("Display format: %s", 'booking-package');
				$dictionary['Prices'] = __("Prices", 'booking-package');
				$dictionary['Number of Guests'] = __("Number of Guests", 'booking-package');
				$dictionary['Price adjustment for "%s" based on selected number of guests'] = __('Price adjustment for "%s" based on selected number of guests', 'booking-package');
				$dictionary['Insert a booking confirmation form between the booking form and the booking completion form'] = __('Insert a booking confirmation form between the booking form and the booking completion form', 'booking-package');
				$dictionary['Per day'] = __("Per day", 'booking-package');
				$dictionary['Per one booking'] = __("Per one booking", 'booking-package');
				$dictionary['Per one booking for all guests'] = __("Per one booking for all guests", 'booking-package');
				$dictionary['Select multiple days to add booking time slots.'] = __("Select multiple days to add booking time slots.", 'booking-package');
				$dictionary['Are you sure you want to delete the selected days?'] = __("Are you sure you want to delete the selected days?", 'booking-package');
				$dictionary['Based on the value of %s, schedules will be re-registered on %s.'] = __('Based on the value of %s, schedules will be re-registered on %s.', 'booking-package');
				$dictionary['Based on the value of %s, schedules will be re-registered from %s to %s.'] = __('Based on the value of %s, schedules will be re-registered from %s to %s.', 'booking-package');
				$dictionary['Enable This Item'] = __('Enable This Item', 'booking-package');
				$dictionary['Title of "%s"'] = __('Title of "%s"', 'booking-package');
				$dictionary['Pay with Stripe'] = __('Pay with Stripe', 'booking-package');
				$dictionary['Pay at Convenience Store'] = __('Pay at Convenience Store', 'booking-package');
				$dictionary['Reset'] = __("Reset", 'booking-package');
				$dictionary['%s labels'] = __("%s labels", 'booking-package');
				$dictionary['CSS class selector:'] = __("CSS class selector:", 'booking-package');
				$dictionary['Customize'] = __("Customize", 'booking-package');
				$dictionary['Labels'] = __("Labels", 'booking-package');
				$dictionary['Buttons'] = __("Buttons", 'booking-package');
				$dictionary['Layouts'] = __("Layouts", 'booking-package');
				$dictionary['Calendar'] = __("Calendar", 'booking-package');
				$dictionary['Time slots'] = __("Time slots", 'booking-package');
				$dictionary['Preview'] = __("Preview", 'booking-package');
				$dictionary['Previous available day'] = __("Previous available day", 'booking-package');
				$dictionary['Next available day'] = __("Next available day", 'booking-package');
				$dictionary['Return from the form'] = __("Return from the form", 'booking-package');
				$dictionary['Pseudo-class'] = __("Pseudo-class", 'booking-package');
				$dictionary['Left Arrow'] = __('Left Arrow', 'booking-package');
				$dictionary['Right Arrow'] = __('Right Arrow', 'booking-package');
				$dictionary['Font Size'] = __('Font Size', 'booking-package');
				$dictionary['Font color'] = __('Font color', 'booking-package');
				$dictionary['Background Color'] = __('Background Color', 'booking-package');
				$dictionary['Border color'] = __('Border color', 'booking-package');
				$dictionary['Cancel a booking by your customer'] = __("Cancel a booking by your customer", 'booking-package');
				$dictionary['Booking reminder'] = __("Booking reminder", 'booking-package');
				$dictionary['Changing the values of the following items will not be reflected in already published schedules.'] = __('Changing the values of the following items will not be reflected in already published schedules.', 'booking-package');
				$dictionary['The changed values will be reflected in new schedules published in the future.'] = __('The changed values will be reflected in new schedules published in the future.', 'booking-package');
				$dictionary['Items to be changed: %s'] = __('Items to be changed: %s', 'booking-package');
				$dictionary['To modify already published schedules, adjustments to the values saved for the respective day need to be made in the "%s" tab.'] = __('To modify already published schedules, adjustments to the values saved for the respective day need to be made in the "%s" tab.', 'booking-package');
				$dictionary['The cancellation URL shortcode has been inserted into the text area.'] = __("The cancellation URL shortcode has been inserted into the text area.", 'booking-package');
				$dictionary['Please enable the "%s" item in the "Settings" tab.'] = __('Please enable the "%s" item in the "Settings" tab.', 'booking-package');
				$dictionary['Despite having valid items, the functionality of "%s" is disabled.'] = __('Despite having valid items, the functionality of "%s" is disabled.', 'booking-package');
				$dictionary["If you choose Select, Check, or Radio for the '%s' field, you need to add values to the '%s' field."] = __("If you choose Select, Check, or Radio for the '%s' field, you need to add values to the '%s' field.", 'booking-package');
				$dictionary['Advanced: Dynamically override values via filter hooks.'] = __("Advanced: Dynamically override values via filter hooks.", 'booking-package');
				$dictionary['Note: %s'] = __("Note: %s", 'booking-package');
				$dictionary['Service and Guest Pricing Calculation'] = __("Service and Guest Pricing Calculation", 'booking-package');
				
			} else if ($mode == "setting_page") {
				
				$dictionary['Email Address'] = __('Email Address', 'booking-package');
				$dictionary['Manage Billing'] = __('Manage Billing', 'booking-package');
				$dictionary['Cancel Subscription'] = __('Cancel Subscription', 'booking-package');
				$dictionary['Update Subscription'] = __("Update Subscription", 'booking-package');
				$dictionary['Value'] = __('Value', 'booking-package');
				$dictionary['Type'] = __('Type', 'booking-package');
				$dictionary['Subscription Status'] = __('Subscription Status', 'booking-package');
				$dictionary['Subscription ID'] = __('Subscription ID', 'booking-package');
				$dictionary['Expiration Date'] = __('Expiration Date', 'booking-package');
				$dictionary['Your email'] = __('Your email', 'booking-package');
				$dictionary['Do you delete the "%s"?'] = __('Do you delete the "%s"?', 'booking-package');
				$dictionary['Do you really cancel the subscription?'] = __('Do you really cancel the subscription?', 'booking-package');
				$dictionary['General'] = __('General', 'booking-package');
				$dictionary['Country'] = __('Country', 'booking-package');
				$dictionary['Selected country'] = __('Selected country', 'booking-package');
				$dictionary['Frequently used countries'] = __('Frequently used countries', 'booking-package');
				$dictionary['Other countries'] = __('Other countries', 'booking-package');
				$dictionary['There are blank fields.'] = __('There are blank fields.', 'booking-package');
				$dictionary['Subject'] = __('Subject', 'booking-package');
				$dictionary['Content'] = __('Content', 'booking-package');
				$dictionary['General'] = __('General', 'booking-package');
				$dictionary['Design'] = __('Design', 'booking-package');
				$dictionary['Date'] = __('Date', 'booking-package');
				$dictionary['Email'] = __('Email', 'booking-package');
				$dictionary['IP Address'] = __('IP Address', 'booking-package');
				$dictionary['Refresh Token'] = __('Refresh Token', 'booking-package');
				$dictionary['Active'] = __('Active', 'booking-package');
				$dictionary['Renewal Failed'] = __('Renewal Failed', 'booking-package');
				$dictionary['Inactive'] = __('Inactive', 'booking-package');
				$dictionary['Canceled'] = __('Canceled', 'booking-package');
				$dictionary['Not subscribed'] = __('Not subscribed', 'booking-package');
				$dictionary['The subscription has been canceled, so the paid subscription will end after the current expiration date unless this plugin is uninstalled.'] = __('The subscription has been canceled, so the paid subscription will end after the current expiration date unless this plugin is uninstalled.', 'booking-package');
				$dictionary['Reset the subscription immediately.'] = __('Reset the subscription immediately.', 'booking-package');
				$dictionary['Resetting the subscription will deactivate all premium features. Are you sure you want to reset the subscription?'] = __('Resetting the subscription will deactivate all premium features. Are you sure you want to reset the subscription?', 'booking-package');
				$dictionary['Saved'] = __('Saved', 'booking-package');
				$dictionary['Copied!'] = __('Copied!', 'booking-package');
				$dictionary['Copy failed'] = __('Copy failed', 'booking-package');
				
			} else if ($mode == "Upgrade_js") {
				
				
				
			} else if ($mode == "booking_package_front_end") {
				
				$dictionary['Please fill in your details'] = __('Please fill in your details', 'booking-package');
				$dictionary['Please confirm your details'] = __('Please confirm your details', 'booking-package');
				$dictionary['Booking Completed'] = __('Booking Completed', 'booking-package');
				$dictionary['Credit Card'] = __('Credit Card', 'booking-package');
				$dictionary['Service is not registered. '] = __('Service is not registered. ', 'booking-package');
				$dictionary['Submit Payment'] = __('Submit Payment', 'booking-package');
				$dictionary['Sign In'] = __('Sign In', 'booking-package');
				$dictionary['Cancel Booking'] = __('Cancel Booking', 'booking-package');
				$dictionary['Next'] = __('Next', 'booking-package');
				$dictionary['Next Page'] = __('Next Page', 'booking-package');
				$dictionary['You have not selected anything'] = __('You have not selected anything', 'booking-package');
				$dictionary['Select option'] = __("Select option", 'booking-package');
				$dictionary['Select Payment Method'] = __('Select Payment Method', 'booking-package');
				$dictionary['Pay with Credit Card'] = __('Pay with Credit Card', 'booking-package');
				$dictionary['Pay with PayPal'] = __('Pay with PayPal', 'booking-package');
				$dictionary['Pay at Convenience Store'] = __('Pay at Convenience Store', 'booking-package');
				$dictionary['Do you really want to delete the license as a member?'] = __('Do you really want to delete the license as a member?', 'booking-package');
				$dictionary['We sent a verification code to the following address.'] = __('We sent a verification code to the following address.', 'booking-package');
				$dictionary['Lost your password?'] = __('Lost your password?', 'booking-package');
				$dictionary['Added a Coupon'] = __('Added a Coupon', 'booking-package');
				
			} else if ($mode == 'user_management') {
				
				$dictionary['Allow User Accounts'] = __('Allow User Accounts', 'booking-package');
				$dictionary['Reject bookings from non-registered users'] = __('Reject bookings from non-registered users', 'booking-package');
				$dictionary['Enable customer registration'] = __('Enable customer registration', 'booking-package');
				$dictionary['Send email verification for registration and profile updates'] = __('Send email verification for registration and profile updates', 'booking-package');
				$dictionary['Accept subscribers as users'] = __('Accept subscribers as users', 'booking-package');
				$dictionary['Accept contributors as users'] = __('Accept contributors as users', 'booking-package');
				$dictionary['Toolbar'] = __('Toolbar', 'booking-package');
				$dictionary['Show Toolbar'] = __('Show Toolbar', 'booking-package');
				$dictionary['Enable "Lost Password" feature'] = __('Enable "Lost Password" feature', 'booking-package');
				$dictionary['Add New Item'] = __('Add New Item', 'booking-package');
				$dictionary['Update Order'] = __('Update Order', 'booking-package');
				$dictionary['Username'] = __('Username', 'booking-package');
				$dictionary['Email'] = __('Email', 'booking-package');
				$dictionary['Password'] = __('Password', 'booking-package');
				$dictionary['If you select Select, Check, or Radio in %s, you need to add a value to %s.'] = __('If you select Select, Check, or Radio in %s, you need to add a value to %s.', 'booking-package');
				
			}
			
			return $dictionary;
			
		}
		
		
	}
	
	class booking_package_widget extends WP_Widget{
		
		public $plugin_name = 'booking-package';
		
		public $prefix = 'booking_package_';
		
		public $userRoleName = 'booking_package_' . 'member';
		
		public $setting = null;
		
		public $currencies = null;
		
		public function __construct() {
			
			$this->setting = new booking_package_setting($this->prefix, $this->plugin_name, $this->userRoleName);
			
			$this->currencies = $this->setting->getCurrencies();
			#var_dump($locale);
			$textdomain = load_plugin_textdomain($this->plugin_name, false, dirname( plugin_basename( __FILE__ ) ) . '/languages');
			$widget_options = array(
		        'classname'                     => 'booking_package_widget',
		        'description'                   => 'Booking system works within the widget.',
		        'customize_selective_refresh'   => true,
		    );
		    
		    parent::__construct( 'booking_package_widget', 'Booking Package', $widget_options);
			
		}
		
		public function widget($args, $instance){
	        
	        if (is_active_widget(false, false, $this->id_base, true)) {
	        	
	        	$defaults = array("calendarKey" => null);
		        $instance = wp_parse_args((array) $instance, $defaults);
		        #var_dump($instance);
		        $shortcodes = 0;
		        if (isset($_REQUEST['shortcodes_for_booking_package'])) {
		        	
		        	$shortcodes = intval($_REQUEST['shortcodes_for_booking_package']);
		        	
		        }
		        $booking_package = new BOOKING_PACKAGE($shortcodes, true);
		        $account = array('id' => 0);
		        if (!is_null($instance['calendarKey'])) {
		        	
		        	$account['id'] = intval($instance['calendarKey']);
		        	
		        } else {
		        	
			        $schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
			        $accountList = $schedule->getCalendarAccountListData();
			        foreach ((array) $accountList as $key => $value) {
			        	
			        	$account['id'] = intval($value['key']);
			        	break;
			        	
			        }
		        	
		        }
		        
		        $html = $booking_package->booking_package_front_end($account);
		        echo $html;
	        	
	        }
	        
	    }
	    
	    public function form($instance){
	        
	        
	        $defaults = array("calendarKey" => null);
	        $instance = wp_parse_args((array) $instance, $defaults);
	        $calendarKey = 0;
	        if (!is_null($instance['calendarKey'])) {
	        	
	        	$calendarKey = intval($instance['calendarKey']);
	        	
	        }
	        
			$schedule = new booking_package_schedule($this->prefix, $this->plugin_name, $this->currencies, $this->userRoleName);
	        $accountList = $schedule->getCalendarAccountListData();
	        echo '<p style="">';
	        echo _e('Booking Calendar :', $this->plugin_name);
	        echo '<select id="'.$this->get_field_id('calendarKey').'" name="'.$this->get_field_name('calendarKey').'" style="margin-left: 1em;">';
	        foreach ((array) $accountList as $key => $value) {
	        	
	        	if ($calendarKey == intval($value['key'])) {
	        		
	        		echo '<option value="'.intval($value['key']).'" selected>' . esc_html( $value['name'] ) . '</option>';
	        		
	        	} else {
	        		
	        		echo '<option value="'.intval($value['key']).'">' . esc_html( $value['name'] ) . '</option>';
	        		
	        	}
	        	
	        	
	        }
	        echo '</select></p>';
	        
	    }
		
	    public function update($new_instance, $old_instance){
	        
	        $instance = $old_instance;
	        $instance['calendarKey'] = sanitize_text_field($new_instance['calendarKey']);
			return $instance;
	        
	    }
		
	}
	
	$booking_package = new BOOKING_PACKAGE(0, false);
	
?>