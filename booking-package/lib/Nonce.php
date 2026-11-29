<?php

    if (!defined('ABSPATH')) {
    	exit;
	}
    
    class booking_package_nonce {
        
        public $prefix = null;
        
        public $pluginName = null;
        
        public function __construct($prefix, $pluginName, $ajaxNonceFunction) {
            
            $this->prefix = $prefix;
            $this->pluginName = $pluginName;
            if ($ajaxNonceFunction !== 'custom_nonce_validation') {
                
                return false;
                
            }
            
        }
        
        public function create($action) {
            
            $unique = get_site_url();
            $uid = get_current_user_id();
            $timestamp = time();
            $nonce = wp_hash($action . '|' . $uid . '|' . $timestamp, $unique) . '|' . $timestamp;
            return $nonce;
            
        }
        
        public function verify($nonce, $action) {
            
            if (empty($nonce) || !is_string($nonce) || strpos($nonce, '|') === false) {
                
                return false;
                
            }
            
            $parts = explode('|', $nonce);
            if (count($parts) !== 2) {
                
                return false;
                
            }
            
            list($hash, $timestamp) = $parts;
            $timestamp = intval($timestamp);
            $expiration = 1440 * 60;
            if ((time() - $timestamp) > $expiration || $timestamp > (time() + 60)) {
                
                return false;
                
            }
            
            $unique = get_site_url();
            $uid = get_current_user_id();
            $expected_hash = wp_hash($action . '|' . $uid . '|' . $timestamp, $unique);
            return hash_equals($expected_hash, $hash);
            
        }
        
    }
    
    
?>