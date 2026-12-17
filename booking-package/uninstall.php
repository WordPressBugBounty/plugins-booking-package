<?php
	// if uninstall.php is not called by WordPress, die
	if(!defined('WP_UNINSTALL_PLUGIN')){
		die;
	}
	
	define("BOOKING_PACKAGE_EXTENSION_URL", "https://saasproject.net/api/1.7/");
	
	class BOOKING_PACKAGE_UNINSTALL {
		
		public $prefix = 'booking_package_';
		
		public $pluginName = 'booking-package';
		
		public function __construct() {
			
			require_once(plugin_dir_path( __FILE__ ).'lib/Setting.php');
			require_once(plugin_dir_path( __FILE__ ).'lib/Database.php');
			
			global $wpdb;
			if(function_exists('get_sites') && class_exists('WP_Site_Query')){
				
			    $sites = get_sites();
			    foreach ((array) $sites as $site) {
			    	
			    	switch_to_blog($site->blog_id);
			    	global $wpdb;
			    	$this->delete();
			    	
			    }
			    
			    restore_current_blog();
			    
			}else{
				
				$this->delete();
				
			}
			
		}
		
		public function delete(){
			
			$prefix = $this->prefix;
			$pluginName = $this->pluginName;
			
			$memberRoleName = $prefix . 'member';
			remove_role($memberRoleName);
			
			$setting = new booking_package_setting($prefix, $pluginName);
			$list = $setting->getList();
			foreach ((array) $list as $key => $value) {
				
				$deleteList = $value;
				foreach ((array) $deleteList as $key => $value) {
					
					delete_option($key);
					
				}
				
			}
			
			$list = $setting->booking_sync;
			foreach ((array) $list as $key => $value) {
				
				$deleteList = $value;
				foreach ((array) $deleteList as $key => $value) {
					
					delete_option($key);
					
				}
				
			}
			
			$database = new booking_package_database($prefix, null);
			$database->uninstall(true);
			
			delete_option('booking_package_version');
			delete_option('booking_package_activation_id');
			delete_option('booking_package_db_version');
			delete_option('booking_package_active');
			delete_option('booking_package_id');
			delete_option('booking_package_path');
			delete_option('booking_package_script_path');
			delete_option('booking_package_home_path');
			delete_option('widget_booking_package_widget');
			delete_option('booking_package_setup_wizard_completed');
			delete_option('booking_package_setup_wizard_skipped');
			delete_option('booking_package_setup_wizard_start_of_week');
			delete_option('booking_package_setup_wizard_draft');
			delete_option('booking_package_ai_agent_enabled');
			delete_option('booking_package_ai_agent_public_read');
			delete_option('booking_package_ai_agent_admin_read');
			delete_option('booking_package_ai_agent_admin_include_pii');
			delete_option('booking_package_ai_agent_public_booking');
			delete_option('booking_package_ai_agent_member_self_service');
			delete_option('booking_package_ai_agent_admin_booking_write');
			delete_option('booking_package_ai_agent_admin_settings_write');
			delete_option('booking_package_ai_agent_admin_schedule_write');
			delete_option('booking_package_ai_agent_log_retention_days');
			delete_option('booking_package_ai_agent_anonymize_ip');
			delete_option('booking_package_ai_agent_log_readonly');
			delete_option('booking_package_ai_agent_accept_agent_payment_tokens');
			delete_option('booking_package_ai_agent_webmcp_enabled');
			
			/**
			delete_site_option($option_name);
			
			$subscriptions = $setting->getSubscriptionData("get");
			$isExtensionsValid = $setting->getSiteStatus();
			if ($isExtensionsValid == true) {
				
				$statusCode = $setting->cancelPaidSubscriptionAtPeriodEnd($subscriptions['customer_id_for_subscriptions'], $subscriptions['id_for_subscriptions']);
				
			}
			 */
			
			$setting->deleteRolesOfPlugin();
			
		}
		
		
	}
	
	$uninstall = new BOOKING_PACKAGE_UNINSTALL();
	
?>