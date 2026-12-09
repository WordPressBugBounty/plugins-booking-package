<?php
    if(!defined('ABSPATH')){
    	exit;
	}
	
    class booking_package_CreditCard {
        
        public $response = array();
        
        public $pluginName = null;
        
        public $lang = null;
        
        public $prefix = null;
        
        public $request_timeout = 30;
        
        public function __construct($pluginName, $prefix){
            
            $this->pluginName = $pluginName;
            $this->prefix = $prefix;
            
        }
        
        public function pay($payId, $stripe_konbini, $stripe_paypay, $public_key, $secret, $token, $payment_live, $amont, $currency, $key, $name, $email, $bookingDate){
            
            if (has_filter('booking_package_creditcard_pay')) {
                return apply_filters('booking_package_creditcard_pay', $payId, $stripe_konbini, $stripe_paypay, $public_key, $secret, $token, $payment_live, $amont, $currency, $key, $name, $email, $bookingDate);
            }

            $response = array('error' => "8001");
            
            if (intval($amont) <= 0) {
                
                return array('error' => __('Online payment is required to complete this booking.', 'booking-package'));
                
            }
            
		    if ($payId == 'stripe') {
                
                $capture_method = get_option($this->prefix . 'stripe_capture_method', 'automatic');
                
                $response = $this->commitStripe($payId, $stripe_konbini, $stripe_paypay, $secret, $token, $amont, $currency, $key, $name, $email, $bookingDate);
                
                if (!isset($response['error']) && !empty($response['cardToken']) && $capture_method == 'automatic' && intval($stripe_konbini) === 0 && intval($stripe_paypay) === 0) {
                    
                    $intent_status = isset($response['status']) ? $response['status'] : '';
                    if ($intent_status === 'requires_capture') {
                        
                        $captureResult = $this->captureStripe($payId, $secret, $response['cardToken']);
                        $capHttpCode = isset($captureResult['httpCode']) ? intval($captureResult['httpCode']) : 500;
                        $capBody = isset($captureResult['response']) && is_array($captureResult['response']) ? $captureResult['response'] : array();
                        $capStatus = isset($capBody['status']) ? $capBody['status'] : '';
                        
                        if ($capHttpCode >= 400 || $capStatus !== 'succeeded') {
                            
                            $errMsg = isset($capBody['error']['message']) ? $capBody['error']['message'] : __('Payment capture failed. Please try again.', 'booking-package');
                            $response = array('error' => $errMsg . ' (' . $capHttpCode . ')');
                            
                        }
                        
                    } else if ($intent_status !== 'succeeded') {
                        
                        $response = array('error' => __('Payment processing failed. Please try again.', 'booking-package'));
                        
                    }
                    
                }
                
		    } else if ($payId == 'paypal') {
		        
		        $access_token = $this->getAccessTokenPayPal($public_key, $secret, $payment_live);
		        $response = $this->getPaymentDetailsPayPal($token, $access_token, $payment_live, $key, $name, $email, $bookingDate, $amont, $currency);
		        #var_dump($response);
		        
		    }
            
            $this->response = $response;
	        return $response;
            
        }
        
        public function cancel($payId, $public_key, $secret, $payment_live, $chargeId){
            
            if (has_filter('booking_package_creditcard_cancel')) {
                return apply_filters('booking_package_creditcard_cancel', $payId, $public_key, $secret, $payment_live, $chargeId);
            }

            #var_dump($payId);
            $response = array(
                'status' => 'error',
                'error' => "8002",
                'message' => __('Unsupported payment method for cancellation.', 'booking-package'),
            );
            if($payId == 'stripe' || $payId == 'stripe_paypay'){
                
                $response = $this->cancelStripe($payId, $secret, $chargeId);
                
            }else if($payId == 'stripe_konbini'){
                
                $response = $this->cancelStripe($payId, $secret, $chargeId, false);
                
            }else if($payId == 'paypal'){
                
                $access_token = $this->getAccessTokenPayPal($public_key, $secret, $payment_live);
                $response = $this->refoundPayPal($chargeId, $access_token, $payment_live);
                
            }
            
            $this->response = $response;
	        return $response;
            
        }
        
        public function intentForStripe($secret, $amont, $currency) {
            
            if (has_filter('booking_package_creditcard_intent_stripe')) {
                return apply_filters('booking_package_creditcard_intent_stripe', $secret, $amont, $currency);
            }

            $params = array(
                'amount' => $amont, 
                'currency' => $currency, 
                'capture_method' => 'manual', 
                /** 'payment_method_types' => array('card', 'konbini'), **/
                'metadata' => array(
                    'integration_check' => 'accept_a_payment'
                )
            );
            
            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => $params,
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($secret . ':')
                )
            );
            $raw = wp_remote_request("https://api.stripe.com/v1/payment_intents", $args);
            if (is_wp_error($raw)) {
                return array('status' => false, 'httpCode' => 0, 'error' => array('message' => $raw->get_error_message()));
            }
            $httpCode = intval(wp_remote_retrieve_response_code($raw));
            $response = json_decode(wp_remote_retrieve_body($raw), true);
            if ($httpCode >= 400 || $httpCode === 0 || !is_array($response) || empty($response['client_secret'])) {
                $errMsg = (is_array($response) && isset($response['error']['message']) && is_string($response['error']['message'])) ? $response['error']['message'] : __('Payment processing failed. Please try again.', 'booking-package');
                return array('status' => false, 'httpCode' => $httpCode, 'error' => array('message' => $errMsg));
            }
            return $response;
            
        }
        
        public function intentForStripeExpressCheckout($secret, $amont, $currency) {
            
            if (has_filter('booking_package_creditcard_intent_stripe_express_checkout')) {
                return apply_filters('booking_package_creditcard_intent_stripe_express_checkout', $secret, $amont, $currency);
            }

            $params = array(
                'amount' => $amont, 
                'currency' => $currency, 
                'capture_method' => 'manual', 
                'automatic_payment_methods' => ['enabled' => 'true'],
            );
            
            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => http_build_query($params),
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($secret . ':')
                )
            );
            $raw = wp_remote_request("https://api.stripe.com/v1/payment_intents", $args);
            if (is_wp_error($raw)) {
                return array('status' => false, 'httpCode' => 0, 'error' => array('message' => $raw->get_error_message()));
            }
            $httpCode = intval(wp_remote_retrieve_response_code($raw));
            $response = json_decode(wp_remote_retrieve_body($raw), true);
            if ($httpCode >= 400 || $httpCode === 0 || !is_array($response) || empty($response['client_secret'])) {
                $errMsg = (is_array($response) && isset($response['error']['message']) && is_string($response['error']['message'])) ? $response['error']['message'] : __('Payment processing failed. Please try again.', 'booking-package');
                return array('status' => false, 'httpCode' => $httpCode, 'error' => array('message' => $errMsg));
            }
            return $response;
            
        }
        
        public function intentForStripePayPay($secret, $amont, $currency) {
            
            if (!is_string($currency) || strtolower(trim($currency)) !== 'jpy') {
                
                return array(
                    'status' => false,
                    'error' => array(
                        'message' => __('This payment method is only available in JPY.', 'booking-package'),
                    ),
                );
                
            }

            if (has_filter('booking_package_creditcard_intent_stripe_paypay')) {
                return apply_filters('booking_package_creditcard_intent_stripe_paypay', $secret, $amont, $currency);
            }

            $params = array(
                'amount' => $amont, 
                'currency' => $currency, 
                'payment_method_types' => array('paypay'),
            );
            
            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => $params,
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($secret . ':')
                )
            );
            $raw = wp_remote_request("https://api.stripe.com/v1/payment_intents", $args);
            if (is_wp_error($raw)) {
                return array('status' => false, 'httpCode' => 0, 'error' => array('message' => $raw->get_error_message()));
            }
            $httpCode = intval(wp_remote_retrieve_response_code($raw));
            $response = json_decode(wp_remote_retrieve_body($raw), true);
            if ($httpCode >= 400 || $httpCode === 0 || !is_array($response) || empty($response['client_secret'])) {
                $errMsg = (is_array($response) && isset($response['error']['message']) && is_string($response['error']['message'])) ? $response['error']['message'] : __('Payment processing failed. Please try again.', 'booking-package');
                return array('status' => false, 'httpCode' => $httpCode, 'error' => array('message' => $errMsg));
            }
            return $response;
            
        }
        
        public function intentForStripeKonbini($secret, $amont, $currency, $expiresDate) {
            
            if (!is_string($currency) || strtolower(trim($currency)) !== 'jpy') {
                
                return array(
                    'status' => false,
                    'error' => array(
                        'message' => __('This payment method is only available in JPY.', 'booking-package'),
                    ),
                );
                
            }

            if (has_filter('booking_package_creditcard_intent_stripe_konbini')) {
                return apply_filters('booking_package_creditcard_intent_stripe_konbini', $secret, $amont, $currency, $expiresDate);
            }

            $params = array(
                'amount' => $amont, 
                'currency' => $currency, 
                'capture_method' => 'automatic', 
                'payment_method_types' => array('konbini'),
                'payment_method_options' => array(
                    'konbini' => array(
                        'expires_at' => $expiresDate,
                    ),
                ),
                'metadata' => array(
                    'integration_check' => 'accept_a_payment'
                )
            );
            
            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => $params,
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($secret . ':')
                )
            );
            $raw = wp_remote_request("https://api.stripe.com/v1/payment_intents", $args);
            if (is_wp_error($raw)) {
                return array('status' => false, 'httpCode' => 0, 'error' => array('message' => $raw->get_error_message()));
            }
            $httpCode = intval(wp_remote_retrieve_response_code($raw));
            $response = json_decode(wp_remote_retrieve_body($raw), true);
            if ($httpCode >= 400 || $httpCode === 0 || !is_array($response) || empty($response['client_secret'])) {
                $errMsg = (is_array($response) && isset($response['error']['message']) && is_string($response['error']['message'])) ? $response['error']['message'] : __('Payment processing failed. Please try again.', 'booking-package');
                return array('status' => false, 'httpCode' => $httpCode, 'error' => array('message' => $errMsg));
            }
            return $response;
            
        }
        
        public function updateIntentForStripe($secret, $amont, $id) {
            
            if (has_filter('booking_package_creditcard_update_intent_stripe')) {
                return apply_filters('booking_package_creditcard_update_intent_stripe', $secret, $amont, $id);
            }

            $params = array(
                'amount' => $amont,
            );
            
            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => $params,
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($secret . ':')
                )
            );
            
            $raw = wp_remote_request("https://api.stripe.com/v1/payment_intents/" . $id, $args);
            if (is_wp_error($raw)) {
                return array('status' => false, 'httpCode' => 0, 'error' => array('message' => $raw->get_error_message()));
            }
            $httpCode = intval(wp_remote_retrieve_response_code($raw));
            $response = json_decode(wp_remote_retrieve_body($raw), true);
            if ($httpCode >= 400 || $httpCode === 0 || !is_array($response)) {
                $errMsg = (is_array($response) && isset($response['error']['message']) && is_string($response['error']['message'])) ? $response['error']['message'] : __('Payment processing failed. Please try again.', 'booking-package');
                return array('status' => false, 'httpCode' => $httpCode, 'error' => array('message' => $errMsg));
            }
            return $response;
            
        }
        
        public function captureStripe($payId, $secret, $token) {
            
            if (has_filter('booking_package_creditcard_capture_stripe')) {
                return apply_filters('booking_package_creditcard_capture_stripe', $payId, $secret, $token);
            }

            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($secret . ':')
                )
            );
            $raw = wp_remote_request('https://api.stripe.com/v1/payment_intents/' . $token . '/capture', $args);
            if (is_wp_error($raw)) {
                return array('httpCode' => 500, 'response' => array('error' => array('message' => $raw->get_error_message())));
            }
            $httpCode = wp_remote_retrieve_response_code($raw);
            $response = json_decode(wp_remote_retrieve_body($raw), true);
            return array('httpCode' => intval($httpCode), 'response' => $response);
            
        }
        
        public function commitStripe($payId, $stripe_konbini, $stripe_paypay, $secret, $token, $amont, $currency, $key, $name, $email, $bookingDate) {
            
            if (has_filter('booking_package_creditcard_commit_stripe')) {
                return apply_filters('booking_package_creditcard_commit_stripe', $payId, $stripe_konbini, $stripe_paypay, $secret, $token, $amont, $currency, $key, $name, $email, $bookingDate);
            }

            $message = array();
            #$params = array('source' => $token, 'amount' => $amont, 'currency' => $currency, 'description' => "Key: " . $key . " Name: " . $name);
            $response = null;
            $params = array('description' => "Key: " . $key . " Booking: " . $bookingDate . " Name: " . $name . " Emails: " . $email);
            
            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => $params,
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($secret . ':')
                )
            );
            $raw = wp_remote_request('https://api.stripe.com/v1/payment_intents/' . $token, $args);
            if (is_wp_error($raw)) {
                return array('code' => 0, 'error' => $raw->get_error_message());
            }
            $httpCode = intval(wp_remote_retrieve_response_code($raw));
            $response = json_decode(wp_remote_retrieve_body($raw), true);
            
            /**
            $ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, "https://api.stripe.com/v1/payment_intents/" . $token);
			curl_setopt($ch, CURLOPT_USERPWD, $secret.":");
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
			curl_setopt($ch, CURLOPT_POST, 1);
			
			ob_start();
			$response = curl_exec($ch);
			$response = ob_get_contents();
			ob_end_clean();
			$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close ($ch);
            $response = json_decode($response, true);
            **/
            
            #$id = $response['charges']['data'][0]['id'];
            $id = isset($response['id']) ? $response['id'] : null;
            #var_dump($response);
            
            if ($httpCode > 0 && $httpCode < 400) {
                
                $status = isset($response['status']) ? $response['status'] : '';
                $stripe_amount = isset($response['amount']) ? intval($response['amount']) : 0;
                $stripe_currency = isset($response['currency']) ? strtolower(trim((string)$response['currency'])) : '';
                $expected_currency = strtolower(trim((string)$currency));
                $payment_method_types = (isset($response['payment_method_types']) && is_array($response['payment_method_types'])) ? $response['payment_method_types'] : array();
                $is_konbini_intent = (
                    intval($stripe_konbini) === 1
                    && in_array('konbini', $payment_method_types, true)
                    && (
                        $status === 'succeeded'
                        || $status === 'requires_payment_method'
                        || ($status === 'requires_action' && isset($response['next_action']['konbini_display_details']))
                    )
                );
                $is_paypay_intent = (intval($stripe_paypay) === 1 && in_array('paypay', $payment_method_types, true) && ($status === 'succeeded' || $status === 'requires_capture'));
                
                if ( !empty($id) && $stripe_amount > 0 && $stripe_amount === intval($amont) && !empty($expected_currency) && $stripe_currency === $expected_currency && ($status === 'succeeded' || $status === 'requires_capture' || $is_konbini_intent || $is_paypay_intent) ) {
                    
                    $message['cardToken'] = $id;
                    $message['status'] = $status;
                    
                } else {
                    
                    if (isset($response['last_payment_error']['message']) && !empty($response['last_payment_error']['message'])) {
                        
                        $message['error'] = $response['last_payment_error']['message'] . " (" . $httpCode . ")";
                        
                    } else if (isset($response['error']['message']) && !empty($response['error']['message'])) {
                        
                        $message['error'] = $response['error']['message'] . " (" . $httpCode . ")";
                        
                    } else {
                        
                        $message['error'] = __('Payment processing failed. Please try again.', 'booking-package') . " (" . $httpCode . ")";
                        
                    }
                    
                }
                
            } else {
                
                $message = $this->httpCodeError($httpCode, $payId);
                if (isset($response['error']) && isset($response['error']['message'])) {
                    
                    $message = array('code' => $httpCode, 'error' => $response['error']['message'], 'object' => $response);
                    
                }
                
            }
            
            return $message;
            
        }
        
        public function commitPayPal($payId, $secret, $token, $amont, $currency, $key, $name){
            
            if (has_filter('booking_package_creditcard_commit_paypal')) {
                return apply_filters('booking_package_creditcard_commit_paypal', $payId, $secret, $token, $amont, $currency, $key, $name);
            }

            $message = array();
            $bool = true;
            if($bool == true){
                
                $request = array(
                    'amount' => $amont, 
                    'merchantAccountId' => $currency, 
                    'paymentMethodNonce' => $token, 
                    'orderId' => $key, 
                    'options' => array(
                        'submitForSettlement' => true
                    )
                );
                $gateway = new Braintree_Gateway(array('accessToken' => $secret));
                $result = $gateway->transaction()->sale($request);
                if($result->success === true){
                    
                    $message['cardToken'] = $result->transaction->id;
                    $message['paymentId'] = $result->transaction->paypalDetails->paymentId;
                    $message['payerId'] = $result->transaction->paypalDetails->payerId;
                    
                }else{
                    
                    $message['error'] = $result->message;
                    
                }
                
                return $message;
                
            }else{
                
                return array('error' => "8020");
                
            }
            
        }
        
        public function update($payId, $public_key, $secret, $chargeId, $bookingId, $payment_live, $name = '', $email = '', $bookingDate = ''){

            if (has_filter('booking_package_creditcard_update')) {
                return apply_filters('booking_package_creditcard_update', $payId, $public_key, $secret, $chargeId, $bookingId, $payment_live, $name, $email, $bookingDate);
            }

            $response = array('error' => "8002");
            if($payId == 'paypal'){

                $access_token = has_filter('booking_package_creditcard_update_payment_paypal') ? $this->getAccessTokenPayPal($public_key, $secret, $payment_live) : '';
                $response = $this->updatePaymentPayPal($chargeId, $bookingId, $access_token, $payment_live);

            } else if($payId == 'stripe' || $payId == 'stripe_paypay' || $payId == 'stripe_konbini'){
                
                $params = array(
                    'description' => "Key: " . $bookingId . " Booking: " . $bookingDate . " Name: " . $name . " Emails: " . $email,
                    'metadata' => array(
                        'booking_id' => strval($bookingId)
                    )
                );
                $args = array(
                    'method'  => 'POST',
                    'timeout' => $this->request_timeout,
                    'body'    => $params,
                    'headers' => array(
                        'Authorization' => 'Basic ' . base64_encode($secret . ':')
                    )
                );
                $res = wp_remote_request('https://api.stripe.com/v1/payment_intents/' . $chargeId, $args);
                if (is_wp_error($res)) {
                    $response = array('status' => 'error', 'error' => $res->get_error_message());
                } else {
                    $response = json_decode(wp_remote_retrieve_body($res), true);
                }

            }

            $this->response = $response;
            return $response;

        }
        
        public function getAccessTokenPayPal($public_key, $secret, $payment_live){
            
            if (has_filter('booking_package_creditcard_get_access_token_paypal')) {
                return apply_filters('booking_package_creditcard_get_access_token_paypal', $public_key, $secret, $payment_live);
            }

            $sandbox = '';
            if(intval($payment_live) == 0){
                
                $sandbox = 'sandbox.';
                
            }
            
            $url = "https://api.".$sandbox."paypal.com/v1/oauth2/token";
            $message = array();
            $headers = array('Accept: application/json', 'Accept-Language: en_US');
            $params = array('grant_type' => 'client_credentials');
            
            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => $params,
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($public_key . ':' . $secret)
                )
            );
            $raw = wp_remote_request($url, $args);
            if (is_wp_error($raw)) {
                return null;
            }
            $httpCode = intval(wp_remote_retrieve_response_code($raw));
            $response = json_decode(wp_remote_retrieve_body($raw), true);
            if ($httpCode >= 400 || $httpCode === 0 || !is_array($response)) {
                return null;
            }
            
            return isset($response['access_token']) ? $response['access_token'] : null;
            
        }
        
        public function capturePayPal($id, $token, $payment_live) {
            
            if (has_filter('booking_package_creditcard_capture_paypal')) {
                return apply_filters('booking_package_creditcard_capture_paypal', $id, $token, $payment_live);
            }

            $sandbox = '';
            if(intval($payment_live) == 0){
                
                $sandbox = 'sandbox.';
                
            }
            
            $url = "https://api." . $sandbox . "paypal.com/v2/checkout/orders/" . $id . '/capture';
            $message = array();
            $headers = array('content-type: application/json', 'Authorization: Bearer '.$token);
            
            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => '{}',
                'headers' => array(
                    'content-type' => 'application/json',
                    'Authorization' => 'Bearer ' . $token
                )
            );
            $raw = wp_remote_request($url, $args);
            if (is_wp_error($raw)) {
                return array('error' => $raw->get_error_message(), 'httpCode' => 0, 'response' => null);
            }
            $httpCode = intval(wp_remote_retrieve_response_code($raw));
            $response = json_decode(wp_remote_retrieve_body($raw), true);
            if ($httpCode >= 400 || $httpCode === 0 || !is_array($response)) {
                return array('error' => 'PayPal capture failed.', 'httpCode' => $httpCode, 'response' => $response);
            }
            /**
            $response = null;
            $ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(array()));
			curl_setopt($ch, CURLOPT_POST, 1);
            
            ob_start();
			$response = curl_exec($ch);
			$response = ob_get_contents();
			ob_end_clean();
			$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close ($ch);
            $response = json_decode($response, true);
            **/
            
            return $response;
            
        }
        
        public function addBookingIdOnPayPal($id, $bookingId, $token, $payment_live) {
            
            if (has_filter('booking_package_creditcard_add_booking_id_on_paypal')) {
                return apply_filters('booking_package_creditcard_add_booking_id_on_paypal', $id, $bookingId, $token, $payment_live);
            }

            $sandbox = '';
            if(intval($payment_live) == 0){
                
                $sandbox = 'sandbox.';
                
            }
            
            $url = "https://api." . $sandbox . "paypal.com/v2/checkout/orders/" . $id;
            $message = array();
            $headers = array('content-type: application/json', 'Authorization: Bearer '.$token);
            $params = array(
                array(
                    'op' => 'add',
                    'path' => "/purchase_units/@reference_id=='default'/custom_id",
                    'value' => $bookingId,
                ),
            );
            
            $args = array(
                'method' => 'PATCH',
                'timeout' => $this->request_timeout, 
                'body' => json_encode($params),
                'headers' => array(
                    'content-type' => 'application/json',
                    'Authorization' => 'Bearer ' . $token
                )
            );
            $raw = wp_remote_request($url, $args);
            if (!is_wp_error($raw)) {
                $httpCode = intval(wp_remote_retrieve_response_code($raw));
                $response = json_decode(wp_remote_retrieve_body($raw), true);
            }
            
            /**
            $response = null;
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            //curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
            
            ob_start();
            $response = curl_exec($ch);
            $response = ob_get_contents();
            ob_end_clean();
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close ($ch);
            **/
            
        }
        
        public function getPaymentDetailsPayPal($id, $token, $payment_live, $bookingId, $name, $email, $bookingDate, $expectedAmount = null, $expectedCurrency = null) {
            
            if (has_filter('booking_package_creditcard_get_payment_details_paypal')) {
                return apply_filters('booking_package_creditcard_get_payment_details_paypal', $id, $token, $payment_live, $bookingId, $name, $email, $bookingDate, $expectedAmount, $expectedCurrency);
            }

            $message = array();
            if (empty($token)) {
                
                $message['error'] = 'Payment through PayPal failed.';
                return $message;
                
            }
            
            $sandbox = (intval($payment_live) == 0) ? 'sandbox.' : '';
            $url = "https://api." . $sandbox . "paypal.com/v2/checkout/orders/" . $id;
            $args = array(
                'method' => 'GET',
                'timeout' => $this->request_timeout, 
                'headers' => array(
                    'content-type' => 'application/json',
                    'Authorization' => 'Bearer ' . $token
                )
            );
            
            if ($expectedAmount !== null && $expectedCurrency !== null) {
                
                $preRaw = wp_remote_request($url, $args);
                if (is_wp_error($preRaw)) {
                    $message['error'] = 'Payment through PayPal failed.';
                    return $message;
                }
                $preHttpCode = intval(wp_remote_retrieve_response_code($preRaw));
                $preResponse = json_decode(wp_remote_retrieve_body($preRaw), true);
                if ($preHttpCode >= 400 || $preHttpCode === 0 || !is_array($preResponse)) {
                    $message['error'] = 'Payment through PayPal failed.';
                    return $message;
                }
                
                $orderAmount = isset($preResponse['purchase_units'][0]['amount']['value']) ? floatval($preResponse['purchase_units'][0]['amount']['value']) : -1;
                $orderCurrency = isset($preResponse['purchase_units'][0]['amount']['currency_code']) ? strtoupper($preResponse['purchase_units'][0]['amount']['currency_code']) : '';
                
                $zeroDecimalCurrencies = array('JPY', 'KRW', 'HUF', 'TWD', 'TRY', 'THB', 'COP', 'ARS', 'IDR');
                $digits = in_array(strtoupper($expectedCurrency), $zeroDecimalCurrencies, true) ? 0 : 2;
                if (class_exists('booking_package_setting')) {
                    $setting = new booking_package_setting($this->prefix, $this->pluginName);
                    $currencies = $setting->getCurrencies();
                    $currencyKey = strtolower($expectedCurrency);
                    if (isset($currencies[$currencyKey]['ISOdigits'])) {
                        $digits = intval($currencies[$currencyKey]['ISOdigits']);
                    }
                }
                $normalizedOrderAmount = ($digits > 0 && $orderAmount >= 0) ? $orderAmount * pow(10, $digits) : $orderAmount;
                if (intval(round($normalizedOrderAmount)) !== intval($expectedAmount) || $orderCurrency !== strtoupper($expectedCurrency)) {
                    $message['error'] = 'Payment amount or currency mismatch.';
                    return $message;
                }
                
            }
            
            $customId = (intval($bookingId) > 0) ? ('Booking ID: ' . $bookingId . ', Name: ' . $name) : ('Name: ' . $name . ', Date: ' . $bookingDate);
            if (function_exists('mb_substr')) {
                $customId = mb_substr($customId, 0, 127, 'UTF-8');
            } else if (strlen($customId) > 127) {
                $customId = substr($customId, 0, 127);
            }
            $this->addBookingIdOnPayPal($id, $customId, $token, $payment_live);
            $captureResult = $this->capturePayPal($id, $token, $payment_live);
            if (!is_array($captureResult) || isset($captureResult['error'])) {
                
                $message['error'] = 'Payment through PayPal failed.';
                $message['response'] = $captureResult;
                return $message;
                
            }
            
            $httpCode = 200;
            $response = $captureResult;
            $orderStatus = isset($response['status']) ? strtoupper((string)$response['status']) : '';
            $captureRecord = (isset($response['purchase_units'][0]['payments']['captures'][0]) && is_array($response['purchase_units'][0]['payments']['captures'][0])) ? $response['purchase_units'][0]['payments']['captures'][0] : null;
            $captureId = (is_array($captureRecord) && !empty($captureRecord['id'])) ? (string)$captureRecord['id'] : '';
            $captureStatus = (is_array($captureRecord) && isset($captureRecord['status'])) ? strtoupper((string)$captureRecord['status']) : '';
            $needsAmountCheck = ($expectedAmount !== null && $expectedCurrency !== null);
            $hasAmountInfo = (is_array($captureRecord) && isset($captureRecord['amount']['value']) && isset($captureRecord['amount']['currency_code']));
            
            if ($orderStatus === '' || $captureId === '' || $captureStatus === '' || ($needsAmountCheck && !$hasAmountInfo)) {
                
                $raw = wp_remote_request($url, $args);
                if (is_wp_error($raw)) {
                    $message['error'] = 'Payment through PayPal failed.';
                    return $message;
                }
                $httpCode = intval(wp_remote_retrieve_response_code($raw));
                $response = json_decode(wp_remote_retrieve_body($raw), true);
                $orderStatus = (is_array($response) && isset($response['status'])) ? strtoupper((string)$response['status']) : '';
                $captureRecord = (is_array($response) && isset($response['purchase_units'][0]['payments']['captures'][0]) && is_array($response['purchase_units'][0]['payments']['captures'][0])) ? $response['purchase_units'][0]['payments']['captures'][0] : null;
                $captureId = (is_array($captureRecord) && !empty($captureRecord['id'])) ? (string)$captureRecord['id'] : '';
                $captureStatus = (is_array($captureRecord) && isset($captureRecord['status'])) ? strtoupper((string)$captureRecord['status']) : '';
                
            }
            
            if ($httpCode > 0 && $httpCode < 400 && $orderStatus === 'COMPLETED' && !empty($captureId) && in_array($captureStatus, array('COMPLETED', 'PENDING'), true)) {
                
                if ($expectedAmount !== null && $expectedCurrency !== null) {
                    
                    $paidAmount = isset($captureRecord['amount']['value']) ? floatval($captureRecord['amount']['value']) : -1;
                    $paidCurrency = isset($captureRecord['amount']['currency_code']) ? strtoupper((string)$captureRecord['amount']['currency_code']) : '';
                    
                    $zeroDecimalCurrencies = array('JPY', 'KRW', 'HUF', 'TWD', 'TRY', 'THB', 'COP', 'ARS', 'IDR');
                    if (class_exists('booking_package_setting')) {
                        
                        $setting = new booking_package_setting($this->prefix, $this->pluginName);
                        $currencies = $setting->getCurrencies();
                        $currencyKey = strtolower($expectedCurrency);
                        $digits = isset($currencies[$currencyKey]['ISOdigits']) ? intval($currencies[$currencyKey]['ISOdigits']) : (in_array(strtoupper($expectedCurrency), $zeroDecimalCurrencies, true) ? 0 : 2);
                        
                    } else {
                        
                        $digits = in_array(strtoupper($expectedCurrency), $zeroDecimalCurrencies, true) ? 0 : 2;
                        
                    }
                    
                    if ($digits > 0 && $paidAmount >= 0) {
                        
                        $paidAmount = $paidAmount * pow(10, $digits);
                        
                    }
                    
                    if (intval(round($paidAmount)) !== intval($expectedAmount) || $paidCurrency !== strtoupper($expectedCurrency)) {
                        
                        $message['error'] = 'Payment amount or currency mismatch.';
                        return $message;
                        
                    }
                    
                }
                
                $message['cardToken'] = $captureId;
                $message['status'] = strtolower($captureStatus);
                
            } else {
                
                $message['error'] = 'Payment through PayPal failed.';
                $message['response'] = $response;
                
            }
            
            return $message;
            
        }
        
        public function updatePaymentPayPal($id, $bookingId, $token, $payment_live){
            
            if (has_filter('booking_package_creditcard_update_payment_paypal')) {
                return apply_filters('booking_package_creditcard_update_payment_paypal', $id, $bookingId, $token, $payment_live);
            }

            // PayPal Orders API v2 does not support PATCH updates after capture,
            // and Payments API v2 captures have no PATCH endpoint.
            // Pre-capture order metadata is attached via addBookingIdOnPayPal() and
            // Capture ID <-> Booking ID linkage is persisted in booking_package_booked_customers.
            $message = array(
                'httpCode' => 200,
                'id' => $id,
                'bookingId' => $bookingId,
                'status' => 'skipped',
                'message' => 'PayPal Orders API v2 does not support post-capture PATCH updates.',
            );
            
            return $message;
            
        }
        
        public function refoundPayPal($id, $token, $payment_live){
            
            if (has_filter('booking_package_creditcard_refound_paypal')) {
                return apply_filters('booking_package_creditcard_refound_paypal', $id, $token, $payment_live);
            }

            $message = array();
            $captureId = trim((string) $id);
            if (!preg_match('/^[A-Za-z0-9_-]+$/', $captureId)) {
                
                $message['status'] = 'error';
                $message['httpCode'] = 400;
                $message['message'] = 'Invalid PayPal capture ID.';
                return $message;
                
            }
            
            if (empty($token)) {
                
                $message['status'] = 'error';
                $message['httpCode'] = 401;
                $message['message'] = 'PayPal access token is missing.';
                return $message;
                
            }

            $sandbox = '';
            if (intval($payment_live) == 0) {
                
                $sandbox = 'sandbox.';
                
            }
            
            $url = "https://api." . $sandbox . "paypal.com/v2/payments/captures/" . rawurlencode($captureId) . "/refund";
            $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout,
                'body' => '{}',
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $token
                )
            );
            $rawResponse = wp_remote_request($url, $args);
            if (is_wp_error($rawResponse)) {
                
                $message['status'] = 'error';
                $message['httpCode'] = 0;
                $message['message'] = $rawResponse->get_error_message();
                return $message;
                
            }
            
            $httpCode = intval(wp_remote_retrieve_response_code($rawResponse));
            $responseBody = json_decode(wp_remote_retrieve_body($rawResponse), true);
            $message['httpCode'] = $httpCode;
            $message['response'] = $responseBody;
            
            $refundStatus = (is_array($responseBody) && isset($responseBody['status'])) ? strtoupper((string) $responseBody['status']) : '';
            if ($httpCode >= 200 && $httpCode < 300 && is_array($responseBody) && !empty($responseBody['id']) && in_array($refundStatus, array('COMPLETED', 'PENDING'), true)) {
                
                $message['status'] = 'success';
                if (isset($responseBody['id'])) {
                    
                    $message['cardToken'] = $responseBody['id'];
                    
                }
                
            } else {
                
                $errorMessage = 'Refund failed';
                if (is_array($responseBody)) {
                    
                    if (!empty($responseBody['details'][0]['description']) && is_string($responseBody['details'][0]['description'])) {
                        
                        $errorMessage = $responseBody['details'][0]['description'];
                        
                    } else if (!empty($responseBody['message']) && is_string($responseBody['message'])) {
                        
                        $errorMessage = $responseBody['message'];
                        
                    }
                    
                }
                
                $message['status'] = 'error';
                $message['message'] = $errorMessage;
                
            }
            
            return $message;
            
        }
        
        public function cancelStripe($payId, $secret, $chargeId, $allowRefund = true) {

            if (has_filter('booking_package_creditcard_cancel_stripe')) {
                return apply_filters('booking_package_creditcard_cancel_stripe', $payId, $secret, $chargeId, $allowRefund);
            }

            $originalId = trim((string) $chargeId);
            if (!preg_match('/^[A-Za-z0-9_-]+$/', $originalId)) {
                
                return $this->httpCodeError(400, $payId);
                
            }

            $status = 'requires_capture';
            if (preg_match('/^pi_/', $originalId)) {
                
                $args = array(
                    'method' => 'GET',
                    'timeout' => $this->request_timeout,
                    'headers' => array(
                        'Authorization' => 'Basic ' . base64_encode($secret . ':')
                    )
                );
                
                $response = wp_remote_request('https://api.stripe.com/v1/payment_intents/' . rawurlencode($originalId), $args);

                if (!is_wp_error($response)) {
                    
                    $getHttpCode = intval(wp_remote_retrieve_response_code($response));
                    if ($getHttpCode >= 400 || $getHttpCode === 0) {
                        
                        return $this->httpCodeError($getHttpCode > 0 ? $getHttpCode : 500, $payId);
                        
                    }
                    $responseBody = json_decode(wp_remote_retrieve_body($response), true);
                    if (isset($responseBody['status']) && $responseBody['status'] == 'succeeded') {
                        
                        $status = 'succeeded';
                        
                    }
                    
                } else {
                    
                    return $this->httpCodeError(500, $payId);
                    
                }
                
            } else {
                
                $status = 'succeeded';
                
            }

            $response = null;
            $httpCode = null;
            $message = array();
            if ($status == 'requires_capture') {
                
                $args = array(
                    'method' => 'POST',
                    'timeout' => $this->request_timeout,
                    'headers' => array(
                        'Authorization' => 'Basic ' . base64_encode($secret . ':')
                    )
                );
                $response = wp_remote_request('https://api.stripe.com/v1/payment_intents/' . rawurlencode($originalId) . '/cancel', $args);
                
            } else if ($status == 'succeeded') {
                
                if ($allowRefund !== true) {
                    
                    return $this->httpCodeError(403, $payId);
                    
                }
                
                if (preg_match('/^pi_/', $originalId)) {
                    
                    $params = array('payment_intent' => $originalId);
                    
                } else {
                    
                    $params = array('charge' => $originalId);
                    
                }
                
                $args = array(
                    'method' => 'POST',
                    'timeout' => $this->request_timeout,
                    'body' => $params,
                    'headers' => array(
                        'Authorization' => 'Basic ' . base64_encode($secret . ':')
                    )
                );
                $response = wp_remote_request('https://api.stripe.com/v1/refunds', $args);
                
            }
            
            if (!is_wp_error($response) && $response !== null) {
                
                $httpCode = intval(wp_remote_retrieve_response_code($response));
                $responseBody = json_decode(wp_remote_retrieve_body($response), true);
                
                if ($httpCode > 0 && $httpCode < 400) {
                    
                    $success_statuses = array('succeeded', 'canceled', 'pending');
                    if (isset($responseBody['id']) && isset($responseBody['status']) && in_array($responseBody['status'], $success_statuses)) {
                        
                        $message['cardToken'] = $responseBody['id'];
                        
                    } else {
                        
                        $message = $this->httpCodeError($httpCode, $payId);
                        
                    }
                    
                } else {
                    
                    $message = $this->httpCodeError($httpCode, $payId);
                    
                }
                
            } else {
                
                $message = $this->httpCodeError(500, $payId);
                
            }
            
            return $message;
        }
        
        public function cancelPayPal($payId, $secret, $chargeId){
            
            if (has_filter('booking_package_creditcard_cancel_paypal')) {
                return apply_filters('booking_package_creditcard_cancel_paypal', $payId, $secret, $chargeId);
            }

        }
        
        public function httpCodeError($httpCode, $payId){
            
            if (has_filter('booking_package_creditcard_http_code_error')) {
                return apply_filters('booking_package_creditcard_http_code_error', $httpCode, $payId);
            }

            $message = array('status' => 'error', 'code' => $httpCode);
            if($httpCode == 400){
                $message['error'] = "The request was unacceptable, often due to missing a required parameter.";
            }else if($httpCode == 401){
                $message['error'] = "No valid API key provided.";
            }else if($httpCode == 402){
                $message['error'] = "The parameters were valid but the request failed.";
            }else if($httpCode == 403){
                $message['error'] = "This payment cannot be refunded automatically.";
            }else if($httpCode == 404){
                $message['error'] = "The requested resource doesn't exist.";
            }else if($httpCode == 409){
                $message['error'] = "The request conflicts with another request (perhaps due to using the same idempotent key).";
            }else if($httpCode == 429){
                $message['error'] = "Too many requests hit the API too quickly. We recommend an exponential backoff of your requests.";
            }else{
                $message['error'] = "Something went wrong on Stripe's end.";
            }
            $message['message'] = $message['error'];
            
            return $message;
            
        }
        
    }
?>