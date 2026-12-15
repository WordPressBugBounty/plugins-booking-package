<?php
    if (!defined('ABSPATH')) {
    	exit;
	}
    
    class booking_package_schedule {
        
        public $prefix = null;
        
        public $pluginName = null;
        
        public $phpVersion = 0;
        
        public $automaticApprove = false;
        
        public $targetSchedules = 0;
        
        public $bookingVerificationCode = 0;
        
        public $userRoleName = null;
        
        public $accommodationDetails = null;
        
        protected $isExtensionsValid = null;
        
        protected $numberFormatter = false;
        
        protected $currencies = array();
        
        protected $locale = 'en_US';
        
        public $request_timeout = 30;
        
        private $aiAgentVerifiedQuoteToken = null;
        
        private $aiAgentLastPaymentOutcome = null;
        
        public function __construct($prefix, $pluginName, $currencies, $userRoleName = 'booking_package_user'){
            
            global $wpdb;
            $this->prefix = $prefix;
            $this->pluginName = $pluginName;
            $this->phpVersion = floatval(phpversion());
            $this->accommodationDetails = null;
            $this->currencies = $currencies;
            $this->userRoleName = $userRoleName;
            $this->locale = get_locale();
            #$this->setting = new booking_package_setting($this->prefix, $this->pluginName);
            if (class_exists('NumberFormatter') === true) {
            	
            	$this->numberFormatter = true;
            	
            }
            
        }
        
        public function defaultLabels($type = 'day', $subDirectory = false) {
			
			$userLabels = array(
				
				'Sign Up' => __('Sign Up', 'booking-package'),
				'Sign In' => __('Sign In', 'booking-package'),
				'Sign Out' => __('Sign Out', 'booking-package'),
				'Hello, %s' => __('Hello, %s', 'booking-package'),
				/** 'Create Account' => __('Create Account', 'booking-package'), **/
				'Register' => __('Register', 'booking-package'),
				'Edit My Profile' => __('Edit My Profile', 'booking-package'),
				'Booking History' => __('Booking History', 'booking-package'),
				
			);
			
			$generalLables = array(
				'Booking Details' => __('Booking Details', 'booking-package'),
				'Select a Date' => __('Select a Date', 'booking-package'),
				'Next Page' => __('Next Page', 'booking-package'),
				'Return' => __('Return', 'booking-package'),
				'Calendar' => __('Calendar', 'booking-package'),
				'Status' => __('Status', 'booking-package'),
				'Booking Date' => __('Booking Date', 'booking-package'),
				'Extra Charges' => __('Extra Charges', 'booking-package'),
				'Taxes' => __('Taxes', 'booking-package'),
				'Total Amount' => __('Total Amount', 'booking-package'),
				'Verify' => __('Verify', 'booking-package'),
				'Book Now' => __('Book Now', 'booking-package'),
				'Cancel Booking' => __('Cancel Booking', 'booking-package'),
			);
			
			$formLabels = array(
				'Please fill in your details' => __('Please fill in your details', 'booking-package'),
				'Please confirm your details' => __('Please confirm your details', 'booking-package'),
				'Booking Completed' => __('Booking Completed', 'booking-package'),
				'Select Payment Method' => __('Select Payment Method', 'booking-package'),
				'Payment Method' => __('Payment Method', 'booking-package'),
				'Local Payment' => __('Local Payment', 'booking-package'),
				'Pay with Stripe' => __('Pay with Credit Card', 'booking-package'),
				'Pay with PayPay' => sprintf(__('Pay with %s', 'booking-package'), 'PayPay'),
				'Pay at Convenience Store (via Stripe)' => __('Pay at Convenience Store', 'booking-package'),
				'Credit Card' => __('Credit Card', 'booking-package'),
				'Pay with PayPal' => __('Pay with PayPal', 'booking-package'),
			);
			
			if ($type === 'day') {
				
				$timeSlotLabels = array(
					'Please select a service' => __('Please select a service', 'booking-package'),
					'Service Details' => __('Service Details', 'booking-package'),
					'%s Slots Left' => __('%s Slots Left', 'booking-package'),
					'Service' => __('Service', 'booking-package'),
					'Guests' => __('Guests', 'booking-package'),
					'Total Number of Guests' => __('Total Number of Guests', 'booking-package'),
					'Coupon' => __('Coupon', 'booking-package'),
					'Apply' => __('Apply', 'booking-package'),
				);
				
				if ($subDirectory === true) {
					
					return array('general_labels' => $generalLables, 'timeSlot_labels' => $timeSlotLabels, 'form_labels' => $formLabels, 'user_labels' => $userLabels);
					
				}
				
				return array_merge($generalLables, $timeSlotLabels, $formLabels, $userLabels);
				
			} else {
				
				$multiNightLabels = array(
					'Check-in' => __('Check-in', 'booking-package'),
					'Check-out' => __('Check-out', 'booking-package'),
					'Total Length of Stay' => __('Total Length of Stay', 'booking-package'),
					'Options' => __('Options', 'booking-package'),
					'Total Number of Options' => __('Total Number of Options', 'booking-package'),
					'Guests' => __('Guests', 'booking-package'),
					'Total Number of Guests' => __('Total Number of Guests', 'booking-package'),
					'Summary' => __('Summary', 'booking-package'),
				);
				
				if ($subDirectory === true) {
					
					return array('general_labels' => $generalLables, 'multiNight_Labels' => $multiNightLabels, 'form_labels' => $formLabels, 'user_labels' => $userLabels);
					
				}
				
				return array_merge($generalLables, $multiNightLabels, $formLabels, $userLabels);
				
			}
			
			
        }
        
        public function defaultLayouts($calendarAccount, $colorTheme = 'defult') {
			
			#$colorTheme = 'sunset';
			$general = array('font-size' => '16px', 'color' => '#3c434a', 'background-color' => '#FFF', 'border-color' => '#DDD');
			
			$calendar = array(
				'calendarData' => array('font-size' => '1.5em'),
				'week_slot' => array(),
				'day_slot' => array(),
				'dateField' => array(),
				'available_day:hover' => array('background-color' => '#EAEDF3'),
				'available_day:hover .dateField' => array('font-weight' => '500'),
				'pastDay' => array('background-color' => '#EEE'),
				'pastDay > .dateField' => array(),
				'closingDay' => array('background-color' => '#EEE'),
				'closingDay > .dateField' => array(),
				'startDateOfFullRoom' => array('background-image' => 'repeating-linear-gradient(90deg, #0f9b79 0px 50%, transparent 0% 100%)', 'background-color' => '#a81c1c'),
				'dateOfFullRoom' => array('background-color' => '#a81c1c'),
				'endDateOfFullRoom' => array('background-image' => 'repeating-linear-gradient(270deg, #0f9b79 0px 50%, transparent 0% 100%)', 'background-color' => '#a81c1c'),
				'selected_day_slot' => array(),
			);
			
			$service = array(
				'topPanel' => array(),
				'selectedDate' => array(),
				'selectable_day_slot' => array(),
				'selectable_day_slot:hover' => array('background-color' => '#EAEDF3'),
				'selected_day_slot' => array('background-color' => '#EAEDF3'),
				'closed' => array('color' => '#a81c1c'),
				'selectable_service_slot' => array(),
				'selectable_service_slot:hover' => array('background-color' => '#EAEDF3'),
				'selected_service_slot' => array('background-color' => '#EAEDF3'),
				'selected_element' => array('border-left' => '5px solid #46b450', 'padding-left' => '10px'),
				'serviceName' => array(),
				'serviceCost' => array(),
				'descriptionOfService' => array(),
				'selectable_option_element' => array('padding-left' => '10px', 'margin' => '5px 0 0 10px'),
				'selected_option_element' => array('border-left' => '5px solid #46b450', 'padding-left' => '5px'),
				'title' => array(),
				'row' => array(),
				'name' => array(),
				'value' => array(),
				
			);
			
			$timeSlot = array(
				'title' => array(),
				'selectable_time_slot' => array(),
				'selectable_time_slot:hover' => array('background-color' => '#EAEDF3'),
				'closed' => array('color' => '#a81c1c'),
				'selectedTimeSlotPanel' => array('background-color' => '#EAEDF3'),
			);
			
			$form = array(
				'title_in_form' => array(),
				'row' => array('padding' => '0', 'border-width' => '0', 'display' => 'grid', 'grid-template-columns' => '1fr 1fr'),
				'error_empty_value' => array('background-color' => '#FFD5D5'),
				'required:after' => array('position' => 'relative', 'top' => '3px', 'color' => '#ff1c1c', 'margin-left' => '2px', 'display' => 'inline'),
				'name' => array('background-color' => '#EAEDF3', 'text-align' => 'right', 'padding' => '1em',  /**'grid-row-start' => '1', 'grid-row-end' => '3',**/ 'word-wrap' => 'break-word', 'overflow' => 'hidden'),
				'value' => array('padding' => '1em', 'word-wrap' => 'break-word', 'overflow' => 'hidden'),
				'description' => array('padding' => '0', 'margin-top' => '0.5em'),
				'form_text' => array('font-size' => '1em', 'color' => '#2c3338', 'background-color' => '#fff', 'border' => '1px solid #d6d6d6', 'border-radius' => '4px', 'padding' => '0.2em 0.5em', 'line-height' => '2', 'box-sizing' => 'border-box'),
				'form_select' => array('font-size' => '1em', 'border' => '1px solid #d6d6d6', 'border-radius' => '4px', 'padding' => '0.2em 0.5em', ),
				'form_radio' => array(),
				'form_checkbox' => array(),
				'form_textarea' => array('font-size' => '1em', 'color' => '#2c3338', 'background-color' => '#fff', 'border' => '1px solid #d6d6d6', 'border-radius' => '4px', 'padding' => '0.2em 0.5em', 'line-height' => '2', 'box-sizing' => 'border-box'),
			);
			
			$bookingDetails = array(
				'bookingDetailsTitle' => array(),
				'row' => array(),
				'name' => array(),
				'value' => array(),
				'clearLabel' => array('float' => 'right', 'color' => '#2626ff', 'cursor' => 'pointer', 'font-weight' => 'normal'),
				'optionsTitle' => array('all' => 'initial'),
				'options_row' => array(),
				'guestsTitle' => array('all' => 'initial'),
				'guests_row' => array(),
				'summary' => array(),
				'summaryTitle' => array(),
				'summaryValue' => array(),
				'totalLengthOfStayLabel' => array(),
				'total_amount' => array(),
			);
			
			if ($calendarAccount['type'] === 'hotel') {
				
				$calendar['pastDay > .dateField'] = array('color' => '#FFF', 'background-color' => '#a81c1c');
				$calendar['dateField'] = array('color' => '#FFF', 'background-color' => '#0f9b79');
				$calendar['closingDay'] = array();
				$calendar['selected_day_slot'] = array('background-color' => '#FFF !important');
				$calendar['selected_start_day'] = array();
				$calendar['selected_start_day > .dateField'] = array('background-image' => 'repeating-linear-gradient(270deg, #3979CC 0px 50%, transparent 0% 100%);');
				$calendar['selected_day_range'] = array();
				$calendar['selected_day_range > .dateField'] = array('background-color' => '#3979CC');
				$calendar['selected_end_day'] = array();
				$calendar['selected_end_day > .dateField'] = array('background-image' => 'repeating-linear-gradient(90deg, #3979CC 0px 50%, transparent 0% 100%)');
				$form['name'] = array_merge($form['name'], array('color' => '#FFF', 'background-color' => '#0f9b79') );
				
			}
			
			if ($colorTheme === 'warm') {
				
				$general = array_merge($general, array('color' => '#776B5D', 'background-color' => '#F3EEEA', 'border-color' => '#B0A695') );
				$calendar = array_merge($calendar, 
					array(
						'week_slot' => array('color' => '#fff', 'background-color' => '#B0A695', 'font-size' => '1em', 'border-top' => '0'),
						'day_slot' => array('border-top-width' => '0'),
						'dateField' => array('background-color' => '#EBE3D5', 'font-size' => '1em', 'border-top' => '0'),
						'available_day:hover' => array('background-color' => 'initial'),
						'available_day:hover .dateField' => array('font-weight' => '600'),
						'closingDay' => array('color' => '#fff'),
						'closingDay > .dateField' => array('color' => '#fff', 'background-color' => '#a81c1c'),
					)
				);
				$service = array_merge($service, 
					array(
						'selectable_day_slot:hover' => array('background-color' => '#EBE3D5'),
						'selectable_service_slot:hover' => array('background-color' => '#EBE3D5'),
						'selected_day_slot' => array('background-color' => '#EBE3D5'),
						'selected_service_slot' => array('background-color' => '#EBE3D5'),
					)
				);
				$timeSlot = array_merge($timeSlot, 
					array(
						'selectable_time_slot:hover' => array('background-color' => '#EBE3D5'),
						'selectedTimeSlotPanel' => array('background-color' => '#EBE3D5'),
					)
				);
				
				$form = array_merge($form, 
					array(
						'row' => array('padding' => '0', 'border-width' => '0', 'display' => 'grid', 'grid-template-columns' => '1fr 1fr'),
						'name' => array('background-color' => '#EBE3D5', 'text-align' => 'right', 'padding' => '1em',  /**'grid-row-start' => '1', 'grid-row-end' => '3'**/ ),
						'description' => array('padding' => '0.5em 1em 1em 1em', 'margin-top' => '-1em'),
					)
				);
				
			} else if ($colorTheme === 'green') {
				
				$general = array_merge($general, array('color' => '#40513B', 'background-color' => '#EDF1D6', 'border-color' => '#40513B') );
				$calendar = array_merge($calendar, 
					array(
						'week_slot' => array('color' => '#fff', 'background-color' => '#40513B', 'font-size' => '1em', 'border-top' => '0'),
						'day_slot' => array('border-top-width' => '0'),
						'dateField' => array('background-color' => '#9DC08B', 'font-size' => '1em', 'border-top' => '0'),
						'available_day:hover' => array('background-color' => 'initial'),
						'available_day:hover .dateField' => array('color' => '#FFF', 'font-weight' => '500', 'background-color' => '#609966'),
						'closingDay' => array('color' => '#fff'),
						'closingDay > .dateField' => array('color' => '#fff', 'background-color' => '#a81c1c'),
					)
				);
				$service = array_merge($service, 
					array(
						'selectable_day_slot:hover' => array('color' => '#FFF', 'background-color' => '#609966'),
						'selectable_service_slot:hover' => array('color' => '#FFF', 'background-color' => '#609966'),
						'selected_day_slot' => array('background-color' => '#9DC08B'),
						'selected_service_slot' => array('background-color' => '#9DC08B'),
					)
				);
				$timeSlot = array_merge($timeSlot, 
					array(
						'selectable_time_slot:hover' => array('color' => '#FFF', 'background-color' => '#609966'),
						'selectedTimeSlotPanel' => array('background-color' => '#9DC08B'),
					)
				);
				
			} else if ($colorTheme === 'sea') {
				
				$general = array_merge($general, array('color' => '#146c94', 'background-color' => '#f6f1f1', 'border-color' => '#19A7CE') );
				$calendar = array_merge($calendar, 
					array(
						'week_slot' => array('color' => '#FFF', 'background-color' => '#146C94', 'font-size' => '1em', 'border-top' => '0'),
						'day_slot' => array('background-color' => '#AFD3E2', 'border-top-width' => '0'),
						'dateField' => array('color' => '#FFF', 'background-color' => '#19A7CE', 'border-top' => '0'),
						'available_day:hover' => array('background-color' => 'initial'),
						'available_day:hover .dateField' => array('font-weight' => '500', 'opacity' => '0.8'),
						'closingDay' => array('color' => '#FFF'),
						'closingDay > .dateField' => array('color' => '#FFF', 'background-color' => '#a81c1c'),
					)
				);
				$service = array_merge($service, 
					array(
						'selectable_day_slot:hover' => array('color' => '#FFF', 'background-color' => '#19A7CE'),
						'selectable_service_slot:hover' => array('color' => '#FFF', 'background-color' => '#19A7CE'),
						'selected_day_slot' => array('background-color' => '#AFD3E2'),
						'selected_service_slot' => array('background-color' => '#AFD3E2'),
					)
				);
				$timeSlot = array_merge($timeSlot, 
					array(
						'selectable_time_slot:hover' => array('color' => '#FFF', 'background-color' => '#19A7CE'),
						'selectedTimeSlotPanel' => array('background-color' => '#AFD3E2'),
					)
				);
				
			} else if ($colorTheme === 'dark') {
				
				$general = array_merge($general, array('color' => '#27374d', 'background-color' => '#dde6ed', 'border-color' => '#27374d') );
				$calendar = array_merge($calendar, 
					array(
						'week_slot' => array('color' => '#FFF', 'background-color' => '#27374D', 'font-size' => '1em', 'border-top' => '0'),
						'day_slot' => array('background-color' => '#9DB2BF', 'border-top-width' => '0'),
						'dateField' => array('color' => '#FFF', 'background-color' => '#526D82', 'border-top' => '0'),
						'available_day:hover' => array('background-color' => 'initial'),
						'available_day:hover .dateField' => array('font-weight' => '500', 'opacity' => '0.8'),
						'closingDay' => array('color' => '#FFF'),
						'closingDay > .dateField' => array('color' => '#FFF', 'background-color' => '#a81c1c'),
					)
				);
				$service = array_merge($service, 
					array(
						'selectable_day_slot:hover' => array('color' => '#FFF', 'background-color' => '#526D82'),
						'selectable_service_slot:hover' => array('color' => '#FFF', 'background-color' => '#526D82'),
						'selected_day_slot' => array('color' => '#FFF', 'background-color' => '#9DB2BF'),
						'selected_service_slot' => array('color' => '#FFF', 'background-color' => '#9DB2BF'),
					)
				);
				$timeSlot = array_merge($timeSlot, 
					array(
						'selectable_time_slot:hover' => array('color' => '#FFF', 'background-color' => '#526D82'),
						'selectedTimeSlotPanel' => array('color' => '#FFF', 'background-color' => '#9DB2BF'),
					)
				);
				
			} else if ($colorTheme === 'sunset') {
				
				$general = array_merge($general, array('color' => '#cd104d', 'background-color' => '#FFF', 'border-color' => '#f38181') );
				$calendar = array_merge(
					$calendar, 
					array(
						'week_slot' => array('border-width' => '0', 'border-bottom-width' => '1px', 'margin-bottom' => '10px'),
						'day_slot' => array('border-width' => '0', 'border-bottom-width' => '1px', 'border-color' => '#f3818142', /** 'height' => '50px',**/ 'margin-bottom' => '1px', 'padding-bottom' => '10px'),
						'dateField' => array(),
						'available_day:hover' => array('background-color' => 'initial', 'z-index' => '1', 'outline' => '1px solid', 'outline-offset' => '0px', 'animation' => 'light 1s infinite'),
						'available_day:hover .dateField' => array('font-weight' => '500'),
						'closingDay' => array('color' => '#FFF'),
						'closingDay > .dateField' => array('color' => '#FFF', 'background-color' => '#a81c1c'),
					)
				);
				$service = array_merge($service, 
					array(
						'selectable_day_slot' => array('border-bottom-width' => '0'),
						'selectable_day_slot:hover' => array('color' => '#FFF', 'background-color' => '#cd104d'),
						'selectable_service_slot' => array('border-bottom-width' => '0', 'padding-left' => '15px'),
						'selectable_service_slot:hover' => array('border-left' => '5px solid #cd104d', 'padding-left' => '10px'),
						'selected_day_slot' => array('color' => '#FFF', 'background-color' => '#CD104D'),
						'selected_service_slot' => array('color' => '#FFF', 'background-color' => '#CD104D'),
						'selected_element' => array('border-left' => '5px solid #f38181', 'padding-left' => '10px'),
						'selected_option_element' => array('border-left' => '5px solid #f38181', 'padding-left' => '5px'),
						'title' => array('color' => '#3c434a', 'border-top-width' => '1px'),
						'row' => array('border-color' => '#f3818142'),
					)
				);
				$timeSlot = array_merge($timeSlot, 
					array(
						'selectable_time_slot' => array('border-bottom-width' => '0', 'padding-left' => '15px'),
						'selectable_time_slot:hover' => array('z-index' => '1', 'border-left' => '5px solid #cd104d', 'padding-left' => '10px'),
						'selectedTimeSlotPanel' => array('color' => '#FFF', 'background-color' => '#CD104D'),
						'closed' => array('color' => '#a81c1c', 'text-decoration' => 'line-through'),
					)
				);
				$form = array_merge($form, 
					array(
						'row' => array('padding' => '0', 'border-width' => '0', 'display' => 'grid', 'grid-template-columns' => '1fr 1fr'),
						'required:after' => array('position' => 'relative', 'top' => '3px', 'color' => '#fff', 'margin-left' => '2px', 'display' => 'inline'),
						'name' => array('color' => '#FFF', 'background-color' => '#cd104d', 'text-align' => 'right', 'padding' => '1em',  /**'grid-row-start' => '1', 'grid-row-end' => '3'**/ ),
						'value' => array('color' => '#3c434a', 'padding' => '1em', 'word-wrap' => 'break-word', 'overflow' => 'auto'),
					)
				);
				
			}
			
			$layouts = array(
				'general' => $general,
				'service' => $service,
				'calendar' => $calendar,
				'timeSlot' => $timeSlot,
				'form' => $form,
			);
			
			if ($calendarAccount['type'] === 'hotel') {
				
				$layouts = array(
					'general' => $general,
					'calendar' => $calendar,
					'bookingDetails' => $bookingDetails,
					'form' => $form,
				);
				
			}
			
			return $layouts;
			
        }
        
		public function defaultButtons($type = 'day', $subDirectory = false) {
			
			$generalButtons = array(
				'all' => 'initial',
				'font-size' => '1em',
				'font-weight' => '500',
				'text-decoration' => 'none',
				'text-align' => 'center',
				'color' => '#fff',
				'background-color' => '#10A37F',
				'padding' => '10px 0',
				'margin' => '0px',
				'border' => '1px solid #0f9b79',
				'border-radius' => '5px',
				'cursor' => 'pointer',
			);
			
			$generalButtons_hover = array('background-color' => '#0f9b79');
			
			$buttons = array(
				'select_date_button' => array_merge($generalButtons, array('width' => '100%')),
				'return_button' => array_merge($generalButtons, array('padding' => '10px')),
				'previous_available_day_button' => array_merge($generalButtons, array('padding' => '10px', 'margin' => '0 0 0 10px')),
				'next_available_day_button' => array_merge($generalButtons, array('padding' => '10px', 'margin' => '0 0 0 10px')),
				'next_button' => array_merge($generalButtons, array('padding' => '10px')),
				'apply_button' => array_merge($generalButtons, array('width' => '100px', 'margin' => '1em 0 0 0')),
				'next_page_button' => array_merge($generalButtons, array('margin-bottom' => '1em', 'width' => '100%', 'box-sizing' => 'inherit')),
				'booking_verification_button' => array_merge($generalButtons, array('width' => '100%', 'box-sizing' => 'inherit', 'padding' => '10px 0')),
				'book_now_button' => array_merge($generalButtons, array('width' => '100%', 'box-sizing' => 'inherit')),
				'return_form_button' => array_merge($generalButtons, array('width' => '100%', 'box-sizing' => 'inherit')),
				'cancel_booking_button' => array_merge($generalButtons, array('padding' => '10px', 'margin' => '0 10px', 'background-color' => '#ff4b4b', 'border' => '1px solid #ff4b4b')),
				'login_button' => array_merge($generalButtons, array('padding' => '10px')),
				'register_button' => array_merge($generalButtons, array('padding' => '10px')),
				'left_arrow_button' => array_merge($generalButtons, array('padding' => '10px')),
				'right_arrow_button' => array_merge($generalButtons, array('padding' => '10px')),
				'cancel_user_booking_button' => array_merge($generalButtons, array('padding' => '10px', 'margin' => '10px 0', 'background-color' => '#ff4b4b', 'border' => '1px solid #ff4b4b')),
				'change_user_password_button' => array_merge($generalButtons, array('display' => 'block', 'padding' => '10px')),
				'update_user_button' => array_merge($generalButtons, array('padding' => '10px')),
				'delete_user_button' => array_merge($generalButtons, array('padding' => '10px', 'background-color' => '#ff4b4b', 'border' => '1px solid #ff4b4b')),
				
				'select_date_button:hover' => $generalButtons_hover,
				'return_button:hover' => $generalButtons_hover,
				'previous_available_day_button:hover' => $generalButtons_hover,
				'next_available_day_button:hover' => $generalButtons_hover,
				'next_button:hover' => $generalButtons_hover,
				'apply_button:hover' => $generalButtons_hover,
				'next_page_button:hover' => $generalButtons_hover,
				'book_now_button:hover' => $generalButtons_hover,
				'return_form_button:hover' => $generalButtons_hover,
				'cancel_booking_button:hover' => array(),
				'login_button:hover' => $generalButtons_hover,
				'register_button:hover' => $generalButtons_hover,
				'left_arrow_button:hover' => $generalButtons_hover,
				'right_arrow_button:hover' => $generalButtons_hover,
				'cancel_user_booking_button:hover' => array(),
				'change_user_password_button:hover' => $generalButtons_hover,
				'update_user_button:hover' => $generalButtons_hover,
				'delete_user_button:hover' => array(),
			);
			
			if ($type === 'hotel') {
				
				unset($buttons['select_date_button']);
				unset($buttons['previous_available_day_button']);
				unset($buttons['next_available_day_button']);
				unset($buttons['next_button']);
				unset($buttons['apply_button']);
				
				unset($buttons['select_date_button:hover']);
				unset($buttons['return_button:hover']);
				unset($buttons['previous_available_day_button:hover']);
				unset($buttons['next_available_day_button:hover']);
				unset($buttons['next_button:hover']);
				unset($buttons['apply_button:hover']);
				
			}
			
			return $buttons;
			
		}
		
		public function getPhpVersion() {
			
			$version = explode('.', phpversion());
			$php = intval($version[0] . $version[1]);
			return $php;
			
		}
		
		public function getTimestamp(){
			
			$timestamp = array(
				'unixTime' => date('U'),
				'F' => __(date('F'), 'booking-package'),
				'm' => date('m'),
				'n' => date('n'),
				'd' => date('d'),
				'j' => date('j'),
				'Y' => date('Y'),
				'date' => date('Ymd'),
			);
			
			return $timestamp;
		}
		
		public function setAccommodationDetails($accommodationDetails){
			
			$this->accommodationDetails = $accommodationDetails;
			
		}
        
		public function getAccommodationDetails(){
			
			return $this->accommodationDetails;
			
		}
		
		public function get_coupons($offset, $number = null) {
			
			
			return array();
			
		}
		
		protected function sanitizeCustomUserFieldValue($value, $isTextarea = false) {

            if (is_array($value)) {

                $sanitized = array();
                foreach ($value as $k => $v) {

                    $safeKey = is_int($k) ? $k : sanitize_text_field((string) $k);
                    $sanitized[$safeKey] = $this->sanitizeCustomUserFieldValue($v, $isTextarea);

                }
                return $sanitized;

            }

            if (is_bool($value) || is_int($value) || is_float($value) || is_null($value)) {

                return $value;

            }

            return $isTextarea ? sanitize_textarea_field((string) $value) : sanitize_text_field((string) $value);

        }

        protected function sanitizeCustomUserFields($raw) {

            $default = array('TEXT' => array(), 'SELECT' => array(), 'CHECK' => array(), 'RADIO' => array(), 'TEXTAREA' => array());
            if (!is_string($raw) || $raw === '') {

                return $default;

            }

            $decoded = json_decode(wp_unslash($raw), true);
            if (!is_array($decoded)) {

                return $default;

            }

            $sanitized = $default;
            foreach ($default as $fieldType => $emptyList) {

                if (isset($decoded[$fieldType]) && is_array($decoded[$fieldType])) {

                    $sanitized[$fieldType] = $this->sanitizeCustomUserFieldValue($decoded[$fieldType], $fieldType === 'TEXTAREA');

                }

            }

            return $sanitized;

        }
        
        public function createUser($administrator = 0, $accountKey = null) {
        	
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
        	if (intval($administrator) === 1) {
				
				if ($setting->verifyPermissionRules('createUser') === false) {
					
					return array(
						'status' => 'error',
						'error_messages' => 'Permission denied: You do not have authorization to create a user.'
					);
					
				}
				
			}
			
			if ($administrator === 0) {
				
				$function_for_member = intval(get_option($this->prefix . 'function_for_member', 0));
				$visitors_registration = intval(get_option($this->prefix . 'visitors_registration_for_member', 0));
				if ($function_for_member !== 1 || $visitors_registration !== 1) {
					
					return array(
						'status' => 'error',
						'error_messages' => __('User registration is currently disabled.', 'booking-package')
					);
					
				}
				
			}
			
			$check_email_for_member = intval(get_option($this->prefix . 'check_email_for_member', 0));
			
			if (intval($administrator) === 0) {
				
				if (!isset($_POST['googleReCaptchaToken'])) {
					
					$_POST['googleReCaptchaToken'] = '';
					
				}
				$result = $this->verifyGoogleReCaptchaToken($_POST['googleReCaptchaToken']);
				if ($result['status'] === false) {
					
					$result['status'] = 'error';
					return $result;
					
				}
				
				if (!isset($_POST['hCaptcha'])) {
					
					$_POST['hCaptcha'] = '';
					
				}
				$result = $this->verifyHCaptcha($_POST['hCaptcha']);
				if ($result['status'] === false) {
					
					$result['status'] = 'error';
					return $result;
					
				}
				
			}
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$memberSetting = $setting->getMemberSetting();
			if (intval($memberSetting['function_for_member']['value']) !== 1) {
				
				$response['status'] = 'error';
				$response['error_messages'] = __("User registration is currently disabled.", 'booking-package');
				return $response;
				
			}
			
			global $wpdb;
			$table_name = $wpdb->prefix."booking_package_users";
			#$activation = intval(get_option($this->prefix."activation_user", 0));
			$activation = 1;
			if ($administrator == 0 && $check_email_for_member === 1) {
				
				$activation = 0;
				
			}
			
			$s_user_login = sanitize_user($_POST['user_login']);
			$s_user_email = sanitize_email($_POST['user_email']);
			$response = array("status" => "success", "activation" => $activation);
			#$user_login = username_exists($s_user_login);
			$user_pass = trim($_POST['user_pass']);
			if (strlen($user_pass) < 8) {

				return array(
					'status' => 'error',
					'error_messages' => __('Please enter a valid password.', 'booking-package')
				);

			}
			
			$userdata = array(
				'user_login' => sanitize_user($s_user_login),
				'user_pass' => $user_pass,
				'user_email' => $s_user_email,
				'role' => $this->userRoleName,
			);
			
			ob_start();
			$user_id = wp_insert_user($userdata);
			ob_get_clean();
			$type = gettype($user_id);
			if (is_wp_error($user_id)) {
				
				$response['status'] = 'error';
				$response['step'] = 1;
				$response['error_messages'] = $user_id->get_error_message();
				
			} else {
				
				if ($administrator == 0) {
					
					$this->logout();
					
				}
				
				$customUserFields = $this->sanitizeCustomUserFields(isset($_POST['customUserFields']) ? $_POST['customUserFields'] : '');
				update_user_meta($user_id, 'show_admin_bar_front', 'false');
				$hash = wp_hash(sanitize_text_field($s_user_email).sanitize_text_field($s_user_login).date('U'));
				$response['user_id'] = $user_id;
				$response['user_login'] = esc_html($s_user_login);
				$response['user_email'] = esc_html($s_user_email);
				$response['profile'] = $customUserFields;
				$this->add_user($user_id, $s_user_login, $s_user_email, $activation, $hash);
				
				if ($activation == 1) {
					
					$userdata = array(
						'user_login' => $s_user_login,
						'user_password' => $user_pass,
						'remember' => true
					);
					
					if ($administrator == 0) {
						
						$user = wp_signon($userdata, true);
						if (is_wp_error($user)) {
							
							$response['status'] = 'error';
							$response['step'] = 2;
							$response['error_messages'] = $user->get_error_message();
							
						}
						
					}
					
				} else {
					
					$raw_permalink = (isset($_POST['permalink']) && is_string($_POST['permalink'])) ? esc_url_raw(wp_unslash($_POST['permalink'])) : home_url('/');
					$safe_permalink = wp_validate_redirect($raw_permalink, home_url('/'));
					$uri = add_query_arg(
						array(
							'mode' => 'activation',
							'k' => $hash,
							'u' => rawurlencode($s_user_login),
						),
						$safe_permalink
					);
					
					$site_name = get_option($this->prefix . 'site_name', get_bloginfo('name'));
					$from = get_option($this->prefix . 'email_from', null);
					$default_subject = __('Registration confirmation', 'booking-package') . ' [' . $site_name . ']';
					$default_body = __('To activate your user account, please click the following link:', 'booking-package') . "\n\n" . '[activation_url]' . "\n\n" . $site_name . "\n" . $from;
					
					$subject = get_option($this->prefix . 'subject_email_for_member', '');
					if (empty(trim($subject))) {
						
						$subject = $default_subject;
						
					}
					
					$body = get_option($this->prefix . 'body_email_for_member', '');
					if (empty(trim($body))) {
						
						$body = $default_body;
						
					}
					
					if (strpos($body, '[activation_url]') !== false) {
						
						$body = str_replace('[activation_url]', $uri, $body);
						
					} else {
						
						$body .= "\n\n" . $uri;
						
					}
					
					$this->sendMail($s_user_email, $subject, $body, 'text', $accountKey);
					$response['message'] = __('Registration confirmation will be emailed to you.', 'booking-package');
					
				}
				
				$this->sendUserNotificationEmail(
					'registered', 
					array(
						'user_id' => $user_id,
						'user_login' => $s_user_login,
						'user_email' => $s_user_email,
						'profile' => $customUserFields,
					), 
					$accountKey
				);
				
				do_action('booking_package_created_user', $response);
				
			}
			
			return $response;
			
        }
		
		public function setActivationUser($user_activation_key, $user_login, $activation = 0){
			
			$user_activation_key = trim(sanitize_text_field($user_activation_key));
			$user_login = trim(sanitize_user($user_login));
			if (empty($user_activation_key) || empty($user_login)) {
				
				return array('status' => 'error', 'mode' => 'notFound', "message" => __("Your information could not be found.", 'booking-package'));
				
			}
			
			$user = get_user_by('login', $user_login);
			$id = null;
			if (isset($user->ID)) {
				
				$id = $user->ID;
				
			} else {
				
				return array('status' => 'error', 'mode' => 'notFound', "message" => __("Your information could not be found.", 'booking-package'));
				
			}
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_users";
			$sql = $wpdb->prepare(
				"SELECT `status` FROM `" . $table_name . "` WHERE `key` = %d AND `user_activation_key` = %s;", 
				array(intval($id), sanitize_text_field($user_activation_key))
			);
			$row = $wpdb->get_row($sql, ARRAY_A);
			if (is_null($row)) {
				
				return array('status' => 'error', 'mode' => 'notFound', "message" => __("Your information could not be found.", 'booking-package'));
				
			} else {
				
				if (intval($row['status']) == 0) {
					
					try {
						
						$wpdb->query("START TRANSACTION");
						$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
						$bool = $wpdb->update( 
			        		$table_name,
							array(
								'status' => 1, 
								'user_activation_key' => '',
							),
							array('key' => intval($id)),
							array('%d', '%s'),
							array('%d')
						);
						
						$wpdb->query('COMMIT');
						$wpdb->query('UNLOCK TABLES');
						
					} catch (Exception $e) {
						
						$wpdb->query('ROLLBACK');
						$wpdb->query('UNLOCK TABLES');
						
					}/** finally {
						
						$wpdb->query('UNLOCK TABLES');
						
					}**/
					
					
					do_action('booking_package_activation_user', $id);
					return array('status' => 'success', 'id' => $id, 'user_login' => $user_login);
					
				} else {
					
					return array('status' => 'error', 'mode' => 'approved', "message" => __("You have already been approved.", 'booking-package'));
					
				}
				
			}
			#var_dump($row);
        	
        }
        
        
        public function updateUser($administrator, $accountKey){
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$memberSetting = $setting->getMemberSetting();
			if (intval($memberSetting['function_for_member']['value']) !== 1) {
				
				$response['status'] = 'error';
				$response['error_messages'] = __("User update is currently disabled.", 'booking-package');
				return $response;
				
			}
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_users";
			$response = array("status" => "error");
			$userId = 0;
			
			
			
			if (is_user_logged_in() === false) {
				
				$response['error_messages'] = 'Unauthorized: You must be logged in.';
				return $response;
				
			}
			
			$currentUser = wp_get_current_user();
			
			$check_email_for_member = intval(get_option($this->prefix . 'check_email_for_member', 0));
			if ($check_email_for_member === 1 && $administrator === 0) {
				
				$token = isset($_POST['verificationToken']) ? sanitize_text_field($_POST['verificationToken']) : '';
				$verified_data = !empty($token) ? get_transient('booking_package_verified_' . $token) : false;
				$current_user_email = isset($currentUser->user_email) ? strtolower(sanitize_email(trim($currentUser->user_email))) : '';
				$verified_destinations = (is_array($verified_data) && isset($verified_data['destinations']) && is_array($verified_data['destinations'])) ? array_map('strtolower', $verified_data['destinations']) : array();
				
				if (empty($token) || empty($verified_data) || empty($current_user_email) || !in_array($current_user_email, $verified_destinations, true)) {
					
					$error_text = __('Please complete verification code verification.', 'booking-package');
					return array(
						'status' => 'error',
						'message' => $error_text,
						'error_messages' => $error_text
					);
					
				}
				
				delete_transient('booking_package_verified_' . $token);
				
			}
			
			$user = get_user_by('login', sanitize_text_field($_POST['user_login']));
			if ($user === false) {
				
				return $response;
				
			}
			
			$userId = $user->ID;
			$userOldEmail = $user->user_email;
			
			if (user_can($userId, 'manage_options') && current_user_can('manage_options') === false) {
				
				$response['error_messages'] = 'Permission denied: You cannot edit an administrator account.';
				return $response;
				
			}

			if (intval($administrator) === 1) {
				
				if ($setting->verifyPermissionRules('updateUser') === false) {
					
					$response['error_messages'] = 'Permission denied: You cannot edit this user.';
					return $response;
					
				}
				
				if ($currentUser->ID !== $userId && current_user_can('manage_options') ===false && $this->isManageableMemberUser($userId) === false) {
					
					$response['error_messages'] = 'Permission denied: You can only edit Booking Package member accounts.';
					return $response;
					
				}
				
			} else {
				
				if ($currentUser->ID !== $userId || $currentUser->user_login !== sanitize_text_field($_POST['user_login'])) {
					
					$response['error_messages'] = 'Permission denied: You cannot edit this user.';
					return $response;
					
				}
				
			}
			
			if (intval($userId) == 0) {
				
				$response['error_messages'] = "Not found user ID.";
				return $response;
				
			} else {
				
				$customUserFields = $this->sanitizeCustomUserFields(isset($_POST['customUserFields']) ? $_POST['customUserFields'] : '');
				$login = 0;
				$status = 1;
				$hash = 0;
				$userdata = array('ID' => $userId);
				$user_email = $userOldEmail;
				if (isset($_POST['user_email']) && is_email(sanitize_email($_POST['user_email']))) {
					
					$user_email = sanitize_email($_POST['user_email']);
					$userdata['user_email'] = $user_email;
					$hash = wp_hash($user_email . sanitize_text_field($_POST['user_login']) . date('U'));
					
				} else {
					
					$hash = wp_hash(sanitize_text_field($userOldEmail) . sanitize_text_field($_POST['user_login']) . date('U'));
					
				}
				
				if (isset($_POST['user_pass']) && strlen(trim($_POST['user_pass'])) > 0) {

					if (strlen(trim($_POST['user_pass'])) < 8) {
						
						$response['error_messages'] = __('Please enter a valid password.', 'booking-package');
						return $response;
						
					}

					$login = 1;
					$userdata['user_pass'] = $_POST['user_pass'];

				}
				
				$previousUser = get_userdata($userId);
				$user = wp_update_user($userdata);
				if (is_wp_error($user)) {
					
					$response['error_messages'] = "Update error.";
					return $response;
					
				} else {
					
					if ($administrator == 1 && isset($_POST['status'])) {
						
						#$status = 1;
						$status = intval($_POST['status']);
						
					} else {
						
						$existingStatus = $wpdb->get_var( $wpdb->prepare("SELECT `status` FROM `" . $table_name . "` WHERE `key` = %d;", intval($userId)) );
						$status = (!is_null($existingStatus)) ? intval($existingStatus) : 1;
						
					}
					
					$bool = $this->update_profile($userId, $user_email, $status, $customUserFields, $hash);
					if ($bool === false) {

						if ($previousUser instanceof WP_User) {
							$rollbackData = array('ID' => $userId, 'user_email' => $previousUser->user_email);
							wp_update_user($rollbackData);
							if ($login == 1) {
								$wpdb->update($wpdb->users, array('user_pass' => $previousUser->user_pass), array('ID' => $userId), array('%s'), array('%d'));
								clean_user_cache($userId);
							}
						}
						error_log('[Booking Package] update_profile failed: ' . $wpdb->last_error);
						$response['status'] = 'error';
						$response['error_messages'] = __('Update error.', 'booking-package');
						return $response;

					}
					
					if ($login == 1) {
						
						$userdata = array(
							'user_login' => $_POST['user_login'],
							'user_password' => $_POST['user_pass'],
							'remember' => true
						);
						
					}
					
					$response['status'] = 'success';
					$response['login'] = $status;

					$this->sendUserNotificationEmail(
						'updated', 
						array(
							'user_id' => $userId,
							'user_login' => sanitize_text_field($_POST['user_login']),
							'user_email' => $user_email,
							'profile' => $customUserFields,
						), 
						$accountKey
					);
					
					do_action('booking_package_updated_user', array('user_id' => $userId, 'user_login' => $_POST['user_login']));
					
					return $response;
					
				}
        		
        	}
        	
        }
        
        public function update_profile($userId, $email, $status, $customUserFields, $hash = null){
        	
        	global $wpdb;
			$bool = false;
        	$table_name = $wpdb->prefix . "booking_package_users";
			try {
				
				$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
				$bool = $wpdb->update( 
	        		$table_name,
					array(
						'email' => sanitize_text_field($email), 
						'status' => $status,
						'user_activation_key' => $hash,
						'profile' => wp_json_encode($customUserFields), 
					),
					array('key' => intval($userId)),
					array('%s', '%d', '%s', '%s'),
					array('%d')
				);
				
				$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			
			do_action('booking_package_update_profile', $userId);
			return $bool;
        	
        }
        
        public function update_email($userId){
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_users";
			$user = get_user_by('id', intval($userId));
			try {
				
				$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
				$bool = $wpdb->update( 
					$table_name,
					array(
						'email' => sanitize_text_field($user->user_email), 
					),
					array('key' => intval($userId)),
					array('%s'),
					array('%d')
				);
				
				$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			do_action('booking_package_update_email', $userId);
			
        }
        
        public function get_users($authority, $offset, $number = null, $search = null){
			
			global $wpdb;
			if ($offset < 0) {
				
				$offset = 0;
				
			}
			
			$limit = get_option($this->prefix."read_member_limit");
			if ($limit === false) {
				
				add_option($this->prefix."read_member_limit", intval($number));
				
			} else {
				
				update_option($this->prefix."read_member_limit", intval($number));
				
			}
			
			$role = $this->userRoleName;
			if ($authority == 'subscriber') {
				
				$role = 'subscriber';
				
			} else if ($authority == 'contributor') {
				
				$role = 'contributor';
				
			}
			
			if (!isset($_POST['keywords'])) {
				
				$args = array(
					'role' => $role,
					'orderby' => 'ID',
					'order' => 'ASC',
					'offset' => intval($offset),
					'number' => intval($number),
					'fields' => array('ID', 'user_login', 'user_email', 'user_registered'),
				);
				
				if (!is_null($search)) {
					$args['search'] = $search;
				}
				
				$users = get_users($args);
				$table_name = $wpdb->prefix . "booking_package_users";
				foreach ((array) $users as $key => $user) {
					
					$sql = $wpdb->prepare(
						"SELECT `key`, `status`, `user_login`, `profile`, `user_registered`, `locale` FROM `".$table_name."` WHERE `email` = %s;", 
						array(sanitize_text_field($user->user_email))
					);
					
					$row = $wpdb->get_row($sql, ARRAY_A);
					if (empty($row)) {
						
						$this->add_user($user->ID, $user->user_login, $user->user_email, 1, null);
						$user->status = '1';
						$user->profile = array();
						#continue;
						
					} else {
						
						$user->status = $row['status'];
						#$user->locale = $row['locale'];
						$user->locale = get_user_locale($user->ID);
						if (empty($row['profile']) === true) {
							
							$user->profile = array();
							
						} else {
							
							$user->profile = json_decode($row['profile'], true);
							
						}
						
					}
					
					if (!empty($row['key'])) {
						
						if (empty($row['user_login']) || empty($row['user_registered'])) {
							
							try {
								
								$wpdb->query("START TRANSACTION");
								$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
								$bool = $wpdb->update( 
									$table_name,
									array(
										'user_login' => $user->user_login, 
										'user_registered' => $user->user_registered,
									),
									array('key' => intval($row['key'])),
									array('%s', '%s'),
									array('%d')
								);
								
								$wpdb->query('COMMIT');
								$wpdb->query('UNLOCK TABLES');
								
							} catch (Exception $e) {
								
								$wpdb->query('ROLLBACK');
								$wpdb->query('UNLOCK TABLES');
								
							}/** finally {
								
								$wpdb->query('UNLOCK TABLES');
								
							}**/
							
						}
						
					}
					
				}
				
			} else {
				
				$valueList = array();
				$and_conditions = array();
				$keywords_raw = isset($_POST['keywords']) ? wp_unslash($_POST['keywords']) : '';
				if (function_exists('mb_convert_kana')) {
					$keywords_raw = mb_convert_kana($keywords_raw, 's', 'UTF-8');
				}
				
				$keywords_sanitized = sanitize_text_field($keywords_raw);
				$keywords_array = explode(' ', $keywords_sanitized);
				
				$keywords_array = array_filter($keywords_array, 'strlen');
				
				foreach ($keywords_array as $keyword) {
					
					$escaped_keyword = $wpdb->esc_like($keyword);
					$like_string = '%' . $escaped_keyword . '%';
					
					$word_json = trim(json_encode($keyword), '"');
					$word_json = str_replace('\\', '%\\', $word_json);
					$escaped_word_json = $wpdb->esc_like($word_json);
					$like_string_json = '%' . $escaped_word_json . '%';
					
					$keyword_group = array(
						"`user_login` LIKE %s",
						"`email` LIKE %s",
						"`value` LIKE %s"
					);
					
					$and_conditions[] = "(" . implode(' OR ', $keyword_group) . ")";
					
					$valueList[] = $like_string;
					$valueList[] = $like_string;
					$valueList[] = $like_string_json;
					
				}
				
				$offset = isset($_POST['offset']) ? max(0, intval($_POST['offset'])) : 0;
				$number = isset($_POST['number']) ? max(1, intval($_POST['number'])) : 20;
				
				array_push($valueList, $offset, $number);
				
				$table_name = $wpdb->prefix . "booking_package_users";
				
				$is_meta = isset($_POST['meta']) && intval($_POST['meta']) === 1;
				$select_columns = $is_meta 
					? "`key` AS `ID`, `user_login`, `email` AS `user_email`, `status`, `user_registered`, `value`, `profile`, `locale`"
					: "`key` AS `ID`, `user_login`, `email` AS `user_email`, `status`, `user_registered`, `profile`, `locale`";
				
				if (!empty($and_conditions)) {
					
					$where_clause = implode(' AND ', $and_conditions);
					$sql = $wpdb->prepare(
						"SELECT {$select_columns} FROM `" . $table_name . "` WHERE " . $where_clause . " LIMIT %d, %d",
						$valueList
					);
					
				} else {
					
					$sql = $wpdb->prepare(
						"SELECT {$select_columns} FROM `" . $table_name . "` LIMIT %d, %d",
						$offset, $number
					);
					
				}
				
				
				
				
				$rows = $wpdb->get_results($sql, ARRAY_A);
				foreach ($rows as $key => $row) {
					
					if (empty($row['profile']) === true) {
						
						$row['profile'] = '{}';
						$rows[$key] = $row;
						
					}
					
				}
				
				return $rows;
			
			}
			
			return $users;
			
        }
        
        public function margeProfile($bookedValues, $userProfile) {
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$userInputFields = $setting->initialUserInputFields();
			for ($i = 0; $i < count($userInputFields); $i++) {
				
				$filed = $userInputFields[$i];
				if ($filed['type'] === 'SELECT') {
					
					$options = $filed['options'];
					if ($userProfile[ $filed['type'] ] != null && $userProfile[ $filed['type'] ][ $filed['id'] ] != null) {
		                
		                $userProfile[ $filed['type'] ][ $filed['id'] ]['value'] = $options[intval($userProfile[ $filed['type'] ][ $filed['id'] ]['value'])];
		                
		            }
					
				} else if ($filed['type'] === 'CHECK' || $filed['type'] === 'RADIO') {
					
					if ($userProfile[ $filed['type'] ] != null && $userProfile[ $filed['type'] ][ $filed['id'] ] != null) {
						
						$userProfile[ $filed['type'] ][ $filed['id'] ]['value'] = (function($options, $value) {
							
							$values = array();
							for ($i = 0; $i < count($value); $i++) {
								
								array_push($values, $options[ intval($value[$i]) ]);
								
							}
							
							return $values;
							
						})($filed['options'], $userProfile[ $filed['type'] ][ $filed['id'] ]['value']);
						
						
					}
					
				}
				
				
			}
			
			
			
        	foreach ($userProfile as $type => $uniques) {
				
				if (array_key_exists($type, $bookedValues)) {
					
					foreach ($uniques as $key => $unique) {
						/**
						if (array_key_exists($key, $userInputFields) === false) {
							
							continue;
							
						} else {
							
							if ($userInputFields[$key]['active'] === 'false') {
								
								continue;
								
							}
							
						}
						**/
						if (array_key_exists($key, $bookedValues[$type])) {
							
							#var_dump($unique['value']);
							$bookedValues[$type][$key]['value'] = $unique['value'];
							
						} else {
							
							$bookedValues[$type][$key] = array('id' => $unique['id'], 'value' => $unique['value']);
							
						}
						
					}
					
				} else {
					
					$bookedValues[$type] = $userProfile[$type];
					
				}
				
			}
			
			return $bookedValues;
			
        }
        
        public function login($userId, $statusCheck = true, $allowDisabledMemberLookup = false) {
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$memberSetting = $setting->getMemberSetting();
			if (intval($memberSetting['function_for_member']['value']) !== 1 && $allowDisabledMemberLookup !== true) {
				
				return 0;
				
			}
			
			global $wpdb;
			$table_name = $wpdb->prefix."booking_package_users";
			$sql = $wpdb->prepare(
				"SELECT `value`,`status`,`profile`, `locale` FROM `" . $table_name . "` WHERE `key` = %d;", 
				array(intval($userId))
			);
			$row = $wpdb->get_row($sql, ARRAY_A);
			$hasProfile = true;
			$response = 0;
			$locale = get_user_locale($userId);
			if (!empty($row) && intval($row['status']) == 1) {
				
				if (empty($row['profile'])) {
					
					$hasProfile = false;
					$row['profile'] = '[]';
					
				}
				
				$value = json_decode($row['value'], true);
				$profile = json_decode($row['profile'], true);
				if ($hasProfile === true) {
					
					$value = $this->margeProfile($value, $profile);
					
				}
				$response = array('value' => $value, 'profile' => $profile, 'locale' => $locale);
				
			} else {
				
				$response = 0;
				if ($statusCheck === false && !empty($row)) {
					
					if (empty($row['profile'])) {
						
						$hasProfile= false;
						$row['profile'] = '[]';
						
					}
					
					$value = json_decode($row['value'], true);
					$profile = json_decode($row['profile'], true);
					if ($hasProfile === true) {
						
						$value = $this->margeProfile($value, $profile);
						
					}
					$response = array('value' => $value, 'profile' => $profile, 'locale' => $locale);
					
				}
				
			}
			
			if (is_int($response) === false && empty($response['value'])) {
				
				$response['value'] = array();
				
			}
			
			if (is_int($response) === false && empty($response['profile'])) {
				
				$response['profile'] = array();
				
			}
			
        	return $response;
        	
        }
        
        public function add_user($userId, $user_login, $email, $activation, $hash = null){
			
			if (is_null($hash)) {
				
				$hash = wp_hash(sanitize_text_field($email).sanitize_text_field($userId).date('U'));
				
			}
			
			global $wpdb;
			$customUserFields = $this->sanitizeCustomUserFields(isset($_POST['customUserFields']) ? $_POST['customUserFields'] : '');
			$table_name = $wpdb->prefix . "booking_package_users";
			$wpdb->insert(
				$table_name, 
				array(
					'key' => $userId, 
					'status' => intval($activation),
					'user_login' => sanitize_text_field($user_login),
					'firstname' => "", 
					'lastname' => "", 
					'email' => sanitize_text_field($email),
					'value' => json_encode(array()),
					'user_activation_key' => $hash,
					'profile' => wp_json_encode($customUserFields),
				), 
				array('%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s')
			);
			
			do_action('booking_package_add_user', $userId);
        	
        }
        
        public function find_users($userId, $activation, $create = false){
			
			global $wpdb;
			$status = true;
			$table_name = $wpdb->prefix . "booking_package_users";
			$sql = $wpdb->prepare("SELECT `value`,`status` FROM `" . $table_name . "` WHERE `key` = %d;", array(intval($userId)));
			$row = $wpdb->get_row($sql, ARRAY_A);
			if (is_null($row)) {
				
				if ($create === true) {
					
					$user = get_user_by('id', $userId);
					#var_dump($user->user_email);
					$this->add_user($userId, $user->user_login, $user->user_email, $activation);
					
				}
				
			} else {
				
				if (intval($row['status']) == 0) {
					
					$status = false;
					
				}
				
			}
			
			return $status;
        	
        }
        
        public function get_user($userId = null, $statusCheck = true, $allowDisabledMemberLookup = false) {
			
			$pluginName = $this->pluginName;
			$reality = false;
			$user = null;
			$value = null;
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$memberSetting = array_merge($setting->getMemberSettingValues(), array('current_member_id' => 0, 'login' => 0));
			$response = array("status" => 0, "message" => "", "user" => $memberSetting);
			if (is_null($userId)) {
				
				$userId = get_current_user_id();
				$roleName = $this->userRoleName;
				if ($userId != 0) {
					
					$bool = false;
					if (current_user_can($roleName) === true) {
						
						$bool = true;
						
					} else if (current_user_can("subscriber") === true && intval($memberSetting['accept_subscribers_as_users'] == 1)) {
						
						$bool = true;
						$this->find_users($userId, 1, true);
						
					} else if (current_user_can("contributor") === true && intval($memberSetting['accept_contributors_as_users'] == 1)) {
						
						$bool = true;
						$this->find_users($userId, 1, true);
						
					}/** else if (current_user_can("author") === true && intval($memberSetting['accept_authors_as_users'] == 1)) {
						
						$bool = true;
						$this->find_users($userId, 1, true);
						
					}**/
					
					#$capability = current_user_can($roleName);
					if ($bool === true) {
						
						$user = get_user_by('id', intval($userId));
						$value = $this->login($userId);
						if (!is_int($value) && is_array(array_values($value))) {
							
							$reality = true;
							
						} else {
							
							#$response = array("status" => 0, "user" => array_merge($memberSetting, array("status" => 0, "message" => __('Your email address has not been accepted.', $pluginName), "reload" => 1)));
							$response = array("status" => 0, "user" => array_merge($memberSetting, array("status" => 0, "message" => "", "reload" => 1)));
							
						}
						
					} else {
						
						$response = array("status" => 0, "user" => array_merge($memberSetting, array("status" => 0, "message" => "", "reload" => 1)));
						
					}
					
				}
				
			} else {
				
				$bool = false;
				if (user_can($userId, $this->userRoleName) === true) {
					
					$bool = true;
					
				} else if (user_can($userId, "subscriber") === true && intval($memberSetting['accept_subscribers_as_users']) == 1) {

					$bool = true;
					$this->find_users($userId, 1, true);

				} else if (user_can($userId, "contributor") === true && intval($memberSetting['accept_contributors_as_users']) == 1) {

					$bool = true;
					$this->find_users($userId, 1, true);

				}/** else if (current_user_can("author") === true && intval($memberSetting['accept_authors_as_users'] == 1)) {
					
					$bool = true;
					$this->find_users($userId, 1, true);
					
				}**/
				
				$user = get_user_by('id', intval($userId));
				$value = $this->login($userId, $statusCheck, $allowDisabledMemberLookup);
				if ($bool === true && !is_int($value) && is_array($value)) {
					
					$reality = true;
					
				} else {
					
					$response = array("status" => 0, "user" => array_merge($memberSetting, array("status" => 0, "message" => __('Your email address has not been accepted.', $pluginName), "reload" => 1)));
					
				}
        		
        	}
        	
        	if ($reality === true) {
        		
        		if (isset($value['profile']['TEXT']['user_login']) === false) {
        			
        			$value['profile']['TEXT']['user_login'] = array('id' => 'user_login', 'value' => $user->user_login);
        			
        		}
        		
        		if (isset($value['profile']['TEXT']['user_email']) === false) {
        			
        			$value['profile']['TEXT']['user_email'] = array('id' => 'user_email', 'value' => $user->user_email);
        			
        		}
        		
        		$memberSetting['user_login'] = $user->user_login;
				$memberSetting['user_email'] = $user->user_email;
				$memberSetting['value'] = $value['value'];
				$memberSetting['profile'] = $value['profile'];
				#$memberSetting['locale'] = $value['locale'];
				$memberSetting['locale'] = get_user_locale($user->ID);
				$memberSetting['current_member_id'] = intval($userId);
				$memberSetting['login'] = 1;
				
				$response = array("status" => 1, "message" => "", "user" => $memberSetting);
        		
        	}
        	
        	return $response;
        	
        }
		
		/**
		 * Verify same-origin requests to the front-end login endpoint.
		 */
		private function isSameOriginFrontendLoginRequest() {

			$origin = (isset($_SERVER['HTTP_ORIGIN']) && is_string($_SERVER['HTTP_ORIGIN'])) ? trim($_SERVER['HTTP_ORIGIN']) : '';
			$referer = (isset($_SERVER['HTTP_REFERER']) && is_string($_SERVER['HTTP_REFERER'])) ? trim($_SERVER['HTTP_REFERER']) : '';

			// If Origin exists, do not fall back to Referer.
			$source = $origin !== '' ? $origin : $referer;

			if ($source === '' || strlen($source) > 2048) {
				return false;
			}

			$actual = wp_parse_url($source);
			$expected = wp_parse_url(home_url('/'));

			if (
				!is_array($actual) ||
				!is_array($expected) ||
				!isset($actual['scheme'], $actual['host']) ||
				!isset($expected['scheme'], $expected['host']) ||
				isset($actual['user']) ||
				isset($actual['pass'])
			) {
				return false;
			}

			$actual_scheme = strtolower($actual['scheme']);
			$expected_scheme = strtolower($expected['scheme']);

			if ( !in_array($actual_scheme, array('http', 'https'), true) || !in_array($expected_scheme, array('http', 'https'), true ) ) {
				return false;
			}

			$actual_port = isset($actual['port']) ? intval($actual['port']) : ($actual_scheme === 'https' ? 443 : 80);

			$expected_port = isset($expected['port']) ? intval($expected['port']) : ($expected_scheme === 'https' ? 443 : 80);

			return $actual_scheme === $expected_scheme && strtolower($actual['host']) === strtolower($expected['host']) && $actual_port === $expected_port;

		}
        
		public function user_login_for_frontend($user_login, $user_password, $remember) {
			
			if (!$this->isSameOriginFrontendLoginRequest()) {

				return array( 'status' => 'error', 'code' => 'invalid_origin', 'message' => __('Invalid request origin. Please reload the page.', 'booking-package') );

			}
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$member_settings = $setting->getMemberSettingValues();
			if (intval($member_settings['function_for_member']) === 0) {
				
				return array( 'status' => 'error', 'code' => 'login_disabled', 'message' => __('User login is currently disabled.', 'booking-package') );
				
			}
			
			$user_login = is_string($user_login) ? trim(wp_unslash($user_login)) : '';
			$user_password = is_string($user_password) ? wp_unslash($user_password) : '';
			
			$ip_address = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
			$ip_rate_key = 'booking_package_login_ip_' . md5($ip_address);
			$user_rate_key = 'booking_package_login_usr_' . md5($ip_address . '_' . strtolower($user_login));
			
			$ip_attempts = intval(get_transient($ip_rate_key));
			$user_attempts = intval(get_transient($user_rate_key));
			
			if ($ip_attempts >= 10 || $user_attempts >= 5) {
				
				return array(
					'status' => 'error',
					'code' => 'too_many_requests',
					'message' => __('Too many requests. Please try again later.', 'booking-package')
				);
				
			}
			
			if (!isset($_POST['googleReCaptchaToken'])) {
				
				$_POST['googleReCaptchaToken'] = '';
				
			}
			$result = $this->verifyGoogleReCaptchaToken($_POST['googleReCaptchaToken']);
			if ($result['status'] === false) {
				
				$result['status'] = 'error';
				return $result;
				
			}
			
			if (!isset($_POST['hCaptcha'])) {
				
				$_POST['hCaptcha'] = '';
				
			}
			$result = $this->verifyHCaptcha($_POST['hCaptcha']);
			if ($result['status'] === false) {
				
				$result['status'] = 'error';
				return $result;
				
			}
			
			$response = array('status' => 'success');
			$creds = array('user_login' => $user_login, 'user_password' => $user_password);
			if (intval($remember) == 1) {
				
				$creds['remember'] = true;
				
			}
			
			$user = wp_signon($creds, true);
			if (is_wp_error($user)) {
				
				set_transient($ip_rate_key, $ip_attempts + 1, 15 * MINUTE_IN_SECONDS);
				if ($user_login !== '') {
					
					set_transient($user_rate_key, $user_attempts + 1, 15 * MINUTE_IN_SECONDS);
					
				}
				
				$error_code = $user->get_error_code();
				$generic_error_codes = array('invalid_username', 'invalid_email', 'incorrect_password', 'authentication_failed');
				if (in_array($error_code, $generic_error_codes, true)) {
					
					$response['status'] = 'error';
					$response['code'] = 'authentication_failed';
					$response['message'] = __('Invalid username, email address, or incorrect password.', 'booking-package');
					
				} else {
					
					$response['status'] = 'error';
					$response['code'] = $error_code;
					$response['message'] = $user->get_error_message();
					
				}
				
			} else {
				
				delete_transient($ip_rate_key);
				delete_transient($user_rate_key);
				
				$responseUser = $this->get_user($user->ID, true);
				if ($responseUser['status'] == 0) {
					
					wp_logout();
					$response['status'] = 'error';
					$response['code'] = 'not_approved';
					$response['message'] = __('Your username has not been approved.', 'booking-package');
					
				} else {
					
					$bool = 'false';
					$user_toolbar = intval(get_option($this->prefix . 'user_toolbar', 0));
					if (intval($user_toolbar) == 1) {
						
						$bool = 'true';
						
					}
					update_user_meta($user->ID, 'show_admin_bar_front', $bool);
					
				}
				
			}
			
			return $response;
			
			
        }
        
        public function logout(){
			
			wp_logout();
			return array("status" => "success");
			
        }
        
        public function deleteUser($administrator = 0){
			
			require_once( ABSPATH.'wp-admin/includes/user.php' );
			$response = array('status' => 'error');
			$reality = false;
			$userId = 0;
			
			if (is_user_logged_in() === false) {
				
				$response['error_messages'] = 'Unauthorized: You must be logged in.';
				return $response;
				
			}
			
			$currentUser = wp_get_current_user();
			
			if (intval($administrator) == 1) {
				
				$user = get_user_by('login', sanitize_text_field($_POST['user_login']));
				if ($user !== false) {
					
					$reality = true;
					$userId = $user->ID;
					
				}
				
			} else {
			
				$userId = get_current_user_id();
				if ($userId != 0) {
					
					$reality = true;
					
				}
			
			}
			
			
			if (user_can($userId, 'manage_options') && current_user_can('manage_options') === false) {
				
				$response['error_messages'] = 'Permission denied: You cannot delete an administrator account.';
				return $response;
				
			}

			if (intval($administrator) === 1) {
				
				$setting = new booking_package_setting($this->prefix, $this->pluginName);
				if ($setting->verifyPermissionRules('deleteUser') === false) {
					
					$response['error_messages'] = 'Permission denied: You cannot delete this user.';
					return $response;
					
				}
				
				if ($currentUser->ID !== $userId && current_user_can('manage_options') === false && $this->isManageableMemberUser($userId) === false) {
					
					$response['error_messages'] = 'Permission denied: You can only delete Booking Package member accounts.';
					return $response;
					
				}
				
			} else {
				
				if ($currentUser->ID !== $userId || $this->isManageableMemberUser($userId) === false) {
					
					$response['error_messages'] = 'Permission denied: You cannot delete this account from the front-end.';
					return $response;
					
				}
				
			}
			
			// Line: 2016〜2025
			if ($reality === true) {

				$deletedUserObj = get_userdata($userId);
				$deletedProfile = array();
				global $wpdb;
				$userTable = $wpdb->prefix . 'booking_package_users';
				$deletedRow = $wpdb->get_row($wpdb->prepare("SELECT `profile` FROM `" . $userTable . "` WHERE `key` = %d;", array(intval($userId))), ARRAY_A);
				if (is_array($deletedRow) && !empty($deletedRow['profile'])) {

					$decodedProfile = json_decode($deletedRow['profile'], true);
					if (is_array($decodedProfile)) {

						$deletedProfile = $decodedProfile;

					}

				}

				$response = array("status" => "success", "userId" => $userId);
				if (wp_delete_user($userId) === true) {

					$this->deleteForPluginUser($userId);
					if ($deletedUserObj instanceof WP_User) {

						$this->sendUserNotificationEmail('deleted', array(
							'user_id' => $userId,
							'user_login' => $deletedUserObj->user_login,
							'user_email' => $deletedUserObj->user_email,
							'profile' => $deletedProfile,
						), null);

					}
					return $response;

				}
				
				$response['status'] = "error";
				return $response;
				
			} else {
				
				$response = array("status" => "error", "userId" => $userId);
				return $response;
				
			}
			
        }
		
		public function isManageableMemberUser($userId) {
			
			$userId = intval($userId);
			if ($userId <= 0) {
				return false;
			}
			
			if ( is_super_admin($userId) || user_can($userId, 'manage_options') || user_can($userId, 'publish_posts') || user_can($userId, 'edit_published_posts') || user_can($userId, 'edit_others_posts') || user_can($userId, 'edit_users') || user_can($userId, 'delete_users') || user_can($userId, $this->prefix . 'manager') || user_can($userId, $this->prefix . 'editor') ) {
				
				return false;
				
			}

			$setting = new booking_package_setting($this->prefix, $this->pluginName, $this->userRoleName);
			$memberSetting = $setting->getMemberSettingValues();

			if (user_can($userId, $this->userRoleName) === true) {
				
				return true;
				
			}
			
			if (user_can($userId, 'subscriber') === true && intval($memberSetting['accept_subscribers_as_users']) === 1) {
				
				return true;
				
			}
			
			if (user_can($userId, 'contributor') === true && intval($memberSetting['accept_contributors_as_users']) === 1) {
				
				return true;
				
			}

			return false;
		}
		
		public function deleteForPluginUser($user_id){
			
			global $wpdb;
			$user = $this->get_user($user_id, false);
        	$table_name = $wpdb->prefix."booking_package_users";
        	$wpdb->delete($table_name, array('key' => intval($user_id)), array('%d'));
        	do_action('booking_package_delete_user', $user_id);
        	
        }
        
		public function setUserInformation($form){
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_users";
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$memberSetting = array_merge($setting->getMemberSettingValues(), array('current_member_id' => 0, 'login' => 0));
			
			$response = array("status" => "success");
			$bool = false;
			$userId = get_current_user_id();
			$roleName = $this->userRoleName;
			if ($userId != 0 && current_user_can($roleName) === true) {
				
				$bool = true;
				
			} else if ($userId != 0 && current_user_can("subscriber") === true && intval($memberSetting['accept_subscribers_as_users'] == 1)) {
				
				$bool = true;
				
			} else if ($userId != 0 && current_user_can("contributor") === true && intval($memberSetting['accept_contributors_as_users'] == 1)) {
				
				$bool = true;
				
			}/** else if ($userId != 0 && current_user_can("author") === true && intval($memberSetting['accept_authors_as_users'] == 1)) {
				
				$bool = true;
				
			}**/
			
			if ($bool === true) {
				
				$sql = $wpdb->prepare("SELECT `value`,`status` FROM `" . $table_name . "` WHERE `key` = %d;", array(intval($userId)));
				$row = $wpdb->get_row($sql, ARRAY_A);
				if (!is_null($row)) {
					
					$values = json_decode($row['value'], true);
					for ($i = 0; $i < count($form); $i++) {
						
						$type = $form[$i]['type'];
						$formId = $form[$i]['id'];
						$value = $form[$i]['value'];
						$array = array("id" => $formId, "value" => $value);
						if (isset($values[$type])) {
							
							$values[$type][$formId] = $array;
							
						} else {
							
							$values[$type] = array($formId => $array);
							
						}
						
					}
					
					try {
						
						$wpdb->query("START TRANSACTION");
						$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
						$bool = $wpdb->update( 
							$table_name,
							array(
								'value' => sanitize_text_field( json_encode($values) ), 
							),
							array('key' => intval($userId)),
							array('%s'),
							array('%d')
						);
						$wpdb->query('COMMIT');
						$wpdb->query('UNLOCK TABLES');
						
					} catch (Exception $e) {
						
						$wpdb->query('ROLLBACK');
						$wpdb->query('UNLOCK TABLES');
						
					}/** finally {
						
						$wpdb->query('UNLOCK TABLES');
						
					}**/
					$response['values'] = $values;
					return $response;
					
				} else {
					
					$response["status"] = "error";
					return $response;
					
				}
				
			}
			
			return $response;
			
		}
		
		public function updateRegularHolidays() {
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_regular_holidays";
			$sql = $wpdb->prepare(
				"SELECT * FROM ".$table_name." WHERE `accountKey` = %s AND `day` = %d AND `month` = %d AND `year` = %d;", 
				array(
					sanitize_text_field($_POST['accountKey']), 
					intval($_POST['day']),
					intval($_POST['month']),
					intval($_POST['year']),
				)
			);
			
			$unixTime = date('U', mktime(0, 0, 0, intval($_POST['month']), intval($_POST['day']), intval($_POST['year'])));
			$row = $wpdb->get_row($sql, ARRAY_A);
			if (!is_null($row)) {
				
				try {
					
					$wpdb->query("START TRANSACTION");
					$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
					$bool = $wpdb->update(
						$table_name,
						array(
							'status' => sanitize_text_field($_POST['status']), 
						),
						array(
							'accountKey' => sanitize_text_field($_POST['accountKey']),
							'day' => intval($_POST['day']),
							'month' => intval($_POST['month']),
							'year' => intval($_POST['year']),
						),
						array('%s'),
						array('%s', '%d', '%d', '%d')
					);
					
					$wpdb->query('COMMIT');
					$wpdb->query('UNLOCK TABLES');
					
				} catch (Exception $e) {
					
					$wpdb->query('ROLLBACK');
					$wpdb->query('UNLOCK TABLES');
					
				}/** finally {
					
					$wpdb->query('UNLOCK TABLES');
					
				}**/
			} else {
			
				$wpdb->insert(
					$table_name, 
					array(
						'accountKey' => sanitize_text_field($_POST['accountKey']), 
						'day' => intval($_POST['day']), 
						'month' => intval($_POST['month']), 
						'year' => intval($_POST['year']), 
						'unixTime' => sanitize_text_field($unixTime), 
						'status' => sanitize_text_field($_POST['status']), 
						'update' => date('U'), 
					), 
					array('%s', '%d', '%d', '%d', '%s', '%s', '%s')
				);
				
			}
			
			return $this->getRegularHolidays($_POST['month_calendar'], $_POST['year_calendar'], $_POST['accountKey'], get_option('start_of_week', 0));
			
		}
		
		public function confirmRegularHolidays($accountKey, $month, $day, $year) {
			
			$value = false;
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_regular_holidays";
			$sql = $wpdb->prepare(
				"SELECT `status` FROM `" . $table_name . "` WHERE `month` = %d AND `day` = %d AND `year` = %d AND (`accountKey` = 'share' || `accountKey` = %s);", 
				array(
					intval($month), 
					intval($day), 
					intval($year), 
					sanitize_text_field($accountKey)
				)
			);
			
			$holidays = $wpdb->get_results($sql, ARRAY_A);
			foreach ((array) $holidays as $key => $holiday) {
				
				if (intval($holiday['status']) == 1) {
					
					$value = true;
					break;
					
				}
				
			}
			
			return $value;
			
		}
		
		public function confirmPublicHolidays($month, $day, $year) {
			
			$value = false;
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_regular_holidays";
			$sql = $wpdb->prepare(
				"SELECT `status` FROM `" . $table_name . "` WHERE `month` = %d AND `day` = %d AND `year` = %d AND `accountKey` = 'national';", 
				array(
					intval($month), 
					intval($day), 
					intval($year)
				)
			);
			
			$holidays = $wpdb->get_results($sql, ARRAY_A);
			foreach ((array) $holidays as $key => $holiday) {
				
				if (intval($holiday['status']) == 1) {
					
					$value = true;
					break;
					
				}
				
			}
			
			return $value;
			
		}
		
		public function getRegularHolidays($month, $year, $accountKey = null, $startOfWeek = 0, $share = false) {
			
			$last_day = date('t', mktime(0, 0, 0, $month, 1, $year));
			$week_start_num = intval(date('w', mktime(0, 0, 0, $month, 1, $year)));
			$week_last_num = intval(date('w', mktime(0, 0, 0, $month, $last_day, $year)));
			$date = array('startDay' => 1, 'lastDay' => $last_day, 'startWeek' => $week_start_num, 'lastWeek' => $week_last_num, 'year' => $year, 'month' => intval($month), 'day' => 1);
			$calendar = array("date" => $date, "calendar" => array());
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_regular_holidays";
			$calendarList = $this->getCalendarList($month, 1, $year, $startOfWeek);
			
			if (empty($accountKey) === false && $accountKey != 'share' && $accountKey != 'national') {
				
				$calendarAccount = $this->getCalendarAccount($accountKey);
				$startOfWeek = $calendarAccount['startOfWeek'];
				$calendarList = $this->getCalendarList($month, 1, $year, $startOfWeek);
				
			}
			
			$list = array();
			foreach ((array) $calendarList as $key => $value) {
				
				for ($i = $value['startDay']; $i <= $value['lastDay']; $i++) {
					
					$month = $value['month'];
					$year = $value['year'];
					$key = $value['year'].sprintf("%02d%02d", $value['month'], $i);
					$week = date('w', mktime(0, 0, 0, $month, $i, $year));
					$dayArray = array('year' => $value['year'], 'month' => $value['month'], 'day' => $i, 'week' => $week, 'count' => null, 'accountKey' => $accountKey, 'status' => 0);
					$list[$key] = $dayArray;
					
					if ($share === true) {
						
						$sql = $wpdb->prepare(
							"SELECT * FROM ".$table_name." WHERE (`accountKey` = 'share' || `accountKey` = %s) AND `year` = %d AND `month` = %d AND `day` = %d ORDER BY unixTime ASC;",
							/** "SELECT * FROM ".$table_name." WHERE `accountKey` = %s AND `year` = %d AND `month` = %d AND `day` = %d ORDER BY unixTime ASC;", **/
							array(
								sanitize_text_field($accountKey), 
								intval($year), 
								intval($month), 
								intval($i), 
							)
						);
						
					} else {
						
						$sql = $wpdb->prepare(
							"SELECT * FROM ".$table_name." WHERE `accountKey` = %s AND `year` = %d AND `month` = %d AND `day` = %d ORDER BY unixTime ASC;", 
							array(
								sanitize_text_field($accountKey), 
								intval($year), 
								intval($month), 
								intval($i), 
							)
						);
						
					}
					
					$rows = $wpdb->get_results($sql, ARRAY_A);
					foreach ((array) $rows as $holidayKey => $holidayValue) {
						
						if (intval($holidayValue['status']) == 1) {
							
							$list[$key] = $holidayValue;
							break;
							
						}
						
					}
					
				}
				
			}
			
			if ($accountKey == 'national') {
				
				$setting = new booking_package_setting($this->prefix, $this->pluginName);
				$numberKeys = $setting->getListOfDaysOfWeek();
				$list = $this->addPriceKeyByDayOfWeek($list, $numberKeys, true);
				
			}
			
			$calendar['calendarList'] = $calendarList;
			$calendar['calendar'] = $list;
			
			return $calendar;
			
		}
		
		public function addPriceKeyByDayOfWeek($schedules, $numberKeys, $updateNationalHoliday = false) {
			
			foreach ((array) $schedules as $key => $value) {
				
				if (isset($value['week'])) {
					
					$week = intval($value['week']) - 1;
					if ($week < 0) {
						
						$week = 6;
						
					}
					$schedules[$key]['priceKeyByDayOfWeek'] = $numberKeys[$week];
					
				}
				
				if (isset($value['weekKey'])) {
					
					$week = intval($value['weekKey']) - 1;
					if ($week < 0) {
						
						$week = 6;
						
					}
					$schedules[$key]['priceKeyByDayOfWeek'] = $numberKeys[$week];
					
				}
				
				if ($updateNationalHoliday === true) {
					
					if (isset($value['status']) && intval($value['status']) == 1) {
						
						$dayBeforeUnixTime = intval($value['unixTime']) - (1440 * 60);
						$dayBeforeKey = date('Y', $dayBeforeUnixTime) . date('m', $dayBeforeUnixTime) . date('d', $dayBeforeUnixTime);
						$week = date('w', mktime(0, 0, 0, $value['month'], $value['day'], $value['year']));
						$schedules[$key]['week'] = $week;
						$schedules[$key]['priceKeyByDayOfWeek'] = 'priceOnNationalHoliday';
						if (isset($schedules[$dayBeforeKey]) && $schedules[$dayBeforeKey]['priceKeyByDayOfWeek'] != 'priceOnNationalHoliday') {
							
							$schedules[$dayBeforeKey]['priceKeyByDayOfWeek'] = 'priceOnDayBeforeNationalHoliday';
							
						}
						
					}
					
				}
				
			}
			
			return $schedules;
			
		}
        
        public function setMessagingServiceInCalendarAccount($accountKey) {
			
			global $wpdb;
			$twilio_active = get_option($this->prefix . 'twilio_active', 0);
			$messagingService = 0;
			if (intval($twilio_active) === 1) {
				
				$messagingService = 'twilio';
				
			}
			
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			try {
				
				$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
				$bool = $wpdb->update(
					$table_name,
					array(
						'messagingService' => sanitize_text_field($messagingService), 
					),
					array('key' => intval($accountKey)),
					array('%s'),
					array('%d')
				);
				$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
        }
        
        public function setTimeZoneInCalendarAccount($accountKey) {
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			$timezone = get_option($this->prefix . "timezone", null);
			if (is_null($timezone)) {
				
				$timezone = get_option('timezone_string', '');
				if (empty($timezone) || strlen($timezone) == 0) {
					
					$timezone = 'UTC';
					
				}
				
			}
			
        	$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			try {
				
				$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
				$bool = $wpdb->update(
					$table_name,
					array(
						'timezone' => sanitize_text_field($timezone), 
					),
					array('key' => intval($accountKey)),
					array('%s'),
					array('%d')
				);
				$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			
			return $timezone;
			
        }
        
        public function resetCustomizeLabels($calendarAccount) {
			
			$customizeLabels = $this->setCustomizeLabels($calendarAccount, null, false);
			return array('status' => true);
			
        }
        
        public function resetCustomizeButtons($calendarAccount) {
			
			$customizeButtons = $this->setCustomizeButtons($calendarAccount, null);
			return array('status' => true);
			
        }
        
        public function resetCustomizeLayouts($calendarAccount) {
			
			$customizeLayouts = $this->setCustomizeLayouts($calendarAccount, null);
			return array('status' => true);
			
        }
        
        public function updateCustomize($calendarAccount, $key, $customize) {
				
			global $wpdb;
			if ($key === 'customizeLabels') {
				
				if (array_key_exists('Hello, %s', $customize) === true && strpos($customize['Hello, %s'], '%s') === false) {
					
					$customize['Hello, %s'] .= ' %s';
					
				}
				
				if (array_key_exists('%s Slots Left', $customize) === true && strpos($customize['%s Slots Left'], '%s') === false) {
					
					$customize['%s Slots Left'] = '%s ' . $customize['%s Slots Left'];
					
				}
				
			}
			$status = false;
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			try {
				
				$bool = $wpdb->update(
					$table_name,
					array( sanitize_text_field($key) => sanitize_text_field(json_encode($customize)) ),
					array( 'key' => intval($calendarAccount['key']) ),
					array( '%s' ),
					array('%d')
				);
				$status = true;
				$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			
			return array('status' => $status);
        	
        }
        
        public function setCustomizeLabels($calendarAccount, $customizeLabels, $subDirectory = false) {
			
			$defaultLabels = $this->defaultLabels($calendarAccount['type'], false);
			if (empty($customizeLabels) === true) {
				
				if ($calendarAccount['type'] === 'hotel') {
					
					$defaultLabels['Check-in'] = __('Arrival (Check-in)', 'booking-package');
					$defaultLabels['Check-out'] = __('Departure (Check-out)', 'booking-package');
					if (intval($calendarAccount['expressionsCheck']) === 1) {
						
						$defaultLabels['Check-in'] = __('Arrival', 'booking-package');
						$defaultLabels['Check-out'] = __('Departure', 'booking-package');
						
					} else if (intval($calendarAccount['expressionsCheck']) === 2) {
						
						$defaultLabels['Check-in'] = __('Check-in', 'booking-package');
						$defaultLabels['Check-out'] = __('Check-out', 'booking-package');
						
					}
					
				} else {
					
					if (empty($calendarAccount['courseTitle']) === false) {
						
						$defaultLabels['Service'] = $calendarAccount['courseTitle'];
						
					}
					
				}
				
				$this->updateCustomize($calendarAccount, 'customizeLabels', $defaultLabels);
				
			} else {
				
				$update = false;
				$customizeLabels = json_decode($customizeLabels, true);
				$defaultLabels = $this->mergeCustomizeElements($calendarAccount, 'customizeLabels', $defaultLabels, $customizeLabels);
				/**
				foreach ($customizeLabels as $key => $value) {
					
					if (array_key_exists($key, $defaultLabels) === false) {
						
						$update = true;
						unset($customizeLabels[$key]);
						
					}
					
				}
				
				foreach ($defaultLabels as $key => $value) {
					
					if (array_key_exists($key, $customizeLabels) === false) {
						
						$update = true;
						$customizeLabels[$key] = $value;
						
					} else {
						
						$defaultLabels[$key] = $customizeLabels[$key];
						
					}
					
				}
				
				if ($update === true) {
					
					$this->updateCustomize($calendarAccount, 'customizeLabels', $defaultLabels);
					
				}
				**/
			}
			
			if ($subDirectory === true) {
				
				$directoryLabels = $this->defaultLabels($calendarAccount['type'], $subDirectory);
				foreach ($directoryLabels as $key => $subDirectoryLabels) {
					
					$directoryLabels[$key] = (function($subDirectoryLabels, $defaultLabels) {
						
						foreach ($subDirectoryLabels as $key => $label) {
							
							if (array_key_exists($key, $defaultLabels) === true) {
								
								$subDirectoryLabels[$key] = $defaultLabels[$key];
								
							}
							
						}
						
						return $subDirectoryLabels;
						
					})($subDirectoryLabels, $defaultLabels);
					
				}
				
				return $directoryLabels;
				
			}
			
			return $defaultLabels;
			
        }
        
        public function setCustomizeButtons($calendarAccount, $customizeButtons) {
			
			$defaultButtons = $this->defaultButtons($calendarAccount['type'], false);
			if (empty($customizeButtons) === true) {
				
				$this->updateCustomize($calendarAccount, 'customizeButtons', $defaultButtons);
				
			} else {
				
				$customizeButtons = json_decode($customizeButtons, true);
				$defaultButtons = $this->mergeCustomizeElements($calendarAccount, 'customizeButtons', $defaultButtons, $customizeButtons);
				
			}
			
			return $defaultButtons;
			
        }
        
        public function setCustomizeLayouts($calendarAccount, $customizeCss) {
			
			$defaultCss = $this->defaultLayouts($calendarAccount);
			if (empty($customizeCss) === true) {
				
				$this->updateCustomize($calendarAccount, 'customizeLayouts', $defaultCss);
				
			} else {
				
				$customizeCss = json_decode($customizeCss, true);
				$defaultCss = $this->mergeCustomizeElements($calendarAccount, 'customizeLayouts', $defaultCss, $customizeCss);
				
			}
			
			return $defaultCss;
			
        }
        
        public function mergeCustomizeElements($calendarAccount, $name, $defaultElements, $customizeElements) {
        	
        	$update = false;
			foreach ($customizeElements as $key => $value) {
				
				if (array_key_exists($key, $defaultElements) === false) {
					
					$update = true;
					unset($customizeElements[$key]);
					
				}
				
			}
			
			foreach ($defaultElements as $key => $value) {
				
				if (array_key_exists($key, $customizeElements) === false) {
					
					$update = true;
					$customizeElements[$key] = $value;
					
				} else {
					
					$defaultElements[$key] = $customizeElements[$key];
					
				}
				
			}
			
			if ($update === true) {
				
				$this->updateCustomize($calendarAccount, $name, $defaultElements);
				
			}
			
			return $defaultElements;
        	
        }
        
        public function changeCustomizeTheme($calendarAccount, $selectedTheme) {
        	
        	$theme = $this->defaultLayouts($calendarAccount, $selectedTheme);
        	return $theme;
        	
        }
        
        public function getCalendarAccountListData($columns = "*") {
			
			global $wpdb;
			$table_name = $wpdb->prefix."booking_package_calendar_accounts";
			$rows = $wpdb->get_results("SELECT ".$columns." FROM `".$table_name."`;", ARRAY_A);
			foreach ((array) $rows as $key => $row) {
				
				$rows[$key]['autoPublish'] = 1;
				if (array_key_exists('customizeLabels', $row)) {
					
					$rows[$key]['customizeLabels'] = $this->setCustomizeLabels($row, $row['customizeLabels'], true);
					
				}
				
				if (array_key_exists('customizeButtons', $row)) {
					
					$rows[$key]['customizeButtons'] = $this->setCustomizeButtons($row, $row['customizeButtons']);
					
				}
				
				if (array_key_exists('customizeLayouts', $row)) {
					
					$rows[$key]['customizeLayouts'] = $this->setCustomizeLayouts($row, $row['customizeLayouts']);
					
				}
				
				if (array_key_exists('maxBookingSlotsPerDay', $row)) {
					
					$rows[$key]['maxBookingSlotsPerDay'] = $this->updateMaxBookingSlotsPerDay('set', $rows[$key]['maxBookingSlotsPerDay']);
					
				}
				
				if (array_key_exists('limitNumberOfGuests', $row)) {
					
					$rows[$key]['limitNumberOfGuests'] = $this->updateLimitNumberOfGuests('set', $rows[$key]['limitNumberOfGuests']);
					
				}
				
				/**
				if ($columns === '*') {
					
					$rows[$key]['customizeLayouts'] = $this->defaultLayouts($row);
					
				}
				**/
				if (isset($row['icalToken']) && ($row['icalToken'] === '' || $row['icalToken'] === '0')) {

					$result = $this->refreshIcalToken($row['key']);
					if (!empty($result['token'])) {
						
						$rows[$key]['icalToken'] = $result['token'];
						
					}

				}
				
				if (isset($row['minimumGuests'])) {
					
					$minimumGuests = json_decode($row['minimumGuests'], true);
					if (empty($minimumGuests) === true) {
						
						$minimumGuests = array('enabled' => 0, 'included' => 0, 'number' => 0);
						
					}
					$rows[$key]['minimumGuests'] = $minimumGuests;
					
				}
				
				if (isset($row['maximumGuests'])) {
					
					$maximumGuests = json_decode($row['maximumGuests'], true);
					if (empty($maximumGuests) === true) {
						
						$maximumGuests = array('enabled' => 0, 'included' => 0, 'number' => 0);
						
					}
					$rows[$key]['maximumGuests'] = $maximumGuests;
					
				}
				
				if (isset($row['timezone']) && $row['timezone'] == 'none') {
					
					$rows[$key]['timezone'] = $this->setTimeZoneInCalendarAccount($row['key']);
					
				}
				
				if (array_key_exists('messagingService', $row) && is_null($row['messagingService'])) {
					
					$rows[$key]['messagingService'] = $this->setMessagingServiceInCalendarAccount($row['key']);
					
				}
				
				$rows[$key] = $this->applyFreePlanLimits($rows[$key]);
				
			}
			
			return $rows;
        	
        }
        
        public function getCalendarAccount($accountKey = 1){
        	
        	global $wpdb;
        	$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			$sql = $wpdb->prepare("SELECT * FROM `" . $table_name . "` WHERE `key` = %d;", array($accountKey));
			$row = $wpdb->get_row($sql, ARRAY_A);
			
			if (is_null($row) === true) {
				
				return false;
				
			}
			
			if (strlen($row['type']) == 0) {
				
				$row['type'] = 'day';
				
			}
			
			$row['customizeLabels'] = $this->setCustomizeLabels($row, $row['customizeLabels'], false);
			$row['customizeButtons'] = $this->setCustomizeButtons($row, $row['customizeButtons']);
			$row['customizeLayouts'] = $this->setCustomizeLayouts($row, $row['customizeLayouts']);
			$row['maxBookingSlotsPerDay'] = $this->updateMaxBookingSlotsPerDay('set', $row['maxBookingSlotsPerDay']);
			$row['limitNumberOfGuests'] = $this->updateLimitNumberOfGuests('set', $row['limitNumberOfGuests']);
			$row['autoPublish'] = 1;
			
			if (isset($row['timezone']) === true && $row['timezone'] == 'none') {
				
				$row['timezone'] = $this->setTimeZoneInCalendarAccount($accountKey);
				
			}
			
			
			$timezone = new DateTimeZone($row['timezone']);
			$datetime = new DateTime('now', $timezone);
			$offset = $datetime->getOffset();
			$minutes = $offset / 60;
			$row['timezonOffset'] = ($minutes >= 0 ? "+" : "") . $minutes;
			
			if (is_null($row['paymentMethod'])) {
				
				$row['paymentMethod'] = $this->setPaymentMethod($accountKey);
				
			}
			
			$row = $this->applyFreePlanLimits($row);
			
			return $row;
        	
        }
		
		public function applyFreePlanLimits($calendarAccount, $apply = null) {
			
			if (is_null($apply)) {
				$apply = $this->getExtensionsValid();
			}
			$apply = ($apply === 1 || $apply === true) ? 1 : 0;
			if (has_filter('booking_package_apply_free_plan_limits')) {
				
				return apply_filters('booking_package_apply_free_plan_limits', $calendarAccount);
				
			} else if ($apply === 0) {
				
				$values = array('hasMultipleServices' => 0, 'preparationTime' => 0, 'displayRemainingCapacity' => '0', 'blockSameTimeBookingByUser' => '0',  'insertConfirmedPage' => '0', 'bookingVerificationCode' => 'false', 'bookingVerificationCodeToUser' => 'false', 'bookingReminder' => 60, 'cancellationOfBooking' => '0', 'cancellation_of_booking' => '0', 'refuseCancellationOfBooking' => 'not_refuse', 'maximumNights' => 0, 'minimumNights' => 0, 'hotelChargeOnDayBeforeNationalHoliday' => 0, 'hotelChargeOnNationalHoliday' => 0, 'targetSchedules' => 0, 'autoPublish' => 0, 'isExtensionsValid' => 0, 'paymentMethod' => 'locally', 'schedulesSharing' => 0, 'allowCancellationVisitor' => 0, 'allowCancellationUser' => 0, 'multipleRooms' => 0);
				
				$calendarAccount['isExtensionsValid'] = 0;
				foreach ($values as $key => $value) {
					
					if (array_key_exists($key, $calendarAccount)) {
						
						$calendarAccount[$key] = $value;
						
					}
				
				}
				
				if (isset($calendarAccount['limitNumberOfGuests'])) {
					
					$calendarAccount['limitNumberOfGuests'] = array(
						'minimumGuests' => array('enabled' => 0, 'included' => 0, 'number' => 0),
						'maximumGuests' => array('enabled' => 0, 'included' => 0, 'number' => 0),
					);
					
				}
				
				if (isset($calendarAccount['maxBookingSlotsPerDay']['maxBookingSlotsPerDayStatus'])) {
					
					$calendarAccount['maxBookingSlotsPerDay']['maxBookingSlotsPerDayStatus'] = 0;
					
				}
				
			} else {
				
				$calendarAccount['isExtensionsValid'] = 1;
				
			}
			
			return $calendarAccount;
			
		}
        
        public function verificationMaxBookingSlotsPerDay($calendarAccount, $schedule, $applicantCount) {
			
			global $wpdb;
			$response = array('status' => true, 'message' => null);
			$applicantCount = intval($applicantCount);
			
			$weekKey = intval($schedule['weekKey']);
			$publicHoliday = $this->confirmPublicHolidays($schedule['month'], $schedule['day'], $schedule['year']);
			if ($publicHoliday === true) {
				
				$weekKey = 7;
				
			}
			
			$getWeekdayLimit = function($maxSettings) use ($weekKey) {
				$limits = array(
					intval($maxSettings['maxBookingSlotsOnSunday']),
					intval($maxSettings['maxBookingSlotsOnMonday']),
					intval($maxSettings['maxBookingSlotsOnTuesday']),
					intval($maxSettings['maxBookingSlotsOnWednesday']),
					intval($maxSettings['maxBookingSlotsOnThursday']),
					intval($maxSettings['maxBookingSlotsOnFriday']),
					intval($maxSettings['maxBookingSlotsOnSaturday']),
					intval($maxSettings['maxBookingSlotsOnNationalHoliday']),
				);
				return $limits[$weekKey];
			};
			
			$buildLimitError = function() use ($schedule) {
				$dateFormat = intval(get_option($this->prefix . "dateFormat", 0));
				$positionOfWeek = get_option($this->prefix . "positionOfWeek", "before");
				return array(
					'status' => false,
					'message' => sprintf(
						__('Based on the "%s" settings, all remaining booking slots for %s have been filled.', 'booking-package'),
						__('Max booking slots per weekday', 'booking-package'),
						$this->dateFormat($dateFormat, $positionOfWeek, intval($schedule['unixTime']), null, true, false, 'text')
					),
				);
			};
			
			$schedules_table = $wpdb->prefix . "booking_package_schedules";
			$booked_table = $wpdb->prefix . "booking_package_booked_customers";
			$isSharing = (intval($calendarAccount['schedulesSharing']) === 1 && intval($calendarAccount['targetSchedules']) > 0);
			$maxBookingSlotsPerDay = $calendarAccount['maxBookingSlotsPerDay'];
			
			if (intval($maxBookingSlotsPerDay['maxBookingSlotsPerDayStatus']) === 1) {
				
				$bookingCount = 0;
				if ($isSharing) {
					
					$sql = $wpdb->prepare(
						"SELECT COALESCE(SUM(CASE WHEN COALESCE(b.`applicantCount`, 0) > 0 THEN b.`applicantCount` ELSE 1 END), 0) AS `totalCount` FROM `{$booked_table}` b INNER JOIN `{$schedules_table}` s ON s.`key` = b.`scheduleKey` WHERE b.`accountKey` = %d AND b.`status` != 'canceled' AND s.`accountKey` = %d AND s.`year` = %d AND s.`month` = %d AND s.`day` = %d AND s.`status` = 'open';",
						array( intval($calendarAccount['key']), intval($calendarAccount['targetSchedules']), intval($schedule['year']), intval($schedule['month']), intval($schedule['day']), )
					);
					$bookingCount = intval($wpdb->get_var($sql));
					
				} else {
					
					$sql = $wpdb->prepare(
						"SELECT * FROM `" . $schedules_table . "` WHERE `accountKey` = %d AND `month` = %d AND `day` = %d AND `year` = %d AND `status` = 'open';",
						array(intval($calendarAccount['key']), intval($schedule['month']), intval($schedule['day']), intval($schedule['year']))
					);
					$rows = $wpdb->get_results($sql, ARRAY_A);
					foreach ((array) $rows as $row) {
						
						$bookingCount += intval($row['bookingCount']);
						
					}
					
				}
				
				if ($getWeekdayLimit($maxBookingSlotsPerDay) < ($bookingCount + $applicantCount)) {
					
					return $buildLimitError();
					
				}
				
			}
			
			if ($isSharing) {
				
				$targetAccountKey = intval($calendarAccount['targetSchedules']);
				$targetCalendar = $this->getCalendarAccount($targetAccountKey);
				if (is_array($targetCalendar) && isset($targetCalendar['maxBookingSlotsPerDay']) && intval($targetCalendar['maxBookingSlotsPerDay']['maxBookingSlotsPerDayStatus']) === 1) {
					
					$targetBookingCount = 0;
					$sql = $wpdb->prepare(
						"SELECT * FROM `" . $schedules_table . "` WHERE `accountKey` = %d AND `month` = %d AND `day` = %d AND `year` = %d AND `status` = 'open';",
						array($targetAccountKey, intval($schedule['month']), intval($schedule['day']), intval($schedule['year']))
					);
					$rows = $wpdb->get_results($sql, ARRAY_A);
					foreach ((array) $rows as $row) {
						
						$targetBookingCount += intval($row['bookingCount']);
						
					}
					
					if ($getWeekdayLimit($targetCalendar['maxBookingSlotsPerDay']) < ($targetBookingCount + $applicantCount)) {
						
						return $buildLimitError();
						
					}
					
				}
				
			}
			
			return $response;
			
		}
		
		public function updateLimitNumberOfGuests($mode, $limitNumberOfGuests) {
			
			if (is_null($limitNumberOfGuests) === true || empty($limitNumberOfGuests) === true) {
				
				$limitNumberOfGuests = '{}';
				
			}
			
			if (is_array($limitNumberOfGuests) === false) {
				
				$limitNumberOfGuests = json_decode($limitNumberOfGuests, true);
				
			}
			
			if (empty($limitNumberOfGuests) === true || is_array($limitNumberOfGuests) === false) {
				
				$limitNumberOfGuests = array();
				
			}

			$defaultLimits = array(
				'minimumGuests' => array(
					'enabled'  => array('postKey' => 'minimumGuests',          'default' => 0),
					'included' => array('postKey' => 'minimumGuestsIncludeNo', 'default' => 0),
					'number'   => array('postKey' => 'minimumGuestsOfValue',   'default' => 2),
				),
				'maximumGuests' => array(
					'enabled'  => array('postKey' => 'maximumGuests',          'default' => 0),
					'included' => array('postKey' => 'maximumGuestsIncludeNo', 'default' => 0),
					'number'   => array('postKey' => 'maximumGuestsOfValue',   'default' => 6),
				),
			);

			foreach ($defaultLimits as $groupKey => $fields) {
				
				if (isset($limitNumberOfGuests[$groupKey]) === false || is_array($limitNumberOfGuests[$groupKey]) === false) {
					
					$limitNumberOfGuests[$groupKey] = array();
					
				}
				
				foreach ($fields as $fieldKey => $config) {
					
					$postKey = $config['postKey'];
					if ($mode === 'add') {
						
						if (isset($_POST[$postKey])) {
							
							$limitNumberOfGuests[$groupKey][$fieldKey] = intval($_POST[$postKey]);
							
						} else {
							
							$limitNumberOfGuests[$groupKey][$fieldKey] = ($fieldKey === 'number' && isset($_POST[$postKey])) ? intval($_POST[$postKey]) : 0;
							
						}
						
					} else if (array_key_exists($fieldKey, $limitNumberOfGuests[$groupKey]) === false) {
						
						$limitNumberOfGuests[$groupKey][$fieldKey] = $config['default'];
						
					}
					
				}
				
			}

			return $limitNumberOfGuests;
			
		}
        
        public function updateMaxBookingSlotsPerDay($mode, $maxBookingSlotsPerDay) {
        	
        	if (is_null($maxBookingSlotsPerDay) === true) {
        		
        		$maxBookingSlotsPerDay = '[]';
        		
        	}
        	
        	$maxBookingSlotsPerDay = JSON_decode($maxBookingSlotsPerDay, true);
        	$keys = array('maxBookingSlotsPerDayStatus' => 0, 'maxBookingSlotsOnMonday' => 10, 'maxBookingSlotsOnTuesday' => 10, 'maxBookingSlotsOnWednesday' => 10, 'maxBookingSlotsOnThursday' => 10, 'maxBookingSlotsOnFriday' => 10, 'maxBookingSlotsOnSaturday' => 10, 'maxBookingSlotsOnSunday' => 10, 'maxBookingSlotsOnNationalHoliday' => 0);
        	foreach ($keys as $key => $value) {
        		
        		if ($mode === 'add' && isset($_POST[$key])) {
        			
        			$maxBookingSlotsPerDay[$key] = intval($_POST[$key]);
        			
        		}
        		
        		if (array_key_exists($key, $maxBookingSlotsPerDay) === false) {
        			
        			$maxBookingSlotsPerDay[$key] = $value;
        			
        		}
        		
        	}
        	
        	return $maxBookingSlotsPerDay;
        	
        }
        
        public function setPaymentMethod($accountKey) {
        	
        	global $wpdb;
        	$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
        	$paymentMethod = array();
        	if (intval(get_option($this->prefix."stripe_active", 0)) == 1) {
				
				array_push($paymentMethod, "stripe");
				
			}
			
			if (intval(get_option($this->prefix."paypal_active", 0)) == 1) {
				
				array_push($paymentMethod, "paypal");
				
			}
			
			$paymentMethod = implode(",", $paymentMethod);
			try {
				
				$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
				$bool = $wpdb->update(
					$table_name,
					array(
						'paymentMethod' => sanitize_text_field($paymentMethod), 
					),
					array('key' => intval($accountKey)),
					array('%s'),
					array('%d')
				);
				$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			return $paymentMethod;
        	
        }
        
		public function addCalendarAccount(){
			
			$postList = array('cost' => 0, 'numberOfRoomsAvailable' => 1, 'numberOfPeopleInRoom' => 2, 'includeChildrenInRoom' => 0);
			foreach ((array) $postList as $key => $value) {
				
				if (!isset($_POST[$key])) {
					
					$_POST[$key] = $value;
					
				}
				
			}
			
			$messagingService = 0;
			if (array_key_exists('messagingService', $_POST) === true) {
				
				$messagingService = $_POST['messagingService'];
				
			}
			
			if (isset($_POST['displayRemainingSlotsInCalendar']) === true) {
				
				$_POST['displayRemainingCapacityInCalendar'] = 0;
				$_POST['displayRemainingCapacityInCalendarAsNumber'] = 0;
				if ($_POST['displayRemainingSlotsInCalendar'] == 'int') {
					
					$_POST['displayRemainingCapacityInCalendar'] = 1;
					$_POST['displayRemainingCapacityInCalendarAsNumber'] = 1;
					
				} else if ($_POST['displayRemainingSlotsInCalendar'] == 'text') {
					
					$_POST['displayRemainingCapacityInCalendar'] = 1;
					
				}
				
			}
			
			$defaultKeys = array('timezone' => 'none', 'blockSameTimeBookingByUser' => 0, 'allowCancellationUser' => 0, 'bookingReminder' => 60, 'insertConfirmedPage' => 0, 'autoPublish' => 0, 'flowOfBooking' => 'calendar', 'multipleRooms' => 0, 'bookingVerificationCode' => 'false', 'bookingVerificationCodeToUser' => 'false', 'type' => 'day');
			foreach ($defaultKeys as $key => $value) {
				
				if (array_key_exists($key, $_POST) === false) {
					
					$_POST[$key] = $value;
					
				}
				
			}
			
			if (intval($_POST['schedulesSharing']) == 1) {
				
				$targetCalendar = $this->getCalendarAccount($_POST['targetSchedules']);
				if ($targetCalendar === false || $targetCalendar['type'] != $_POST['type']) {
					
					$_POST['schedulesSharing'] = 0;
					$_POST['targetSchedules'] = 0;
					
				} else {
					
					$_POST['timezone'] = $targetCalendar['timezone'];
					
				}
				
			}
			
			if (!isset($_POST['displayRemainingCapacityInCalendar'])) {
				
				$_POST['displayRemainingCapacityInCalendar'] = 0;
				$_POST['displayThresholdOfRemainingCapacity'] = 50;
				$_POST['displayRemainingCapacityHasMoreThenThreshold'] = "";
				$_POST['displayRemainingCapacityHasLessThenThreshold'] = "";
				$_POST['displayRemainingCapacityHas0'] = "";
				
			}
			
			if (!isset($_POST['cancellationOfBooking'])) {
				
				$_POST['cancellationOfBooking'] = 0;
				$_POST['allowCancellationVisitor'] = 0;
				$_POST['allowCancellationUser'] = 0;
				$_POST['refuseCancellationOfBooking'] = "not_refuse";
				
			}
			
			if (!isset($_POST['preparationTime'])) {
				
				$_POST['preparationTime'] = 0;
				$_POST['positionPreparationTime'] = 'before_after';
				
			}
			
			$pages = array('servicesPage', 'calenarPage', 'schedulesPage', 'visitorDetailsPage', 'confirmDetailsPage', 'thanksPage', 'redirectPage');
			for ($i = 0; $i < count($pages); $i++) {
				
				$page = $pages[$i];
				if (intval( $_POST[$page] ) != 0) {
					
					$_POST[$page] = intval( $_POST[$page] );
					
				} else {
					
					$_POST[$page] = null;
					
				}
				
			}
			
			$_POST['displayRemainingCapacityHasMoreThenThreshold'] = stripslashes($_POST['displayRemainingCapacityHasMoreThenThreshold']);
			$_POST['displayRemainingCapacityHasLessThenThreshold'] = stripslashes($_POST['displayRemainingCapacityHasLessThenThreshold']);
			$_POST['displayRemainingCapacityHas0'] = stripslashes($_POST['displayRemainingCapacityHas0']);
			
			$_POST['maxBookingSlotsPerDay'] = $this->updateMaxBookingSlotsPerDay('add', '[]');
			$_POST['limitNumberOfGuests'] = $this->updateLimitNumberOfGuests('add', '[]');
			
			$hotelCharges = array(
				'hotelChargeOnSunday', 
				'hotelChargeOnMonday', 
				'hotelChargeOnTuesday', 
				'hotelChargeOnWednesday', 
				'hotelChargeOnThursday', 
				'hotelChargeOnFriday', 
				'hotelChargeOnSaturday', 
				'hotelChargeOnDayBeforeNationalHoliday', 
				'hotelChargeOnNationalHoliday',
			);
			
        	for ($i = 0; $i < count($hotelCharges); $i++) {
        		
        		$holidayKey = $hotelCharges[$i];
        		if (isset($_POST[$holidayKey]) === false) {
        			
        			$_POST[$holidayKey] = $_POST['cost'];
        			
        		}
        		
        	}
			
			$_POST['maximumNights'] = $this->getOnlyNumbers($_POST['maximumNights']);
			$_POST['minimumNights'] = $this->getOnlyNumbers($_POST['minimumNights']);
			$_POST['numberOfRoomsAvailable'] = $this->getOnlyNumbers($_POST['numberOfRoomsAvailable']);
			$_POST['numberOfPeopleInRoom'] = $this->getOnlyNumbers($_POST['numberOfPeopleInRoom']);
			$_POST['maxAccountScheduleDay'] = $this->getOnlyNumbers($_POST['maxAccountScheduleDay']);
			
			$_POST = $this->applyFreePlanLimits($_POST);
			$allowedAiAgentModes = array('disabled', 'read_only', 'booking_enabled');
			$aiAgentMode = 'disabled';
			if (isset($_POST['aiAgentMode'])) {
				$candidateAiAgentMode = sanitize_text_field(wp_unslash($_POST['aiAgentMode']));
				if (in_array($candidateAiAgentMode, $allowedAiAgentModes, true)) {
					$aiAgentMode = $candidateAiAgentMode;
				}
			}
			$aiAgentNotes = '';
			if (isset($_POST['aiAgentNotes'])) {
				$aiAgentNotes = sanitize_textarea_field(wp_unslash($_POST['aiAgentNotes']));
				if (function_exists('mb_substr')) {
					$aiAgentNotes = mb_substr($aiAgentNotes, 0, 1000, 'UTF-8');
				} else {
					$aiAgentNotes = substr($aiAgentNotes, 0, 1000);
				}
			}
			$date = date('U');
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			
			$wpdb->insert(
				$table_name, 
				array(
					'name' => sanitize_text_field( wp_unslash( $_POST['name'] ) ), 
					'type' => sanitize_text_field($_POST['type']), 
					'status' => sanitize_text_field($_POST['status']), 
					'courseTitle' => sanitize_text_field( __('Service', 'booking-package') ), 
					'courseBool' => intval($_POST['courseBool']),
					'created' => sanitize_text_field($date), 
					'uploadDate' => sanitize_text_field($date),
					'cost' => intval($_POST['cost']),
					'numberOfRoomsAvailable' => intval($_POST['numberOfRoomsAvailable']),
					'numberOfPeopleInRoom' => intval($_POST['numberOfPeopleInRoom']),
					'includeChildrenInRoom' => intval($_POST['includeChildrenInRoom']),
					'expressionsCheck' => intval($_POST['expressionsCheck']),
					'monthForFixCalendar' => intval($_POST['monthForFixCalendar']),
					'yearForFixCalendar' => intval($_POST['yearForFixCalendar']),
					'enableFixCalendar' => intval($_POST['enableFixCalendar']),
					'displayRemainingCapacity' => intval($_POST['displayRemainingCapacity']),
					'maxAccountScheduleDay' => intval($_POST['maxAccountScheduleDay']),
					'unavailableDaysFromToday' => intval($_POST['unavailableDaysFromToday']),
					'displayRemainingCapacityInCalendar' => intval($_POST['displayRemainingCapacityInCalendar']),
					'displayThresholdOfRemainingCapacity' => intval($_POST['displayThresholdOfRemainingCapacity']),
					'displayRemainingCapacityHasMoreThenThreshold' => sanitize_text_field($_POST['displayRemainingCapacityHasMoreThenThreshold']),
					'displayRemainingCapacityHasLessThenThreshold' => sanitize_text_field($_POST['displayRemainingCapacityHasLessThenThreshold']),
					'displayRemainingCapacityHas0' => sanitize_text_field($_POST['displayRemainingCapacityHas0']),
					'startOfWeek' => isset($_POST['startOfWeek']) ? intval($_POST['startOfWeek']) : 0,
					'icalToken' => wp_generate_password(40, false),
					'cancellationOfBooking' => intval($_POST['cancellationOfBooking']),
					'allowCancellationVisitor' => intval($_POST['allowCancellationVisitor']),
					'allowCancellationUser' => intval($_POST['allowCancellationUser']),
					'refuseCancellationOfBooking' => sanitize_text_field($_POST['refuseCancellationOfBooking']),
					'preparationTime' => intval($_POST['preparationTime']),
					'positionPreparationTime' => sanitize_text_field($_POST['positionPreparationTime']),
					'displayDetailsOfCanceled' => intval($_POST['displayDetailsOfCanceled']),
					'timezone' => sanitize_text_field($_POST['timezone']),
					'displayRemainingCapacityInCalendarAsNumber' => intval($_POST['displayRemainingCapacityInCalendarAsNumber']),
					'hasMultipleServices' => intval($_POST['hasMultipleServices']),
					'flowOfBooking' => sanitize_text_field($_POST['flowOfBooking']),
					'paymentMethod' => sanitize_text_field($_POST['paymentMethod']),
					'email_from' => sanitize_text_field(trim($_POST['email_from'])),
					'email_to' => sanitize_text_field(trim($_POST['email_to'])),
					'email_from_title' => sanitize_text_field( wp_unslash( trim( $_POST['email_from_title'] ) ) ),
					'servicesPage' => $_POST['servicesPage'],
					'calenarPage' => $_POST['calenarPage'],
					'schedulesPage' => $_POST['schedulesPage'],
					'visitorDetailsPage' => $_POST['visitorDetailsPage'],
					'thanksPage' => $_POST['thanksPage'], 
					'redirectPage' => $_POST['redirectPage'],
					'hotelChargeOnSunday' => intval($_POST['hotelChargeOnSunday']),
					'hotelChargeOnMonday' => intval($_POST['hotelChargeOnMonday']),
					'hotelChargeOnTuesday' => intval($_POST['hotelChargeOnTuesday']),
					'hotelChargeOnWednesday' => intval($_POST['hotelChargeOnWednesday']),
					'hotelChargeOnThursday' => intval($_POST['hotelChargeOnThursday']),
					'hotelChargeOnFriday' => intval($_POST['hotelChargeOnFriday']),
					'hotelChargeOnSaturday' => intval($_POST['hotelChargeOnSaturday']),
					'hotelChargeOnDayBeforeNationalHoliday' => intval($_POST['hotelChargeOnDayBeforeNationalHoliday']),
					'hotelChargeOnNationalHoliday' => intval($_POST['hotelChargeOnNationalHoliday']),
					'maximumNights' => intval($_POST['maximumNights']),
					'minimumNights' => intval($_POST['minimumNights']),
					'schedulesSharing' => intval($_POST['schedulesSharing']),
					'targetSchedules' => intval($_POST['targetSchedules']),
					'multipleRooms' => intval($_POST['multipleRooms']),
					'redirectURL' => sanitize_text_field($_POST['redirectURL']),
					'redirectMode' => sanitize_text_field($_POST['redirectMode']),
					'guestsBool' => intval(1),
					'limitNumberOfGuests' => sanitize_text_field( json_encode($_POST['limitNumberOfGuests']) ),
					'blockSameTimeBookingByUser' => intval($_POST['blockSameTimeBookingByUser']),
					'bookingVerificationCode' => sanitize_text_field($_POST['bookingVerificationCode']),
					'bookingVerificationCodeToUser' => sanitize_text_field($_POST['bookingVerificationCodeToUser']),
					'bookingReminder' => intval($_POST['bookingReminder']),
					'insertConfirmedPage' => intval($_POST['insertConfirmedPage']),
					'confirmDetailsPage' => $_POST['confirmDetailsPage'],
					'formatNightDay' => intval($_POST['formatNightDay']),
					'messagingService' => sanitize_text_field($messagingService),
					'autoPublish' => intval($_POST['autoPublish']),
					'maxBookingSlotsPerDay' => sanitize_text_field( json_encode($_POST['maxBookingSlotsPerDay']) ),
					'aiAgentMode' => $aiAgentMode,
					'aiAgentNotes' => $aiAgentNotes,
				), 
				array(
					'%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%d',
					'%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d',
					'%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%d',
					'%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s',
					'%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d',
					'%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d',
					'%s', '%s', '%d', '%s', '%d', '%s', '%s', '%d', '%d', '%d',
					'%d', '%s', '%d', '%s', '%s', '%s',
				)
			);
			
			$accountKey = $wpdb->insert_id;
			$this->addGuests($accountKey, $_POST['type']);
			if ($_POST['type'] == 'hotel') {
				
				$this->insertAccountSchedule(date('m'), date('d'), date('Y'), $accountKey);
				
			}
			
			do_action('booking_package_add_calendar_account', $accountKey);
			return array('getCalendarAccountListData' => $this->getCalendarAccountListData(), 'accountKey' => $accountKey);

        }
        
        public function createCloneCalendar() {
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			$tmp_table_name = $table_name."_tmp";
			#$sql = "CREATE TEMPORARY TABLE " . $tmp_table_name . " FROM " . $table_name . " WHERE `key` = %d;";
			$sql = $wpdb->prepare("CREATE TEMPORARY TABLE " . $tmp_table_name . " SELECT * FROM " . $table_name . " WHERE `key` = %d;", array(intval($_POST['accountKey'])));
			$wpdb->query($sql);
			$wpdb->query("ALTER TABLE " . $tmp_table_name . " drop `key`;");
			$wpdb->query("INSERT INTO " . $table_name . " SELECT 0," . $tmp_table_name . ".* FROM " . $tmp_table_name . ";");
			$wpdb->query("DROP TABLE " . $tmp_table_name . ";");
			$accountKey = $wpdb->insert_id;
			
			$targetList = array(
				'schedules' => 'booking_package_template_schedules', 
				'form' => 'booking_package_form', 
				'services' => 'booking_package_services', 
				'guests' => 'booking_package_guests', 
				'taxes' => 'booking_package_taxes', 
				'emails' => 'booking_package_email_settings', 
			);
			
			foreach ((array) $targetList as $key => $table) {
				
				if (isset($_POST[$key]) && intval($_POST[$key]) == 1) {
					
					$table_name = $wpdb->prefix.$table;
					$tmp_table_name = $table_name."_tmp";
					$sql = $wpdb->prepare("CREATE TEMPORARY TABLE " . $tmp_table_name . " SELECT * FROM " . $table_name . " WHERE `accountKey` = %d;", array(intval($_POST['accountKey'])));
					$wpdb->query($sql);
					$wpdb->query("ALTER TABLE " . $tmp_table_name . " drop `key`;");
					$wpdb->query("UPDATE " . $tmp_table_name . " SET `accountKey` = " . $accountKey . ";");
					$wpdb->query("INSERT INTO " . $table_name . " SELECT 0," . $tmp_table_name . ".* FROM " . $tmp_table_name . ";");
					$wpdb->query("DROP TABLE " . $tmp_table_name . ";");
					
				}
				
			}
			
			do_action('booking_package_add_clone_calendar_account', $accountKey);
			return $this->getCalendarAccountListData();

        }
        
        public function getIcalToken($accountKey){
        	
        	$calendarAccount = $this->getCalendarAccount($accountKey);
        	return array("status" => "success", "ical" => $calendarAccount['ical'], "syncPastCustomersForIcal" => $calendarAccount['syncPastCustomersForIcal'], "icalToken" => $calendarAccount['icalToken'], 'home' => get_home_url());
        	
        }
        
        public function updateIcalToken(){
			
			if (isset($_POST['accountKey']) && isset($_POST['ical'])) {
				
				global $wpdb;
				$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
				try {
					
					$wpdb->query("START TRANSACTION");
					$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
					$bool = $wpdb->update(
						$table_name,
						array(
							'ical' => intval($_POST['ical']), 
							'syncPastCustomersForIcal' => intval($_POST['syncPastCustomersForIcal']), 
						),
						array('key' => intval($_POST['accountKey'])),
						array('%d', '%d'),
						array('%d')
					);
					$wpdb->query('COMMIT');
					$wpdb->query('UNLOCK TABLES');
					
				} catch (Exception $e) {
					
					$wpdb->query('ROLLBACK');
					$wpdb->query('UNLOCK TABLES');
					
				}/** finally {
					
					$wpdb->query('UNLOCK TABLES');
					
				}**/
				
	            return array('status' => 'success', 'key' => $_POST['accountKey']);
        		
        	} else {
        		
        		return array('status' => 'error', 'key' => $_POST['accountKey']);
        		
        	}
        	
        	
        }
        
        public function refreshIcalToken($key, $home = false){
            
            $key = intval($key);
            $token = wp_generate_password(40, false);
            global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
            try {
				
				$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
				$bool = $wpdb->update(
					$table_name,
					array(
						'icalToken' => $token, 
					),
					array('key' => $key),
					array('%s'),
					array('%d')
				);
				$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			
            return array('status' => 'success', 'token' => $token, 'key' => $key);
            
        }
        
        public function updateCalendarAccount(){
			
			$deleteSchedules = false;
			$bool = false;
			$postList = array('cost' => 0, 'numberOfRoomsAvailable' => 1, 'numberOfPeopleInRoom' => 2, 'includeChildrenInRoom' => 0);
			foreach ((array) $postList as $key => $value) {
				
				if (!isset($_POST[$key])) {
					
					$_POST[$key] = $value;
					
				}
				
			}
			
			if (isset($_POST['displayRemainingSlotsInCalendar']) === true) {
				
				$_POST['displayRemainingCapacityInCalendar'] = 0;
				$_POST['displayRemainingCapacityInCalendarAsNumber'] = 0;
				if ($_POST['displayRemainingSlotsInCalendar'] == 'int') {
					
					$_POST['displayRemainingCapacityInCalendar'] = 1;
					$_POST['displayRemainingCapacityInCalendarAsNumber'] = 1;
					
				} else if ($_POST['displayRemainingSlotsInCalendar'] == 'text') {
					
					$_POST['displayRemainingCapacityInCalendar'] = 1;
					
				}
				
			}
			
			$defaultKeys = array('timezone' => 'none', 'blockSameTimeBookingByUser' => 0, 'allowCancellationUser' => 0, 'bookingReminder' => 60, 'insertConfirmedPage' => 0, 'autoPublish' => 0, 'flowOfBooking' => 'calendar', 'multipleRooms' => 0, 'bookingVerificationCode' => 'false', 'bookingVerificationCodeToUser' => 'false', 'type' => 'day');
			foreach ($defaultKeys as $key => $value) {
				
				if (array_key_exists($key, $_POST) === false) {
					
					$_POST[$key] = $value;
					
				}
				
			}
			
			$calendarAccount = $this->getCalendarAccount($_POST['accountKey']);
			
			$messagingService = $calendarAccount['messagingService'];
			if (array_key_exists('messagingService', $_POST) === true) {
				
				$messagingService = $_POST['messagingService'];
				
			}
			
			if ($_POST['timezone'] != 'none' && $_POST['timezone'] != $calendarAccount['timezone']) {
				
				$this->updateUnixTimeOnBookingData($_POST['accountKey'], $_POST['timezone']);
				
			}
			
			if (!isset($_POST['displayRemainingCapacityInCalendar'])) {
				
				$_POST['displayRemainingCapacityInCalendar'] = 0;
				$_POST['displayThresholdOfRemainingCapacity'] = 50;
				$_POST['displayRemainingCapacityHasMoreThenThreshold'] = "";
				$_POST['displayRemainingCapacityHasLessThenThreshold'] = "";
				$_POST['displayRemainingCapacityHas0'] = "";
				
			}
			
			if (!isset($_POST['cancellationOfBooking'])) {
				
				$_POST['cancellationOfBooking'] = 0;
				$_POST['allowCancellationVisitor'] = 0;
				$_POST['allowCancellationUser'] = 0;
				$_POST['refuseCancellationOfBooking'] = "not_refuse";
				
			}
			
			if (!isset($_POST['preparationTime'])) {
				
				$_POST['preparationTime'] = 0;
				$_POST['positionPreparationTime'] = 'before_after';
				
			}
			
			$pages = array('servicesPage', 'calenarPage', 'schedulesPage', 'visitorDetailsPage', 'confirmDetailsPage', 'thanksPage', 'redirectPage');
			for ($i = 0; $i < count($pages); $i++) {
				
				$page = $pages[$i];
				if (intval( $_POST[$page] ) != 0) {
					
					$_POST[$page] = intval( $_POST[$page] );
					
				} else {
					
					$_POST[$page] = null;
					
				}
				
			}
			
			$_POST['displayRemainingCapacityHasMoreThenThreshold'] = stripslashes($_POST['displayRemainingCapacityHasMoreThenThreshold']);
			$_POST['displayRemainingCapacityHasLessThenThreshold'] = stripslashes($_POST['displayRemainingCapacityHasLessThenThreshold']);
			$_POST['displayRemainingCapacityHas0'] = stripslashes($_POST['displayRemainingCapacityHas0']);
			$_POST['maxBookingSlotsPerDay'] = $this->updateMaxBookingSlotsPerDay('add', '[]');
			$_POST['limitNumberOfGuests'] = $this->updateLimitNumberOfGuests('add', '[]');
			
			$hotelCharges = array(
				'hotelChargeOnSunday', 
				'hotelChargeOnMonday', 
				'hotelChargeOnTuesday', 
				'hotelChargeOnWednesday', 
				'hotelChargeOnThursday', 
				'hotelChargeOnFriday', 
				'hotelChargeOnSaturday', 
				'hotelChargeOnDayBeforeNationalHoliday', 
				'hotelChargeOnNationalHoliday',
			);
			
			for ($i = 0; $i < count($hotelCharges); $i++) {
				
				$holidayKey = $hotelCharges[$i];
				if (isset($_POST[$holidayKey]) === false) {
					
					$_POST[$holidayKey] = $_POST['cost'];
					
				}
				
			}
			
			$_POST['maximumNights'] = $this->getOnlyNumbers($_POST['maximumNights']);
			$_POST['minimumNights'] = $this->getOnlyNumbers($_POST['minimumNights']);
			$_POST['numberOfRoomsAvailable'] = $this->getOnlyNumbers($_POST['numberOfRoomsAvailable']);
			$_POST['numberOfPeopleInRoom'] = $this->getOnlyNumbers($_POST['numberOfPeopleInRoom']);
			
			$_POST = $this->applyFreePlanLimits($_POST);
			$allowedAiAgentModes = array('disabled', 'read_only', 'booking_enabled');
			$aiAgentMode = (is_array($calendarAccount) && isset($calendarAccount['aiAgentMode']) && in_array($calendarAccount['aiAgentMode'], $allowedAiAgentModes, true))
				? $calendarAccount['aiAgentMode']
				: 'disabled';
			if (isset($_POST['aiAgentMode'])) {
				$candidateAiAgentMode = sanitize_text_field(wp_unslash($_POST['aiAgentMode']));
				if (in_array($candidateAiAgentMode, $allowedAiAgentModes, true)) {
					$aiAgentMode = $candidateAiAgentMode;
				}
			}
			$aiAgentNotes = (is_array($calendarAccount) && array_key_exists('aiAgentNotes', $calendarAccount))
				? $calendarAccount['aiAgentNotes']
				: null;
			if (isset($_POST['aiAgentNotes'])) {
				$aiAgentNotes = sanitize_textarea_field(wp_unslash($_POST['aiAgentNotes']));
				if (function_exists('mb_substr')) {
					$aiAgentNotes = mb_substr($aiAgentNotes, 0, 1000, 'UTF-8');
				} else {
					$aiAgentNotes = substr($aiAgentNotes, 0, 1000);
				}
			}
			$date = date('U');
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			
			try {
				
				$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
				$bool = $wpdb->update(
					$table_name,
					array(
						'name' => sanitize_text_field( wp_unslash( $_POST['name'] ) ), 
						'status' => sanitize_text_field($_POST['status']), 
						'courseTitle' => sanitize_text_field( __('Service', 'booking-package') ),
						'courseBool' => intval($_POST['courseBool']),
						'uploadDate' => date('U'),
						'cost' => intval($_POST['cost']),
						'numberOfRoomsAvailable' => intval($_POST['numberOfRoomsAvailable']),
						'numberOfPeopleInRoom' => intval($_POST['numberOfPeopleInRoom']),
						'includeChildrenInRoom' => intval($_POST['includeChildrenInRoom']),
						'expressionsCheck' => intval($_POST['expressionsCheck']),
						'monthForFixCalendar' => intval($_POST['monthForFixCalendar']),
						'yearForFixCalendar' => intval($_POST['yearForFixCalendar']),
						'maxAccountScheduleDay' => intval($_POST['maxAccountScheduleDay']),
						'unavailableDaysFromToday' => intval($_POST['unavailableDaysFromToday']),
						'enableFixCalendar' => intval($_POST['enableFixCalendar']),
						'displayRemainingCapacity' => intval($_POST['displayRemainingCapacity']),
						'displayRemainingCapacityInCalendar' => intval($_POST['displayRemainingCapacityInCalendar']),
						'displayThresholdOfRemainingCapacity' => intval($_POST['displayThresholdOfRemainingCapacity']),
						'displayRemainingCapacityHasMoreThenThreshold' => sanitize_text_field($_POST['displayRemainingCapacityHasMoreThenThreshold']),
						'displayRemainingCapacityHasLessThenThreshold' => sanitize_text_field($_POST['displayRemainingCapacityHasLessThenThreshold']),
						'displayRemainingCapacityHas0' => sanitize_text_field($_POST['displayRemainingCapacityHas0']),
						'startOfWeek' => intval($_POST['startOfWeek']),
						'cancellationOfBooking' => intval($_POST['cancellationOfBooking']),
						'allowCancellationVisitor' => intval($_POST['allowCancellationVisitor']),
						'allowCancellationUser' => intval($_POST['allowCancellationUser']),
						'refuseCancellationOfBooking' => sanitize_text_field($_POST['refuseCancellationOfBooking']),
						'preparationTime' => intval($_POST['preparationTime']),
						'positionPreparationTime' => sanitize_text_field($_POST['positionPreparationTime']),
						'displayDetailsOfCanceled' => intval($_POST['displayDetailsOfCanceled']),
						'displayRemainingCapacityInCalendarAsNumber' => intval($_POST['displayRemainingCapacityInCalendarAsNumber']),
						'hasMultipleServices' => intval($_POST['hasMultipleServices']),
						'flowOfBooking' => sanitize_text_field($_POST['flowOfBooking']),
						'paymentMethod' => sanitize_text_field($_POST['paymentMethod']),
						'email_from' => sanitize_text_field(trim($_POST['email_from'])),
						'email_to' => sanitize_text_field(trim($_POST['email_to'])),
						'email_from_title' => sanitize_text_field( wp_unslash( trim( $_POST['email_from_title'] ) ) ),
						'servicesPage' => $_POST['servicesPage'],
						'calenarPage' => $_POST['calenarPage'],
						'schedulesPage' => $_POST['schedulesPage'],
						'visitorDetailsPage' => $_POST['visitorDetailsPage'],
						'thanksPage' => $_POST['thanksPage'], 
						'redirectPage' => $_POST['redirectPage'],
						'hotelChargeOnSunday' => intval($_POST['hotelChargeOnSunday']),
						'hotelChargeOnMonday' => intval($_POST['hotelChargeOnMonday']),
						'hotelChargeOnTuesday' => intval($_POST['hotelChargeOnTuesday']),
						'hotelChargeOnWednesday' => intval($_POST['hotelChargeOnWednesday']),
						'hotelChargeOnThursday' => intval($_POST['hotelChargeOnThursday']),
						'hotelChargeOnFriday' => intval($_POST['hotelChargeOnFriday']),
						'hotelChargeOnSaturday' => intval($_POST['hotelChargeOnSaturday']),
						'hotelChargeOnDayBeforeNationalHoliday' => intval($_POST['hotelChargeOnDayBeforeNationalHoliday']), 
						'hotelChargeOnNationalHoliday' => intval($_POST['hotelChargeOnNationalHoliday']),
						'maximumNights' => intval($_POST['maximumNights']),
						'minimumNights' => intval($_POST['minimumNights']),
						'multipleRooms' => intval($_POST['multipleRooms']),
						'redirectURL' => sanitize_text_field($_POST['redirectURL']),
						'redirectMode' => sanitize_text_field($_POST['redirectMode']),
						'limitNumberOfGuests' => sanitize_text_field( json_encode($_POST['limitNumberOfGuests']) ),
						'blockSameTimeBookingByUser' => intval($_POST['blockSameTimeBookingByUser']),
						'bookingVerificationCode' => sanitize_text_field($_POST['bookingVerificationCode']),
						'bookingVerificationCodeToUser' => sanitize_text_field($_POST['bookingVerificationCodeToUser']),
						'bookingReminder' => intval($_POST['bookingReminder']),
						'insertConfirmedPage' => intval($_POST['insertConfirmedPage']),
						'confirmDetailsPage' => $_POST['confirmDetailsPage'],
						'formatNightDay' => intval($_POST['formatNightDay']),
						'messagingService' => sanitize_text_field($messagingService),
						'autoPublish' => intval($_POST['autoPublish']),
						'maxBookingSlotsPerDay' => sanitize_text_field( json_encode($_POST['maxBookingSlotsPerDay']) ),
						'aiAgentMode' => $aiAgentMode,
						'aiAgentNotes' => $aiAgentNotes,
					),
					array('key' => intval($_POST['accountKey'])),
					array(
						'%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d',
						'%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s',
						'%s', '%d', '%d', '%d', '%d', '%s', '%d', '%s', '%d', '%d',
						'%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d',
						'%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d',
						'%d', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s',
						'%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%s',
					),
					array('%d')
				);
				
				$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			
			if ($bool !== false) {
				
				return $this->getCalendarAccountListData();
				
			} else {
				
				return array("status" => 0);
				
			}
			
        }
        
        public function updateAccountFunction($accountKey, $name, $value) {
        	
        	$allowedColumns = array(
				'couponsBool',
				'guestsBool',
				'courseBool',
				'customizeLabelsBool',
				'customizeButtonsBool',
				'customizeLayoutsBool',
			);
			$columnName = trim((string) wp_unslash($name));
			if (!in_array($columnName, $allowedColumns, true)) {
				return $this->getCalendarAccountListData();
			}

			$date = date('U');
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			try {

				$wpdb->query("START TRANSACTION");
				#$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
				$bool = $wpdb->update(
					$table_name,
					array($columnName => intval($value), 'uploadDate' => date('U'),),
					array('key' => intval($accountKey)),
					array('%d', '%d'),
					array('%d')
				);
				
				$wpdb->query('COMMIT');
				#$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				#$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			
			return $this->getCalendarAccountListData();
        	
        }
        
        public function updateUnixTimeOnBookingData($accountKey = null, $timezone = null) {
        	
        	if (is_null($accountKey)) {
        		
        		return false;
        		
        	}
        	
        	#var_dump($timezone);
        	if (date_default_timezone_set($timezone)) {
        		
        		global $wpdb;
	        	$table_name = $wpdb->prefix . "booking_package_schedules";
	        	$sql = $wpdb->prepare("SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `status` = 'open';", array($accountKey));
	        	$rows = $wpdb->get_results($sql, ARRAY_A);
				foreach ((array) $rows as $row) {
					
					$unixTime = date('U', mktime($row['hour'], $row['min'], 0, $row['month'], $row['day'], $row['year']));
					$bool = $wpdb->update( 
		        		$table_name,
						array(
							'unixTime' => intval($unixTime), 
						),
						array('key' => intval($row['key'])),
						array('%d'),
						array('%d')
					);
					
					$table_userPraivateData = $wpdb->prefix . "booking_package_booked_customers";
					$bool = $wpdb->update( 
		        		$table_userPraivateData,
						array(
							'scheduleUnixTime' => intval($unixTime), 
						),
						array('scheduleKey' => intval($row['key'])),
						array('%d'),
						array('%d')
					);
					
				}
				
				return true;
        		
        	}
        	
        	return false;
        	
        }
        
        public function deleteCalendarAccount(){
			
			global $wpdb;
			
			$response = array();
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			$sql = $wpdb->prepare("SELECT * FROM `".$table_name."` WHERE `schedulesSharing` = %d AND `targetSchedules` = %d;", array(1, $_POST['accountKey']));
			$rows = $wpdb->get_results($sql, ARRAY_A);
			if (count($rows) == 0) {
				
				$table_name = $wpdb->prefix . "booking_package_form";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_services";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_schedules";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_template_schedules";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
				$wpdb->delete($table_name, array('key' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_email_settings";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_guests";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_booked_customers";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_taxes";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_hotel_options";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_coupons";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$table_name = $wpdb->prefix . "booking_package_regular_holidays";
				$wpdb->delete($table_name, array('accountKey' => intval($_POST['accountKey'])), array('%d'));
				
				$response = $this->getCalendarAccountListData();
				
			} else {
				
				$calendarNameList = array();
				foreach ((array) $rows as $key => $row) {
					
					array_push($calendarNameList, $row['name']);
					
				}
				$calendarName = implode("\n", $calendarNameList);
				$response = array('error' => 1, 'message' => __('If you want to delete this calendar, delete the calendar sharing the schedules.', 'booking-package') . "\n" . $calendarName);
				
			}
			
			do_action('booking_package_deleted_calendar_account', intval($_POST['accountKey']));
			return $response;
			
        }
        
        public function addGuests($accountKey, $type = 'day') {
			
			global $wpdb;
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$numberKeys = $setting->getListOfDaysOfWeek();
			
			$table_name = $wpdb->prefix . "booking_package_guests";
			if ($type == 'day') {
				
				$guestsList = array(
					0 => array("number" => 1, "price" => 0, "name" => "1 person"),
					1 => array("number" => 2, "price" => 0, "name" => "2 persons"),
					2 => array("number" => 3, "price" => 0, "name" => "3 persons"),
					3 => array("number" => 4, "price" => 0, "name" => "4 persons"),
				);
				
				$wpdb->insert(
					$table_name, 
					array(
						'accountKey' => intval($accountKey), 
						'name' => "Number of participants", 
						'target' => "adult",
						'json' => json_encode($guestsList), 
						'required' => 1,
						'ranking' => 1
					), 
					array('%d', '%s', '%s', '%s', '%d')
				);
				
        	} else {
				
				$guestsList = array(
					0 => array("number" => 1, "price" => 0, "name" => "1 adult"),
					1 => array("number" => 2, "price" => 0, "name" => "2 adults"),
				);
				
				for ($i = 0; $i < count($numberKeys); $i++) {
					
					$guestsList[0][$numberKeys[$i]] = 0;
					$guestsList[1][$numberKeys[$i]] = 0;
					
				}
				
				$wpdb->insert(
					$table_name, 
					array(
						'accountKey' => intval($accountKey), 
						'name' => "Number of adults", 
						'target' => "adult",
						'json' => json_encode($guestsList), 
						'required' => 1,
						'ranking' => 1
					), 
					array('%d', '%s', '%s', '%s', '%d')
				);
				
				$guestsList[0]['name'] = '1 child';
				$guestsList[1]['name'] = '2 children';
				
				$wpdb->insert(
					$table_name, 
					array(
						'accountKey' => intval($accountKey), 
						'name' => "Number of children", 
						'target' => "children",
						'json' => json_encode($guestsList), 
						'required' => 0,
						'ranking' => 2
					), 
					array('%d', '%s', '%s', '%s', '%d')
				);
				
			}
			
        }
        
        public function getAccountSchedule($key) {
        	
        	global $wpdb;
        	$table_name = $wpdb->prefix . "booking_package_schedules";
			$sql = $wpdb->prepare(
				"SELECT * FROM `" . $table_name . "` WHERE `key` = %d;", 
				array(intval($key))
			);
			$row = $wpdb->get_row($sql, ARRAY_A);
			if (is_null($row)) {
				
				return false;
				
			}
			
			return $row;
        	
        }
        
        public function getAccountScheduleData($getDeletedDate = false){
        	
        	global $wpdb;
        	$accountKey = 1;
            if (isset($_POST['accountKey'])) {
                
                $accountKey = $_POST['accountKey'];
                
            }
        	
        	$month = intval($_POST['month']);
        	$day = intval($_POST['day']);
        	$year = intval($_POST['year']);
        	
        	$dateFormat = intval(get_option($this->prefix . "dateFormat", 0));
			$positionOfWeek = get_option($this->prefix . "positionOfWeek", "before");
        	
			$last_day = date('t', mktime(0, 0, 0, $month, $day, $year));
			$week_start_num = date('w', mktime(0, 0, 0, $month, $day, $year));
			$week_last_num = date('w', mktime(0, 0, 0, $month, $last_day, $year));
			
			$scheduleData = array();
			$jsonAraay = array('completeFlag' => 'accountScheduleData', 'startDay' => 1, 'lastDay' => intval($last_day), 'startWeek' => intval($week_start_num), 'lastWeek' => intval($week_last_num), 'month' => intval($month), 'year' => intval($year), 'timestamp' => date('U'));
			$scheduleData['date'] = $jsonAraay;
			
			$calendarAccount = $this->getCalendarAccount($accountKey);
			$calendarList = $this->getCalendarList($month, $day, $year, $calendarAccount['startOfWeek']);
			$maxAccountScheduleDay = (is_array($calendarAccount) && isset($calendarAccount['maxAccountScheduleDay']))
				? intval($calendarAccount['maxAccountScheduleDay'])
				: 0;
			$accountTzName = (is_array($calendarAccount) && isset($calendarAccount['timezone']) && is_string($calendarAccount['timezone']) && $calendarAccount['timezone'] !== '' && $calendarAccount['timezone'] !== 'none')
				? $calendarAccount['timezone']
				: date_default_timezone_get();
			try {
				$accountTz = new DateTimeZone($accountTzName);
			} catch (Exception $e) {
				$accountTz = new DateTimeZone('UTC');
			}
			$todayDt = new DateTimeImmutable('today', $accountTz);
			$autoRangeStartYmd = intval($todayDt->format('Ymd'));
			$autoRangeEndYmd = ($maxAccountScheduleDay > 0)
				? intval($todayDt->modify('+' . ($maxAccountScheduleDay - 1) . ' days')->format('Ymd'))
				: 0;
			$scheduleData['autoScheduleRange'] = array(
				'startYmd' => $autoRangeStartYmd,
				'endYmd'   => $autoRangeEndYmd,
				'maxDays'  => $maxAccountScheduleDay,
			);
			
			$list = array();
			$deletedList = array();
			foreach ((array) $calendarList as $key => $value) {
				
				for ($i = $value['startDay']; $i <= $value['lastDay']; $i++) {
					
					$key = $value['year'].sprintf("%02d%02d", $value['month'], $i);
					$week = date('w', mktime(0, 0, 0, $value['month'], $i, $value['year']));
					$dayArray = array('year' => $value['year'], 'month' => $value['month'], 'day' => $i, 'week' => $week, 'count' => null, 'accountKey' => $accountKey, 'stop' => 0, 'status' => 0, 'publishingDate' => null);
					$list[$key] = $dayArray;
					$deletedList[$key] = $dayArray;
					
				}
				
				$table_name = $wpdb->prefix . "booking_package_schedules";
					$sql = $wpdb->prepare(
						"SELECT `year`, `month`, `day`, `accountKey`, MIN(`stop`) as `min_stop`, MAX(`publishingDate`) as `max_publishingDate`, SUM(`capacity`), SUM(`remainder`), COUNT(`day`) FROM `" . $table_name . "` GROUP BY `year`, `month`, `day`, `accountKey`, `status` HAVING `accountKey` = %d AND `year` = %d AND `month` = %d AND (`day` >= %d AND `day` <= %d) AND `status` = 'open';", 
						array(intval($accountKey), intval($value['year']), intval($value['month']), intval($value['startDay']), intval($value['lastDay']))
					);
					$calendarList[$key]['sql'] = $sql;
					$rows = $wpdb->get_results($sql, ARRAY_A);
					foreach ((array) $rows as $row) {
						
						$key = $row['year'].sprintf("%02d%02d", $row['month'], $row['day']);
						$list[$key]['stop'] = 0;
						
						if ($row['min_stop'] === 'true') {
							
							$list[$key]['stop'] = 1;
							
						}
						
						if (isset($list[$key])) {
							
							$list[$key]['status'] = 1;
							
						}
						
						if (intval($row['max_publishingDate']) > 0) {
							
							$list[$key]['publishingDate'] = array(
								'key' => date('YmdHi', $row['max_publishingDate']),
								'date' => $this->dateFormat($dateFormat, $positionOfWeek, $row['max_publishingDate'], '', true, true, 'text'),
								'month' => date('n', $row['max_publishingDate']),
								'day' => date('j', $row['max_publishingDate']),
								'year' => date('Y', $row['max_publishingDate']),
								'hour' => date('H', $row['max_publishingDate']),
								'min' => date('i', $row['max_publishingDate']),
							);
							
						}
						
					}
				
				if ($getDeletedDate === true) {
					
					$table_name = $wpdb->prefix . 'booking_package_template_schedules';
					$sql = $wpdb->prepare(
						"SELECT `weekKey` FROM `" . $table_name . "` GROUP BY `weekKey`, `accountKey` HAVING `accountKey` = %d;", 
						array(intval($accountKey))
					);
					$templateSchedule = array();
					$rows = $wpdb->get_results($sql, ARRAY_A);
					foreach ((array) $rows as $row) {
						
						array_push($templateSchedule, intval($row['weekKey']));
						
					}
					$scheduleData['templateSchedule'] = $templateSchedule;
					
					$table_name = $wpdb->prefix . "booking_package_schedules";
					$sql = $wpdb->prepare(
						"SELECT year,month,day,accountKey,SUM(capacity),SUM(remainder),COUNT(day) FROM `" . $table_name . "` GROUP BY `year`,`month`,`day`,`holiday`,`accountKey`,`status` HAVING `accountKey` = %d AND `year` = %d AND `month` = %d AND (`day` >= %d AND `day` <= %d) AND `status` = 'deleted';", 
						array(
							intval($accountKey), 
							intval($value['year']), 
							intval($value['month']), 
							intval($value['startDay']), 
							intval($value['lastDay'])
						)
					);
					$rows = $wpdb->get_results($sql, ARRAY_A);
					foreach ((array) $rows as $row) {
						
						$key = $row['year'].sprintf("%02d%02d", $row['month'], $row['day']);
						if (isset($deletedList[$key])) {
							
							$rowYmd = intval($key);
							$inAutoScheduleRange = ($maxAccountScheduleDay > 0 && $rowYmd >= $autoRangeStartYmd && $rowYmd <= $autoRangeEndYmd);
							if ($inAutoScheduleRange && !is_bool(array_search(intval($deletedList[$key]['week']), $templateSchedule))) {
								
								$deletedList[$key]['status'] = 1;
								
							} else {
								
								$deletedList[$key]['status'] = 0;
								
							}
							
						}
						
					}
					
				}
				
			}
			
			$scheduleData['calendarList'] = $calendarList;
			$scheduleData['calendar'] = $list;
			$scheduleData['deletedCalendar'] = $deletedList;
			
        	return $scheduleData;
	
        }
        
        public function getRangeOfSchedule($accountKey = false){
			
			if ($accountKey != false) {
				
				global $wpdb;
				
				$dateFormat = intval(get_option($this->prefix . "dateFormat", 0));
				$positionOfWeek = get_option($this->prefix . "positionOfWeek", "before");
				$account = $this->getCalendarAccount($accountKey);
				$original_timezone = date_default_timezone_get();
				date_default_timezone_set($account['timezone']);
				$table_name = $wpdb->prefix . "booking_package_schedules";
				$scheduleList = array();
				$start_unixTime = strtotime($_POST['start']);
				$end_unixTime = strtotime($_POST['end']);
				
				$datetime1 = new DateTime(intval($_POST['start']));
				$datetime2 = new DateTime(intval($_POST['end']));
				$interval = $datetime1->diff($datetime2);
				$days_difference = $interval->days;
				
				$nationalHolidays = array();
				$holiday_table = $wpdb->prefix . 'booking_package_regular_holidays';
				$holiday_rows = $wpdb->get_results(
					$wpdb->prepare("SELECT `month`, `day`, `year`, `status` FROM `" . $holiday_table . "` WHERE `accountKey` = 'national' AND `status` = 1 AND `unixTime` >= %d;", array(intval($start_unixTime))),
					ARRAY_A
				);
				foreach ((array) $holiday_rows as $holiday_row) {
					
					$nationalHolidays[$holiday_row['year'] . sprintf('%02d', $holiday_row['month']) . sprintf('%02d', $holiday_row['day'])] = $holiday_row;
					
				}
				
				#for ($i = intval($start_unixTime); $i <= intval($end_unixTime); $i += (1440 * 60)) {
				for ($i = 0; $i <= $days_difference; $i++) {
					
					$unixTime = strtotime("+" . $i . " days", intval($start_unixTime) );
					$key = date('Ymd', $unixTime);
					$date['month'] = date('m', $unixTime);
					$date['day'] = date('d', $unixTime);
					$date['year'] = date('Y', $unixTime);
					
					/**
					$key = date('Ymd', $i);
					$date['month'] = date('m', $i);
					$date['day'] = date('d', $i);
					$date['year'] = date('Y', $i);
					**/
					$sql = $wpdb->prepare(
						"SELECT * FROM ".$table_name." WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `status` = 'open' ORDER BY day ASC;", 
						array(
							intval($accountKey), 
							intval($date['year']), 
							intval($date['month']), 
							intval($date['day'])
						)
					);
					$row = $wpdb->get_row($sql);
					if (is_null($row)) {
						
						$unixTime = date('U', mktime(0, 0, 0, intval($date['month']), $date['day'], intval($date['year'])));
						$week = date('w', mktime(0, 0, 0, intval($date['month']), $date['day'], intval($date['year'])));
						$weekKey = array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday');
						$defaultCost = intval($account['cost']);
						if ($account['type'] == 'hotel') {
							
							$chargeKey = 'hotelChargeOn' . $weekKey[intval($week)];
							if (isset($account[$chargeKey])) {
								
								$defaultCost = intval($account[$chargeKey]);
								
							}
							/**
							$nextDayUnixTime = $unixTime + 1440 * 60;
							if (isset($nationalHoliday[$nextDayUnixTime]) && intval($nationalHoliday[$nextDayUnixTime]['status']) == 1) {
								
								$defaultCost = intval($account['hotelChargeOnDayBeforeNationalHoliday']);
								
							}
							if (isset($nationalHoliday[$unixTime]) && intval($nationalHoliday[$unixTime]['status']) == 1) {
								
								$defaultCost = intval($account['hotelChargeOnNationalHoliday']);
								
							}
							*/
							
							$nextDayKey = date('Ymd', strtotime('+1 day', $unixTime));
							if (isset($nationalHolidays[$nextDayKey]) && intval($account['hotelChargeOnDayBeforeNationalHoliday']) > 0) {
								
								$defaultCost = intval($account['hotelChargeOnDayBeforeNationalHoliday']);
								
							}
							if (isset($nationalHolidays[$key]) && intval($account['hotelChargeOnNationalHoliday']) > 0) {
								
								$defaultCost = intval($account['hotelChargeOnNationalHoliday']);
								
							}
							
						}
						
						$scheduleList[$key] = array(
							"accountKey" => $accountKey, 
							"unixTime" => $unixTime,
							"year" => intval($date['year']), 
							"month" => intval($date['month']), 
							"day" => $date['day'], 
							"weekKey" => $week,
							"hour" => 0,
							"min" => 0,
							"title" => "",
							"stop" => "false",
							"holiday" => "false",
							"existence" => 0,
							"waitingRemainder" => 0,
							"uploadDate" => 0,
							"publishingDate" => 0,
							"publishingDateObjects" => null,
							"cost" => $defaultCost,
							"capacity" => $account['numberOfRoomsAvailable'],
							"remainder" => $account['numberOfRoomsAvailable'],
						);
						
					} else {
						
						$row->publishingDateObjects = null;
						if (intval($row->publishingDate) > 0) {
							
							$publishingdate = $row->publishingDate;
							
							$row->publishingDate = date('YmdHi', $publishingdate);
							$row->publishingDateObjects = array(
								'key' => date('YmdHi', $publishingdate),
								'date' => $this->dateFormat($dateFormat, $positionOfWeek, $publishingdate, '', true, true, 'text'),
								'month' => date('n', $publishingdate),
								'day' => date('j', $publishingdate),
								'year' => date('Y', $publishingdate),
								'hour' => date('H', $publishingdate),
								'min' => date('i', $publishingdate),
								'week' => date('w', $publishingdate),
							);
							
						}
						
						
						$row->existence = 1;
						$scheduleList[$key] = $row;
						
					}
					
				}
				
				date_default_timezone_set($original_timezone);
				return $scheduleList;
				
			}
			
			die();
			
        }
        
        public function getPublishedTimeSlots(){
        	
        	$accountKey = 1;
            if (isset($_POST['accountKey'])) {
                
                $accountKey = $_POST['accountKey'];
                
            }
			
			$dateFormat = intval(get_option($this->prefix . "dateFormat", 0));
			$positionOfWeek = get_option($this->prefix . "positionOfWeek", "before");
			$calendar = array();
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_schedules";
			$sql = $wpdb->prepare(
				"SELECT * FROM " . $table_name . " WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `status` = 'open' ORDER BY weekKey, hour, min ASC;", 
				array(intval($accountKey), intval($_POST['year']), intval($_POST['month']), intval($_POST['day']))
			);
            $rows = $wpdb->get_results($sql, ARRAY_A);
			return $rows;
			
        }
        
        public function getTemplateSchedule($weekKey){
        	
        	$accountKey = 1;
            if (isset($_POST['accountKey'])) {
                
                $accountKey = $_POST['accountKey'];
                
            }
            
            global $wpdb;
            $table_name = $wpdb->prefix."booking_package_template_schedules";
			$sql = $wpdb->prepare(
				"SELECT * FROM ".$table_name." WHERE `accountKey` = %d AND `weekKey` = %d ORDER BY weekKey, hour, min ASC;", 
				array(intval($accountKey), intval($weekKey))
			);
            $rows = $wpdb->get_results($sql, ARRAY_A);
            
            return $rows;
            
        }
        
        public function updateRangeOfSchedule($accountKey = false){
			
			if ($accountKey != false && isset($_POST['json'])) {
				
				global $wpdb;
				$jsonList = array();
				$updateDate = date('U');
				$account = $this->getCalendarAccount($accountKey);
            	$table_name = $wpdb->prefix . "booking_package_schedules";
				#$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
				try {
					
					#$jsonList = json_decode(str_replace("\\", "", $_POST['json']));
					$jsonList = json_decode(stripslashes($_POST['json']));
					foreach ((array) $jsonList as $key => $value) {
						
						$publishingDate = 0;
						if (!empty($value->publishingDate)) {
							
							$publishingDate = strtotime($value->publishingDate);
							
						}
						
						if ($value->existence == 0) {
							
							$sql = $wpdb->prepare(
								"SELECT * FROM ".$table_name." WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `status` = 'open' ORDER BY day ASC;", 
								array(
									intval($accountKey), 
									intval($value->year), 
									intval($value->month), 
									intval($value->day),
								)
							);
							$row = $wpdb->get_row($sql);
							if (is_null($row)) {
								
								$this->insertSchedule(
									$table_name, $accountKey, $value->unixTime, $value->month, $value->day,
									$value->year, $value->weekKey, $value->hour, $value->min, 0, $value->title,
									$value->cost, $value->capacity, $value->stop, $publishingDate, $updateDate
								);
								
							}
							
						} else {
							
							$sql = $wpdb->prepare(
								"SELECT * FROM ".$table_name." WHERE `key` = %d;", 
								array( 
									intval($value->key)
								)
							);
							$row = $wpdb->get_row($sql);
							
							if ($row->capacity != $value->capacity) {
								
								//$value->remainder = $value->capacity - ($row->capacity - $row->remainder);
								/**
								if($row->capacity < $value->capacity){
									
									$value->remainder = $value->remainder + ($value->capacity - $row->capacity);
									
								}else{
									
									$value->remainder = $value->remainder - $value->capacity;
									
								}
								**/
							}
							/**
							$wpdb->update( 
								$table_name,
								array(
									'cost' => intval($value->cost), 
									'capacity' => intval($value->capacity), 
									'remainder' => intval($value->remainder),
									'stop' => sanitize_text_field($value->stop),
									'publishingDate' => intval($publishingDate),
								),
								array('key' => intval($value->key)),
								array('%d', '%d', '%d', '%s', '%d'),
								array('%d')
							);
							**/
							if ($account['type'] === 'day') {
								
								$wpdb->update( 
									$table_name,
									array(
										'cost' => intval($value->cost), 
										'capacity' => intval($value->capacity), 
										'remainder' => intval($value->remainder),
										'stop' => sanitize_text_field($value->stop),
										'publishingDate' => intval($publishingDate),
									),
									array('key' => intval($value->key)),
									array('%d', '%d', '%d', '%s', '%d'),
									array('%d')
								);
								
							} else {
								
								$wpdb->update( 
									$table_name,
									array(
										'cost' => intval($value->cost), 
										'capacity' => intval($value->capacity), 
										'remainder' => intval($value->remainder),
										'stop' => sanitize_text_field($value->stop),
										'publishingDate' => intval($publishingDate),
									),
									array('accountKey' => intval($value->accountKey), 'year' => intval($value->year), 'month' => intval($value->month), 'day' => intval($value->day)),
									array('%d', '%d', '%d', '%s', '%d'),
									array('%d', '%d', '%d', '%d')
								);
								
							}
							
						}
						
					}
					
					
					#$wpdb->query('COMMIT');
					$wpdb->query('UNLOCK TABLES');
					
				} catch (Exception $e) {
					
					#$wpdb->query('ROLLBACK');
					$wpdb->query('UNLOCK TABLES');
					
				}/** finally {
					
					$wpdb->query('UNLOCK TABLES');
					
				}**/
                    
				
            	
            	$_POST['accountKey'] = $accountKey;
            	$_POST['day'] = 1;
            	$response = array();
            	$response['getAccountScheduleData'] = $this->getAccountScheduleData();
            	$response['getRangeOfSchedule'] = $this->getRangeOfSchedule($accountKey);
            	$response['jsonList'] = $jsonList;
            	
            	return $response;
            	
        	}
        	
        	die();
        	
        }
        
        public function updateAccountTemplateSchedule() {
        	
        	$accountKey = 1;
            if (isset($_POST['accountKey'])) {
                
                $accountKey = $_POST['accountKey'];
                
            }
            
            global $wpdb;
            $array = array('completeFlag' => 'updateAccountTemplateSchedule');
			$sqlList = array();
			$valueList = array();
			$updateTime = date('U');
			
			$continues = array();
			$schedules = array();
			$scheduleRead = array();
			$i = 0;
            for ($i = 0; $i < $_POST['timeCount']; $i++) {
				
				#$schedule = json_decode(str_replace("\\", "", $_POST['schedule' . $i]), true);
				$schedule = json_decode(stripslashes($_POST['schedule' . $i]), true);
				$deadlineTime = 0;
				if (isset($schedule['deadlineTime'])) {
					
					$deadlineTime = intval($schedule['deadlineTime']);
					
				}
				
				#$unixTime = mktime(intval($schedule['hour']), intval($schedule['min']), 0, intval($_POST['month']), intval($_POST['day0']), intval($_POST['year']));
				
				$table_name = $wpdb->prefix . "booking_package_template_schedules";
				/**
				$valueArray = array($accountKey, intval($schedule['hour']), intval($schedule['min']), intval($_POST['weekKey']));
				$sql = $wpdb->prepare(
					"SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `hour` = %d AND `min` = %d AND `weekKey` = %d;", 
					$valueArray
				);
				**/
				$row = null;
				if (isset($schedule['scheduleKey'])) {
					
					$sql = $wpdb->prepare(
						"SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `key` = %d;", 
						array($accountKey, intval($schedule['scheduleKey']))
					);
					$row = $wpdb->get_row($sql, ARRAY_A);
					
				}
				
				if (is_array($row)) {
					
					if ($schedule['delete'] == 'true') {
						
						array_push($sqlList, "DELETE FROM `".$table_name."` WHERE `key` = %d;");
						array_push($valueList, array(intval($row['key'])));
						
					} else {
						
						if ($schedule['delete'] == 'false') {
							
							$sql = "UPDATE ".$table_name." SET `hour` = %d, `min` = %d, `title` = %s, `cost` = %d, `capacity` = %d, `stop` = %s, `deadlineTime` = %d WHERE `key` = %d;";
							$value = array(	
								intval($schedule['hour']), 
								intval($schedule['min']), 
								sanitize_text_field($schedule['title']), 
								intval($schedule['cost']), 
								intval($schedule['capacity']), 
								sanitize_text_field($schedule['stop']), 
								intval($deadlineTime), 
								intval($row['key'])
							);
							
						} else {
							
							$sql = "DELETE FROM ".$table_name." WHERE `key` = %d;";
							$value = array(	
								intval($row['key'])
							);
							
						}
						
						
						array_push($sqlList, $sql);
						array_push($valueList, $value);
						
					}
					
				} else {
					
					if ($schedule['delete'] == 'true' || isset($schedules[sprintf('%02d', intval($schedule['hour'])) . sprintf('%02d', intval($schedule['min']))])) {
						
						array_push($continues, $schedule);
						continue;
						
					}
					
					$sql = "INSERT INTO ".$table_name." (`accountKey`, `weekKey` ,`hour`, `min`, `title`, `cost`, `capacity`, `stop`, `holiday`, `uploadDate`, `deadlineTime`) VALUES (%d, %d, %d, %d, %s, %d, %d, %s, %s, %d, %d);";
					$value = array(
						intval($accountKey), 
						intval($_POST['weekKey']), 
						intval($schedule['hour']), 
						intval($schedule['min']), 
						sanitize_text_field($schedule['title']), 
						intval($schedule['cost']), 
						intval($schedule['capacity']), 
						sanitize_text_field($schedule['stop']), 
						'false', 
						$updateTime,
						intval($deadlineTime), 
					);
					array_push($sqlList, $sql);
					array_push($valueList, $value);
					
				}
				
				#$schedules[intval($schedule['hour']) . intval($schedule['min'])] = $schedule;
				$schedules[sprintf('%02d', intval($schedule['hour'])) . sprintf('%02d', intval($schedule['min']))] = $schedule;
				
			}
			
			$array['sql'] = $sqlList;
			$array['value'] = $valueList;
			
			for ($i = 0; $i < count($sqlList); $i++) {
				
				$sql = $wpdb->prepare($sqlList[$i], $valueList[$i]);
				$wpdb->query($sql);
				
			}
			
			$year = date('Y');
			$month = date('m');
			$day = date('d');
			#return array('sql' => $sqlList, 'values' => $valueList, 'continues' => $continues);
			$this->insertAccountSchedule($month, $day, $year, $accountKey);
            
        }
        
        public function insertSchedule($table_name, $accountKey, $unixTime, $month, $day, $year, $week, $hour, $min, $deadlineTime, $title, $cost, $capacity, $stop, $publishingDate, $uploadDate){
        	
        	global $wpdb;
        	$wpdb->insert(
    			$table_name, 
    			array(
    				'accountKey' => intval($accountKey), 
    				'unixTime' => intval($unixTime), 
    				'year' => intval($year), 
    				'month' => intval($month), 
    				'day' => intval($day), 
    				'weekKey' => intval($week), 
    				'hour' => intval($hour), 
    				'min' => intval($min), 
    				'title' => sanitize_text_field($title), 
    				'cost' => intval($cost), 
    				'capacity' => intval($capacity), 
    				'remainder' => intval($capacity), 
    				'stop' => sanitize_text_field($stop), 
    				'holiday' => 'false', 
    				'uploadDate' => intval($uploadDate),
    				'deadlineTime' => intval($deadlineTime),
    				'publishingDate' => intval($publishingDate),
    			), 
    			array('%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%d')
    		);
        	
        	
        }
        
        public function updateHotelCharge($account){
        	
        	global $wpdb;
        	
			if (
				isset($account['hotelChargeOnSunday']) === true &&
				isset($account['hotelChargeOnMonday']) === true &&
				isset($account['hotelChargeOnTuesday']) === true &&
				isset($account['hotelChargeOnWednesday']) === true &&
				isset($account['hotelChargeOnThursday']) === true &&
				isset($account['hotelChargeOnFriday']) === true &&
				isset($account['hotelChargeOnSaturday']) === true &&
				isset($account['hotelChargeOnDayBeforeNationalHoliday']) === true && 
				isset($account['hotelChargeOnNationalHoliday']) === true &&
				intval($account['hotelChargeOnSunday']) == 0 &&
				intval($account['hotelChargeOnMonday']) == 0 &&
				intval($account['hotelChargeOnTuesday']) == 0 &&
				intval($account['hotelChargeOnWednesday']) == 0 &&
				intval($account['hotelChargeOnThursday']) == 0 &&
				intval($account['hotelChargeOnFriday']) == 0 &&
				intval($account['hotelChargeOnSaturday']) == 0 &&
				intval($account['hotelChargeOnDayBeforeNationalHoliday']) == 0 && 
				intval($account['hotelChargeOnNationalHoliday']) == 0
			) {
				
				$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
				try {
					
					$wpdb->query("START TRANSACTION");
					#$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
					$bool = $wpdb->update(
						$table_name,
						array(
							'hotelChargeOnSunday' => intval($account['cost']),
							'hotelChargeOnMonday' => intval($account['cost']),
							'hotelChargeOnTuesday' => intval($account['cost']),
							'hotelChargeOnWednesday' => intval($account['cost']),
							'hotelChargeOnThursday' => intval($account['cost']),
							'hotelChargeOnFriday' => intval($account['cost']),
							'hotelChargeOnSaturday' => intval($account['cost']),
							'hotelChargeOnDayBeforeNationalHoliday' => 0,
							'hotelChargeOnNationalHoliday' => 0,
						),
						array('key' => intval($account['key'])),
						array(
							'%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', 
						),
						array('%d')
					);
					
					$wpdb->query('COMMIT');
					#$wpdb->query('UNLOCK TABLES');
					
				} catch (Exception $e) {
					
					$wpdb->query('ROLLBACK');
					#$wpdb->query('UNLOCK TABLES');
					
				}/** finally {
					
					$wpdb->query('UNLOCK TABLES');
					
				}**/
				
				$account['hotelChargeOnSunday'] = intval($account['cost']);
				$account['hotelChargeOnMonday'] = intval($account['cost']);
				$account['hotelChargeOnTuesday'] = intval($account['cost']);
				$account['hotelChargeOnWednesday'] = intval($account['cost']);
				$account['hotelChargeOnThursday'] = intval($account['cost']);
				$account['hotelChargeOnFriday'] = intval($account['cost']);
				$account['hotelChargeOnSaturday'] = intval($account['cost']);
				$account['hotelChargeOnDayBeforeNationalHoliday'] = 0;
				$account['hotelChargeOnNationalHoliday'] = 0;
				
			} else {
				
				//var_dump($account);
				
			}
			
			return $account;

        }
        
        public function insertAccountSchedule($month, $day, $year, $accountKey = false) {
			
			if ($accountKey === false) {
				
				return false;
				
			}
			
			global $wpdb;
			$uploadDate = date('U');
			$const_unixTime = date('U', mktime(0, 0, 0, $month, $day, $year));
			$maxAccountScheduleDay = intval(get_option($this->prefix.'maxAccountScheduleDay', 7));
			
			/** Get Holidays **/
			$nationalHolidays = array();
			$table_name = $wpdb->prefix . 'booking_package_regular_holidays';
			$sql = $wpdb->prepare(
				"SELECT `month`, `day`, `year`, `unixTime` FROM `".$table_name."` WHERE `accountKey` = 'national' AND `status` = 1 AND `unixTime` >= %d;", 
				array(intval($const_unixTime))
			);
			$rows = $wpdb->get_results($sql, ARRAY_A);
			foreach ((array) $rows as $row) {
				
				$nationalHolidays[$row['year'] . sprintf('%02d', $row['month']) . sprintf('%02d', $row['day'])] = $row;
				
			}
			/** Get Holidays **/
			
			$row = $this->getCalendarAccount($accountKey);
			if ($row === false) {
				
				return false;
				
			}
			
			$rows = array(intval($row['key']) => $row);
			
			#$wpdb->query("START TRANSACTION");
			$wpdb->query("LOCK TABLES `" . $wpdb->prefix . "booking_package_schedules" . "` WRITE, `" . $wpdb->prefix . "booking_package_template_schedules" . "` WRITE, `" . $wpdb->prefix . "booking_package_calendar_accounts" . "` WRITE");
			try {
				
				foreach ((array) $rows as $row) {
					
					date_default_timezone_set($row['timezone']);
					$timeZone = $row['timezone'];
					$maxAccountScheduleDay = intval($row['maxAccountScheduleDay']);
					$accountKey = $row['key'];
					$accountType = $row['type'];
					if ($accountType == 'hotel') {
						
						$row = $this->updateHotelCharge($row);
						
					}
					
					$calendarAccount = $row;
					$unixTime = $const_unixTime;
					$hotelCharges = array(
						$calendarAccount['hotelChargeOnSunday'], 
						$calendarAccount['hotelChargeOnMonday'], 
						$calendarAccount['hotelChargeOnTuesday'], 
						$calendarAccount['hotelChargeOnWednesday'], 
						$calendarAccount['hotelChargeOnThursday'], 
						$calendarAccount['hotelChargeOnFriday'], 
						$calendarAccount['hotelChargeOnSaturday'], 
					);
					
					$addedSchedules = (function($wpdb, $calendarAccount, $accountKey, $unixTime) {
						
						$addedSchedules = array();
						$table_name = $wpdb->prefix . "booking_package_schedules";
						if ($calendarAccount['type'] === 'day') {
							
							$sql = $wpdb->prepare(
								"SELECT `year`, `month`, `day`, `accountKey` FROM `" . $table_name . "` GROUP BY `year`, `month`, `day`, `accountKey`, `status` HAVING `accountKey` = %d AND `year` >= %d AND (`status` = 'open' OR `status` = 'deleted');", 
								array(intval($accountKey), intval( date('Y', $unixTime) ))
							);
							
						} else {
							
							$sql = $wpdb->prepare(
								"SELECT `year`, `month`, `day`, `accountKey`, `stop` FROM `" . $table_name . "` WHERE `accountKey` = %d AND `year` >= %d AND (`status` = 'open' OR `status` = 'deleted') ORDER BY `unixTime` ASC;", 
								array(intval($accountKey), intval( date('Y', $unixTime) ))
							);
							
						}
						
						$schedules = $wpdb->get_results($sql, ARRAY_A);
						foreach ($schedules as $schedule) {
							
							$key = $schedule['year'] . sprintf('%02d', $schedule['month']) . sprintf('%02d', $schedule['day']);
							$addedSchedules[$key] = $schedule;
							
						}
						
						#var_dump($sql);
						return $addedSchedules;
						
					})($wpdb, $calendarAccount, $accountKey, $unixTime);
					
					for ($i = 0; $i < $maxAccountScheduleDay; $i++) {
						
						$year = date('Y', $unixTime);
						$month = date('m', $unixTime);
						$day = date('d', $unixTime);
						$week = date('w', $unixTime);
						
						$now = new DateTime("@$unixTime");
						$now->setTimezone(new DateTimeZone($timeZone));
						$now->modify('+1 day');
						$dayBeforeUnixTime = $now->getTimestamp();
						$unixTime = $now->getTimestamp();
						
						#$dayBeforeUnixTime = $unixTime + (1440 * 60);
						$dayBeforeNationalHolidayKey = date('Y', $dayBeforeUnixTime) . date('m', $dayBeforeUnixTime) . date('d', $dayBeforeUnixTime);
						$nationalHolidayKey = $year . sprintf('%02d', $month) . sprintf('%02d', $day);
						#$unixTime += 1440 * 60;
						$table_name = $wpdb->prefix . "booking_package_schedules";
						
						$hasSchedules = (function($year, $month, $day, $addedSchedules) {
							
							$key = $year . sprintf('%02d', $month) . sprintf('%02d', $day);
							if (array_key_exists($key, $addedSchedules) === false) {
								
								return false;
								
							}
							
							return true;
							
						})($year, $month, $day, $addedSchedules);
						
						if ($hasSchedules === false) {
						//if (is_null($row)) {
							
							if ($calendarAccount['type'] == 'day') {
								
								$table_name = $wpdb->prefix . "booking_package_template_schedules";
								$sql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `weekKey` = %d ORDER BY `weekKey`, `hour`, `min` ASC;";
								$template_rows = $wpdb->get_results($wpdb->prepare($sql, array(intval($accountKey), intval($week))), ARRAY_A);
								foreach ((array) $template_rows as $template_row) {
									
									$time = date('U', mktime($template_row['hour'], $template_row['min'], 0, $month, $day, $year));
									$table_name = $wpdb->prefix . "booking_package_schedules";
									
									$this->insertSchedule(
										$table_name, $accountKey, $time, $month, $day, $year, $week, 
										$template_row['hour'], $template_row['min'], $template_row['deadlineTime'], $template_row['title'],
										$template_row['cost'], $template_row['capacity'], $template_row['stop'], 0, 
										$uploadDate
									);
									
								}
							
							} else {
								
								$cost = $calendarAccount['cost'];
								$hotelCharges = array(
									$calendarAccount['hotelChargeOnSunday'], 
									$calendarAccount['hotelChargeOnMonday'], 
									$calendarAccount['hotelChargeOnTuesday'], 
									$calendarAccount['hotelChargeOnWednesday'], 
									$calendarAccount['hotelChargeOnThursday'], 
									$calendarAccount['hotelChargeOnFriday'], 
									$calendarAccount['hotelChargeOnSaturday'], 
								);
								
								$cost = $hotelCharges[intval($week)];
								if (isset($nationalHolidays[intval($nationalHolidayKey)]) && intval($calendarAccount['hotelChargeOnNationalHoliday']) > 0) {
									
									$cost = $calendarAccount['hotelChargeOnNationalHoliday'];
									
								} else if (isset($nationalHolidays[intval($dayBeforeNationalHolidayKey)]) && intval($calendarAccount['hotelChargeOnDayBeforeNationalHoliday']) > 0) {
									
									$cost = $calendarAccount['hotelChargeOnDayBeforeNationalHoliday'];
									
								}
								
								$capacity = $calendarAccount['numberOfRoomsAvailable'];
								$time = date('U', mktime(0, 0, 0, $month, $day, $year));
								$table_name = $wpdb->prefix . "booking_package_schedules";
								
								$wpdb->insert(
									$table_name, 
									array(
										'accountKey' => intval($accountKey), 
										'unixTime' => intval($time), 
										'year' => intval($year), 
										'month' => intval($month), 
										'day' => intval($day), 
										'weekKey' => intval($week), 
										'hour' => 0, 
										'min' => 0, 
										'title' => '', 
										'cost' => intval($cost), 
										'capacity' => intval($capacity), 
										'remainder' => intval($capacity), 
										'stop' => 'false', 
										'holiday' => 'false', 
										'uploadDate' => $uploadDate
									), 
									array(
										'%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%d', 
										'%d', '%d', '%s', '%s', '%d'
									)
								);
								
							}
							
						} else {
							
							if ($calendarAccount['type'] === 'hotel' && intval($calendarAccount['autoPublish']) === 1) {
									
								$targetDayKey = $year . sprintf('%02d', $month) . sprintf('%02d', $day);
								if (isset($addedSchedules[$targetDayKey]) && isset($addedSchedules[$targetDayKey]['stop']) && $addedSchedules[$targetDayKey]['stop'] === 'auto_publish') {
									
									$table_name = $wpdb->prefix . "booking_package_schedules";
									$wpdb->update(
										$table_name,
										array(
											'stop' => 'false',
										),
										array(
											'accountKey' => intval($accountKey),
											'year'       => intval($year),
											'month'      => intval($month),
											'day'        => intval($day),
										),
										array('%s'),
										array('%d', '%d', '%d', '%d')
									);
									
								}
								
							}
							
						}
						
					}
					
				}
				
				if (intval($calendarAccount['autoPublish']) === 1) {
					
					$unixTime = date('U', mktime(date('H'), 0, 0, date('m'), date('d'), date('Y')));
					$table_name = $wpdb->prefix . "booking_package_schedules";
					$sql = $wpdb->prepare(
						"UPDATE " . $table_name . " SET `publishingDate` = 0 WHERE (`publishingDate` > 0 AND `publishingDate` <= %d) AND `accountKey` = %d", 
						array(intval($unixTime), intval($accountKey))
					);
					$wpdb->query($sql);
					
				}
				
				#$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				#$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			
			
			
		}
		
		public function addAccountSchedule() {
			
			$accountKey = 1;
            if (isset($_POST['accountKey'])) {
                
                $accountKey = $_POST['accountKey'];
                
            }
            
            $publishingDate = 0;
            if (isset($_POST['publishingDate']) === true) {
                
                $publishingDate = strtotime($_POST['publishingDate']);
                
            }
			
			global $wpdb;
			$multipleDays = explode(',', $_POST['multipleDays']);
			for ($i = 0; $i < count($multipleDays); $i++) {
				
				$year = substr($multipleDays[$i], 0, 4);
				$month = substr($multipleDays[$i], 4, 2);
				$day = substr($multipleDays[$i], 6, 2);
				$addedSchedules = (function($year, $month, $day, $publishingDate, $accountKey) {
					
					global $wpdb;
					$table_name = $wpdb->prefix . "booking_package_schedules";
					
					try {
						
						$wpdb->query("START TRANSACTION");
						$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
						for ($i = 0; $i < $_POST['timeCount']; $i++) {
							
							$schedule = json_decode(stripslashes($_POST['schedule' . $i]), true);
							$unixTime = intval(date('U', mktime($schedule['hour'], $schedule['min'], 0, $month, $day, $year)));
							$weekKey = intval(date('w', mktime($schedule['hour'], $schedule['min'], 0, $month, $day, $year)));
							
							if ($schedule['delete'] === 'true') {
								
								continue;
								
							}
							
							$sql = $wpdb->prepare(
								"SELECT * FROM `" . $table_name . "` WHERE `accountKey` = %d AND `unixTime` = %d AND `status` = 'open';", 
								array(
									intval($accountKey),
									intval($unixTime)
								)
							);
							$row = $wpdb->get_row($sql, ARRAY_A);
							
							if (is_null($row)) {
								
								$sql = $wpdb->prepare(
									"INSERT INTO `" . $table_name . "` (`accountKey`,`unixTime`,`year`,`month`,`day`, `weekKey`, `hour`,`min`,`title`,`capacity`,`remainder`,`stop`,`holiday`,`cost`,`deadlineTime`, `publishingDate`) VALUES (%d, %d, %d, %d, %d, %d, %d, %d, %s, %d, %d, %s, %s, %d, %d, %d);", 
									array(
										intval($accountKey),
										$unixTime,
										intval($year),
										intval($month),
										intval($day),
										intval($weekKey),
										intval($schedule['hour']),
										intval($schedule['min']),
										sanitize_text_field($schedule['title']),
										intval($schedule['capacity']),
										intval($schedule['remainder']),
										sanitize_text_field($schedule['stop']),
										"false",
										intval(0),
										intval($schedule['deadlineTime']),
										intval($publishingDate),
									)
								);
								$wpdb->query($sql);
								
							}
							
						}
						
						$wpdb->query('COMMIT');
						$wpdb->query('UNLOCK TABLES');
						return true;
						
					} catch (Exception $e) {
						
						#$wpdb->query('ROLLBACK');
						$wpdb->query('UNLOCK TABLES');
						return false;
						
					}/** finally {
						
						$wpdb->query('UNLOCK TABLES');
						
					}**/
					
				})($year, $month, $day, $publishingDate, $accountKey);
				
			}
				
		}
		
		public function updateAccountSchedule(){
				
				$accountKey = 1;
	            if (isset($_POST['accountKey'])) {
	                
	                $accountKey = $_POST['accountKey'];
	                
	            }
				
				global $wpdb;
				$sql = '';
				
				$updatePublishingDate = false;
				$publishingDate = 0;
				if (isset($_POST['publishingDate']) === true && $_POST['publishingDate'] !== '') {
					
					$updatePublishingDate = true;
					if ($_POST['publishingDate'] === '0' || intval($_POST['publishingDate']) === 0) {
						
						$publishingDate = 0;
						
					} else {
						
						$publishingDate = strtotime($_POST['publishingDate']);
						
					}
					
				}
				
				$array = array();
				$value_array = array();
				$schedules = array();
				
				#$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $wpdb->prefix . "booking_package_schedules" . "` WRITE, `" . $wpdb->prefix . "booking_package_booked_customers" . "` WRITE, `" . $wpdb->prefix . "booking_package_calendar_accounts" . "` READ");
				try {
					
					for ($i = 0; $i < $_POST['timeCount']; $i++) {
						
						$updateBool = false;
						$sql = null;
						$updateArray = array();
						$schedule = json_decode(stripslashes($_POST['schedule' . $i]), true);
						$unixTime = intval(date('U', mktime($schedule['hour'], $schedule['min'], 0, $_POST['month'], $_POST['day'], $_POST['year'])));
						$weekKey = intval(date('w', mktime($schedule['hour'], $schedule['min'], 0, $_POST['month'], $_POST['day'], $_POST['year'])));
						
						$deadlineTime = 0;
						if (isset($schedule['deadlineTime'])) {
							
							$deadlineTime = intval($schedule['deadlineTime']);
							
						}
						
						if (isset($schedule['key'])) {
							
							$table_name = $wpdb->prefix . "booking_package_schedules";
							$sql = "SELECT * FROM `".$table_name."` WHERE `key` = %d AND `status` = 'open';";
							$row = $wpdb->get_row(
								$wpdb->prepare($sql, array(intval($schedule['key']))), 
								ARRAY_A
							);
							
							if (!is_null($row)) {
								
								$updateBool = true;
								if ($schedule['delete'] == 'true') {
									
									$sql = "UPDATE `".$table_name."` SET `status` = %s WHERE `capacity` = `remainder` AND `key` = %d;";
									$updateArray = array('deleted', intval($schedule['key']));
									
								} else {
									
									$capacity = intval($schedule['capacity']);
									$remainder = intval($schedule['remainder']);
									
									if ($remainder > $capacity) {
										
										$remainder = $capacity;
										
									}
									
									$originalUnixTime = intval($row['unixTime']);
									$originalHour = intval($row['hour']);
									$originalMin = intval($row['min']);
									$unixTime = $originalUnixTime;
									
									if ($updatePublishingDate === true) {
										
										$sql = "UPDATE `".$table_name."` SET `unixTime` = %d, `year` = %d, `month` = %d, `day` = %d, ";
										$sql .= "`hour` = %d, `min` = %d, `title` = %s, `capacity` = %d, `remainder` = %d, `stop` = %s, `cost` = %d, `deadlineTime` = %d, `publishingDate` = %d ";
										$sql .= "WHERE `key` = %d;";
										$updateArray = array(
											$originalUnixTime,
											intval($_POST['year']),
											intval($_POST['month']),
											intval($_POST['day']),
											$originalHour,
											$originalMin,
											sanitize_text_field($schedule['title']),
											$capacity,
											$remainder,
											sanitize_text_field($schedule['stop']),
											intval(0),
											intval($deadlineTime),
											intval($publishingDate),
											intval($schedule['key'])
										);
										
									} else {
										
										$sql = "UPDATE `".$table_name."` SET `unixTime` = %d, `year` = %d, `month` = %d, `day` = %d, ";
										$sql .= "`hour` = %d, `min` = %d, `title` = %s, `capacity` = %d, `remainder` = %d, `stop` = %s, `cost` = %d, `deadlineTime` = %d ";
										$sql .= "WHERE `key` = %d;";
										$updateArray = array(
											$originalUnixTime,
											intval($_POST['year']),
											intval($_POST['month']),
											intval($_POST['day']),
											$originalHour,
											$originalMin,
											sanitize_text_field($schedule['title']),
											$capacity,
											$remainder,
											sanitize_text_field($schedule['stop']),
											intval(0),
											intval($deadlineTime),
											intval($schedule['key'])
										);
										
									}
									
								}
								
							}
								
						} else {
							
							$remainder = intval($schedule['capacity']);
							$reserveRemainder = 0;
							
							$accountKeys = array(intval($accountKey));
							$sharingAccounts = $this->getCalendarAccountsWithHavingSchedulesSharing($accountKey);
							foreach ((array) $sharingAccounts as $sharingAcc) {
								
								$accountKeys[] = intval($sharingAcc['key']);
								
							}
							$accountPlaceholders = implode(',', array_fill(0, count($accountKeys), '%d'));
							
							$dayStartUnix = mktime(0, 0, 0, intval($_POST['month']), intval($_POST['day']), intval($_POST['year'])) - (24 * 3600);
							$dayEndUnix = mktime(23, 59, 59, intval($_POST['month']), intval($_POST['day']), intval($_POST['year']));
							
							$table_booked = $wpdb->prefix . "booking_package_booked_customers";
							$query_params = array_merge($accountKeys, array($dayStartUnix, $dayEndUnix));
							$search_sql = "SELECT `scheduleUnixTime`, `courseTime`, `options`, `maintenanceTime`, `preparation`, `applicantCount` FROM `{$table_booked}` WHERE `accountKey` IN ({$accountPlaceholders}) AND (`scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d) AND `status` != 'canceled';";
							$booked_rows = $wpdb->get_results($wpdb->prepare($search_sql, $query_params), ARRAY_A);
							
							foreach ((array) $booked_rows as $bRow) {
								$bkStart = intval($bRow['scheduleUnixTime']);
								
								$bkDuration = intval($bRow['courseTime']);
								if ($bkDuration <= 0 && !empty($bRow['options'])) {
									
									$bkServices = json_decode($bRow['options'], true);
									if (is_array($bkServices)) {
										
										foreach ($bkServices as $bkSvc) {
											
											$bkDuration += isset($bkSvc['time']) ? intval($bkSvc['time']) : 0;
											if (isset($bkSvc['options']) && is_array($bkSvc['options'])) {
												
												foreach ($bkSvc['options'] as $bkOpt) {
													
													if (isset($bkOpt['selected']) && intval($bkOpt['selected']) === 1) {
														
														$bkDuration += isset($bkOpt['time']) ? intval($bkOpt['time']) : 0;
														
													}
													
												}
												
											}
											
										}
										
									}
									
								}
								
								$bkMaintenance = intval($bRow['maintenanceTime']);
								$bkPreparation = 0;
								if (!empty($bRow['preparation'])) {
									$prep = json_decode($bRow['preparation'], true);
									if (isset($prep['time'])) {
										$bkPreparation = intval($prep['time']);
									}
								}
								
								$bkEnd = $bkStart + (($bkDuration + $bkMaintenance + $bkPreparation) * 60);
								if ($unixTime >= $bkStart && $unixTime < $bkEnd) {
									$appCount = (isset($bRow['applicantCount']) && intval($bRow['applicantCount']) > 0) ? intval($bRow['applicantCount']) : 1;
									$remainder -= $appCount;
									$reserveRemainder++;
								}
							}
							
							if ($remainder < 0) {
								
								$updateBool = false;
								
							} else {
								
								$updateBool = true;
								
							}
							
							if ($updateBool == true) {
								
								if ($schedule['delete'] == 'true') {
									
									continue;
									
								}
								
								$targetPublishingDate = ($updatePublishingDate === true) ? intval($publishingDate) : 0;
								if ($updatePublishingDate === false) {
									$existSlot = $wpdb->get_row($wpdb->prepare("SELECT `publishingDate` FROM `".$wpdb->prefix."booking_package_schedules` WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `status` = 'open' LIMIT 1;", array(intval($accountKey), intval($_POST['year']), intval($_POST['month']), intval($_POST['day']))), ARRAY_A);
									if (!empty($existSlot)) {
										$targetPublishingDate = intval($existSlot['publishingDate']);
									}
								}
								
								$table_name = $wpdb->prefix . "booking_package_schedules";
								$sql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `unixTime` = %d AND `status` = 'open';";
								$row = $wpdb->get_row($wpdb->prepare($sql, array(intval($accountKey), $unixTime)), ARRAY_A);
								if (is_null($row)) {
									
									$sql = "INSERT INTO `".$table_name."` (`accountKey`,`unixTime`,`year`,`month`,`day`, `weekKey`, `hour`,`min`,`title`,`capacity`,`remainder`,`stop`,`holiday`,`cost`,`deadlineTime`, `publishingDate`) ";
									$sql .= "VALUES (%d, %d, %d, %d, %d, %d, %d, %d, %s, %d, %d, %s, %s, %d, %d, %d);";
									$updateArray = array(
										intval($accountKey),
										$unixTime,
										intval($_POST['year']),
										intval($_POST['month']),
										intval($_POST['day']),
										intval($weekKey),
										intval($schedule['hour']),
										intval($schedule['min']),
										sanitize_text_field($schedule['title']),
										intval($schedule['capacity']),
										intval($remainder),
										sanitize_text_field($schedule['stop']),
										"false",
										intval(0),
										intval($deadlineTime),
										intval($targetPublishingDate),
									);
									
								} else {
									
									$updateBool = false;
									
								}
								
							}
							
						}
						
						if ($updateBool == true && !isset($schedules[$unixTime])) {
							
							array_push($array, $sql);
							array_push($value_array, $updateArray);
							
						}
						
						$schedules[$unixTime] = $schedule;
						
					}
					
					for ($i = 0; $i < count($array); $i++) {
							
						$sql = $wpdb->prepare($array[$i], $value_array[$i]);
						$wpdb->query($sql);
						
					}
					
					#$wpdb->query('COMMIT');
					$wpdb->query('UNLOCK TABLES');
					
				} catch (Exception $e) {
					
					#$wpdb->query('ROLLBACK');
					$wpdb->query('UNLOCK TABLES');
					
				}
				
			}
		
		public function deletePerfectPublicSchedule(){
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_schedules";
			$sql = $wpdb->prepare(
				"DELETE FROM `".$table_name."` WHERE `year` = %d AND `month` = %d AND `day` = %d AND `accountKey` = %d AND `status` = 'deleted';", 
				array(
					intval($_POST['year']),
					intval($_POST['month']),
					intval($_POST['day']),
					intval($_POST['accountKey']),
				)
			);
			$wpdb->query($sql);
			return $sql;
			
		}
		
		public function deleteOldDaysInSchedules(){
    		
    		global $wpdb;
            $unixTime = date('U') - (14 * 24 * 3600);
            $unixTime = date('U', mktime(0, 0, 0, date('m', $unixTime), date('d', $unixTime), date('Y', $unixTime)));
            
            $table_name = $wpdb->prefix . "booking_package_schedules";
            $sql = $wpdb->prepare("DELETE FROM `".$table_name."` WHERE `unixTime` < %d;", array($unixTime));
            $wpdb->query($sql);
            return $sql;
    		
    	}
    	
    	public function deletePublishedSchedules($accountKey = 1, $type = 'day') {
    		
    		$response = array("status" => "error", "request" => $_POST);
    		if (isset($_POST['deletePublishedSchedules_from_month']) && isset($_POST['deletePublishedSchedules_from_day']) && isset($_POST['deletePublishedSchedules_from_year'])) {
				
				if (
					checkdate($_POST['deletePublishedSchedules_from_month'], $_POST['deletePublishedSchedules_from_day'], $_POST['deletePublishedSchedules_from_year']) === false || 
					checkdate($_POST['deletePublishedSchedules_to_month'], $_POST['deletePublishedSchedules_to_day'], $_POST['deletePublishedSchedules_to_year']) === false
				) {
					
					return $response;
					
				}
				
				$unixTime_from = date('U', mktime(0, 0, 0, $_POST['deletePublishedSchedules_from_month'], $_POST['deletePublishedSchedules_from_day'], $_POST['deletePublishedSchedules_from_year']));
				$unixTime_to = date('U', mktime(23, 59, 59, $_POST['deletePublishedSchedules_to_month'], $_POST['deletePublishedSchedules_to_day'], $_POST['deletePublishedSchedules_to_year']));
				global $wpdb;
				$accountKeys = array($accountKey);
				$calendarAccounts = $this->getCalendarAccountsWithHavingSchedulesSharing($accountKey);
				foreach ($calendarAccounts as $key => $value) {
					
					array_push($accountKeys, $value['key']);
					
				}
				
				$customers = array();
				$schedulesSQL = null;
				$customerSQL = array();
				$schedules_table_name = $wpdb->prefix . "booking_package_schedules";
				$customer_table_name = $wpdb->prefix . "booking_package_booked_customers";
				if ($_POST['delete_action'] == 'delete') {
					
					if ($_POST['deletionType'] == 'perfect') {
						
						$schedulesSQL = $wpdb->prepare(
							"DELETE FROM `" . $schedules_table_name . "` WHERE `accountKey` = %d;", 
							array($accountKey)
						);
						
						if ($_POST['period'] == 'period_after') {
							
							$schedulesSQL = $wpdb->prepare(
								"DELETE FROM `" . $schedules_table_name . "` WHERE `accountKey` = %d AND `unixTime` >= %d;", 
								array($accountKey, intval($unixTime_from))
							);
							
						}
						
						if ($_POST['period'] == 'period_within') {
							
							$schedulesSQL = $wpdb->prepare(
								"DELETE FROM `" . $schedules_table_name . "` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` <= %d);", 
								array($accountKey, intval($unixTime_from), intval($unixTime_to))
							);
							
						}
						
					} else if ($_POST['deletionType'] == 'incomplete') {
						
						$schedulesSQL = $wpdb->prepare(
							"UPDATE `" . $schedules_table_name . "` SET `status` = 'deleted' WHERE `accountKey` = %d;", 
							array($accountKey)
						);
						
						if ($_POST['period'] == 'period_after') {
							
							$schedulesSQL = $wpdb->prepare(
								"UPDATE `" . $schedules_table_name . "` SET `status` = 'deleted' WHERE `accountKey` = %d AND `unixTime` >= %d;", 
								array($accountKey, intval($unixTime_from))
							);
							
						}
						
						if ($_POST['period'] == 'period_within') {
							
							$schedulesSQL = $wpdb->prepare(
								"UPDATE `" . $schedules_table_name . "` SET `status` = 'deleted' WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` <= %d);", 
								array($accountKey, intval($unixTime_from), intval($unixTime_to))
							);
							
						}
						
					}
					
					for ($i = 0; $i < count($accountKeys); $i++) {
						
						$SQL = $wpdb->prepare(
							"UPDATE `" . $customer_table_name . "` SET `status`= 'canceled' WHERE `accountKey` = %d;", 
							array($accountKeys[$i])
						);
						
						if ($_POST['period'] == 'period_after') {
							
							$SQL = $wpdb->prepare(
								"UPDATE `" . $customer_table_name . "` SET `status`= 'canceled' WHERE `accountKey` = %d AND `scheduleUnixTime` >= %d;", 
								array($accountKeys[$i], intval($unixTime_from))
							);
							
							if ($type == 'hotel') {
								
								$SQL = $wpdb->prepare(
									"SELECT `key`, `accountKey`, `cancellationToken`, `checkin`, `checkout` FROM `" . $customer_table_name . "` WHERE `status` != 'canceled' AND `accountKey` = %d AND (`checkin` > %d OR `checkout` > %d);", 
									array($accountKeys[$i], intval($unixTime_from), intval($unixTime_from))
								);
								
							}
							
						} else if ($_POST['period'] == 'period_within') {
							
							$SQL = $wpdb->prepare(
								"UPDATE `" . $customer_table_name . "` SET `status`= 'canceled' WHERE `accountKey` = %d AND (`scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d);", 
								array($accountKeys[$i], intval($unixTime_from), intval($unixTime_to))
							);
							
							if ($type == 'hotel') {
								
								$SQL = $wpdb->prepare(
									"SELECT `key`, `accountKey`, `cancellationToken`, `checkin`, `checkout` FROM `" . $customer_table_name . "` WHERE `status` != 'canceled' AND `accountKey` = %d AND (`checkIn` <= %d AND `checkOut` > %d);",
									array($accountKeys[$i], intval($unixTime_to), intval($unixTime_from))
								);
								
							}
							
						}
						
						array_push($customerSQL, $SQL);
						
					}
					
					
					#$wpdb->query("START TRANSACTION");
					$wpdb->query("LOCK TABLES `" . $wpdb->prefix . "booking_package_schedules" . "` WRITE, `" . $wpdb->prefix . "booking_package_booked_customers" . "` WRITE");
					try {
						
						if ($type == 'day') {
							
							$wpdb->query($schedulesSQL);
							#$wpdb->query($customerSQL);
							for ($i = 0; $i < count($customerSQL); $i++) {
								
								$wpdb->query($customerSQL[$i]);
								
							}
							
						} else if ($type == 'hotel') {
							
							$wpdb->query($schedulesSQL);
							for ($i = 0; $i < count($customerSQL); $i++) {
								
								$rows = $wpdb->get_results($customerSQL[$i], ARRAY_A);
								foreach ((array) $rows as $key => $row) {
									
									array_push($customers, $row);
									
								}
								
							}
							
						}
						
						#$wpdb->query('COMMIT');
						$wpdb->query('UNLOCK TABLES');
						
					} catch (Exception $e) {
						
						#$wpdb->query('ROLLBACK');
						$wpdb->query('UNLOCK TABLES');
						
					}/** finally {
						
						$wpdb->query('UNLOCK TABLES');
						
					}**/
					
				} else {
					
					#$wpdb->query("START TRANSACTION");
					$wpdb->query("LOCK TABLES `" . $wpdb->prefix . "booking_package_schedules" . "` WRITE");
					try {
						
						$schedulesSQL = $wpdb->prepare(
							"UPDATE `" . $schedules_table_name . "` SET `stop` = 'true' WHERE `accountKey` = %d;", 
							array($accountKey)
						);
						
						if ($_POST['period'] == 'period_after') {
								
								$schedulesSQL = $wpdb->prepare(
									"UPDATE `" . $schedules_table_name . "` SET `stop` = 'true' WHERE `accountKey` = %d AND `unixTime` >= %d;", 
									array($accountKey, intval($unixTime_from))
								);
								
							}
							
							if ($_POST['period'] == 'period_within') {
								
								$schedulesSQL = $wpdb->prepare(
									"UPDATE `".$schedules_table_name."` SET `stop` = 'true' WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` <= %d);", 
									array($accountKey, intval($unixTime_from), intval($unixTime_to))
								);
								
							}
						
						$wpdb->query($schedulesSQL);
						#$wpdb->query('COMMIT');
						$wpdb->query('UNLOCK TABLES');
						
					} catch (Exception $e) {
						
						#$wpdb->query('ROLLBACK');
						$wpdb->query('UNLOCK TABLES');
						
					}/** finally {
						
						$wpdb->query('UNLOCK TABLES');
						
					}**/
					
				}
				
				for ($i = 0; $i < count($customers); $i++) {
					
					$_POST['sendEmail'] = 0;
					$this->updateStatus($customers[$i]['key'], $customers[$i]['cancellationToken'], 'canceled');
					
				}
				
				$response['schedulesSQL'] = $schedulesSQL;
				$response['customerSQL'] = $customerSQL;
				$response['status'] = 'success';
				
			}
			
			if ($type === 'hotel') {
				
				$this->insertAccountSchedule(date('m'), date('d'), date('Y'), $accountKey);
				
			}
			
			return $response;
			
		}
		
    	public function getReservationUsersData($calendarAccount, $month, $day, $year){
			
			date_default_timezone_set($calendarAccount['timezone']);
			$start = strtotime($year . '-' . $month . '-' . $day . ' 00:00:00');
			$end = strtotime($year . '-' . $month . '-' . $day . ' 23:59:59');
			$response = array();
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$sql = $wpdb->prepare(
				"SELECT `key`,`accountKey`,`status`,`scheduleUnixTime`,`courseName`,`praivateData`,`accommodationDetails`, `cancellationToken` FROM `" . $table_name . "` WHERE `accountKey` = %d AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d ORDER BY `scheduleUnixTime` ASC;", 
				array(intval($calendarAccount['key']), intval($start), intval($end))
			);
			#var_dump($sql);
			$rows = $wpdb->get_results($sql, ARRAY_A);
			foreach ((array) $rows as $row) {
				
				$row['praivateData'] = json_decode($row['praivateData'], true);
				$row['accommodationDetails'] = json_decode($row['accommodationDetails'], true);
				array_push($response, $row);
				
			}
			
			/**
			 * 
			date_default_timezone_set($calendarAccount['timezone']);
			$start = strtotime($year . '-' . $month . '-' . $day . ' 00:00:00');
			$end = strtotime($year . '-' . $month . '-' . $day . ' 23:59:59');
			$response = array();
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$sql = $wpdb->prepare(
				"SELECT `key`,`accountKey`,`status`,`scheduleUnixTime`,`courseName`,`praivateData`,`accommodationDetails`, `cancellationToken` FROM `" . $table_name . "` WHERE `accountKey` = %d AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d ORDER BY `scheduleUnixTime` ASC;", 
				array(intval($calendarAccount), intval($start), intval($end))
			);
			var_dump($sql);
			$rows = $wpdb->get_results($sql, ARRAY_A);
			foreach ((array) $rows as $row) {
				
				if(!isset($response[$row['accountKey']])){
					
					$response[$row['accountKey']] = array();
					
				}
				
				$row['praivateData'] = json_decode($row['praivateData'], true);
				$row['accommodationDetails'] = json_decode($row['accommodationDetails'], true);
				array_push($response[$row['accountKey']], $row);
				
			}
 			*/
			
			return $response;
			
    	}
    	
    	public function getCalendarList($month, $day, $year, $startOfWeek = 0){
    		
    		#$month = 4;
    		$weeks = array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat');
    		$timestamp = date('U');
    		$last_day = date('t', mktime(0, 0, 0, $month, $day, $year));
			#$week_start_num = intval(date('w', mktime(0, 0, 0, $month, 1, $year))) - $startOfWeek;
			#$week_last_num = intval(date('w', mktime(0, 0, 0, $month, $last_day, $year))) - $startOfWeek;
    		$week_start_num = intval(date('w', mktime(0, 0, 0, $month, 1, $year)));
			$week_last_num = intval(date('w', mktime(0, 0, 0, $month, $last_day, $year)));
    		
    		$calendarList = array();
			if(intval($week_start_num) != $startOfWeek){
				
				#$lastUnixTime = date('U', mktime(0, 0, 0, $month, 1, $year)) - 1;
				$lastUnixTime = intval(date('U', mktime(0, 0, 0, $month, 1, $year))) - 60;
				$lastYear = date('Y', $lastUnixTime);
				$lastMonth = date('m', $lastUnixTime);
				$endDay = intval(date('t', $lastUnixTime));
				$startDay = $endDay - intval(date('w', $lastUnixTime)) + $startOfWeek;
				#$startDay = date('j', strtotime("last ".$weeks[$startOfWeek]." of ".date('F', $lastUnixTime)." ".date('Y', $lastUnixTime)));
				for ($i = $endDay; $i > 0; $i--) {
				    
				    if (date('w', mktime(0, 0, 0, date('n', $lastUnixTime), $i, date('Y', $lastUnixTime))) == $startOfWeek) {
				        
				         $startDay = $i;
				         break;
				        
				    }
				    
				}
				
				$key = intval($lastYear.$lastMonth);
				$calendarList[$key] = array(
					'startDay' => $startDay, 
					'lastDay' => $endDay, 
					'startWeek' => intval(date('w', mktime(0, 0, 0, $lastMonth, $startDay, $lastYear))), 
					'lastWeek' => intval(date('w', $lastUnixTime)), 
					'year' => $lastYear, 
					'month' => intval($lastMonth), 
					'day' => $startDay, 
					'timestamp' => $timestamp
				);
				
			}
			
			$calendarList[intval($year.sprintf('%02d', $month))] = array('startDay' => 1, 'lastDay' => $last_day, 'startWeek' => $week_start_num, 'lastWeek' => $week_last_num, 'year' => $year, 'month' => intval($month), 'day' => 1, 'timestamp' => $timestamp);
			
			#if(intval($week_last_num) >= $startOfWeek){
				
				$lastUnixTime = intval(date('U', mktime(23, 60, 0, $month, $last_day, $year)));
				$lastYear = date('Y', $lastUnixTime);
				$lastMonth = date('m', $lastUnixTime);
				$endDay = 7 - intval(date('w', $lastUnixTime)) + $startOfWeek;
				#$endDay = date('j', strtotime("first ".$weeks[$startOfWeek]." of ".date('F', $lastUnixTime)." ".date('Y', $lastUnixTime))) - 1;
				$startOfWeek--;
				if ($startOfWeek < 0) {
					
					$startOfWeek = 6;
					
				}
				
				for ($i = 1; $i <= intval(date('t', $lastUnixTime)); $i++) {
					
					if (date('w', mktime(0, 0, 0, date('n', $lastUnixTime), $i, date('Y', $lastUnixTime))) == $startOfWeek) {
						
						if ($i == 7) {
							
							$endDay = 0;
							
						} else {
							
							$endDay = $i;
							
						}
						
						break;
						
					}
	                
	            }
				
				$startDay = 1;
				$key = intval($lastYear.$lastMonth);
				$calendarList[$key] = array(
					'startDay' => $startDay, 
					'lastDay' => $endDay, 
					'startWeek' => intval(date('w', $lastUnixTime)), 
					'lastWeek' => 6, 
					'year' => $lastYear, 
					'month' => intval($lastMonth), 
					'day' => $startDay, 
					'timestamp' => $timestamp,
				);
				
			#}
			
			return $calendarList;
    		
    	}
		
		public function fixUnixTimeShift($schedule, $timezone) {
			
			global $wpdb;
			date_default_timezone_set($timezone);
			$trueUnixTime = date('U', mktime($schedule['hour'], $schedule['min'], 0, $schedule['month'], $schedule['day'], $schedule['year']));
			if (intval($trueUnixTime) != intval($schedule['unixTime'])) {
				
				#$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $wpdb->prefix . "booking_package_schedules" . "` WRITE, `" . $wpdb->prefix . "booking_package_booked_customers" . "` WRITE");
				try {
					
					$wpdb->update(
						$wpdb->prefix . "booking_package_schedules", 
						array(
							'unixTime' => intval($trueUnixTime),
						),
						array('key' => intval($schedule['key'])),
						array('%d'),
						array('%d')
					);
					
					$wpdb->update(
						$wpdb->prefix . "booking_package_booked_customers", 
						array(
							'scheduleUnixTime' => intval($trueUnixTime),
						),
						array('scheduleKey' => intval($schedule['key'])),
						array('%d'),
						array('%d')
					);
					
					#$wpdb->query('COMMIT');
					$wpdb->query('UNLOCK TABLES');
					$schedule['trueUnixTime'] = $trueUnixTime;
					$schedule['fixedUnixTime'] = true;
					$schedule['unixTime'] = $trueUnixTime;
					return $schedule;
					
				} catch (Exception $e) {
					
					#$wpdb->query('ROLLBACK');
					$wpdb->query('UNLOCK TABLES');
					$error = json_decode($e->getMessage(), true);
					return $error;
					
				}
				/** finally {
					
					$wpdb->query('UNLOCK TABLES');
					
				}
				**/
				
			} else {
				
				return $schedule;
				
			}
			
		}
		
		public function getCalendarAccountsWithHavingSchedulesSharing($accountKey) {
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			$sql = $wpdb->prepare(
				"SELECT `key`, `targetSchedules` FROM `" . $table_name . "` WHERE `targetSchedules` = %d AND `schedulesSharing` = 1;", 
				array(intval($accountKey))
			);
			$rows = $wpdb->get_results($sql, ARRAY_A);
			return $rows;
			
		}
    	
    	public function getReservationData($month, $day, $year, $ical = false, $public = false, $accountKey = null) {
    		
			$resolvedAccountKey = 1;
			$accountCalendarKey = 1;
			if ($accountKey !== null) {
				
				$resolvedAccountKey = intval($accountKey);
				$accountCalendarKey = intval($accountKey);
				
			} else if (isset($_POST['accountKey'])) {
				
				$resolvedAccountKey = $_POST['accountKey'];
				$accountCalendarKey = $_POST['accountKey'];
				
			}
			$accountKey = $resolvedAccountKey;
			
			global $wpdb;
			$account = $this->getCalendarAccount($accountKey);
			if ($account === false) {
				
				return array( 'status' => 'error', 'code' => 'invalid_account_key', 'message' => __('Calendar not found.', 'booking-package') );
				
			}
			
			date_default_timezone_set($account['timezone']);
			if (intval($account['schedulesSharing']) == 1) {
				
				$accountCalendarKey = intval($account['targetSchedules']);
				
			}
			
			$reserveData = array();
			$changeMonth = false;
			
			if ($ical === false) {
				
				if (is_null($month) && is_null($day) !== true && is_null($year)) {
					
					$month = date('m');
					$day = date('d');
					$year = date('Y');
					
				}
				
				if ($month != date('m') || $year != date('Y')) {
					
					$day = 1;
					
				} else {
					
					$day = date('d');
					
				}
				
				if ($public !== false) {
					
					#$unavailableDaysFromToday = get_option($this->prefix."unavailableDaysFromToday", 0) * (1440 * 60);
					$unavailableDaysFromToday = intval($account['unavailableDaysFromToday']) * (1440 * 60);
					$unixTime = date('U') + $unavailableDaysFromToday;
					
					//if(date('U', mktime(0, 0, 0, $month, 1, $year)) < $unixTime){
					if (date('U', mktime(0, 0, 0, date('n'), 1, date('Y'))) < $unixTime) {
						
						$changeMonth = true;
						$startMonth = date('m', $unixTime);
						$startDay = date('d', $unixTime);
						$startYear = date('Y', $unixTime);
						
						if (date('U', mktime(0, 0, 0, $month, 1, $year)) < $unixTime) {
							
							$month = date('m', $unixTime);
							$day = date('d', $unixTime);
							$year = date('Y', $unixTime);
							
						}
						
					}
						
				}
				
			}
			
			$nationalHoliday = $this->getRegularHolidays($month, $year, 'national', $account['startOfWeek'], false);
			$regularHoliday = $this->getRegularHolidays($month, $year, $accountKey, $account['startOfWeek'], true);
			
			$last_day = date('t', mktime(0, 0, 0, $month, $day, $year));
			$week_start_num = intval(date('w', mktime(0, 0, 0, $month, 1, $year)));
			$week_last_num = intval(date('w', mktime(0, 0, 0, $month, $last_day, $year)));
			
			$maxDeadlineDay = date('U') + (BOOKING_PACKAGE_MAX_DEADLINE_TIME * 60);
			
			if ($ical === false) {
				
				$arrayValue = array(
					'startDay' => 1, 
					'lastDay' => $last_day, 
					'startWeek' => $week_start_num, 
					'lastWeek' => $week_last_num, 
					'year' => $year, 
					'month' => intval($month), 
					'day' => 1, 
					'timestamp' => date('U'), 
					'today' => intval(date('Ymd')), 
					'maxDeadlineDay' => intval(date('Ymd', date('U') + (BOOKING_PACKAGE_MAX_DEADLINE_TIME * 60))),
					'firstMonth' => intval(date('U', mktime(0, 0, 0, $month, 1, $year))), 
					'endMonth' => intval(date('U', mktime(23, 59, 59, $month, $last_day, $year)))
				);
				$reserveData['date'] = $arrayValue;
				
				$calendarList = $this->getCalendarList($month, $day, $year, $account['startOfWeek']);
				$reserveData['calendarList'] = $calendarList;
				$days = array();
				$reservation = array();
				$reservationForHotel = array();
				$bookedHotel = array();
				$schedule = array();
				$bookedServices = array();
				$schedule_start_day = null;
				if ($public !== false && $changeMonth === true /**$month == date('n')**/) {
					
					$schedule_start_day = intval(date('Ymd', mktime(0, 0, 0, $startMonth, $startDay, $startYear)));
					//$schedule_start_day = intval(date('Ymd', mktime(0, 0, 0, date('n'), date('j'), date('Y'))));
					
				}
				
				$reserveData['schedule_start_day'] = $schedule_start_day;
				
				$override_date = null;
				$override_last_day = apply_filters( 'booking_package_frontend_available_days_from_today', intval($account['maxAccountScheduleDay']), intval($accountCalendarKey) );
				if (empty($override_last_day) === false && intval($override_last_day) < intval($account['maxAccountScheduleDay']) && $public !== false) {
					
					$override_last_day = ( $override_last_day * (1440 * 60) ) + date('U');
					$override_date = intval( date('Ymd', $override_last_day) );
					
				}
				
				$visitorList = array();
				$number = 0;
				foreach ((array) $calendarList as $key => $value) {
					
					for ($i = $value['startDay']; $i <= $value['lastDay']; $i++) {
						
						$calendarUnixTime = date('U', mktime(0, 0, 0, $value['month'], $i, $value['year']));
						$week = date('w', mktime(0, 0, 0, $value['month'], $i, $value['year']));
						$scheduleKey = $value['year'] . sprintf("%02d%02d", $value['month'], $i);
						$arrayValue = array('key' => $scheduleKey, 'number' => $number, 'year' => $value['year'], 'month' => $value['month'], 'day' => $i, 'week' => $week, 'select' => 'false');
						$number++;
						$days[$scheduleKey] = $arrayValue;
						
						$table_name = $wpdb->prefix . "booking_package_schedules";
						$sql = $wpdb->prepare(
							"SELECT *, `unixTime` - (`deadlineTime` * 60) as `unixTimeDeadline` FROM `" . $table_name . "` WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `holiday` = 'false' AND `status` = 'open' AND `publishingDate` = 0 AND (`stop` = 'false' OR  `stop` = 'true') ORDER BY `unixTime`, `key` ASC;", 
							array(intval($accountCalendarKey), intval($value['year']), intval($value['month']), intval($i))
						);
						
						if ($public === false) {
							
							$sql = $wpdb->prepare(
								"SELECT *, `unixTime` - (`deadlineTime` * 60) as `unixTimeDeadline` FROM `" . $table_name . "` WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `holiday` = 'false' AND `status` = 'open' AND (`stop` = 'false' OR  `stop` = 'true') ORDER BY `unixTime`, `key` ASC;", 
								array(intval($accountCalendarKey), intval($value['year']), intval($value['month']), intval($i))
							);
							
						}
						
						$key = intval($value['year'].sprintf("%02d%02d", $value['month'], $i));
						$rows = null;
						if (is_null($override_date) === true) {
							
							$rows = $wpdb->get_results($sql, ARRAY_A);
							
						} else if ($override_date > $key) {
							
							$rows = $wpdb->get_results($sql, ARRAY_A);
							
						}
						
						#$rows = $wpdb->get_results($sql, ARRAY_A);
						if (is_null($rows)) {
							
							$rows = array();
							
						}
						
						foreach ((array) $rows as $scheduleKey => $scheduleData) {
							
							$rows[$scheduleKey] = $this->fixUnixTimeShift($scheduleData, $account['timezone']);
							$rows[$scheduleKey]['ymd'] = $key;
							$rows[$scheduleKey]['priceKeyByDayOfWeek'] = $nationalHoliday['calendar'][$key]['priceKeyByDayOfWeek'];
							
						}
						
						$schedule[$key] = $rows;
						if ($account['type'] == "hotel" && count($rows) > 0) {
							
							$schedule[$key] = array($rows[0]);
							
						}
						
						if (isset($regularHoliday['calendar'][$key]) && intval($regularHoliday['calendar'][$key]['status']) == 1) {
							
							if ($account['type'] == "hotel") {
								
								if (isset($rows[0])) {
									
									$schedule[$key][0]['remainder'] = 0;
									
								}
								
							} else {
								
								$schedule[$key] = array();
								
							}
							
						}
						
						if (count($rows) == 0 && $account['type'] == "hotel") {
							
							#$schedule[$key] = array('unixTime' => date('U', mktime(0, 0, 0, $value['month'], $i, $value['year'])), "remainder" => 0);
							$schedule[$key] = array();
							
						}
						
						if (!is_null($schedule_start_day) && intval(date('Ymd', mktime(0, 0, 0, $value['month'], $i, $value['year']))) < $schedule_start_day) {
							
							$schedule[$key] = array();
							
						}
						
						$startUnixTime = date('U', mktime(0, 0, 0, $value['month'], $i, $value['year']));
						$stopUnixTime = $startUnixTime + (1440 * 60);
						if ($public == false) {
							
							$setting = new booking_package_setting($this->prefix, $this->pluginName);
							$numberKeys = $setting->getListOfDaysOfWeek();
							
							$targetSchedules = array();
							if ($this->targetSchedules == 1) {
								
								$rows = $this->getCalendarAccountsWithHavingSchedulesSharing($accountKey);
								if (is_null($rows) === false && count($rows) != 0) {
									
									$deleteList = array();
									for ($row = 0; $row < count($rows); $row++) {
										
										array_push($targetSchedules, '`accountKey` = ' . intval($rows[$row]['key']));
										
									}
									
								}
								
							}
							
							if (count($targetSchedules) > 0) {
								
								$targetSchedules = ' || ' . implode(' || ', $targetSchedules);
								
							} else {
								
								$targetSchedules = '';
								
							}
							
							$reserveData['targetSchedules'] = $targetSchedules;
							
							$visitorStatus = "";
							if (intval($account['displayDetailsOfCanceled']) == 0) {
								
								$visitorStatus = "`status` != 'canceled' AND ";
							}
							
							$table_name = $wpdb->prefix . "booking_package_booked_customers";
							$sql = $wpdb->prepare(
								"SELECT * FROM `" . $table_name . "` WHERE " . $visitorStatus . " (`accountKey` = %d" . $targetSchedules . ") AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` < %d ORDER BY `scheduleUnixTime` ASC;", 
								array(intval($accountKey), $startUnixTime, $stopUnixTime)
							);
							if ($account['type'] == 'hotel') {
								
								$sql = $wpdb->prepare(
									"SELECT * FROM `" . $table_name . "` WHERE " . $visitorStatus . " `accountKey` = %d AND `checkOut` >= %d AND `checkIn` < %d ORDER BY `scheduleUnixTime` ASC;", 
									array(intval($accountKey), $startUnixTime, $stopUnixTime)
								);
								
							}
							
							$rows = $wpdb->get_results($sql, ARRAY_A);
							if (is_null($rows) === false && count($rows) != 0) {
								
								$deleteList = array();
								for ($row = 0; $row < count($rows); $row++) {
									/**
									if ($account['type'] == 'hotel') {
										
										$bookedHotel = $this->getBookedHotelDays($rows[$row], $bookedHotel);
										
									}
									**/
									if (!isset($visitorList[$rows[$row]['key']])) {
										
										$visitorList[$rows[$row]['key']] = 1;
										if ($rows[$row]['type'] == 'hotel' && intval($rows[$row]['checkIn']) != $startUnixTime) {
											
											#continue;
											array_push($deleteList, $row);
											
										}
										
									} else {
										
										$visitorList[$rows[$row]['key']]++;
										array_push($deleteList, $row);
										
									}
									
									$response = $this->getVistorsBookedList($rows[$row], $account['type'], $reservationForHotel, $numberKeys);
									
									$response = apply_filters('booking_package_get_booked_customer', $response);
									
									$rows[$row] = $response['bookedData'];
									$reservationForHotel = $response['reservationForHotel'];
									
								}
								
								arsort($deleteList);
								for ($deleteKey = 0; $deleteKey < count($deleteList); $deleteKey++) {
									
									unset($rows[$deleteKey]);
									
								}
								
								if (count($rows) > 0) {
									
									$reservation[$key] = $rows;
									
								}
								
							}
							
						} else {
							
						}
						
					}
					
					$table_name = $wpdb->prefix . "booking_package_schedules";
					$sql = $wpdb->prepare(
						"SELECT year,month,day,accountKey,SUM(capacity),SUM(remainder),COUNT(day) FROM `".$table_name."` GROUP BY `year`,`month`,`day`,`holiday`,`accountKey`,`status` HAVING `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` >= %d AND `holiday` = 'false' AND `status` = 'open';", 
						array(intval($accountCalendarKey), intval($value['year']), intval($value['month']), intval($day))
					);
					
					if ($account['type'] == 'day' && intval($account['courseBool']) == 1) {
						
						$bookedServices = $this->getBookedServices(
							$bookedServices, 
							date('U', mktime(0, 0, 0, $value['month'], $value['startDay'], $value['year'])), 
							date('U', mktime(23, 59, 0, $value['month'], $value['lastDay'], $value['year'])), 
							$accountKey, 
							$accountCalendarKey
						);
						
						/**
						$table_name = $wpdb->prefix . "booking_package_booked_customers";
						$sql = $wpdb->prepare(
							"SELECT `accountKey`, `scheduleUnixTime`, `status`, `options` FROM `" . $table_name . "` WHERE (`accountKey` = %d OR `accountKey` = %d) AND (`scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d) AND (`status` = 'pending' OR `status` = 'approved') ORDER BY `scheduleUnixTime` ASC;", 
							array(
								intval($accountKey), 
								intval($accountCalendarKey), 
								intval(date('U', mktime(0, 0, 0, $value['month'], $value['startDay'], $value['year']))), 
								intval(date('U', mktime(23, 59, 0, $value['month'], $value['lastDay'], $value['year'])))
							)
						);
						$bookedRows = $wpdb->get_results($sql, ARRAY_A);
						foreach ((array) $bookedRows as $bookedKey => $bookedValue) {
							
							$durationTime = 0;
							$dayKey = date('Ymd', $bookedValue['scheduleUnixTime']);
							$timeKey = date('Hi', $bookedValue['scheduleUnixTime']);
							$services = json_decode($bookedValue['options'], true);
							for ($i = 0; $i < count($services); $i++) {
								
								
								$service = $services[$i];
								$durationTime += intval($service['time']);
								$options = $service['options'];
								for ($o = 0; $o < count($options); $o++) {
									
									if (intval($options[$o]['selected']) == 1) {
										
										$durationTime += intval($options[$o]['time']);
										
									}
									
								}
								
								
								if (isset($bookedServices[$dayKey])) {
									
									if (isset($bookedServices[$dayKey][$timeKey])) {
										
										if (isset($bookedServices[$dayKey][$timeKey][$service['key']])) {
											
											$bookedServices[$dayKey][$timeKey][$service['key']]['count']++;
											array_push($bookedServices[$dayKey][$timeKey][$service['key']]['durationTimes'], $durationTime);
											if ($bookedServices[$dayKey][$timeKey][$service['key']]['maximumDurationTime'] < $durationTime) {
												
												$bookedServices[$dayKey][$timeKey][$service['key']]['maximumDurationTime'] = $durationTime;
												
											}
											
										} else {
											
											$bookedServices[$dayKey][$timeKey][$service['key']] = array(
												'count' => 1,
												'maximumDurationTime' => $durationTime,
												'durationTimes' => array($durationTime)
											);
											
										}
										
									} else {
										
										$bookedServices[$dayKey][$timeKey] = array(
											intval($service['key']) => array(
												'count' => 1,
												'maximumDurationTime' => $durationTime,
												'durationTimes' => array($durationTime)
											),
										);
										
									}
									
								} else {
									
									$bookedServices[$dayKey] = array(
										$timeKey => array(
											intval($service['key']) => array(
												'count' => 1,
												'maximumDurationTime' => $durationTime,
												'durationTimes' => array($durationTime)
											),
										),
									);
									
								}
								
							}
							
						}
						**/
						
					}
					
				}
				
				
				foreach ($bookedHotel as $bookedHotelKey => $bookedHotelValue) {
					
					$bookedHotel[$bookedHotelKey] = count($bookedHotelValue);
					
				}
				
				$reserveData['calendar'] = $days;
				$reserveData['schedule'] = $schedule;
				$reserveData['reservation'] = $reservation;
				$reserveData['reservationForHotel'] = $reservationForHotel;
				$reserveData['bookedHotel'] = $bookedHotel;
				$reserveData['regularHoliday'] = $regularHoliday;
				$reserveData['nationalHoliday'] = $nationalHoliday;
				$reserveData['bookedServices'] = $bookedServices;
				
				/**
				if($public == false && $account->type == "hotel"){
					
					
					
				}
				**/
				
			}else{
				
				$startUnixTime = date('U', mktime(0, 0, 0, $month, $day, $year));
				#echo $month.'/'.$day.'/'.$year."\n";
				#var_dump($startUnixTime);
				$table_name = $wpdb->prefix . "booking_package_booked_customers";
				$sql = $wpdb->prepare(
					"SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `scheduleUnixTime` >= %d ORDER BY `scheduleUnixTime` ASC;", 
					array(intval($accountKey), $startUnixTime)
				);
				
				if (intval($account['displayDetailsOfCanceled']) == 0) {
					
					$sql = $wpdb->prepare(
						"SELECT * FROM `".$table_name."` WHERE `status` != 'canceled' AND `accountKey` = %d AND `scheduleUnixTime` >= %d ORDER BY `scheduleUnixTime` ASC;", 
						array(intval($accountKey), $startUnixTime)
					);
					
				}
				
				$rows = $wpdb->get_results($sql, ARRAY_A);
				if(is_null($rows) === false && count($rows) != 0){
						
					for($row = 0; $row < count($rows); $row++){
						
						$json = json_decode($rows[$row]['praivateData'], true);
						$rows[$row]['praivateData'] = $json;
						$unixTime = $rows[$row]['scheduleUnixTime'];
						$rows[$row]['date'] = array('unixTime' => $unixTime, 'month' => date('m', $unixTime), 'day' => date('d', $unixTime), 'year' => date('Y', $unixTime), 'week' => date('w', $unixTime), 'hour' => date('H', $unixTime), 'min' => date('i', $unixTime), 'timeZone' => date('e', $unixTime));
						
					}
					
					$reserveData = $rows;
					
				}
				
			}
			
			return $reserveData;
			
		}
		
		public function getBookedHotelDays($customer, $bookedHotel) {
			
			$checkIn = $customer['checkIn'];
			$checkOut = $customer['checkOut'];
			for ($dayCount = $checkIn; $dayCount < $checkOut; $dayCount += (1440 * 60)) {
				
				$dateKey = date('Ymd', $dayCount);
				if (!isset($bookedHotel[$dateKey])) {
					
					$bookedHotel[$dateKey] = array($customer['key']);
					
				} else {
					
					if (array_search($customer['key'], $bookedHotel[$dateKey]) === false) {
						
						array_push($bookedHotel[$dateKey], $customer['key']);
						
					}
					
				}
				
			}
			
			return $bookedHotel;
			
		}
		
		public function getBookedServices($bookedServices, $start, $end, $accountKey, $accountCalendarKey = null) {
			
			global $wpdb;
			$sql = null;
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			if (!is_null($accountCalendarKey)) {
				
				$sql = $wpdb->prepare(
					"SELECT `accountKey`, `scheduleUnixTime`, `status`, `options` FROM `" . $table_name . "` WHERE (`accountKey` = %d OR `accountKey` = %d) AND (`scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d) AND (`status` = 'pending' OR `status` = 'approved') ORDER BY `scheduleUnixTime` ASC;", 
					array(
						intval($accountKey), 
						intval($accountCalendarKey), 
						intval($start), 
						intval($end)
					)
				);
				
			} else {
				
				$sql = $wpdb->prepare(
					"SELECT `accountKey`, `scheduleUnixTime`, `status`, `options` FROM `" . $table_name . "` WHERE `accountKey` = %d AND (`scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d) AND (`status` = 'pending' OR `status` = 'approved') ORDER BY `scheduleUnixTime` ASC;", 
					array(
						intval($accountKey), 
						intval($start), 
						intval($end)
					)
				);
				
			}
			
			$bookedRows = $wpdb->get_results($sql, ARRAY_A);
			foreach ((array) $bookedRows as $bookedKey => $bookedValue) {
				
				$durationTime = 0;
				$dayKey = date('Ymd', $bookedValue['scheduleUnixTime']);
				$timeKey = date('Hi', $bookedValue['scheduleUnixTime']);
				$services = json_decode($bookedValue['options'], true);
				for ($i = 0; $i < count($services); $i++) {
					
					
					$service = $services[$i];
					$durationTime += intval($service['time']);
					$options = $service['options'];
					for ($o = 0; $o < count($options); $o++) {
						
						if (intval($options[$o]['selected']) == 1) {
							
							$durationTime += intval($options[$o]['time']);
							
						}
						
					}
					
					
					if (isset($bookedServices[$dayKey])) {
						
						if (isset($bookedServices[$dayKey][$timeKey])) {
							
							if (isset($bookedServices[$dayKey][$timeKey][$service['key']])) {
								
								$bookedServices[$dayKey][$timeKey][$service['key']]['count']++;
								array_push($bookedServices[$dayKey][$timeKey][$service['key']]['durationTimes'], $durationTime);
								if ($bookedServices[$dayKey][$timeKey][$service['key']]['maximumDurationTime'] < $durationTime) {
									
									$bookedServices[$dayKey][$timeKey][$service['key']]['maximumDurationTime'] = $durationTime;
									
								}
								
							} else {
								
								$bookedServices[$dayKey][$timeKey][$service['key']] = array(
									'count' => 1,
									'maximumDurationTime' => $durationTime,
									'durationTimes' => array($durationTime)
								);
								
							}
							
						} else {
							
							$bookedServices[$dayKey][$timeKey] = array(
								intval($service['key']) => array(
									'count' => 1,
									'maximumDurationTime' => $durationTime,
									'durationTimes' => array($durationTime)
								),
							);
							
						}
						
					} else {
						
						$bookedServices[$dayKey] = array(
							$timeKey => array(
								intval($service['key']) => array(
									'count' => 1,
									'maximumDurationTime' => $durationTime,
									'durationTimes' => array($durationTime)
								),
							),
						);
						
					}
					
				}
				
			}
			
			return $bookedServices;
			
		}
		
		
		public function getUsersBookedList($user_id, $locale = 'en_US', $offset = 0, $cancel = false) {
			
			global $wpdb;
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$numberKeys = $setting->getListOfDaysOfWeek();
			
			$limit = 20;
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$sql = $wpdb->prepare(
				"SELECT * FROM `" . $table_name . "` WHERE `user_id` = %d ORDER BY `scheduleUnixTime` DESC, `key` DESC LIMIT %d, %d;", 
				array(intval($user_id), intval($offset), intval($limit))
			);
			
			$rows = $wpdb->get_results($sql, ARRAY_A);
			if(is_null($rows) === false && count($rows) != 0){
				
				$deleteList = array();
				for($row = 0; $row < count($rows); $row++){
					
					$response = $this->getVistorsBookedList($rows[$row], $rows[$row]['type'], array(), $numberKeys);
					if ($cancel === true) {
						
						$response['bookedData']['cancel'] = 0;
						$cancelFlag = $this->verifyCancellation($response['bookedData'], $user_id);
						if ($cancelFlag['cancel'] === true) {
							
							$response['bookedData']['cancel'] = 1;
							
						}
						
					}
					unset($response['bookedData']['ipAddress']);
					$rows[$row] = $response['bookedData'];
					
				}
				
			}
			
			$size = count(array_keys($rows));
			$next = 1;
			if ($size < $limit) {
				
				$next = 0;
				
			}
			
			$formFields = $setting->getUserInputFields();
			for ($i = 0; $i < count($formFields); $i++) {
				
				$formFields[$i] = $setting->getTranslateFormField($formFields[$i], null, $locale, 'user_profile');
				
			}
    		
    		return array('status' => 'success', 'bookedList' => $rows, 'limit' => intval($limit), 'offset' => intval($offset), 'size' => intval($size), 'next' => $next, 'formFields' => $formFields);
    		
    	}
    	
    	public function getVistorsBookedList($bookedData, $type, $reservationForHotel, $numberKeys) {
    		
    		if (empty($bookedData['status'])) {
				
				$bookedData['status'] = 'pending';
				
			}
			
			if (empty($bookedData['guests'])) {
				
				$bookedData['guests'] = array();
				
			} else {
				
				$guests = json_decode($bookedData['guests'], true);
				$bookedData['guests'] = $guests;
				
			}
			
			if (empty($bookedData['coupon'])) {
				
				$bookedData['coupon'] = array();
				
			} else {
				
				$coupon = json_decode($bookedData['coupon'], true);
				$bookedData['coupon'] = $coupon;
				
			}
			
			$json = json_decode($bookedData['praivateData'], true);
			$bookedData['praivateData'] = $json;
			
			$json = json_decode($bookedData['options'], true);
			$bookedData['options'] = $json;
			
			#$bookedData['taxes'] = json_decode($bookedData['taxes'], true);
			$taxes = json_decode($bookedData['taxes'], true);
			if ($taxes === false || is_null($taxes)) {
				
				$bookedData['taxes'] = array();
				
			} else {
				
				$bookedData['taxes'] = $taxes;
				
			}
			
			
			$unixTime = $bookedData['scheduleUnixTime'];
			$bookedData['date'] = array(
				'month' => date('n', $unixTime), 
				'day' => date('d', $unixTime), 
				'year' => date('Y', $unixTime), 
				'week' => date('w', $unixTime), 
				'hour' => date('H', $unixTime), 
				'min' => date('i', $unixTime), 
				'timeZone' => date('e', $unixTime), 
				'checkIn' => 0, 
				'checkOut' => 0,
				'key' => date('Y', $unixTime) . date('m', $unixTime) . date('d', $unixTime)
			);
			
			$timestamp = $bookedData['reserveTime'];
			$bookedData['timestamp'] = array(
				'month' => date('n', $timestamp), 
				'day' => date('d', $timestamp), 
				'year' => date('Y', $timestamp), 
				'week' => date('w', $timestamp), 
				'hour' => date('H', $timestamp), 
				'min' => date('i', $timestamp), 
				'timeZone' => date('e', $timestamp), 
			);
			
			if ($type == "hotel") {
				
				$bookedData['date']['checkIn'] = date('Ymd', $bookedData['checkIn']);
				$bookedData['date']['checkOut'] = date('Ymd', $bookedData['checkOut']);
				$bookedData['date']['checkIn_month'] = date('n', $bookedData['checkIn']);
				$bookedData['date']['checkIn_day'] = date('j', $bookedData['checkIn']);
				$bookedData['date']['checkIn_year'] = date('Y', $bookedData['checkIn']);
				$bookedData['date']['checkIn_week'] = date('w', $bookedData['checkIn']);
				$bookedData['date']['checkOut_month'] = date('n', $bookedData['checkOut']);
				$bookedData['date']['checkOut_day'] = date('j', $bookedData['checkOut']);
				$bookedData['date']['checkOut_year'] = date('Y', $bookedData['checkOut']);
				$bookedData['date']['checkOut_week'] = date('w', $bookedData['checkOut']);
				
				$bookedData['accommodationDetails'] = json_decode($bookedData['accommodationDetails'], true);
				if (isset($bookedData['accommodationDetails']['rooms']) === false) {
					
					$bookedData['accommodationDetails']['rooms'] = null;
					
				}
				if (!isset($bookedData['accommodationDetails']['taxesFee'])) {
					
					$bookedData['accommodationDetails']['taxesFee'] = 0;
					
				}
				
				if (is_null($bookedData['accommodationDetails']['rooms'])) {
					
					$bookedData['accommodationDetails']['applicantCount'] = 1;
					$bookedData['accommodationDetails']['rooms'] = $this->createRooms($bookedData['accommodationDetails']);
					
				} else {
					#var_dump($bookedData['accommodationDetails']['rooms']);
					for ($i = 0; $i < count($bookedData['accommodationDetails']['rooms']); $i++) {
						
						$guests = $bookedData['accommodationDetails']['rooms'][$i]['guests'];
						$guestsList = $bookedData['accommodationDetails']['rooms'][$i]['guestsList'];
						foreach ((array) $guestsList as $key => $guest) {
							
							$guests[$key] = $this->updatePricesForGuest(array($guests[$key]), $numberKeys);
							$guestsList[$key]['json'] = $this->updatePricesForGuest($guestsList[$key]['json'], $numberKeys);
							$bookedData['accommodationDetails']['rooms'][$i]['guests'][$key] = $guests[$key][0];
							$bookedData['accommodationDetails']['rooms'][$i]['guestsList'][$key]['json'] = $guestsList[$key]['json'];
							
						}
						
					}
					
				}
				
				$start_timestamp = strtotime( date('Y-m-d', $bookedData['checkIn']) );
				$end_timestamp = strtotime( date('Y-m-d', $bookedData['checkOut']) );
				$days_difference = ($end_timestamp - $start_timestamp) / (60 * 60 * 24);
				$days_diff = (strtotime( date('Y-m-d', $bookedData['checkOut']) ) - strtotime( date('Y-m-d', $bookedData['checkIn']) ) ) / (60 * 60 * 24);
				$days_diff = round($days_diff);
				for ($i = 0; $i <= $days_diff; $i++) {
					
					#$new_unix_timestamp = strtotime(date('Y-m-d', $bookedData['checkIn'])) + ($i * 24 * 60 * 60);
					#$dateKey = date('Ymd', $new_unix_timestamp);
					
					$n_days_later_timestamp = strtotime("+" . $i  . " days", $start_timestamp);
					$dateKey = date('Ymd', $n_days_later_timestamp);
					
					if (!isset($reservationForHotel[$dateKey])) {
						
						$reservationForHotel[$dateKey] = array();
						
					}
					
					$reservationForHotel[$dateKey][$bookedData['key']] = $bookedData;
					
				}
				/**
				$time = intval($bookedData['checkIn']);
				while ($time <= intval($bookedData['checkOut'])) {
					
					$dateKey = date('Ymd', $time);
					if (!isset($reservationForHotel[$dateKey])) {
						
						$reservationForHotel[$dateKey] = array();
						
					}
					
					$reservationForHotel[$dateKey][$bookedData['key']] = $bookedData;
					$time += 1440 * 60;
					
				}
				**/
				
			} else {
				
				$bookedData = $this->updateVistorService($bookedData);
				$bookedData['test'] = 1;
				
			}
			
			return array('bookedData' => $bookedData, 'reservationForHotel' => $reservationForHotel);
			#return $bookedData;
    		
    	}
    	
    	public function createRooms($accommodationDetails) {
    		
			#$numberKeys = $setting->getListOfDaysOfWeek();
    		$guests = array();
			$amount = 0;
			foreach ((array) $accommodationDetails['guestsList'] as $key => $guest) {
				
				$guestList = $guest['json'];
				for ($i = 0; $i < count($guestList); $i++) {
					
					$selected = intval($guestList[$i]['selected']);
					unset($guestList[$i]['selected']);
					if ($i == 0) {
						
						$guests[$key] = $guestList[$i];
						
					}
					
					if ($selected == 1) {
						
						$guests[$key] = $guestList[$i];
						$amount += intval($guestList[$i]['price']);
						break;
						
					}
					
				}
				
			}
			
			if (isset($accommodationDetails['adult']) === false) {
				
				$accommodationDetails['adult'] = 0;
				
			}
			
			if (isset($accommodationDetails['children']) === false) {
				
				$accommodationDetails['children'] = 0;
				
			}
			
			$room = array(
				'booking' => true, 
				'requiredGuests' => true, 
				'guests' => $guests, 
				'adult' => $accommodationDetails['adult'], 
				'children' => $accommodationDetails['children'], 
				'person' => $accommodationDetails['adult'] + $accommodationDetails['children'], 
				'amount' => $amount,
				'additionalFee' => $amount, 
				'guestsList' => $accommodationDetails['guestsList'],
				'createdRoor' => 1,
			);
			$rooms = array($room);
			return $rooms;
    		
    	}
    	
    	public function updateVistorService($visitor) {
    		
    		if (empty($visitor['courseKey']) === false) {
    			
    			$service = array(
    				"key" => $visitor['courseKey'],
    				"accountKey" => $visitor['accountKey'],
    				"name" => $visitor['courseName'],
    				"time" => $visitor['courseTime'],
    				"cost" => $visitor['courseCost'],
    				"active" => "true",
    				"service" => 1,
    				"selected" => 1,
    				"options" => array(),
    			);
    			
    			if (count($visitor['options']) > 0) {
    				
    				$service["options"] = $visitor['options'];
    				
    			}
    			
    			$visitor['courseKey'] = null;
    			$visitor['courseName'] = null;
    			$visitor['courseTime'] = null;
    			$visitor['courseCost'] = null;
    			
    			$visitor['options'] = array($service);
    			
    		}
    		
    		if (isset($visitor['options']) === false) {
    			
    			$visitor['options'] = array();
    			
    		}
    		
    		return $visitor;
    		
    	}
		
		public function getDownloadCSV(){
			
			global $wpdb;
			$response = array("status" => "success", "csv" => null);
			$customersList = array();
			$csv = '';
			$calendarAccount = $this->getCalendarAccount($_POST['accountKey']);
			date_default_timezone_set($calendarAccount['timezone']);
			$currency = get_option($this->prefix."currency", 'usd');
			$dateFormat = intval(get_option($this->prefix."dateFormat", 0));
			$positionOfWeek = get_option($this->prefix."positionOfWeek", "before");
			
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$startUnixTime = 0;
			$stopUnixTime = 0;
			if (isset($_POST['day']) && $_POST['day'] != '') {
				
				$startUnixTime = date('U', mktime(0, 0, 0, intval($_POST['month']), intval($_POST['day']), intval($_POST['year'])));
				$stopUnixTime = date('U', mktime(23, 59, 59, intval($_POST['month']), intval($_POST['day']), intval($_POST['year'])));
				
			} else {
				
				$lastDay = date('t', mktime(0, 0, 0, intval($_POST['month']), 1, intval($_POST['year'])));
				$startUnixTime = date('U', mktime(0, 0, 0, intval($_POST['month']), 1, intval($_POST['year'])));
				$stopUnixTime = date('U', mktime(23, 59, 59, intval($_POST['month']), intval($lastDay), intval($_POST['year'])));
				
			}
			$sql = $wpdb->prepare(
				"SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` < %d ORDER BY `key` ASC;", 
				array(intval($_POST['accountKey']), $startUnixTime, $stopUnixTime)
			);
			$rows = $wpdb->get_results($sql, ARRAY_A);
			foreach ((array) $rows as $row) {
				
				$guestsList = array();
				$guests = json_decode($row['guests'], true);
				//if (is_null($guests) === false && isset($guests['guests'])) {
				if (is_null($guests) === false && array_key_exists('guests', $guests) === true && is_null($guests['guests']) === false ) {
					
					$reflectAdditional = intval($guests['reflectAdditional']);
					$reflectAdditionalTitle = $guests['reflectAdditionalTitle'];
					$reflectService = intval($guests['reflectService']);
					$reflectServiceTitle = $guests['reflectServiceTitle'];
					$guestsList = $guests['guests'];
					
				}
				
				$customer = array(
					"key" => $row['key'],
					"status" => $row['status'],
				);
				
				if ($calendarAccount['type'] == 'day') {
					
					$customer['scheduleDate'] = $this->dateFormat($dateFormat, $positionOfWeek, $row['scheduleUnixTime'], $row['scheduleTitle'], true, false, 'text');
					$customer['services'] = array();
					$customer['guests'] = array();
					$customer['coupon'] = null;
					$customer['amount'] = 0;
					
					$coupon = null;
					if (isset($row['coupon']) && !empty($row['coupon'])) {
						
						$coupon = json_decode($row['coupon'], true);
						$customer['coupon'] = $coupon['name'] . ' (' . $coupon['id'] . ')';
						
					}
					
					$responseGuests = $this->jsonDecodeForGuests($row['guests']);
					$selectedOptionsObject = $this->getSelectedOptions($calendarAccount, $row['options'], $responseGuests['guests']);
					$servicesDetails = $this->getSelectedServices($calendarAccount, json_decode($row['options'], true), $responseGuests['guests'], "options", $coupon, $row['applicantCount'], false);
					$services = $servicesDetails['object'];
					$customer['amount'] += $servicesDetails['cost'];
					
					foreach ((array) $services as $service) {
						
						array_push($customer['services'], $service['name']);
						foreach ((array) $service['options'] as $option) {
							
							if (intval($option['selected']) == 1) {
								
								#$amount += intval($option['cost']) * $reflectService;
								array_push($customer['services'], $option['name']);
								
							}
							
						}
						
					}
					
					$guestsList = array();
					if (is_null($responseGuests) === false && isset($responseGuests['guests'])) {
						
						$guestsList = $responseGuests['guests'];
						
					}
					
					for ($i = 0; $i < count($guestsList); $i++) {
						
						$guest = $guestsList[$i];
						$index = intval($guest['index']);
						if ($index > 0) {
							
							array_push($customer['guests'], $guest['name'].": ".$guest['json'][$index]['name']);
							
						}
						
					}
					
					$customer['services'] = implode(' ', $customer['services']);
					$customer['guests'] = implode(" ", $customer['guests']);
					$taxes = json_decode($row['taxes'], true);
					foreach ((array) $taxes as $tax) {
						
						if ($tax['type'] == 'tax' && $tax['tax'] == 'tax_exclusive') {
							
							$customer['amount'] += intval($tax['taxValue']);
							
						} else if ($tax['type'] == 'surcharge') {
							
							$customer['amount'] += intval($tax['taxValue']);
							
						}
						
					}
					
				} else {
					
					$customer['checkIn'] = $this->dateFormat($dateFormat, $positionOfWeek, $row['checkIn'], null, false, false, 'text');
					$customer['checkOut'] = $this->dateFormat($dateFormat, $positionOfWeek, $row['checkOut'], null, false, false, 'text');
					$accommodationDetails = json_decode($row['accommodationDetails'], true);
					$customer['adults'] = 0;
					$customer['children'] = 0;
					$customer['amount'] = intval($accommodationDetails['totalCost']);
					
					for ($i = 0; $i < count($accommodationDetails['rooms']); $i++) {
						
						$customer = (function($guests, $customer) {
							
							foreach ((array) $guests as $guest) {
								
								foreach ((array) $guest['json'] as $value) {
									
									if (intval($value['selected']) == 1) {
										
										if ($guest['target'] == 'adult') {
											
											$customer['adults'] += intval($value['number']);
											
										} else {
											
											$customer['children'] += intval($value['number']);
											
										}
										
									}
									
								}
								
							}
							
							return $customer;
							
						})($accommodationDetails['rooms'][$i]['guestsList'], $customer);
						
						$customer = (function($options, $customer) {
							
							foreach ((array) $options as $option) {
								
								$name = $option['name'];
								foreach ((array) $option['json'] as $value) {
									
									if (intval($value['selected']) == 1) {
										
										$customer['option_' . $option['key']] = $option['name'] . ': ' . $value['name'];
										break;
										
									}
									
								}
								
							}
							
							return $customer;
							
						})($accommodationDetails['rooms'][$i]['optionsList'], $customer);
						
					}
					
					/**
					foreach ((array) $accommodationDetails['guestsList'] as $guest) {
						
						foreach ((array) $guest['json'] as $value) {
							
							if (intval($value['selected']) == 1) {
								
								if ($guest['target'] == 'adult') {
									
									$customer['adults'] += intval($value['number']);
									
								} else {
									
									$customer['children'] += intval($value['number']);
									
								}
								
							}
							
						}
						
					}
					**/
					
					$customer['adults'] = 'Adults: ' . $customer['adults'];
					$customer['children'] = 'Children: ' . $customer['children'];
					
				}
				
				$customer['amount'] = $this->formatCost($customer['amount'], $currency);
				$praivateData = json_decode($row['praivateData'], true);
				for ($i = 0; $i < count($praivateData); $i++) {
					
					$id = "form_".$praivateData[$i]['id'];
					if (is_string($praivateData[$i]['value'])) {
						
						$customer[$id] = $praivateData[$i]['value'];
						
					} else if (is_array($praivateData[$i]['value'])) {
						
						$customer[$id] = implode(' ', $praivateData[$i]['value']);
						
					}
					
				}
				
				$customer = apply_filters('booking_package_download_booked_customer', $customer);
				array_push($customersList, $customer);
				$csv .= implode(",", $customer) . "\r\n";
				
			}
			
			$lineBreakCodes = get_option($this->prefix . 'lineBreakCodesInCsv', 'LF');
			$fp = fopen('php://temp', 'r+');
			foreach ((array) $customersList as $key => $value) {
				
				$safe_row = array_map(function($field) {
					
					if (is_string($field) && strlen($field) > 0) {
						
						$first_char = $field[0];
						if (in_array($first_char, array('=', '+', '-', '@', "\t", "\r"), true)) {
							
							return "'" . $field;
							
						}
						
					}
					return $field;
					
				}, $value);
				
				fputcsv($fp, $safe_row);
				
			}
			
			rewind($fp);
			$csv = stream_get_contents($fp);
			fclose($fp);
			
			if ($lineBreakCodes !== 'LF') {
				
				$csv = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $csv));
				
			}
			
			$response['rows'] = $rows;
			$response['customersList'] = $customersList;
			$response['calendarAccount'] = $calendarAccount;
			$response['csv'] = $csv;
			return $response;
			
		}
		
		private function buildBookedCustomersSearchWhere($keyword, $accountKey, $status = '') {
			
			global $wpdb;
			$where = array('1 = 1');
			$params = array();
			
			if ($accountKey > 0) {
				
				$where[] = '`accountKey` = %d';
				$params[] = $accountKey;
				
			}
			
			$allowedStatuses = array('approved', 'pending', 'canceled');
			if ($status !== '' && in_array($status, $allowedStatuses, true)) {
				
				$where[] = '`status` = %s';
				$params[] = $status;
				
			}
			
			if ($keyword !== '') {
				
				$like = '%' . $wpdb->esc_like($keyword) . '%';
				$or = array(
					'`praivateData` LIKE %s',
					'`emails` LIKE %s',
					'`user_login` LIKE %s',
					'`ipAddress` LIKE %s',
				);
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
				
				$encodedKeyword = wp_json_encode($keyword);
				if (is_string($encodedKeyword) && strlen($encodedKeyword) >= 2) {
					
					$jsonKeyword = substr($encodedKeyword, 1, -1);
					if ($jsonKeyword !== '' && $jsonKeyword !== $keyword) {
						
						$or[] = '`praivateData` LIKE %s';
						$params[] = '%' . $wpdb->esc_like($jsonKeyword) . '%';
						
					}
					
				}
				
				if (ctype_digit($keyword)) {
					
					$or[] = '`key` = %d';
					$params[] = intval($keyword);
					
				}
				
				$where[] = '(' . implode(' OR ', $or) . ')';
				
			}
			
			return array(
				'where' => implode(' AND ', $where),
				'params' => $params,
			);
			
		}
		
		private function formatBookedCustomerSearchItem($row, &$calendarAccountsCache, $defaultCurrency, $dateFormat, $positionOfWeek) {
			
			$rowAccountKey = isset($row['accountKey']) ? intval($row['accountKey']) : 0;
			if (!array_key_exists($rowAccountKey, $calendarAccountsCache)) {
				
				$calendarAccountsCache[$rowAccountKey] = $this->getCalendarAccount($rowAccountKey);
				
			}
			$calendarAccount = $calendarAccountsCache[$rowAccountKey];
			
			$originalTimezone = date_default_timezone_get();
			if (is_array($calendarAccount) && isset($calendarAccount['timezone']) && $calendarAccount['timezone'] !== 'none' && $calendarAccount['timezone'] !== '') {
				
				@date_default_timezone_set($calendarAccount['timezone']);
				
			}
			
			$calendarType = (isset($row['type']) && $row['type'] !== '') ? $row['type'] : ((is_array($calendarAccount) && isset($calendarAccount['type'])) ? $calendarAccount['type'] : 'day');
			$rowCurrency = (isset($row['currency']) && $row['currency'] !== '') ? $row['currency'] : $defaultCurrency;
			$calendarName = (isset($row['accountName']) && $row['accountName'] !== '') ? $row['accountName'] : ((is_array($calendarAccount) && isset($calendarAccount['name'])) ? $calendarAccount['name'] : '');
			$courseName = isset($row['courseName']) && is_string($row['courseName']) ? $row['courseName'] : '';
			$bookingDate = '';
			$year = 0;
			$month = 0;
			$day = 0;
			$amount = 0;
			
			if ($calendarType === 'day') {
				
				$unixTime = isset($row['scheduleUnixTime']) ? intval($row['scheduleUnixTime']) : 0;
				$scheduleTitle = isset($row['scheduleTitle']) ? $row['scheduleTitle'] : '';
				if ($unixTime > 0) {
					
					$bookingDate = $this->dateFormat($dateFormat, $positionOfWeek, $unixTime, $scheduleTitle, true, false, 'text');
					$year = intval(date('Y', $unixTime));
					$month = intval(date('n', $unixTime));
					$day = intval(date('j', $unixTime));
					
				}
				
				$coupon = null;
				if (isset($row['coupon']) && !empty($row['coupon'])) {
					
					$decodedCoupon = json_decode($row['coupon'], true);
					if (is_array($decodedCoupon)) {
						
						$coupon = $decodedCoupon;
						
					}
					
				}
				
				$amount = intval($row['scheduleCost'] ?? 0) + intval($row['courseCost'] ?? 0);
				$serviceNames = array();
				if (is_array($calendarAccount) && !empty($calendarAccount)) {
					
					$responseGuests = $this->jsonDecodeForGuests(isset($row['guests']) ? $row['guests'] : '');
					$guestsForService = (is_array($responseGuests) && isset($responseGuests['guests'])) ? $responseGuests['guests'] : array();
					$decodedOptions = isset($row['options']) ? json_decode($row['options'], true) : array();
					$amount += $this->getSelectedGuestTotalAmount($calendarAccount, $guestsForService);
					$applicantCount = isset($row['applicantCount']) ? intval($row['applicantCount']) : 1;
					$servicesDetails = $this->getSelectedServices($calendarAccount, $decodedOptions, $guestsForService, "options", array(), $applicantCount, false);
					if (is_array($servicesDetails)) {
						
						if (isset($servicesDetails['cost'])) {
							
							$amount += intval($servicesDetails['cost']);
							
						}
						
						if (isset($servicesDetails['object']) && is_array($servicesDetails['object'])) {
							
							foreach ($servicesDetails['object'] as $service) {
								
								if (isset($service['name']) && $service['name'] !== '') {
									
									$serviceNames[] = $service['name'];
									
								}
								
							}
							
						}
						
					}
					
				}
				
				if ($courseName === '' && count($serviceNames) > 0) {
					
					$courseName = implode(', ', $serviceNames);
					
				}
				
				$amount = $this->getDiscountCostByCoupon($coupon, $amount);
				$taxes = isset($row['taxes']) ? json_decode($row['taxes'], true) : array();
				if (is_array($taxes)) {
					
					foreach ($taxes as $tax) {
						
						if (!is_array($tax) || !isset($tax['type'])) {
							
							continue;
							
						}
						
						if ($tax['type'] == 'tax' && isset($tax['tax']) && $tax['tax'] == 'tax_exclusive') {
							
							$amount += isset($tax['taxValue']) ? intval($tax['taxValue']) : 0;
							
						} else if ($tax['type'] == 'surcharge') {
							
							$amount += isset($tax['taxValue']) ? intval($tax['taxValue']) : 0;
							
						}
						
					}
					
				}
				
			} else {
				
				$checkInTime = isset($row['checkIn']) ? intval($row['checkIn']) : 0;
				$checkOutTime = isset($row['checkOut']) ? intval($row['checkOut']) : 0;
				$checkInText = $checkInTime > 0 ? $this->dateFormat($dateFormat, $positionOfWeek, $checkInTime, null, false, false, 'text') : '';
				$checkOutText = $checkOutTime > 0 ? $this->dateFormat($dateFormat, $positionOfWeek, $checkOutTime, null, false, false, 'text') : '';
				$bookingDate = trim($checkInText . ($checkOutText !== '' ? ' - ' . $checkOutText : ''));
				if ($checkInTime > 0) {
					
					$year = intval(date('Y', $checkInTime));
					$month = intval(date('n', $checkInTime));
					$day = intval(date('j', $checkInTime));
					
				}
				
				$accommodationDetails = isset($row['accommodationDetails']) ? json_decode($row['accommodationDetails'], true) : null;
				if (is_array($accommodationDetails) && isset($accommodationDetails['totalCost'])) {
					
					$amount = intval($accommodationDetails['totalCost']);
					
				}
				
			}
			
			@date_default_timezone_set($originalTimezone);
			
			$customerNameParts = array();
			$emailList = array();
			$formFields = array();
			$formFieldLabels = array();
			$praivateData = isset($row['praivateData']) ? json_decode($row['praivateData'], true) : array();
			if (is_array($praivateData)) {
				
				foreach ($praivateData as $field) {
					
					if (!is_array($field)) {
						
						continue;
						
					}
					
					$val = '';
					if (isset($field['value'])) {
						
						if (is_string($field['value']) || is_numeric($field['value'])) {
							
							$val = trim((string) $field['value']);
							
						} else if (is_array($field['value'])) {
							
							$val = trim(implode(' ', $field['value']));
							
						}
						
					}
					
					$rawId = isset($field['id']) ? trim((string) $field['id']) : '';
					$rawName = (isset($field['name']) && is_string($field['name'])) ? trim(stripslashes($field['name'])) : '';
					$fieldKey = '';
					if ($rawId !== '' && $rawId !== 'undefined') {
						
						$fieldKey = 'form_' . $rawId;
						
					} else if ($rawName !== '') {
						
						$fieldKey = 'form_label_' . md5($rawName);
						
					}
					
					if ($fieldKey !== '') {
						
						$formFields[$fieldKey] = $val;
						$formFieldLabels[$fieldKey] = $rawName !== '' ? $rawName : $rawId;
						
					}
					
					if ($val !== '') {
						
						if (isset($field['isName']) && ($field['isName'] === 'true' || $field['isName'] === true || $field['isName'] === 1 || $field['isName'] === '1')) {
							
							$customerNameParts[] = $val;
							
						}
						
						if (isset($field['isEmail']) && ($field['isEmail'] === 'true' || $field['isEmail'] === true || $field['isEmail'] === 1 || $field['isEmail'] === '1')) {
							
							$emailList[] = $val;
							
						}
						
					}
					
				}
				
			}
			
			$decodedEmails = isset($row['emails']) ? json_decode($row['emails'], true) : array();
			if (is_array($decodedEmails)) {
				
				foreach ($decodedEmails as $em) {
					
					if (is_string($em) && trim($em) !== '') {
						
						$emailList[] = trim($em);
						
					}
					
				}
				
			}
			$emailList = array_values(array_unique($emailList));
			
			$payId = isset($row['payId']) && is_string($row['payId']) ? trim($row['payId']) : '';
			$payName = isset($row['payName']) && is_string($row['payName']) ? trim($row['payName']) : '';
			$payMode = isset($row['payMode']) && is_string($row['payMode']) ? trim($row['payMode']) : '';
			if ($payId === 'stripe') {
				
				$paymentMethod = __('Pay with Stripe', 'booking-package');
				
			} else if ($payId === 'stripe_konbini') {
				
				$paymentMethod = __('Pay at Convenience Store', 'booking-package');
				
			} else if ($payId === 'stripe_paypay') {
				
				$paymentMethod = sprintf(__('Pay with %s', 'booking-package'), 'PayPay');
				
			} else if ($payId === 'paypal') {
				
				$paymentMethod = __('Pay with PayPal', 'booking-package');
				
			} else if ($payName !== '' && strtolower($payMode) !== 'locally' && strtolower($payId) !== 'locally') {
				
				$paymentMethod = $payName;
				
			} else if ($payMode !== '' && strtolower($payMode) !== 'locally') {
				
				$paymentMethod = $payMode;
				
			} else {
				
				$paymentMethod = __('Local Payment', 'booking-package');
				
			}
			$formattedAmount = $this->formatCost($amount, $rowCurrency);
			
			return array(
				'key' => intval($row['key']),
				'accountKey' => $rowAccountKey,
				'type' => $calendarType,
				'bookingDate' => $bookingDate,
				'year' => $year,
				'month' => $month,
				'day' => $day,
				'calendarName' => $calendarName,
				'courseName' => $courseName,
				'customerName' => implode(' ', $customerNameParts),
				'customerEmail' => implode(', ', $emailList),
				'userLogin' => isset($row['user_login']) ? (string) $row['user_login'] : '',
				'amount' => $formattedAmount,
				'paymentMethod' => $paymentMethod,
				'payId' => isset($row['payId']) ? (string) $row['payId'] : '',
				'payToken' => isset($row['payToken']) ? (string) $row['payToken'] : '',
				'status' => isset($row['status']) ? (string) $row['status'] : '',
				'cancellationToken' => isset($row['cancellationToken']) ? (string) $row['cancellationToken'] : '',
				'formFields' => $formFields,
				'formFieldLabels' => $formFieldLabels,
			);
			
		}
		
		public function searchBookedCustomers() {
			
			global $wpdb;
			$keyword = isset($_POST['keyword']) ? trim(sanitize_text_field(wp_unslash($_POST['keyword']))) : '';
			$accountKey = isset($_POST['accountKey']) ? intval($_POST['accountKey']) : 0;
			$status = isset($_POST['status']) ? strtolower(trim(sanitize_text_field(wp_unslash($_POST['status'])))) : '';
			$page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
			$perPage = isset($_POST['perPage']) ? intval($_POST['perPage']) : 50;
			if ($perPage < 1 || $perPage > 100) {
				
				$perPage = 50;
				
			}
			$offset = ($page - 1) * $perPage;
			
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$whereData = $this->buildBookedCustomersSearchWhere($keyword, $accountKey, $status);
			$whereSql = $whereData['where'];
			$params = $whereData['params'];
			
			$countSql = "SELECT COUNT(*) FROM `" . $table_name . "` WHERE " . $whereSql . ";";
			if (count($params) > 0) {
				
				$countSql = $wpdb->prepare($countSql, $params);
				
			}
			$total = intval($wpdb->get_var($countSql));
			$totalPages = $total > 0 ? intval(ceil($total / $perPage)) : 1;
			
			$selectParams = $params;
			$selectParams[] = $perPage;
			$selectParams[] = $offset;
			$selectSql = $wpdb->prepare(
				"SELECT * FROM `" . $table_name . "` WHERE " . $whereSql . " ORDER BY `key` DESC LIMIT %d OFFSET %d;",
				$selectParams
			);
			$rows = $wpdb->get_results($selectSql, ARRAY_A);
			
			$defaultCurrency = get_option($this->prefix . "currency", 'usd');
			$dateFormat = intval(get_option($this->prefix . "dateFormat", 0));
			$positionOfWeek = get_option($this->prefix . "positionOfWeek", "before");
			$calendarAccountsCache = array();
			$items = array();
			
			foreach ((array) $rows as $row) {
				
				$item = $this->formatBookedCustomerSearchItem($row, $calendarAccountsCache, $defaultCurrency, $dateFormat, $positionOfWeek);
				unset($item['formFields'], $item['formFieldLabels']);
				$items[] = $item;
				
			}
			
			$emailEnableListByAccount = array();
			$accountKeys = array();
			foreach ($items as $searchItem) {
				
				$itemAccountKey = isset($searchItem['accountKey']) ? intval($searchItem['accountKey']) : 0;
				if ($itemAccountKey > 0 && !isset($emailEnableListByAccount[$itemAccountKey])) {
					
					$accountKeys[] = $itemAccountKey;
					$emailEnableListByAccount[$itemAccountKey] = array(
						'booking_approved_notification' => array('enable' => 0),
						'booking_pending_notification' => array('enable' => 0),
						'booking_cancellation_notification' => array('enable' => 0),
					);
					
				}
				
			}
			if (count($accountKeys) > 0) {
				
				$emailTableName = $wpdb->prefix . 'booking_package_email_settings';
				$placeholders = implode(', ', array_fill(0, count($accountKeys), '%d'));
				$emailSql = $wpdb->prepare(
					"SELECT `accountKey`, `mail_id`, `enable` FROM `" . $emailTableName . "` WHERE `accountKey` IN (" . $placeholders . ") AND `mail_id` IN ('booking_approved_notification', 'booking_pending_notification', 'booking_cancellation_notification');",
					$accountKeys
				);
				$emailRows = $wpdb->get_results($emailSql, ARRAY_A);
				foreach ((array) $emailRows as $emailRow) {
					
					$itemAccountKey = isset($emailRow['accountKey']) ? intval($emailRow['accountKey']) : 0;
					$mailId = isset($emailRow['mail_id']) ? (string) $emailRow['mail_id'] : '';
					if (isset($emailEnableListByAccount[$itemAccountKey]) && isset($emailEnableListByAccount[$itemAccountKey][$mailId])) {
						
						$emailEnableListByAccount[$itemAccountKey][$mailId]['enable'] = isset($emailRow['enable']) ? intval($emailRow['enable']) : 0;
						
					}
					
				}
				
			}
			
			return array(
				'status' => 'success',
				'items' => $items,
				'emailEnableList' => $emailEnableListByAccount,
				'total' => $total,
				'page' => $page,
				'perPage' => $perPage,
				'totalPages' => $totalPages,
			);
			
		}
		
		public function getDownloadSearchedCSV() {
			
			global $wpdb;
			$keyword = isset($_POST['keyword']) ? trim(sanitize_text_field(wp_unslash($_POST['keyword']))) : '';
			$accountKey = isset($_POST['accountKey']) ? intval($_POST['accountKey']) : 0;
			$status = isset($_POST['status']) ? strtolower(trim(sanitize_text_field(wp_unslash($_POST['status'])))) : '';
			
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$whereData = $this->buildBookedCustomersSearchWhere($keyword, $accountKey, $status);
			$whereSql = $whereData['where'];
			$params = $whereData['params'];
			
			$selectSql = "SELECT * FROM `" . $table_name . "` WHERE " . $whereSql . " ORDER BY `key` DESC;";
			if (count($params) > 0) {
				
				$selectSql = $wpdb->prepare($selectSql, $params);
				
			}
			$rows = $wpdb->get_results($selectSql, ARRAY_A);
			
			$defaultCurrency = get_option($this->prefix . "currency", 'usd');
			$dateFormat = intval(get_option($this->prefix . "dateFormat", 0));
			$positionOfWeek = get_option($this->prefix . "positionOfWeek", "before");
			$calendarAccountsCache = array();
			
			$formattedItems = array();
			$customFieldColumns = array();
			foreach ((array) $rows as $row) {
				
				$item = $this->formatBookedCustomerSearchItem($row, $calendarAccountsCache, $defaultCurrency, $dateFormat, $positionOfWeek);
				$formattedItems[] = $item;
				if (isset($item['formFieldLabels']) && is_array($item['formFieldLabels'])) {
					
					foreach ($item['formFieldLabels'] as $fieldKey => $fieldLabel) {
						
						if (!array_key_exists($fieldKey, $customFieldColumns)) {
							
							$customFieldColumns[$fieldKey] = $fieldLabel;
							
						}
						
					}
					
				}
				
			}
			
			$headerRow = array(
				'ID',
				'Status',
				'Booking Date',
				'Calendar',
				'Service',
				'Customer Name',
				'Email',
				'Username',
				'Amount',
				'Payment Method',
				'Payment ID',
			);
			foreach ($customFieldColumns as $fieldLabel) {
				
				$headerRow[] = $fieldLabel;
				
			}
			
			$customersList = array();
			$customersList[] = $headerRow;
			
			foreach ($formattedItems as $item) {
				
				$csvRow = array(
					$item['key'],
					$item['status'],
					$item['bookingDate'],
					$item['calendarName'],
					$item['courseName'],
					$item['customerName'],
					$item['customerEmail'],
					$item['userLogin'],
					$item['amount'],
					$item['paymentMethod'],
					isset($item['payToken']) ? $item['payToken'] : '',
				);
				foreach ($customFieldColumns as $fieldKey => $fieldLabel) {
					
					$csvRow[] = (isset($item['formFields']) && array_key_exists($fieldKey, $item['formFields'])) ? $item['formFields'][$fieldKey] : '';
					
				}
				$customersList[] = $csvRow;
				
			}
			
			$lineBreakCodes = get_option($this->prefix . 'lineBreakCodesInCsv', 'LF');
			$fp = fopen('php://temp', 'r+');
			foreach ((array) $customersList as $value) {
				
				$safe_row = array_map(function($field) {
					
					if (is_string($field) && strlen($field) > 0) {
						
						$first_char = $field[0];
						if (in_array($first_char, array('=', '+', '-', '@', "\t", "\r"), true)) {
							
							return "'" . $field;
							
						}
						
					}
					return $field;
					
				}, $value);
				
				fputcsv($fp, $safe_row);
				
			}
			
			rewind($fp);
			$csv = stream_get_contents($fp);
			fclose($fp);
			
			if ($lineBreakCodes !== 'LF') {
				
				$csv = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $csv));
				
			}
			
			return array(
				'status' => 'success',
				'csv' => $csv,
				'count' => count($rows),
			);
			
		}
		
		public function serachCoupons($unixTime, $couponID, $accountKey) {
			
			#$currentDate = intval(date('Ymd'));
			$currentDate = intval(date('Ymd', $unixTime));
			$response = array('status' => 0, 'coupon' => array(), 'currentDate' => $currentDate, 'message' => '');
			
			$ip_address = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
			$rate_key = 'booking_package_coupon_rate_' . md5($ip_address);
			$attempt_count = intval(get_transient($rate_key));
			
			if ($attempt_count >= 20) {$response['message'] = __('Too many requests. Please try again later.', 'booking-package');
				return $response;
			}
			set_transient($rate_key, $attempt_count + 1, 5 * MINUTE_IN_SECONDS);
			
			global $wpdb;
            $table_name = $wpdb->prefix . "booking_package_coupons";
            $sql = $wpdb->prepare(
                "SELECT * FROM " . $table_name . " WHERE `active` = 1 AND `status` = 'active' AND `accountKey` = %d AND `id` = %s;", 
                array(
                    intval($accountKey), 
                    sanitize_text_field(trim($couponID))
                )
            );
            $coupon = $wpdb->get_row($sql, ARRAY_A);
            if (!empty($coupon)) {
				
				if ($coupon['target'] == 'users') {
					
					$user = $this->get_user();
					if (intval($user['status']) == 1) {
						
						$user_login = $user['user']['user_login'];
						if ($coupon['limited'] == 'limited') {
							
							$table_name = $wpdb->prefix . "booking_package_booked_customers";
							$sql = $wpdb->prepare(
								"SELECT COUNT(`key`) FROM " . $table_name . " WHERE `user_login` = %s AND `couponKey` = %d;", 
								array(
									sanitize_text_field($user_login),
									intval($coupon['key']), 
								)
							);
							$usedCoupon = $wpdb->get_row($sql, ARRAY_A);
							$response['usedCoupon'] = intval($usedCoupon['COUNT(`key`)']);
							if (intval($usedCoupon['COUNT(`key`)']) > 0) {
								
								$response['message'] = sprintf(__('You have already used the coupon code of "%s".', 'booking-package'), esc_html($couponID));
								return $response;
								
							}
							
						}
						
					} else {
						
						$response['message'] = sprintf(__('Not found the coupon code of "%s".', 'booking-package'), esc_html($couponID)) . " \nCause: 1";
						return $response;
						
					}
					
				}
				
				if (intval($coupon['expirationDateStatus']) == 1) {
					
					$isBooking = $this->validExpirationDate($currentDate, $coupon['expirationDateStatus'], $coupon['expirationDateFrom'], $coupon['expirationDateTo']);
					$response['isBooking'] = $isBooking;
					if ($isBooking === false) {
						
						$response['message'] = sprintf(__('Not found the coupon code of "%s".', 'booking-package'), esc_html($couponID) ) . " \nCause: 2";
						return $response;
						
					}
					
				}
                
                $string_array = array('name' => $coupon['name'], 'description' => $coupon['description'], 'options' => array() );
				$translated_texts = apply_filters('booking_package_get_translate_text', $string_array, 'coupon', $coupon['id'], intval($accountKey), get_locale() );
				if (is_array($translated_texts) && array_key_exists('name', $translated_texts) && array_key_exists('description', $translated_texts) ) {
					
					$coupon['name'] = $translated_texts['name'];
					$coupon['description'] = $translated_texts['description'];
					
				}
                
                $response['status'] = 1;
                $response['coupon'] = $coupon;
                
            } else {
				
				$response['message'] = sprintf(__('Not found the coupon code of "%s".', 'booking-package'), esc_html($couponID) ) . " \nCause: 3";
				
			}
			
			return $response;
			
		}
		
		public function serachCourse($accountKey, $scheduleKey, $key = false, $servicesDetails = null, $bookingYMD = null, $time = false, $bookingID = null){
			
			global $wpdb;
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$calendarAccount = $this->getCalendarAccount($accountKey);
			$table_name = $wpdb->prefix . "booking_package_schedules";
			$sql = $wpdb->prepare(
				"SELECT * FROM `".$table_name."` WHERE `key` = %d AND `status` = 'open';", 
				array(intval($scheduleKey))
			);
			$schedule = $wpdb->get_row($sql, ARRAY_A);
			
			$table_name = $wpdb->prefix . "booking_package_services";
			if ($key !== false) {
				
				$sql = $wpdb->prepare(
					"SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `key` = %d LIMIT 0, 1;", 
					array(intval($accountKey), intval($key))
				);
				
			}
			
			if ($time !== false) {
				
				$sql = $wpdb->prepare(
					"SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `time` = %d LIMIT 0, 1;", 
					array(intval($accountKey), intval($time))
				);
				
			}
			$row = $wpdb->get_row($sql, ARRAY_A);
			if (is_null($row)) {
				
				return array('status' => 'error', 'message' => sprintf(__('%s was not found', 'booking-package'), 'Service'));
				
			} else {
				
				$row = $setting->verifyService($row, $calendarAccount['isExtensionsValid'], 0);
				$isBooking = $this->validExpirationDate(intval($bookingYMD), intval($row['expirationDateStatus']), intval($row['expirationDateFrom']), intval($row['expirationDateTo']));
				if ($isBooking === false) {
					
					return array('status' => 'error', 'message' => sprintf(__('%s was not found', 'booking-package'), $row['name']));
					
				}
				
				$stopServiceUnderFollowingConditions = $this->stopServiceUnderFollowingConditions($accountKey, $scheduleKey, $schedule, $row, $servicesDetails, $bookingYMD, $bookingID);
				if ($stopServiceUnderFollowingConditions['status'] === false) {
					
					#return array('status' => 'error', 'message' => sprintf(__('%s was not found', 'booking-package'), $row['name']) . " #2");
					return array('status' => 'error', 'message' => __('Error', 'booking-package') .  "\n" . __('Service', 'booking-package') . ': ' . $row['name'] . "\n" . $stopServiceUnderFollowingConditions['message'] . ' #2');
					
				}
				
				return $row;
				
			}
			
		}
		
		
		/**
		 * Evaluates service-specific availability rules (Service Availability settings).
		 * 
		 * [NOTE]
		 * Overall calendar capacity, remaining seat management, and double-booking prevention
		 * are strictly and independently handled by separate processes such as updateRemainderSeart()
		 * using database transactions and table locks.
		 * This function does not manage the remaining capacity of the schedule itself; it is only
		 * responsible for determining whether individual service-specific restriction rules
		 * (such as concurrent booking limits or daily booking limits for a specific service) are satisfied.
		 * 
		 * Note: When modifying an existing booking ($bookingID is provided), it decrements the slot count
		 * by one as an update to the existing booking before evaluation.
		 */
		public function stopServiceUnderFollowingConditions($accountKey, $scheduleKey, $schedule, $requestService, $servicesDetails, $bookingYMD, $bookingID) {
			
			global $wpdb;
			$response = array('status' => true, 'message' => '');
			$hasServices = array();
			$timeSlots = array();
			$bookingIDs = array();
			$original_timezone = null;
			$sameStartTimeCount = 0;
			$dayCount = 0;
			$isOverlappedOtherStartTime = false;
			$table_name =$wpdb->prefix . "booking_package_booked_customers";
			
			if ($requestService['stopServiceUnderFollowingConditions'] == 'specifiedNumberOfTimes' && ($requestService['stopServiceForDayOfTimes'] == 'timeSlot' || $requestService['stopServiceForDayOfTimes'] == 'day' || $requestService['stopServiceForDayOfTimes'] == 'startTimeSlot')) {
				
				$calendarAccount = $this->getCalendarAccount($accountKey);
				$accountCalendarKey = (!empty($calendarAccount) && intval($calendarAccount['schedulesSharing']) == 1) ? intval($calendarAccount['targetSchedules']) : null;
				
				if (!empty($calendarAccount['timezone']) &&$calendarAccount['timezone'] !== 'none') {
					
					$original_timezone = date_default_timezone_get();
					date_default_timezone_set($calendarAccount['timezone']);
					
				}
				
				$dayStart = mktime(0, 0, 0,$schedule['month'], $schedule['day'], $schedule['year']);
				$dayEnd   = mktime(23, 59, 59,$schedule['month'], $schedule['day'], $schedule['year']);
				$dayKey   = sprintf('%04d%02d%02d',$schedule['year'], $schedule['month'], $schedule['day']);
				$prevDayKey = date('Ymd', $dayStart - 86400);
				$nextDayKey = date('Ymd', $dayEnd + 1);
				
				#$bookedServices =$this->getBookedServices(array(), $dayStart, $dayEnd, $accountKey, $accountCalendarKey);
				$bookedServices = $this->getBookedServices(array(), $dayStart - 86400, $dayEnd + 86400, $accountKey, $accountCalendarKey);
				$dayData = (!empty($bookedServices) && isset($bookedServices[$dayKey])) ? $bookedServices[$dayKey] : array();
				
				$targetServiceKey = intval($requestService['key']);
				
				if ($requestService['stopServiceForDayOfTimes'] == 'timeSlot') {
					
					$serviceDuration = intval($servicesDetails['time']);
					$reqStart = intval($schedule['unixTime']);
					$reqStartMin = (intval(date('H',$reqStart)) * 60) + intval(date('i', $reqStart));
					#$reqEndMin = min($reqStartMin +$serviceDuration, 1440);
					$reqEndMin = $reqStartMin + $serviceDuration;
					for ($m = $reqStartMin; $m < $reqEndMin; $m++) {
						
						$timeSlots[$m] = 0;
						
					}
					
					$dayOffsets = array(
						
						$prevDayKey => -1440,
						$dayKey => 0,
						$nextDayKey => 1440,
						
					);

					foreach ($dayOffsets as $dKey => $offsetMin) {
						
						if (!empty($bookedServices[$dKey])) {
							
							foreach ($bookedServices[$dKey] as $timeStr => $servicesInTime) {
								
								if (isset($servicesInTime[$targetServiceKey])) {
									
									$serviceInfo = $servicesInTime[$targetServiceKey];
									$existStartMin = (intval(substr($timeStr, 0, 2)) * 60) + intval(substr($timeStr, 2, 2)) + $offsetMin;
									$existEndMin = $existStartMin + intval($serviceInfo['maximumDurationTime']);
									$count = intval($serviceInfo['count']);
									
									if ($reqStartMin < $existEndMin && $existStartMin < $reqEndMin) {
										
										$overlapStart = max($reqStartMin, $existStartMin);
										$overlapEnd   = min($reqEndMin, $existEndMin);
										for ($m = $overlapStart; $m < $overlapEnd; $m++) {
											
											$timeSlots[$m] += $count;
											
										}
										
									}
									
								}
								
							}
							
						}
						
					}
					
					/**
					foreach ($dayData as $timeStr => $servicesInTime) {
						
						if (isset($servicesInTime[$targetServiceKey])) {
							
							$serviceInfo = $servicesInTime[$targetServiceKey];
							$existStartMin = (intval(substr($timeStr, 0, 2)) * 60) + intval(substr($timeStr, 2, 2));
							#$existEndMin = $existStartMin + intval($serviceInfo['maximumDurationTime']);
							$existEndMin = min($existStartMin + intval($serviceInfo['maximumDurationTime']), 1440);
							$count = intval($serviceInfo['count']);
							
							if ($reqStartMin < $existEndMin && $existStartMin < $reqEndMin) {
								
								$overlapStart = max($reqStartMin, $existStartMin);
								$overlapEnd   = min($reqEndMin,$existEndMin);
								for ($m = $overlapStart; $m < $overlapEnd; $m++) {
									
									$timeSlots[$m] += $count;
									
								}
								
							}
							
						}
						
					}
					**/
					
					if (empty($bookingID) === false) {
						
						for ($m = $reqStartMin; $m < $reqEndMin; $m++) {
							
							if (isset($timeSlots[$m]) && $timeSlots[$m] > 0) {
								
								$timeSlots[$m]--;
								
							}
							
						}
						
					}
					
					
				} else if ($requestService['stopServiceForDayOfTimes'] == 'day') {
					
					$dayCount = 0;
					foreach ($dayData as $timeStr => $servicesInTime) {
						
						if ( isset($servicesInTime[$targetServiceKey]) ) {
							
							$dayCount += intval($servicesInTime[$targetServiceKey]['count']);
							
						}
						
					}
					
					if (empty($bookingID) === false && $dayCount > 0) {
						
						$dayCount--;
						
					}
					
				}else if ($requestService['stopServiceForDayOfTimes'] == 'startTimeSlot') {
					
					$serviceDuration = intval($servicesDetails['time']);
					$reqStart = intval($schedule['unixTime']);
					$reqStartMin = (intval(date('H', $reqStart)) * 60) + intval(date('i', $reqStart));
					$reqEndMin = $reqStartMin + $serviceDuration;
					
					$sameStartTimeCount = 0;
					$isOverlappedOtherStartTime = false;
					
					$dayOffsets = array(
						$prevDayKey => -1440,
						$dayKey     => 0,
						$nextDayKey => 1440,
					);
					
					foreach ($dayOffsets as $dKey => $offsetMin) {
						
						if (!empty($bookedServices[$dKey])) {
							
							foreach ($bookedServices[$dKey] as $timeStr => $servicesInTime) {
								
								if (isset($servicesInTime[$targetServiceKey])) {
									
									$serviceInfo = $servicesInTime[$targetServiceKey];
									$existStartMin = (intval(substr($timeStr, 0, 2)) * 60) + intval(substr($timeStr, 2, 2)) + $offsetMin;
									$existEndMin = $existStartMin + intval($serviceInfo['maximumDurationTime']);
									$count = intval($serviceInfo['count']);
									
									if ($reqStartMin < $existEndMin && $existStartMin < $reqEndMin) {
										
										if ($existStartMin === $reqStartMin) {
											
											$sameStartTimeCount += $count;
											
										} else {
											
											$isOverlappedOtherStartTime = true;
											
										}
										
									}
									
								}
								
							}
							
						}
						
					}
					
					if (!empty($bookingID) && $sameStartTimeCount > 0) {
						
						$sameStartTimeCount--;
						
					}

				}
				
			} else {
				
				$sql = $wpdb->prepare(
					"SELECT `key`, `accountKey`, `status`, `options` FROM `" . $table_name . "` WHERE `scheduleKey` = %d AND `status` != 'canceled';", 
					array(intval($scheduleKey))
				);
				
				if (is_null($bookingID) === false) {
					$sql = $wpdb->prepare(
						"SELECT `key`, `accountKey`, `status`, `options` FROM `" . $table_name . "` WHERE `key` != %d AND `scheduleKey` = %d AND `status` != 'canceled';", 
						array(intval($bookingID), intval($scheduleKey))
					);
				}
				
				$rows = $wpdb->get_results($sql, ARRAY_A);
				foreach ((array) $rows as $row) {
					
					array_push($bookingIDs, intval($row['key']));
					$services = json_decode($row['options'], true);
					if (is_array($services)) {
						for ($i = 0; $i < count($services); $i++) {
							
							$serviceKey = intval($services[$i]['key']);
							if (isset($hasServices[$serviceKey])) {
								
								$hasServices[$serviceKey]++;
								
							} else {
								
								$hasServices[$serviceKey] = 1;
								
							}
							
						}
					}
					
				}
				
			}
			
			if (empty($bookingID) === false) {
				
				$bookingIDs = array_diff($bookingIDs, array($bookingID));
				$bookingIDs = array_values($bookingIDs);
				
			}
			
			if ($requestService['stopServiceUnderFollowingConditions'] == 'isNotEqual' || $requestService['stopServiceUnderFollowingConditions'] == 'isEqual') {
				
				$serviceDuration = (isset($servicesDetails['time']) && intval($servicesDetails['time']) > 0) ? intval($servicesDetails['time']) : intval($requestService['time']);
				$reqStartUnixTime = intval($schedule['unixTime']);
				$reqEndUnixTime = $reqStartUnixTime + ($serviceDuration * 60);
				$scheduleAccountKey = intval($schedule['accountKey']);
				
				$schedules_table = $wpdb->prefix . "booking_package_schedules";
				$scheduleSql = $wpdb->prepare(
					"SELECT `key`, `unixTime`, `capacity`, `remainder` FROM `" . $schedules_table . "` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` < %d) AND `status` = 'open' ORDER BY `unixTime` ASC;",
					array($scheduleAccountKey, $reqStartUnixTime, $reqEndUnixTime)
				);
				$targetSchedules = $wpdb->get_results($scheduleSql, ARRAY_A);
				
				
				$oldStartUnix = 0;
				$oldEndUnix = 0;
				$oldApplicantCount = 0;
				if (!empty($bookingID)) {
					
					$currentBookingSql = $wpdb->prepare(
						"SELECT `scheduleUnixTime`, `courseTime`, `options`, `applicantCount` FROM `" . $table_name . "` WHERE `key` = %d AND `status` != 'canceled';",
						array(intval($bookingID))
					);
					$currentBooking = $wpdb->get_row($currentBookingSql, ARRAY_A);
					if (!is_null($currentBooking)) {
						
						$oldDuration = intval($currentBooking['courseTime']);
						if ($oldDuration <= 0 && !empty($currentBooking['options'])) {
							
							$oldServices = json_decode($currentBooking['options'], true);
							if (is_array($oldServices)) {
								foreach ($oldServices as $oldService) {
									
									$oldDuration += isset($oldService['time']) ? intval($oldService['time']) : 0;
									if (isset($oldService['options']) && is_array($oldService['options'])) {
										
										foreach ($oldService['options'] as $oldOpt) {
											
											if (isset($oldOpt['selected']) && intval($oldOpt['selected']) === 1) {
												
												$oldDuration += isset($oldOpt['time']) ? intval($oldOpt['time']) : 0;
												
											}
											
										}
										
									}
									
								}
								
							}
							
						}
						$oldStartUnix = intval($currentBooking['scheduleUnixTime']);
						$oldEndUnix = $oldStartUnix + ($oldDuration * 60);
						$oldApplicantCount = intval($currentBooking['applicantCount']);
						
					}
					
				}
				
				$hasBookedSlot = false;
				$hasEmptySlot = false;
				foreach ((array) $targetSchedules as $slot) {
					
					$slotUnix = intval($slot['unixTime']);
					$capacity = intval($slot['capacity']);
					$remainder = intval($slot['remainder']);
					if ($oldApplicantCount > 0 && $slotUnix >= $oldStartUnix && $slotUnix < $oldEndUnix) {
						
						$remainder = min($capacity, $remainder + $oldApplicantCount);
						
					}
					
					if ($capacity !== $remainder) {
						
						$hasBookedSlot = true;
						
					} else {
						
						$hasEmptySlot = true;
						
					}
					
				}
				
				if ($requestService['stopServiceUnderFollowingConditions'] == 'isNotEqual') {
					
					if ($hasBookedSlot === true) {
						
						$response['status'] = false;
						$response['message'] = __('Stop Offering This Service Under the Following Conditions', 'booking-package') . ': ' . sprintf( __("When the '%s' and '%s' values for the time slot do not match.", 'booking-package'), __('Available Slots', 'booking-package'), __('Remaining Slots', 'booking-package') );
						
					}
					if ($requestService['doNotStopServiceAsException'] == 'sameServiceIsNotStopped') {
						
						if (isset($hasServices[intval($requestService['key'])])) {
							
							$response['status'] = true;
							$response['message'] = __('Stop Offering This Service Under the Following Conditions', 'booking-package') . ': ' . __('Allow booking this service if its start time overlaps with the start time of an existing booking for the same service.', 'booking-package');
							
						}
						
					}
					
				} else if ($requestService['stopServiceUnderFollowingConditions'] == 'isEqual') {
					
					if (empty($targetSchedules) || $hasEmptySlot === true) {
						
						$response['status'] = false;
						$response['message'] = __('Stop Offering This Service Under the Following Conditions', 'booking-package') . ': ' . sprintf( __("When the '%s' and '%s' values for the time slot are equal.", 'booking-package'), __('Available Slots', 'booking-package'), __('Remaining Slots', 'booking-package') );
						
					}
					
				}
				
			} else if ($requestService['stopServiceUnderFollowingConditions'] == 'specifiedNumberOfTimes') {
				
				if ($requestService['stopServiceForDayOfTimes'] == 'startTimeSlot') {
					
					$limit = intval($requestService['stopServiceForSpecifiedNumberOfTimes']);
					if ($isOverlappedOtherStartTime === true || $sameStartTimeCount >= $limit) {
						
						$response['status'] = false;
						$response['message'] = __('Stop Offering This Service Under the Following Conditions', 'booking-package') . ': ' . __('Target', 'booking-package') . ' > ' . __('Maximum bookings per start time slot', 'booking-package');
						
					}
					
				} else if ($requestService['stopServiceForDayOfTimes'] == 'timeSlot') {
					
					foreach ($timeSlots as $time => $slot) {
						
						if (intval($slot) >= intval($requestService['stopServiceForSpecifiedNumberOfTimes'])) {
							
							$response['status'] = false;
							$response['message'] = __('Stop Offering This Service Under the Following Conditions', 'booking-package') .': ' . __('Target', 'booking-package') . ' > ' . __('Bookings per time slot', 'booking-package');
							break;
							
						}
						
					}
					
				} else if ($requestService['stopServiceForDayOfTimes'] == 'day') {
					
					if ($dayCount >= intval($requestService['stopServiceForSpecifiedNumberOfTimes'])) {
						
						$response['status'] = false;
						$response['message'] = __('Stop Offering This Service Under the Following Conditions', 'booking-package') .': ' . __('Target', 'booking-package') . ' > ' . __('Total bookings per day', 'booking-package');
						
						if (!is_null($original_timezone)) {
							
							date_default_timezone_set($original_timezone);
							
						}
						
						return $response;
						
					}
					
				}
				
			}
			
			if (!is_null($original_timezone)) {
				
				date_default_timezone_set($original_timezone);
				
			}
			
			return $response;
			
		}
		
		public function validExpirationDate($bookingYMD, $expirationDateStatus, $expirationDateFrom, $expirationDateTo) {
			
			$isBooking = true;
			if (is_int($bookingYMD) && intval($expirationDateStatus) == 1 && $expirationDateFrom != 0 && $expirationDateTo != 0 && (($expirationDateFrom <= $bookingYMD && $expirationDateTo < $bookingYMD) || ($expirationDateFrom > $bookingYMD && $expirationDateTo >= $bookingYMD))) {
				
				$isBooking = false;
				
			}
			
			return $isBooking;
			
		}
		
		public function getStatus($userDetail = false){
			
			#$this->automaticApprove = boolval(intval(get_option($this->prefix."automaticApprove", 0)));
			$this->automaticApprove = intval(get_option($this->prefix."automaticApprove", 0));
			if ($this->automaticApprove == 0) {
				
				$this->automaticApprove = false;
				
			} else {
				
				$this->automaticApprove = true;
				
			}
			$status = "pending";
			if ($userDetail !== false) {
				
				if (isset($userDetail['status'])) {
					
					return $userDetail['status'];
					
				} else {
					
					if ($this->automaticApprove === true) {
						
						$status = "approved";
						
					}
					
				}
				
			} else {
				
				if ($this->automaticApprove === true) {
					
					$status = "approved";
					
				}
				
			}
			
			return $status;
			
		}
		
		public function serachSchedule($unixTime, $accountKey = 1){
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_schedules";
			$sql = $wpdb->prepare(
				"SELECT `key`,`unixTime`,`title`,`capacity`,`remainder`,`stop` FROM `".$table_name."` WHERE `accountKey` = %d AND `unixTime` = %d AND `status` = 'open' LIMIT 0, 1;", 
				array(intval($accountKey), intval($unixTime))
			);
			$row = $wpdb->get_row($sql, ARRAY_A);
			if (is_null($row)) {
				
				return array('status' => 'error');
				
			} else {
				
				return $row;
				
			}
			
		}
		
		public function updatePricesForGuest($guests, $numberKeys) {
			
			for ($a = 0; $a < count($guests); $a++) {
				
				for ($i = 0; $i < count($numberKeys); $i++) {
					
					if (isset($guests[$a][$numberKeys[$i]]) === false) {
						
						$guests[$a][$numberKeys[$i]] = $guests[$a]['price'];
						
					}
					
				}
				
			}
			
			return $guests;
			
		}
		
		public function getExtraChargeForHotelOption($options, $selectedOption, $nights, $adults, $children) {
			
			$extraCharge = 0;
			if ($options['range'] == 'oneBooking' && $options['target'] == 'guests') {
				
				$extraCharge = ($adults * intval($selectedOption['adult'])) + ($children * intval($selectedOption['child']));
				
			} else if ($options['range'] == 'oneBooking' && $options['target'] == 'room') {
				
				$extraCharge = intval($selectedOption['room']);
				
			} else if ($options['range'] == 'allDays' && $options['target'] == 'guests') {
				
				$extraCharge = $nights * ( ($adults * intval($selectedOption['adult'])) + ($children * intval($selectedOption['child'])) );
				
			} else if ($options['range'] == 'allDays' && $options['target'] == 'room') {
				
				$extraCharge = $nights * intval($selectedOption['room']);
				
			}
			
			return $extraCharge;
			
		}
		
		public function summer_time_offset($unix_timestamp, $timeZone) {
			
			$datetime = new DateTime();
			$datetime->setTimestamp($unix_timestamp);
			$timezone = $datetime->getTimezone();
			
			$is_dst = $timezone->getTransitions($unix_timestamp, $unix_timestamp);
			$summer_time = $is_dst[0]['isdst'];
			$summer_time_offset_seconds = 0;
			
			if ($summer_time) {
				
				$summer_time_offset_seconds = $timezone->getOffset($datetime) - $timezone->getOffset(new DateTime('now', new DateTimeZone($timeZone)));
				
			}
			
			return $summer_time_offset_seconds;
			
			
		}
		
		public function createAccommodationDetails($originCalendarKey, $calendarAccountKey, $json, $sql_start_unixTime, $applicantCount, $type, $accommodationDetails = null){
			
			global $wpdb;
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$numberKeys = $setting->getListOfDaysOfWeek();
			$calendarAccount = $this->getCalendarAccount($calendarAccountKey);
			$timeZone = $calendarAccount['timezone'];
			$accountKey = $calendarAccount['key'];
			$person = 0;
			$nights = 0;
			$additionalFee = 0;
			$totalCost = 0;
			$totalTax = 0;
			#$accommodationDetails['taxesFee']
			if (is_null($accommodationDetails)) {
				
				$accommodationDetails = array("scheduleList" => array(), "guestsList" => array(), "optionsList" => array(), 'type' => $calendarAccount['type'], 'taxes' => array(), 'taxesFee' => 0, 'applicantCount' => $applicantCount);
				
			} else {
				
				$unixTimeEnd = $accommodationDetails['checkOut'];
				$nights = $accommodationDetails['nights'];
				$additionalFee = $accommodationDetails['additionalFee'];
				$totalCost = $accommodationDetails['accommodationFee'];
					
			}
			
			if (is_array($json)) {
				
				$jsonList = $json;
				
			} else {
				
				#$jsonList = json_decode(str_replace("\\", "", $json), true);
				$jsonList = json_decode(stripslashes($json), true);
				
			}
			
			if (!is_array($jsonList) || ($type == 'book' && (!isset($jsonList['list']) || !is_array($jsonList['list']) || empty($jsonList['list'])))) {
				
				return array("status" => "error", "message" => __("Invalid booking data.", 'booking-package'));
				
			}
			
			if ($type === 'update' && isset($accommodationDetails['checkOut']) && $jsonList === array()) {
				return $accommodationDetails;
			}

			if (isset($jsonList['applicantCount'])) {
				
				$accommodationDetails['applicantCount'] = intval($jsonList['applicantCount']);
				$applicantCount = intval($jsonList['applicantCount']);
				
			}
			
			if (intval($accommodationDetails['applicantCount']) <= 0) {
				
				return array("status" => "error", "message" => __("Invalid number of rooms.", 'booking-package'));
				
			}
			
			if (intval($accommodationDetails['applicantCount']) === 0) {
				
				$accommodationDetails['applicantCount'] = 1;
				$applicantCount = 1;
				
			}
			
			#$sql_start_unixTime += $this->summer_time_offset($sql_start_unixTime, $calendarAccount['timezone']);
			$dateFormat = intval(get_option($this->prefix."dateFormat", 0));
			$positionOfWeek = get_option($this->prefix."positionOfWeek", "before");
			$scheduleList = array();
			if (array_key_exists('list', $jsonList) === true && empty($jsonList['list']) === false) {
				
				$scheduleList = array_values($jsonList['list']);
				
			}
			
			$first = null;
			$last = null;
			if (count($scheduleList) != 0) {
				
				$nights = count($scheduleList);
				$scheduleCount = 0;
				$totalCost = 0;
				$accommodationDetails['scheduleList'] = array();
				$accommodationDetails['scheduleDetails'] = array();
				$first = reset($scheduleList);
				$first_unixTime = $first['unixTime'];
				$last = array('unixTime' => strtotime("+" . $nights . " days", intval($first['unixTime']) ) );
				$table_name = $wpdb->prefix . "booking_package_schedules";
				if ($type == 'book' && intval($first_unixTime) !== intval($sql_start_unixTime)) {
					
					return array("status" => "error", "message" => __("Invalid booking data.", 'booking-package'));
					
				}
				
				for ($i = 0; $i <= ($nights - 1); $i++) {
					
					$check_in_date = new DateTime("@$first_unixTime");
					$check_in_date->setTimezone(new DateTimeZone($timeZone));
					$time = $check_in_date->modify('+' . $i . ' day')->getTimestamp();
					#$time = $time->getTimestamp();
					#echo $i . ' = ' . date('Y-m-d H:i', $time) . '<br>';
					$sql = $wpdb->prepare(
						"SELECT `key`, `month`, `day`, `year`, `title`, `stop`, `weekKey`, `unixTime`, `cost`, `remainder` FROM `" . $table_name . "` WHERE `accountKey` = %d AND `month` = %d AND `day` = %d AND `year` = %d AND `status` = 'open' ORDER BY `unixTime` ASC;", 
						array(intval($accountKey), intval(date('n', $time)), intval(date('j', $time)), intval(date('Y', $time)))
					);
					$row = $wpdb->get_row($sql, ARRAY_A);
					if (is_null($row)) {
						
						$date = $this->dateFormat($dateFormat, $positionOfWeek, $time, '', false, false, 'text');
						return array("status" => "error", "message" => sprintf(__("There is no vacancy in the room on %s", 'booking-package'), $date), 'applicantCount' => 0, );
						
					} else {
						
						$scheduleCount++;
						array_push($accommodationDetails['scheduleList'], $row['key']);
						$accommodationDetails['scheduleDetails'][$row['unixTime']] = $row;
						$date = $this->dateFormat($dateFormat, $positionOfWeek, $row['unixTime'], $row['title'], false, false, 'text');
						if ( $type == 'book' && intval($row['remainder']) < intval($applicantCount) ) {
							
							return array("status" => "error", "message" => sprintf(__("There is no vacancy in the room on %s", 'booking-package'), $date));
							
						}
						
						if ($this->confirmRegularHolidays($accountKey, $row['month'], $row['day'], $row['year']) === true) {
							
							return array("status" => "error", "message" => __("The requested schedule has been closed.", 'booking-package'));
							
						}
						
						if ($row['stop'] == 'true' || $row['stop'] == 'auto_publish') {
							
							return array("status" => "error", "message" => sprintf(__("Booking of %s is suspended.", 'booking-package'), $date));
								
						}
						
						$totalCost += intval($row['cost']) * $applicantCount;
						
					}
					
				}
				
				if ($scheduleCount != 0) {
					
					ksort($accommodationDetails['scheduleDetails']);
					
					$checkInKey = isset($jsonList['checkInKey']) ? intval($jsonList['checkInKey']) : 0;
					$checkOutKey = isset($jsonList['checkOutKey']) ? intval($jsonList['checkOutKey']) : 0;
					if ($checkInKey <= 0 || $checkOutKey <= 0) {
						
						return array("status" => "error", "message" => __("Invalid booking data.", 'booking-package'));
						
					}
					
					$table_name = $wpdb->prefix . "booking_package_schedules";
					$sql = $wpdb->prepare(
						"SELECT `key`,`accountKey`,`month`,`day`,`year`,`weekKey`,`unixTime` FROM `" . $table_name . "` WHERE `key` = %d AND `accountKey` = %d AND `status` = 'open';",
						array($checkInKey, intval($accountKey))
					);
					$checkInRow = $wpdb->get_row($sql, ARRAY_A);
					
					$sql = $wpdb->prepare(
						"SELECT `key`,`accountKey`,`month`,`day`,`year`,`weekKey`,`unixTime` FROM `" . $table_name . "` WHERE `key` = %d AND `accountKey` = %d AND `status` = 'open';",
						array($checkOutKey, intval($accountKey))
					);
					$checkOutRow = $wpdb->get_row($sql, ARRAY_A);
					
					$stayUnixTimes = array_keys($accommodationDetails['scheduleDetails']);
					$firstStayUnixTime = !empty($stayUnixTimes) ? intval($stayUnixTimes[0]) : 0;
					$expectedCheckOutUnixTime = strtotime("+" . $nights . " days", $firstStayUnixTime);
					
					if ( !is_array($checkInRow) || !is_array($checkOutRow) || intval($checkInRow['unixTime']) !== $firstStayUnixTime || intval($checkOutRow['unixTime']) !== intval($expectedCheckOutUnixTime) ) {
						
						return array("status" => "error", "message" => __("Invalid booking data.", 'booking-package'));
						
					}
					
					$checkInUnixTime = $checkInRow['unixTime'];
					$accommodationDetails['checkInSchedule'] = $checkInRow;
					$checkOutUnixTime = $checkOutRow['unixTime'];
					$accommodationDetails['checkOutSchedule'] = $checkOutRow;
					
					$table_name = $wpdb->prefix . "booking_package_regular_holidays";
					$sql = $wpdb->prepare(
						"SELECT `month`,`day`,`year`,`unixTime`,`status` FROM `" . $table_name . "` WHERE `accountKey` = 'national' AND `status` = 1 AND `unixTime` >= %d AND `unixTime` < %d ORDER BY `unixTime` ASC;", 
						array( intval($checkInUnixTime), intval($checkOutUnixTime) )
					);
					
					$rows = $wpdb->get_results($sql, ARRAY_A);
					$rows = $this->addPriceKeyByDayOfWeek($rows, $numberKeys, true);
					$accommodationDetails['scheduleDetails'] = $this->addPriceKeyByDayOfWeek($accommodationDetails['scheduleDetails'], $numberKeys, false);
					
					foreach ((array) $rows as $row) {
						
						$key = date('U', mktime(0, 0, 0, intval($row['month']), intval($row['day']), intval($row['year'])));
						$accommodationDetails['scheduleDetails'][$key]['priceKeyByDayOfWeek'] = $row['priceKeyByDayOfWeek'];
						
					}
					#var_dump($accommodationDetails['scheduleDetails']);
					foreach ((array) $accommodationDetails['scheduleDetails'] as $schedule) {
						
						if ($schedule['priceKeyByDayOfWeek'] == 'priceOnNationalHoliday') {
							
							$dayBeforeUnixTime = intval($schedule['unixTime']) - (1440 * 60);
							#$dayBeforeKey = date('Y', $dayBeforeUnixTime) . date('m', $dayBeforeUnixTime) . date('d', $dayBeforeUnixTime);
							if (isset($accommodationDetails['scheduleDetails'][$dayBeforeUnixTime]) && $accommodationDetails['scheduleDetails'][$dayBeforeUnixTime]['priceKeyByDayOfWeek'] != 'priceOnNationalHoliday') {
								
								$accommodationDetails['scheduleDetails'][$dayBeforeUnixTime]['priceKeyByDayOfWeek'] = 'priceOnDayBeforeNationalHoliday';
								
							}
							
						}
						
					}
					
					$sql_max_unixTime = strtotime("+" . $nights . " days", intval($sql_start_unixTime) );
					
					$accommodationDetails['checkIn'] = intval($sql_start_unixTime);
					$accommodationDetails['checkOut'] = intval($sql_max_unixTime);
					#$accommodationDetails['checkOut'] = intval($sql_max_unixTime) + (1440 * 60);
					$accommodationDetails['lastUnixTime'] = intval($sql_max_unixTime);
					$accommodationDetails['nights'] = $nights;
					
					if (has_filter('booking_package_validate_accommodation_nights')) {
						
						$validateResult = apply_filters('booking_package_validate_accommodation_nights', array('status' => 'success', 'message' => null), $nights, $calendarAccount);
						if (isset($validateResult['status']) && $validateResult['status'] === 'error') {
							
							return $validateResult;
							
						}
						
					} else if (intval($calendarAccount['isExtensionsValid']) === 1) {
						
						$minNights = intval($calendarAccount['minimumNights']);
						$maxNights = intval($calendarAccount['maximumNights']);
						if ($minNights > 0 && $nights < $minNights) {
							
							return array(
								'status'  => 'error',
								'message' => sprintf(__('Minimum length of stay is %d nights.', 'booking-package'), $minNights)
							);
							
						}
						if ($maxNights > 0 && $nights > $maxNights) {
							
							return array(
								'status'  => 'error',
								'message' => sprintf(__('Maximum length of stay is %d nights.', 'booking-package'), $maxNights)
							);
							
						}
						
					}
					
					$accommodationDetails['accommodationFee'] = $totalCost;
					$accommodationDetails['sql_max_unixTime'] = $sql_max_unixTime;
					$maintenanceTime = 0;
					$sql_max_unixTime += $maintenanceTime * 60;
					#$sql_max_unixTime = $sql_start_unixTime + ($courseTime * 60) + ($maintenanceTime * 60);
					$table_name = $wpdb->prefix . "booking_package_schedules";
					$account_sql = "SELECT * FROM `" . $table_name . "` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` < %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
					$valueArray = array(intval($accountKey), intval($sql_start_unixTime), intval($sql_max_unixTime));
					$accommodationDetails['sql'] = $account_sql;
					$accommodationDetails['valueArray'] = $valueArray;
					$jsonList['sql'] = $wpdb->prepare($account_sql, $valueArray);
					
				} else {
					
					return array("status" => "error", "message" => __("The requested schedule has been closed.", 'booking-package'));
					
				}
				
			}
			// Start
			$personAmount = 0;
			$optionsAmount = 0;
			if (!isset($jsonList['rooms']) || !is_array($jsonList['rooms'])) {
				
				$jsonList['rooms'] = array();
				
			}
			
			$policy = $calendarAccount;
			$countGuests = false;
			$requiredGuests = array();
			$requiredOptions = array();
			$guestRows = array();
			$optionRows = array();
			if ($type === 'book') {
				if (intval($originCalendarKey) !== intval($calendarAccountKey)) {
					$policy = $this->getCalendarAccount($originCalendarKey);
				}
				if (!$policy) {
					return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
				}
				$table = $wpdb->prefix . 'booking_package_guests';
				$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM `$table` WHERE accountKey = %d AND active = 'true'", $originCalendarKey), ARRAY_A);
				if ($wpdb->last_error !== '') {
					return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
				}
				$countGuests = (intval($policy['guestsBool']) === 1 && count($rows) > 0);
				foreach ($rows as $row) {
					$guest = $setting->verifyGuest($row, $policy['isExtensionsValid'], 1);
					$guestRows[$row['key']] = $guest;
					if ($countGuests && intval($guest['required']) === 1) {
						$requiredGuests[$row['key']] = true;
					}
				}
				$table = $wpdb->prefix . 'booking_package_hotel_options';
				$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM `$table` WHERE accountKey = %d AND active = 'true'", $originCalendarKey), ARRAY_A);
				if ($wpdb->last_error !== '') {
					return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
				}
				foreach ($rows as $row) {
					$option = $setting->verifyOptionForHotel($row, $policy['isExtensionsValid']);
					if ($option['active'] !== 'true') {
						continue;
					}
					$optionRows[$row['key']] = $option;
					if (intval($option['required']) === 1) {
						$requiredOptions[$row['key']] = true;
					}
				}
				if ((($countGuests || $requiredOptions || $jsonList['rooms']) && count($jsonList['rooms']) !== intval($applicantCount))
					|| (intval($policy['multipleRooms']) === 0 && intval($applicantCount) > 1)) {
					return array('status' => 'error', 'message' => __('Invalid number of rooms.', 'booking-package'));
				}
			}

			if (count($jsonList['rooms']) != 0) {
				
				$additionalFee = 0;
				$adult = 0;
				$children = 0;
				$rooms = array();
				foreach ((array) $jsonList['rooms'] as$roomKey => $room) {
					
					$adultInRoom = 0;
					$childrenInRoom = 0;
					$requiredGuestsTotalInRoom = 0;
					$roomPersonAmount = 0;
					$roomOptionsAmount = 0;
					/** guests **/
					if (!is_array($room)) {
						return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
					}
					$selectedGuests = (isset($room['guests']) && is_array($room['guests'])) ? $room['guests'] : array();
					$optionsList = (isset($room['options']) && is_array($room['options'])) ? $room['options'] : array();
					if (array_diff_key($requiredGuests, $selectedGuests) || array_diff_key($requiredOptions, $optionsList)) {
						return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
					}
					foreach ((array) $selectedGuests as $key => $value) {
						
						$guests_row = array();
						$guestsArray = array();
						$guests = array();
						$selected = false;
						if ($type == 'book') {
							
							if (!isset($guestRows[$key])) {
								return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
							}
							$guests_row = $guestRows[$key];
							$guestsArray = json_decode($guests_row['json'], true);
							
						} else if ($type == 'update') {
							
							$guests_row =$accommodationDetails['rooms'][$roomKey]['guestsList'][$key];
							$guestsArray =$guests_row['json'];
							array_shift($guestsArray);
							
						}
						
						$guestsArray = $this->updatePricesForGuest($guestsArray,$numberKeys);
						for ($i = 0; $i < count($guestsArray); $i++) {
							
							if (isset($value['number']) && isset($value['name']) && intval($value['number']) == intval($guestsArray[$i]['number']) && $value['name'] == $guestsArray[$i]['name']) {
								
								$additionalFee += intval($guestsArray[$i]['price']) * $nights;
								foreach ((array) $accommodationDetails['scheduleDetails'] as $schedule_day) {
									
									$weekKey = intval($schedule_day['weekKey']);
									$dayIndex = ($weekKey == 0) ? 6 : ($weekKey - 1);
									$weekdayPriceKey = $numberKeys[$dayIndex];
									
									$guestPrice = isset($guestsArray[$i][$weekdayPriceKey]) ? intval($guestsArray[$i][$weekdayPriceKey]) : 0;
									$priceKey = $schedule_day['priceKeyByDayOfWeek'];
									if (isset($guestsArray[$i][$priceKey]) && intval($guestsArray[$i][$priceKey]) > 0) {
										$guestPrice = intval($guestsArray[$i][$priceKey]);
									}
									
									$roomPersonAmount += $guestPrice;
									
								}
								
								$selectedGuestNumber = intval($guestsArray[$i]['number']);
								if ($selectedGuestNumber < 0) {
									return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
								}
								if (isset($requiredGuests[$key])) {
									$requiredGuestsTotalInRoom += $selectedGuestNumber;
								}
								$selected = true;
								$guestsArray[$i]['selected'] = 1;
								$person += intval($guestsArray[$i]['number']);
								if ($guests_row['target'] == 'adult') {
									
									$adult += intval($guestsArray[$i]['number']);$adultInRoom += intval($guestsArray[$i]['number']);
									
								} else {
									
									$children += intval($guestsArray[$i]['number']);$childrenInRoom += intval($guestsArray[$i]['number']);
									
								}
								
							} else {
								
								$guestsArray[$i]['selected'] = 0;
								
							}
							
						}
						
						if ($selected === false) {
							
							if ($type == 'book' && intval($guests_row['required']) === 1) {
								
								return array("status" => "error", "message" => __("Invalid booking data.", 'booking-package'));
								
							}
							
							array_unshift($guestsArray, array("number" => 0, "price" => 0, "name" => "SELECT", "selected" => 1));
							
						} else {
							
							array_unshift($guestsArray, array("number" => 0, "price" => 0, "name" => "SELECT", "selected" => 0));
							
						}
						
						$guestsArray =$this->updatePricesForGuest($guestsArray,$numberKeys);
						$guests_row['json'] =$guestsArray;
						$room['guestsList'][$key] =$guests_row;
						
					}
					
					if (!empty($requiredGuests) && $requiredGuestsTotalInRoom < 1) {
						return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
					}
					if ($countGuests) {
						$occupancy = $adultInRoom + (intval($policy['includeChildrenInRoom']) === 1 ? $childrenInRoom : 0);
						if ($occupancy < 1 || $occupancy > intval($policy['numberOfPeopleInRoom'])) {
							return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
						}
					}
					$room['personAmount'] =$roomPersonAmount;
					$personAmount +=$roomPersonAmount;
					/** guests **/
					
					/** options **/
					
					$totalNumberOfOptions = 0;
					foreach ((array) $optionsList as $key => $value) {
						
						$selected = false;
						$options = array();
						$optionsArray = array();
						if ($type == 'book') {
							
							if (!isset($optionRows[$key])) {
								return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
							}
							$options = $optionRows[$key];
							$options = $setting->getTranslateOption($options, intval($originCalendarKey));
							$optionsArray = json_decode($options['json'], true);
							
						} else if ($type == 'update') {
							
							$options =$accommodationDetails['rooms'][$roomKey]['optionsList'][$key];
							$optionsArray = (function($savedValuesWithOption) {
								
								array_shift($savedValuesWithOption);
								foreach ((array) $savedValuesWithOption as $key =>$value) {
									
									$savedValuesWithOption[$key]['selected'] = 0;
									
								}
								return $savedValuesWithOption;
								
							})($options['json']);
							
							if (isset($value['selected'])) {
								
								unset($value['selected']);
								
							}
							
						}
						
						if (isset($value['index']) && intval($value['index']) > 0) {
							
							$index = intval($value['index']) - 1;
							if (!isset($optionsArray[$index])) {
								
								return array("status" => "error", "message" => __("Invalid booking data.", 'booking-package'));
								
							}
							
							$selected = true;
							$totalNumberOfOptions++;
							$optionsArray[$index]['selected'] = 1;
							
							$optionCharge =$this->getExtraChargeForHotelOption($options,$optionsArray[$index],$nights, $adultInRoom,$childrenInRoom);
							$additionalFee +=$optionCharge;
							$roomOptionsAmount +=$optionCharge;
							
						}
						
						if ($selected === false) {
							
							if ($type == 'book' && intval($options['required']) === 1) {
								
								return array("status" => "error", "message" => __("Invalid booking data.", 'booking-package'));
								
							}
							
							array_unshift($optionsArray, array("adult" => 0, "child" => 0, "room" => 0, "name" => "SELECT", "selected" => 1));
							
						} else {
							
							array_unshift($optionsArray, array("adult" => 0, "child" => 0, "room" => 0, "name" => "SELECT", "selected" => 0));
							
						}
						
						for ($i = 0; $i < count($optionsArray); $i++) {$optionsArray[$i]['index'] = $i;
							if (isset($optionsArray[$i]['selected']) === false) {
								
								$optionsArray[$i]['selected'] = 0;
								
							}
							
						}
						
						$options['json'] = $optionsArray;
						$room['optionsList'][$key] = $options;
						$room['totalNumberOfOptions'] = $totalNumberOfOptions;
					}
					
					$room['optionsAmount'] = $roomOptionsAmount;
					$room['adult'] = $adultInRoom;
					$room['children'] = $childrenInRoom;
					$room['person'] = $adultInRoom + $childrenInRoom;
					$optionsAmount += $roomOptionsAmount;
					
					if (isset($room['optionsList']) === false) {$room['optionsList'] = array();
						
					}
					
					if (isset($room['totalNumberOfOptions']) === false) {$room['totalNumberOfOptions'] = 0;
						
					}
					/** options **/
					
					array_push($rooms,$room);
					
				}
				
				$accommodationDetails['rooms'] =$rooms;
				$accommodationDetails['additionalFee'] =$additionalFee;
				$accommodationDetails['adult'] = intval($adult);
				$accommodationDetails['children'] = intval($children);
				
			} else {
				
				$accommodationDetails['additionalFee'] = 0;
				
			}
			
			if (!isset($jsonList['guestsList']) || !is_array($jsonList['guestsList'])) {$jsonList['guestsList'] = array();
				
			}
			
			if (count($jsonList['rooms']) == 0 && count($jsonList['guestsList']) != 0) {$additionalFee = 0;
				$table_name =$wpdb->prefix . "booking_package_guests";
				$guestsList =$jsonList['guestsList'];
				foreach ((array) $guestsList as $key =>$value) {
					
					$guestSql =$wpdb->prepare(
						"SELECT * FROM `" . $table_name . "` WHERE `key` = %d AND `accountKey` = %d;", 
						array(intval($key), intval($originCalendarKey))
					);
					$guests_row = $wpdb->get_row($guestSql, ARRAY_A);
					if (is_null($guests_row)) {
						
						return array("status" => "error", "message" => __("Invalid booking data.", 'booking-package'));
						
					}
					$guests = array();
					$guestsArray = json_decode($guests_row['json'], true);
					for ($i = 0; $i < count($guestsArray);$i++) {
						
						if (isset($value['number']) && isset($value['name']) && intval($value['number']) == intval($guestsArray[$i]['number']) &&$value['name'] == $guestsArray[$i]['name']) {
							
							$additionalFee += intval($guestsArray[$i]['price']) *$nights;
							$guestsArray[$i]['selected'] = 1;
							
						} else {
							
							$guestsArray[$i]['selected'] = 0;
							
						}
						
					}
					
					array_unshift($guestsArray, array("number" => 0, "price" => 0, "name" => "SELECT", "selected" => 0));
					$guests_row['json'] =$guestsArray;
					$accommodationDetails['guestsList'][$key] =$guests_row;
					
				}
            	
			}
			
			$taxValue = 0;
			$extraChargeAmount = 0;
			$taxList = array();
			$table_name = $wpdb->prefix . "booking_package_taxes";
			$sql = $wpdb->prepare("SELECT * FROM ".$table_name." WHERE `accountKey` = %d AND `active` = 'true' AND `type` = 'surcharge' AND `generation` = 2 ORDER BY ranking ASC;", array(intval($originCalendarKey)));
			$rows = $wpdb->get_results($sql, ARRAY_A);
			foreach ((array) $rows as $key => $extraCharge) {
				
				$extraCharge = $setting->verifyTax($extraCharge, intval($calendarAccount['isExtensionsValid']));
				if (isset($extraCharge['active']) && $extraCharge['active'] === 'false') {
					
					continue;
					
				}
				$extraCharge = $setting->getTranslateTax($extraCharge, $originCalendarKey);
				$applicantCountForTax = $applicantCount;
				$nightsForTax = $nights;
				$value = intval($extraCharge['value']);
				if ($extraCharge['scope'] === 'day' && $extraCharge['target'] === 'room') {
					
					$taxValue = ($applicantCountForTax * $nights) * $value;
					
				} else if ($extraCharge['scope'] === 'day' && $extraCharge['target'] === 'guest') {
					
					$taxValue = ($person * $nights) * $value;
					
					
				} else if ($extraCharge['scope'] === 'booking' && $extraCharge['target'] === 'room') {
					
					$taxValue = $applicantCountForTax * $value;
					
					
				} else if ($extraCharge['scope'] === 'booking' && $extraCharge['target'] === 'guest') {
					
					$taxValue = $person * $value;
					
				}
				$taxValue = intval($taxValue);
				if ($extraCharge['method'] == "addition" && $extraCharge['type'] == "surcharge") {
					
					$totalTax += $taxValue;
					
				}
				
				$extraChargeAmount += $taxValue;
				$extraCharge['taxValue'] = $taxValue;
				array_push($taxList, $extraCharge);
				
			}
			
			$sql = $wpdb->prepare("SELECT * FROM ".$table_name." WHERE `accountKey` = %d AND `active` = 'true' ORDER BY ranking ASC;", array(intval($originCalendarKey)));
			$rows = $wpdb->get_results($sql, ARRAY_A);
			foreach ((array) $rows as $key => $tax) {
				
				$tax = $setting->verifyTax($tax, intval($calendarAccount['isExtensionsValid']));
				if (isset($tax['active']) && $tax['active'] === 'false') {
					
					continue;
					
				}
				$tax = $setting->getTranslateTax($tax, $originCalendarKey);
				$applicantCountForTax = $applicantCount;
				$nightsForTax = $nights;
				$value = intval($tax['value']);
				if ($tax['method'] == 'multiplication') {
					
					$value = floatval($tax['value']);
					
				}
				
				if (intval($tax['expirationDateStatus']) == 1) {
					
					if ($tax['expirationDateTrigger'] != 'dateBooked') {
						
						
						
					} else {
						
						$count = 0;
						foreach ($accommodationDetails['scheduleDetails'] as $scheduleKey => $schedule) {
							
							$expirationDate = $schedule['year'] . sprintf('%02d%02d', $schedule['month'], $schedule['day']);
							$isTax = $this->validExpirationDate(intval($expirationDate), intval($tax['expirationDateStatus']), intval($tax['expirationDateFrom']), intval($tax['expirationDateTo']));
							if ($isTax === false) {
								
								$count++;
								
							}
							
						}
						
						if ($nightsForTax == $count) {
							
							$applicantCountForTax = 0;
							
						}
						
						$nightsForTax -= $count;
						
					}
					
				}
				
				if (intval($tax['generation']) === 1) {
					
					if ($tax['target'] == 'room') {
					
						if ($tax['scope'] == 'day') {
						
							if ($tax['method'] == 'addition') {
								
								$taxValue = ($nightsForTax * $applicantCountForTax) * $value;
								
							} else if ($tax['method'] == 'multiplication') {
								
								$taxValue =  ($value / 100) * (($accommodationDetails['accommodationFee']) + $accommodationDetails['additionalFee']);
								if ($personAmount > 0 || $optionsAmount > 0) {
									
									$taxValue =  ($value / 100) * (($accommodationDetails['accommodationFee']) + $personAmount + $optionsAmount);
									
								}
								if ($tax['type'] == 'tax' && $tax['tax'] == 'tax_inclusive') {
									
									$taxValue = (($accommodationDetails['accommodationFee']) + $accommodationDetails['additionalFee']) * ($value / (100 + $value));
									if ($personAmount > 0 || $optionsAmount > 0) {
										
										$taxValue = ($accommodationDetails['accommodationFee'] + $personAmount + $optionsAmount) * ($value / (100 + $value));
										
									}
									$taxValue = floor($taxValue);
									
								}
								
							}
						
						} else if ($tax['scope'] == 'booking') {
							
							if ($tax['method'] == 'addition') {
								
								$taxValue = $applicantCountForTax * $value;
								
							} else if ($tax['method'] == 'multiplication') {
								
								$taxValue =  ($value / 100) * $applicantCountForTax;
								
							}
							
						} else if ($tax['scope'] == 'bookingEachGuests') {
							
							if ($tax['method'] == 'addition') {
								
								$taxValue = ($person * $nightsForTax) * $value;
								
							} else if ($tax['method'] == 'multiplication') {
								
								$taxValue =  ($value / 100) * ($person * $nightsForTax);
								
							}
							
						}
						
					} else if ($tax['target'] == 'guest') {
						
						if ($tax['scope'] == 'day') {
							
							if ($tax['method'] == 'addition') {
								
								$taxValue = ($nightsForTax * $person) * $value;
								
							} else if ($tax['method'] == 'multiplication') {
								
								#$taxValue =  ($value / 100) * ($accommodationDetails['additionalFee'] / $nightsForTax);
								$taxValue =  ($value / 100) * $accommodationDetails['additionalFee'];
								if ($personAmount > 0) {
									
									$taxValue =  ($value / 100) * $personAmount;
									
								}
								if ($tax['type'] == 'tax' && $tax['tax'] == 'tax_inclusive') {
									
									$taxValue = $accommodationDetails['additionalFee'] * ($value / (100 + $value));
									if ($personAmount > 0) {
										
										$taxValue = $personAmount * ($value / (100 + $value));
										
									}
									$taxValue = floor($taxValue);
									
								}
								
							}
							
						} else if ($tax['scope'] == 'booking') {
							
							if ($tax['method'] == 'addition') {
								
								$taxValue = 1 * $value;
								
							} else if ($tax['method'] == 'multiplication') {
								
								$taxValue =  ($value / 100) * 1;
								
							}
							
						} else if ($tax['scope'] == 'bookingEachGuests') {
							
							if ($tax['method'] == 'addition') {
								
								$taxValue = ($person * $nightsForTax) * $value;
								
							} else if ($tax['method'] == 'multiplication') {
								
								$taxValue =  ($value / 100) * ($person * $nightsForTax);
								
							}
							
						}
						
					}
					
				} else if (intval($tax['generation']) === 2) {
					
					if ($tax['type'] === 'tax') {
						
						if ($tax['method'] === 'multiplication' && $tax['tax'] === 'tax_inclusive') {
							
							$taxValue = ($accommodationDetails['accommodationFee'] + $personAmount + $optionsAmount + $extraChargeAmount) * ($value / (100 + $value));
							
						} else if ($tax['method'] === 'multiplication' && $tax['tax'] === 'tax_exclusive') {
							
							$taxValue =  ($value / 100) * ($accommodationDetails['accommodationFee'] + $personAmount + $optionsAmount + $extraChargeAmount);
							
						} else if ($tax['method'] === 'addition' && $tax['target'] === 'room') {
							
							$taxValue = ($nightsForTax * $applicantCountForTax) * $value;
							
						} else if ($tax['method'] === 'addition' && $tax['target'] === 'guest') {
							
							$taxValue = ($nightsForTax * $person) * $value;
							
						}
						
					} else if ($tax['type'] === 'surcharge') {
						
						continue;
						
					}
					
				}
				
				
				$taxValue = intval($taxValue);
				if ($tax['tax'] == 'tax_exclusive' || ($tax['method'] == "addition" && $tax['type'] == "surcharge")) {
					
					$totalTax += $taxValue;
					
				}
				
				$tax['taxValue'] = $taxValue;
				array_push($taxList, $tax);
				
			}
			
			$accommodationDetails['taxes'] = $taxList;
			$accommodationDetails['extraChargeAmount'] = $extraChargeAmount;
			$accommodationDetails['taxesFee'] = $totalTax;
			$accommodationDetails['personAmount'] = $personAmount;
			$accommodationDetails['optionsAmount'] = $optionsAmount;
			$accommodationDetails['totalCost'] = $totalCost + $additionalFee + $totalTax;
			if ($personAmount > 0 || $optionsAmount > 0) {
				
				$accommodationDetails['totalCost'] = $totalCost + $personAmount + $optionsAmount + $totalTax;
				
			}
			
			return $accommodationDetails;
			
		}
		
		
		public function createTaxesDetails($accountKey, $calendarType, $totalCost, $bookingYMD = 0, $applicantCount = null, $taxes = null) {
			
			global $wpdb;
			$calendarAccount = $this->getCalendarAccount($accountKey);
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$extraChargeAmount = 0;
			$taxesDetails = array();
			if (is_null($taxes) === true) {
				
				$table_name = $wpdb->prefix . "booking_package_taxes";
				$sql = $wpdb->prepare("SELECT * FROM " . $table_name . " WHERE `accountKey` = %d AND `active` = %s ORDER BY (type = 'surcharge') DESC, (type = 'tax') DESC, ranking ASC;", array(intval($accountKey), 'true'));
				$taxes = $wpdb->get_results($sql, ARRAY_A);
				foreach ((array) $taxes as $key => $tax) {
					
					$tax = $setting->verifyTax($tax, $calendarAccount['isExtensionsValid']);
					if (isset($tax['active']) && $tax['active'] === 'false') {
						
						unset($taxes[$key]);
						continue;
						
					}
					$taxes[$key] = $setting->getTranslateTax($tax, $accountKey);
					
				}
				
			}
    		
			$taxesDetails = $this->getValueForTaxex($taxes, $totalCost, $applicantCount, $calendarType, $bookingYMD);
			
			return $taxesDetails;
    		
    	}
    	
    	public function getTaxesDetailsForVisitor($bookingID, $applicantCount, $taxes, $totalCost) {
    		
    		global $wpdb;
    		if ($bookingID !== null) {
    			
    			$taxes = array();
	    		$table_name = $wpdb->prefix . "booking_package_booked_customers";
				$sql = $wpdb->prepare("SELECT `taxes` FROM " . $table_name . " WHERE `key` = %d;", array(intval($bookingID)));
				$row = $wpdb->get_row($sql, ARRAY_A);
				$taxes = json_decode($row['taxes'], true);
    			
    		}
    		
			if (!is_array($taxes)) {
				
				$taxes = array();
				
			}
			
			usort($taxes, function ($a, $b) {
				
				$typeOrder = array('surcharge', 'tax');
				return array_search($a['type'], $typeOrder) - array_search($b['type'], $typeOrder);
				
			});
			
			/**
			$extraChargeAmount = 0;
			foreach ((array) $taxes as $key => $tax) {
				
				if (intval($tax['generation']) === 1) {
					
					if ($tax['method'] == 'multiplication') {
						
						$taxValue =  ($tax['value'] / 100) * $totalCost;
						if ($tax['tax'] == 'tax_inclusive') {
							
							$taxValue = $totalCost * (intval($tax['value']) / (100 + intval($tax['value'])));
							$taxValue = floor($taxValue);
							
						}
						$taxes[$key]['taxValue'] = $taxValue;
						
					} else {
						
						$taxes[$key]['taxValue'] = intval($tax['value']);
						
					}
					
				} else if (intval($tax['generation']) === 2) {
					
					if ($tax['type'] === 'tax') {
						
						$taxValue =  ($tax['value'] / 100) * ($totalCost + $extraChargeAmount);
						if ($tax['tax'] == 'tax_inclusive') {
							
							$taxValue = ($totalCost + $extraChargeAmount) * ( intval($tax['value']) / ( 100 + intval($tax['value']) ) );
							$taxValue = floor($taxValue);
							
						}
						$taxes[$key]['taxValue'] = $taxValue;
						
					} else if ($tax['type'] === 'surcharge') {
						
						$taxes[$key]['taxValue'] = intval($tax['value']);
						$extraChargeAmount += intval($tax['value']) * $applicantCount;
						
					}
					
				}
				
				
			}
			**/
			
			$taxes = $this->getValueForTaxex($taxes, $totalCost, $applicantCount, 'day', 0);
			
			return $taxes;
			
		}
		
		public function getValueForTaxex($taxes, $totalCost, $applicantCount, $calendarType, $bookingYMD = 0) {
			
			$taxesDetails = array();
			$extraChargeAmount = 0;
			foreach ((array) $taxes as $key => $tax) {
				
				if ($bookingYMD != 0 && intval($tax['expirationDateStatus']) == 1) {
					
					$isTax = $this->validExpirationDate($bookingYMD, intval($tax['expirationDateStatus']), intval($tax['expirationDateFrom']), intval($tax['expirationDateTo']));
					if ($isTax === false) {
						
						#unset($rows[$key]);
						continue;
						
					}
					
				}
				
				if ( ($calendarType === 'day' && intval($tax['generation']) === 1) || $calendarType === 'hotel') {
					
					if ($tax['method'] == 'multiplication') {
						
						$taxValue =  ( $tax['value'] / 100 ) * $totalCost;
						if ($tax['tax'] == 'tax_inclusive') {
							
							$taxValue = $totalCost * ( intval($tax['value']) / ( 100 + intval($tax['value']) ) );
							$taxValue = floor($taxValue);
							
						}
						$tax['taxValue'] = intval(floor($taxValue));
						
					} else {
						
						$tax['taxValue'] = intval($tax['value']);
						
					}
					
				} else if ($calendarType === 'day' && intval($tax['generation']) === 2) {
					
					if ($tax['type'] === 'tax') {
						
						$taxValue =  ($tax['value'] / 100) * ($totalCost + $extraChargeAmount);
						if ($tax['tax'] == 'tax_inclusive') {
							
							$taxValue = ($totalCost + $extraChargeAmount) * ( intval($tax['value']) / ( 100 + intval($tax['value']) ) );
							$taxValue = floor($taxValue);
							
						}
						$tax['taxValue'] = intval(floor($taxValue));
						
					} else if ($tax['type'] === 'surcharge') {
						
						$tax['taxValue'] = intval($tax['value']);
						$extraChargeAmount += intval($tax['value']) * $applicantCount;
						
					}
					
				}
				
				array_push($taxesDetails, $tax);
				
			}
			
			
			
			return $taxesDetails;
			
		}
		
		private function isStripeIntentMethodAllowed($method) {
			
			if (is_ssl() === false) {
				
				return false;
				
			}
			$stripe_active = intval(get_option($this->prefix . 'stripe_active', 0));
			$public_key = get_option($this->prefix . 'stripe_public_key', null);
			$secret_key = get_option($this->prefix . 'stripe_secret_key', null);
			if ($stripe_active !== 1 || empty($public_key) || empty($secret_key)) {
				
				return false;
				
			}
			$currency = strtolower(trim((string) get_option($this->prefix . 'currency', 'usd')));
			if (($method === 'stripe_paypay' || $method === 'stripe_konbini') && $currency !== 'jpy') {
				
				return false;
				
			}
			$accountKey = isset($_POST['accountKey']) ? intval($_POST['accountKey']) : 0;
			if ($accountKey <= 0) {
				
				return false;
				
			}
			$calendarAccount = $this->getCalendarAccount($accountKey);
			if (!is_array($calendarAccount) || !isset($calendarAccount['paymentMethod'])) {
				
				return false;
				
			}
			$allowed = array_filter(array_map('trim', explode(',', strtolower((string) $calendarAccount['paymentMethod']))));
			return in_array($method, $allowed, true);
			
		}
		
		public function intentForStripe() {

			if (has_filter('booking_package_schedule_intent_stripe')) {
				
				return apply_filters('booking_package_schedule_intent_stripe', array('status' => false));
				
			}

			if ($this->isStripeIntentMethodAllowed('stripe') === false) {
				
				return array('status' => false);
				
			}

			global $wpdb;
			$verifyAmount = $this->getVerifyAmountForStripePayments($_POST['amount']);
			if ($verifyAmount !== false && $verifyAmount !== 0) {
				
				$currency = get_option($this->prefix . "currency", 'usd');
				$secret_key = get_option($this->prefix . "stripe_secret_key", null);
				$creditCard = new booking_package_CreditCard($this->pluginName, $this->prefix);
				$response = $creditCard->intentForStripe($secret_key, $verifyAmount, $currency);
				if (is_array($response) && !empty($response['id']) && preg_match('/^[A-Za-z0-9_-]+$/', (string) $response['id'])) {
					
					set_transient($this->prefix . 'pi_' . md5((string) $response['id']), 1, 2 * HOUR_IN_SECONDS);
					
				}
				
				return $response;
				
			}

			return array('status' => false);
		}
		
		public function intentForStripeExpressCheckout() {

			if (has_filter('booking_package_schedule_intent_stripe_express_checkout')) {
				
				return apply_filters('booking_package_schedule_intent_stripe_express_checkout', array('status' => false));
				
			}

			if ($this->isStripeIntentMethodAllowed('stripe') === false) {
				
				return array('status' => false);
				
			}

			global $wpdb;
			$verifyAmount = $this->getVerifyAmountForStripePayments($_POST['amount']);
			if ($verifyAmount !== false && $verifyAmount !== 0) {
				
				$currency = get_option($this->prefix . "currency", 'usd');
				$secret_key = get_option($this->prefix . "stripe_secret_key", null);
				$creditCard = new booking_package_CreditCard($this->pluginName, $this->prefix);
				$response = $creditCard->intentForStripeExpressCheckout($secret_key, $verifyAmount, $currency);
				if (is_array($response) && !empty($response['id']) && preg_match('/^[A-Za-z0-9_-]+$/', (string) $response['id'])) {
					
					set_transient($this->prefix . 'pi_' . md5((string) $response['id']), 1, 2 * HOUR_IN_SECONDS);
					
				}
				
				return $response;
				
			}

			return array('status' => false);
		}

		public function intentForStripePayPay() {

			if (has_filter('booking_package_schedule_intent_stripe_paypay')) {
				
				return apply_filters('booking_package_schedule_intent_stripe_paypay', array('status' => false));
				
			}

			if ($this->isStripeIntentMethodAllowed('stripe_paypay') === false) {
				
				return array('status' => false);
				
			}

			global $wpdb;
			$verifyAmount = $this->getVerifyAmountForStripePayments($_POST['amount']);
			if ($verifyAmount !== false && $verifyAmount !== 0) {
				
				$currency = get_option($this->prefix . "currency", 'jpy');
				$secret_key = get_option($this->prefix . "stripe_secret_key", null);
				$creditCard = new booking_package_CreditCard($this->pluginName, $this->prefix);
				$response = $creditCard->intentForStripePayPay($secret_key, $verifyAmount, $currency);
				if (is_array($response) && !empty($response['id']) && preg_match('/^[A-Za-z0-9_-]+$/', (string) $response['id'])) {
					
					set_transient($this->prefix . 'pi_' . md5((string) $response['id']), 1, 2 * HOUR_IN_SECONDS);
					
				}
				
				return $response;
				
			}

			return array('status' => false);
		}

		public function intentForStripeKonbini() {

			if (has_filter('booking_package_schedule_intent_stripe_konbini')) {
				
				return apply_filters('booking_package_schedule_intent_stripe_konbini', array('status' => false));
				
			}

			if ($this->isStripeIntentMethodAllowed('stripe_konbini') === false) {
				
				return array('status' => false);
				
			}

			global $wpdb;
			$verifyAmount = $this->getVerifyAmountForStripePayments($_POST['amount']);
			if ($verifyAmount !== false && $verifyAmount !== 0) {
				
				$currency = get_option($this->prefix . "currency", 'jpy');
				$secret_key = get_option($this->prefix . "stripe_secret_key", null);
				$expiresDate = date('U') + (intval(get_option($this->prefix . "stripe_konbini_expiration_date", 1440)) * 60);
				$creditCard = new booking_package_CreditCard($this->pluginName, $this->prefix);
				$response = $creditCard->intentForStripeKonbini($secret_key, $verifyAmount, $currency, $expiresDate);
				if (is_array($response) && !empty($response['id']) && preg_match('/^[A-Za-z0-9_-]+$/', (string) $response['id'])) {
					
					set_transient($this->prefix . 'pi_' . md5((string) $response['id']), 1, 2 * HOUR_IN_SECONDS);
					
				}
				
				return $response;
				
			}

			return array('status' => false);
		}
		
		public function getVerifyAmountForStripePayments($amount) {
			
			if (has_filter('booking_package_schedule_get_verify_amount_stripe_payments')) {
                
                return apply_filters('booking_package_schedule_get_verify_amount_stripe_payments', $amount);
                
            }
			
			$ip_address = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
			$intent_rate_key = 'booking_package_intent_rate_' . md5($ip_address);
			$intent_attempts = intval(get_transient($intent_rate_key));
			if ($intent_attempts >= 15) {
				
				return false;
				
			}
			set_transient($intent_rate_key, $intent_attempts + 1, 5 * MINUTE_IN_SECONDS);
			
			global $wpdb;
			$verifyAmount = 0;
			$coupon = null;
			$services = array();
			$responseGuests = array();
			$guests = array();
			//$applicantCount = intval($_POST['applicantCount']);
			$applicantCount = isset($_POST['applicantCount']) ? intval($_POST['applicantCount']) : 0;
			if ($applicantCount <= 0) {
				
				return false;
				
			}
			$reflectServiceCount = 1;
			$reflectAdditionalCount = 1;
			$accountKey = 1;
			if (isset($_POST['accountKey'])) {
				
				$accountKey = intval($_POST['accountKey']);
				$accountCalendarKey = intval($_POST['accountKey']);
				
			}
			
			$calendarAccount = $this->getCalendarAccount($accountKey);
			$accountCalendarKey = $calendarAccount['key'];
			if (intval($calendarAccount['schedulesSharing']) == 1) {
				
				$accountCalendarKey = intval($calendarAccount['targetSchedules']);
				
			}
			
			$table_name = $wpdb->prefix . "booking_package_schedules";
    		$sql = $wpdb->prepare(
    			"SELECT *, `unixTime` - (`deadlineTime` * 60) as `unixTimeDeadline` FROM `".$table_name."` WHERE `key` = %d AND `accountKey` = %d AND `status` = 'open';", 
    			array( intval($_POST['timeKey']), intval($accountCalendarKey) )
    		);
    		$row = $wpdb->get_row($sql, ARRAY_A);
			if (is_null($row)) {
				
				return false;
				
			} else {
				
				$sql_start_unixTime = $row['unixTime'];
				$bookingYMD = intval($row['year'] . sprintf('%02d%02d', $row['month'], $row['day']));
				if ($calendarAccount['type'] == "hotel") {
					
					if (!isset($_POST['json']) || empty($_POST['json'])) {
						
						$this->cancelPayment();
						return false;
						
					}
					
					$accommodationDetails = $this->createAccommodationDetails($accountKey, $accountCalendarKey, $_POST['json'], $sql_start_unixTime, $applicantCount, 'book', null);
					if (isset($accommodationDetails['status']) && $accommodationDetails['status'] == "error") {
						
						return false;
						
					}
					$verifyAmount = $this->getAmount(null, $calendarAccount, $accommodationDetails, null, null, null, null);
					
				} else {
					
					if (intval($calendarAccount['couponsBool']) == 1 && isset($_POST['couponID'])) {
						
						$couponResponse = $this->serachCoupons($row['unixTime'], $_POST['couponID'], $accountKey);
						if (intval($couponResponse['status']) == 1) {
							
							$coupon = $couponResponse['coupon'];
							
						}
						
					}
					
					if ( intval($calendarAccount['guestsBool']) == 1 ) {
						
						$raw_guests = isset($_POST['guests']) ? $_POST['guests'] : '';
						$responseGuests = $this->getSelectedGuests($calendarAccount, $raw_guests );
						if ($responseGuests['isGuests'] !== true) {
							
							return false;
							
						}
						$guests = $responseGuests['guests'];
						
					}
					
					if (intval($calendarAccount['courseBool']) == 1) {
						
						$postedCourseList = isset($_POST['selectedCourseList']) ? $_POST['selectedCourseList'] : null;
						$servicesDetails = $this->getSelectedServices($calendarAccount, $postedCourseList, $guests, "selectedOptionsList", $coupon, $reflectServiceCount, true);
						if ($servicesDetails['status'] === false) {
							
							return false;
							
						}
						$services = $servicesDetails['object'];
						
					}
					
					$taxes = $this->createTaxesDetails($accountKey, 'day', $verifyAmount, $bookingYMD, $applicantCount, null);
					$verifyAmount = $this->getAmount(null, $calendarAccount, array(), $services, $responseGuests, $taxes, $coupon);
					
				}
				
			}
			
			
			#var_dump(intval($verifyAmount));
			if (intval($verifyAmount) === intval($amount) && intval($verifyAmount) !== 0 && intval($amount) !== 0) {
				
				return intval($verifyAmount);
				
			}
			
			return false;
			
		}
		
		public function blocksEmail($user_id, $emails, $clientIp = null) {
			
			global $wpdb;
			$response = array('status' => 'success', 'message' => null);
			$table_name = $wpdb->prefix . "booking_package_block_list";
    		if (is_array($emails)) {
				
				for ($i = 0; $i < count($emails); $i++) {
					
					$email = strtolower(trim(sanitize_email($emails[$i])));
					if ($email === '') {
						
						continue;
						
					}
					$sql = $wpdb->prepare(
						"SELECT `key` FROM `" . $table_name . "` WHERE `type` = %s AND LOWER(`value`) = %s;", 
						array('email', $email)
					);
					$row = $wpdb->get_row($sql, ARRAY_A);
					if (!is_null($row)) {
						
						$response['status'] = 'error';
						$response['message'] = __('Sorry, we have blocked your booking.', 'booking-package');
						return $response;
						
					}
					
				}
				
			}
			
			$resolvedIp = ($clientIp !== null) ? booking_package_setting::normalizeIp($clientIp) : booking_package_setting::getNormalizedClientIp();
			if ($resolvedIp !== null) {
				
				$sql = $wpdb->prepare(
					"SELECT `value` FROM `" . $table_name . "` WHERE `type` = %s;", 
					array('ip')
				);
				$ipRows = $wpdb->get_results($sql, ARRAY_A);
				foreach ((array) $ipRows as $ipRow) {
					
					if (isset($ipRow['value']) && booking_package_setting::ipMatchesRule($resolvedIp, $ipRow['value'])) {
						
						$response['status'] = 'error';
						$response['message'] = __('Sorry, we have blocked your booking.', 'booking-package');
						return $response;
						
					}
					
				}
				
			}
			
			return $response;
			
		}
		
		public function blockSameTimeBookingByUser($user_id, $calendarAccount, $startUnix, $endUnix, $emails) {
			
			global $wpdb;
			$accountKey = $calendarAccount['key'];
			$dateFormat = intval(get_option($this->prefix."dateFormat", 0));
    		$positionOfWeek = get_option($this->prefix."positionOfWeek", "before");
			$response = array('status' => 'success', 'message' => null);
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			
			if (!is_null($user_id)) {
				
				if (!is_null($endUnix)) {
					
					$sql = $wpdb->prepare(
						"SELECT * FROM `".$table_name."` WHERE (`status` = 'pending' OR `status` = 'approved') AND `user_id` = %d AND `accountKey` = %d AND `scheduleUnixTime` < %d ORDER BY `scheduleUnixTime` DESC;", 
						array(
							intval($user_id),
							intval($accountKey),
							intval($startUnix),
						)
					);
					$row = $wpdb->get_row($sql, ARRAY_A);
					if (!is_null($row)) {
						
						$coupon = null;
						if (isset($row['coupon']) && !empty($row['coupon'])) {
							
							$coupon = json_decode($row['coupon'], true);
							
						}
						#$responseGuests = json_decode($row['guests'], true);
						$responseGuests = $this->jsonDecodeForGuests($row['guests']);
						$servicesDetails = $this->getSelectedServices($calendarAccount, json_decode($row['options'], true), $responseGuests['guests'], "options", $coupon, $row['applicantCount'], false);
						$bookedUnixTime = $row['scheduleUnixTime'] + ($servicesDetails['time'] * 60);
						if ($startUnix < $bookedUnixTime) {
							
							$startUnix = $row['scheduleUnixTime'];
							
						}
						
					}
					
					$sql = $wpdb->prepare(
						"SELECT * FROM `".$table_name."` WHERE (`status` = 'pending' OR `status` = 'approved') AND  `user_id` = %d AND `accountKey` = %d AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` < %d;", 
						array(
							intval($user_id),
							intval($accountKey),
							intval($startUnix),
							intval($endUnix),
						)
					);
					$response['message'] = sprintf(__('You already have a booking between %s and %s.', 'booking-package'), $this->dateFormat($dateFormat, $positionOfWeek, $startUnix, '', true, true, 'text'), $this->dateFormat($dateFormat, $positionOfWeek, $endUnix, '', true, true, 'text'));
					
				} else {
					
					$sql = $wpdb->prepare(
						"SELECT * FROM `".$table_name."` WHERE `user_id` = %d AND `accountKey` = %d AND `scheduleUnixTime` = %d;", 
						array(
							intval($user_id),
							intval($accountKey),
							intval($startUnix),
						)
					);
					$response['message'] = sprintf(__('You have already booked at %s.', 'booking-package'), $this->dateFormat($dateFormat, $positionOfWeek, $startUnix, '', true, true, 'text'));
					
				}
				
				$row = $wpdb->get_row($sql, ARRAY_A);
				if (!is_null($row)) {
					
					$response['status'] = 'error';
					return $response;
					
				}
				
			}
			
			if (is_array($emails)) {
				
				for ($i = 0; $i < count($emails); $i++) {
					
					$email = $emails[$i];
					$escaped_email = $wpdb->esc_like($email);
					if (!is_null($endUnix)) {
						
						$sql = $wpdb->prepare(
							"SELECT * FROM `".$table_name."` WHERE (`status` = 'pending' OR `status` = 'approved') AND `emails` LIKE %s AND `accountKey` = %d AND `scheduleUnixTime` < %d ORDER BY `scheduleUnixTime` DESC;", 
							array(
								'%"' . $escaped_email . '"%', 
								intval($accountKey),
								intval($startUnix),
							)
						);
						
						$row = $wpdb->get_row($sql, ARRAY_A);
						if (!is_null($row)) {
							
							$coupon = null;
							if (isset($row['coupon']) && !empty($row['coupon'])) {
								
								$coupon = json_decode($row['coupon'], true);
								
							}
							#$responseGuests = json_decode($row['guests'], true);
							$responseGuests = $this->jsonDecodeForGuests($row['guests']);
							$servicesDetails = $this->getSelectedServices($calendarAccount, json_decode($row['options'], true), $responseGuests['guests'], "options", $coupon, $row['applicantCount'], false);
							$bookedUnixTime = $row['scheduleUnixTime'] + ($servicesDetails['time'] * 60);
							if ($startUnix < $bookedUnixTime) {
								
								$startUnix = $row['scheduleUnixTime'];
								
							}
							
						}
						
						$sql = $wpdb->prepare(
							"SELECT * FROM `".$table_name."` WHERE (`status` = 'pending' OR `status` = 'approved') AND `emails` LIKE %s AND `accountKey` = %d AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` < %d;", 
							array(
								'%"' . $escaped_email . '"%', 
								intval($accountKey),
								intval($startUnix),
								intval($endUnix),
							)
						);
						$response['message'] = sprintf(__('You already have a booking between %s and %s.', 'booking-package'), $this->dateFormat($dateFormat, $positionOfWeek, $startUnix, '', true, true, 'text'), $this->dateFormat($dateFormat, $positionOfWeek, $endUnix, '', true, true, 'text'));
						
					} else {
						
						$sql = $wpdb->prepare(
							"SELECT * FROM `".$table_name."` WHERE (`status` = 'pending' OR `status` = 'approved') AND `emails` LIKE %s AND `accountKey` = %d AND `scheduleUnixTime` = %d;", 
							array(
								'%"' . $escaped_email . '"%', 
								intval($accountKey),
								intval($startUnix),
							)
						);
						$response['message'] = sprintf(__('You have already booked at %s by %s.', 'booking-package'), $this->dateFormat($dateFormat, $positionOfWeek, $startUnix, '', true, true, 'text'), $email);
						
					}
					
					
					$row = $wpdb->get_row($sql, ARRAY_A);
					if (!is_null($row)) {
						
						$response['status'] = 'error';
						
					}
					
				}
				
			}
			
			return $response;
			
		}
		
		public function verifyHCaptcha($token) {
			
			$response = array('status' => true, 'message' => null, 'v' => null);
			$hCaptcha_active = get_option($this->prefix . "hCaptcha_active", "0");
			if (intval($hCaptcha_active) == 0) {
				
				return $response;
				
			}
			
			if (empty($token)) {
				
				$response['status'] = false;
				$response['message'] = 'hCaptcha: ' . __('Unknown error.', 'booking-package');
				return $response;
				
			}
			
			$secretKey = get_option($this->prefix . "hCaptcha_Secret_key", "0");
			$args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => array(
                	'secret' => $secretKey,
                	'response' => $token
                )
            );
            $json = wp_remote_request("https://hcaptcha.com/siteverify", $args);
            $statusCode = wp_remote_retrieve_response_code($json);
            $result = json_decode(wp_remote_retrieve_body($json), true);
			$response['status'] = $result['success'];
			
			/**
			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL,"https://hcaptcha.com/siteverify");
			curl_setopt($ch, CURLOPT_POST, true );
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(
				array(
					'secret' => $secretKey, 
					'response' => $token,
				)
			));
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			$json = curl_exec($ch);
			curl_close($ch);
			$result = json_decode($json, true);
			$response['status'] = $result['success'];
			**/
			
			if (isset($result['error-codes'])) {
				
				$response['message'] = $result['error-codes'];
				
			}
			
			return $response;
			
		}
		
		public function verifyGoogleReCaptchaWithGoogleCloud($googleReCaptchaToken) {
			
			$response = array('status' => true, 'message' => null, 'v' => null);
			$googleReCAPTCHA_active = get_option($this->prefix . "googleReCAPTCHA_active", "0");
			$siteKey = get_option($this->prefix . "googleReCAPTCHA_site_key", null);
			$projectId = get_option($this->prefix . "googleCloudProjectId", null);
			$apiKey = get_option($this->prefix . "googleCloudApiKey", null);
			if (intval($googleReCAPTCHA_active) == 0) {
				
				return $response;
				
			}
			
			if (empty($projectId)) {
				
				$response['status'] = false;
				$response['message'] = 'reCaptcha: The Google Cloud Project ID is not entered.';
				return $response;
				
			}
			
			if (empty($siteKey)) {
				
				$response['status'] = false;
				$response['message'] = 'reCaptcha: The Google Cloud Site Key is not entered.';
				return $response;
				
			}
			
			if (empty($apiKey)) {
				
				$response['status'] = false;
				$response['message'] = 'reCaptcha: The Google Cloud API Key is not entered.';
				return $response;
				
			}
			
			if (empty($googleReCaptchaToken)) {
				
				$response['status'] = false;
				$response['message'] = 'reCaptcha: ' . __('Unknown error.', 'booking-package');
				return $response;
				
			}
			
			$event = array(
	            'event' => array(
	                'token' => $googleReCaptchaToken,
	                'expectedAction' => 'booking_package',
	                'siteKey' => $siteKey,
	            )
	        );
	        
	        $args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => $event,
            );
            $json = wp_remote_request('https://recaptchaenterprise.googleapis.com/v1/projects/' . $projectId . '/assessments?key=' . $apiKey, $args);
            $statusCode = wp_remote_retrieve_response_code($json);
            $result = json_decode(wp_remote_retrieve_body($json), true);
			$response['reCaptcha'] = $result;
			
			if (isset($result['error'])) {
				
				$response['status'] = false;
				$response['message'] = 'reCaptcha: ' . $result['error']['message'];
				return $response;
				
			}
			
			$score = $result['riskAnalysis']['score'];
			if (floatval($score) < 0.5) {
				
				$response['status'] = false;
				$response['message'] = 'reCaptcha: Your score (' . $score . ') is too low..';
				
			}
			
			return $response;
			
		}
		
		public function verifyGoogleReCaptchaToken($googleReCaptchaToken) {
			
			$response = array('status' => true, 'message' => null, 'v' => null);
			$googleReCAPTCHA_active = get_option($this->prefix . "googleReCAPTCHA_active", "0");
			if (intval($googleReCAPTCHA_active) == 0) {
				
				return $response;
				
			}
			
			if (empty($googleReCaptchaToken)) {
				
				$response['status'] = false;
				$response['message'] = 'reCaptcha: ' . __('Unknown error.', 'booking-package');
				return $response;
				
			}
			
			$secretKey = get_option($this->prefix . "googleReCAPTCHA_Secret_key", "0");
			$googleReCAPTCHA_v = get_option($this->prefix . "googleReCAPTCHA_version", "v2");
			$response['v'] = 'v3';
			if ($googleReCAPTCHA_v == 'v2') {
				
				$response['v'] = 'v2';
				
			}
			
			$args = array(
                'method' => 'POST',
                'timeout' => $this->request_timeout, 
                'body' => array(
                	'secret' => $secretKey,
                	'response' => $googleReCaptchaToken
                )
            );
            $json = wp_remote_request("https://www.google.com/recaptcha/api/siteverify", $args);
            $statusCode = wp_remote_retrieve_response_code($json);
            $result = json_decode(wp_remote_retrieve_body($json), true);
			$response['reCaptcha'] = $result;
			
			/**
			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL,"https://www.google.com/recaptcha/api/siteverify");
			curl_setopt($ch, CURLOPT_POST, true );
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(
				array(
					'secret' => $secretKey, 
					'response' => $googleReCaptchaToken,
				)
			));
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			$json = curl_exec($ch);
			curl_close($ch);
			$result = json_decode($json, true);
			$response['reCaptcha'] = $result;
			**/
			
			if ($result['success']) {
				
				$response['status'] = true;
				if ($googleReCAPTCHA_v == 'v3') {
					
					if (floatval($result['score']) < 0.5) {
						
						$response['status'] = false;
						$response['message'] = 'reCaptcha: Your score (' . $result['score'] . ') is too low..';
						
					}
					
				}
				
			} else {
				
				$response['status'] = false;
				$response['message'] = 'reCaptcha: ' . $result['error-codes'][0];
				
			}
			
			return $response;
			
		}
		
		public function sendVerificationCode($administrator = false) {
			
			if (has_filter('booking_package_schedule_send_verification_code')) {
                
                return apply_filters('booking_package_schedule_send_verification_code', $administrator);
                
            }
			
			if ($administrator === false) {
				
				$googleReCAPTCHA_active = intval(get_option($this->prefix . "googleReCAPTCHA_active", "0"));
				$googleReCAPTCHA_v = get_option($this->prefix . "googleReCAPTCHA_version", "v2");
				if ($googleReCAPTCHA_active === 1 && $googleReCAPTCHA_v === 'v3') {
					
					$reCaptchaToken = isset($_POST['googleReCaptchaToken']) ? sanitize_text_field(wp_unslash($_POST['googleReCaptchaToken'])) : '';
					$captchaResult = $this->verifyGoogleReCaptchaToken($reCaptchaToken);
					if ($captchaResult['status'] === false) {
						
						return array(
							'status'  => false,
							'message' => $captchaResult['message']
						);
						
					}
					
				}
				
			}
			
			$bookingVerificationCode = 'false';
			$from = null;
			$user = null;
			$twilio = null;
			$userValues = array();
			$accountKey = 1;
			if (isset($_POST['accountKey'])) {
				
				$accountKey = intval($_POST['accountKey']);
				
			}
			$calendarAccount = $this->getCalendarAccount($accountKey);
			if ($this->getExtensionsValid() !== true) {
				
				return array(
					'status'  => false,
					'message' => __('Verification code is not enabled for this calendar.', 'booking-package')
				);
				
			}
			
			$function_for_member = intval(get_option($this->prefix . 'function_for_member', 0));
			$check_email_for_member = intval(get_option($this->prefix . 'check_email_for_member', 0));
			$reject_non_member = intval(get_option($this->prefix . 'reject_non_membder', 0));
			$user = $this->get_user();
			
			if (isset($_POST['booking_package_user_action']) === false) {
				
				if ($function_for_member === 1 && $reject_non_member === 1 && intval($user['status']) !== 1 && $administrator === false) {
					
					return array(
						'status'  => false,
						'message' => __('Verification code is not enabled for this calendar.', 'booking-package')
					);
					
				}
				
				$bookingVerificationCode = isset($calendarAccount['bookingVerificationCode']) ? $calendarAccount['bookingVerificationCode'] : 'false';
				if ($function_for_member === 1 && intval($user['status']) === 1 && isset($calendarAccount['bookingVerificationCodeToUser'])) {
					
					$bookingVerificationCode = $calendarAccount['bookingVerificationCodeToUser'];
					
				}
				
				$valid_modes = array('email', 'sms', 'emailAndSms');
				if (!in_array($bookingVerificationCode, $valid_modes, true)) {
					
					return array(
						'status'  => false,
						'message' => __('Verification code is not enabled for this calendar.', 'booking-package')
					);
					
				}
				
				if (isset($_POST['userId']) === false) {
					
					$_POST['userId'] = null;
					
				}
				
				$response_user = $this->get_user_id($administrator, $_POST['userId']);
				$userValues = $this->getUserValues($accountKey, 'add', $administrator, null, $response_user['user_id']);
				if (isset($userValues['status']) && $userValues['status'] === 'error') {
					
					return array(
						'status'  => false,
						'message' => $userValues['message']
					);
					
				}
				
				if ($function_for_member === 1 && intval($user['status']) === 1 && !empty($user['user']['user_email'])) {
					
					$userValues['emails'] = array(sanitize_email($user['user']['user_email']));
					
				}
				
			} else {
				
				if (is_user_logged_in() === false || $function_for_member !== 1 || $check_email_for_member !== 1) {
					
					return array(
						'status'  => false,
						'message' => __('Email verification is not enabled for profile updates.', 'booking-package')
					);
					
				}
				
				$current_user = wp_get_current_user();
				$raw_email = ($current_user && isset($current_user->user_email)) ? sanitize_email(trim($current_user->user_email)) : '';
				if (!is_email($raw_email)) {
					
					return array('status' => false, 'message' => __('Invalid email address.', 'booking-package'));
					
				}
				
				$bookingVerificationCode = 'email';
				$userValues = array(
					'emails' => array($raw_email),
					'sms'    => array(),
				);
				
			}
			
			$target_emails = ($bookingVerificationCode === 'email' || $bookingVerificationCode === 'emailAndSms') ? $userValues['emails'] : array();
			$target_sms = ($bookingVerificationCode === 'sms' || $bookingVerificationCode === 'emailAndSms') ? $userValues['sms'] : array();
			$all_destinations = array_values(array_filter(array_merge($target_emails, $target_sms)));
			
			if (empty($all_destinations)) {
				
				return array(
					'status'  => false,
					'message' => __('No valid email address or phone number found in the booking details.', 'booking-package')
				);
				
			}
			
			$notifications = array();
			$response = array('status' => false, 'message' => null, 'user' => $user, 'userValues' => $userValues, 'bookingVerificationCode' => $bookingVerificationCode);
			
			if ($bookingVerificationCode != 'false') {
				
				$ip_address = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
				$ip_total_key = 'booking_package_code_ip_' . md5($ip_address);
				$ip_total_count = intval(get_transient($ip_total_key));
				if ($ip_total_count >= 15) {

					return array(
						'status'  => false,
						'message' => __('Too many requests. Please try again later.', 'booking-package')
					);

				}
				
				$rate_keys = array();
				foreach ($all_destinations as $dest) {
					
					$limit_key = 'booking_package_code_limit_' . md5($dest);
					if (get_transient($limit_key)) {
						
						return array(
							'status'  => false,
							'message' => __('Please wait a moment before requesting another code.', 'booking-package')
						);
						
					}
					
					$rate_key = 'booking_package_rate_' . md5($ip_address . '_' . $dest);
					$send_count = intval(get_transient($rate_key));
					if ($send_count >= 5) {
						
						return array(
							'status'  => false,
							'message' => __('Too many requests. Please try again later.', 'booking-package')
						);
						
					}
					
					$rate_keys[] = array('key' => $rate_key, 'count' => $send_count);
					
				}
				
				foreach ($all_destinations as $dest) {
					
					set_transient('booking_package_code_limit_' . md5($dest), true, 60);
					
				}
				
				$rate_key_names = array();
				foreach ($rate_keys as $rk) {
					
					set_transient($rk['key'], $rk['count'] + 1, HOUR_IN_SECONDS);
					$rate_key_names[] = $rk['key'];
					
				}
				
				set_transient($ip_total_key, $ip_total_count + 1, HOUR_IN_SECONDS);
				$verificationCode = random_int(100000, 999999);
				$from = $calendarAccount['email_from'];
				if (empty($from)) {
					
					$from = get_option($this->prefix . 'email_from', null);
					
				}
				
				$subject = __('Verification code', 'booking-package') . ' [' . get_option($this->prefix . 'site_name', 'Booking Package') . ']';
				$body = sprintf(__('Your verification code is: %s', 'booking-package'), $verificationCode) . "\n\n" . get_option($this->prefix . 'site_name', 'Booking Package') . "\n" . $from;
				$email = $userValues['emails'];
				$sms = $userValues['sms'];
				if ($bookingVerificationCode == 'emailAndSms' || $bookingVerificationCode == 'email') {
					
					for ($i = 0; $i < count($email); $i++) {
						
						$mailResult = $this->sendMail($email[$i], $subject, $body, 'text');
						if (is_array($mailResult) && !empty($mailResult['sendVisitor'])) {
							
							array_push($notifications, $email[$i]);
							
						}
						
					}
					
				}
				
				
				$twilio = null;
				if ($bookingVerificationCode == 'emailAndSms' || $bookingVerificationCode == 'sms') {
					
					$twilio = $this->twilioSMS($sms, $body);
					for ($i = 0; $i < count($sms); $i++) {
						
						array_push($notifications, $sms[$i]);
						
					}
					
				}
				
				if (count($notifications) == 0) {
					
					$response['message'] = __("We couldn't send you a verification code.", 'booking-package');
					
				} else {
					
					$verificationToken = wp_generate_password(32, false);
					
					set_transient('booking_package_verify_' . $verificationToken, wp_hash($verificationCode), 15 * MINUTE_IN_SECONDS);
					set_transient('booking_package_verify_data_' . $verificationToken, array(
						'accountKey'   => intval($accountKey),
						'mode'         => $bookingVerificationCode,
						'destinations' => $all_destinations,
					), 15 * MINUTE_IN_SECONDS);
					
					if (!empty($rate_key_names)) {
						
						set_transient('booking_package_rate_keys_' . $verificationToken, $rate_key_names, 15 * MINUTE_IN_SECONDS);
						
					}
					
					$response['status'] = true;
					$response['verificationToken'] = $verificationToken;
					$response['twilio'] = $twilio;
					$response['notifications'] = implode(', ', $notifications);
					
				}
				
			} else {
				
				$response['message'] = __("We couldn't send you a verification code.", 'booking-package');
				
			}
			
			return $response;
			
		}
		
		public function checkVerificationCode($administrator = false) {
			
			if (has_filter('booking_package_schedule_check_verification_code')) {
                
                return apply_filters('booking_package_schedule_check_verification_code', $administrator);
                
            }
			
			$inputCode = isset($_POST['verificationCode']) ? trim($_POST['verificationCode']) : '';
    		$token = isset($_POST['verificationToken']) ? sanitize_text_field($_POST['verificationToken']) : '';
			
			$response = array(
				'status' => false, 
				'verificationCode' => esc_html($inputCode), 
				'error_message' => __('The verification code is incorrect.', 'booking-package')
			);
			
			$attempt_key = 'booking_package_verify_attempts_' . $token;
			$attempts = intval(get_transient($attempt_key));
			if ($attempts >= 5) {
				
				delete_transient('booking_package_verify_' . $token);
				delete_transient('booking_package_verify_data_' . $token);
				delete_transient($attempt_key);
				$response['error_message'] = __('Too many failed attempts. Please request a new verification code.', 'booking-package');
				return $response;
				
			}
			
			if (empty($inputCode) || empty($token)) {
				
				return $response;
				
			}
			
			$expectedHash = get_transient('booking_package_verify_' . $token);
			
			if ($expectedHash && hash_equals($expectedHash, wp_hash($inputCode))) {
				
				delete_transient($attempt_key);
				delete_transient('booking_package_verify_' . $token);
				$verify_data = get_transient('booking_package_verify_data_' . $token);
				if (!is_array($verify_data)) {

					return $response;

				}
				delete_transient('booking_package_verify_data_' . $token);
				set_transient('booking_package_verified_' . $token, is_array($verify_data) ? $verify_data : true, 10 * MINUTE_IN_SECONDS);
				
				$rate_keys = get_transient('booking_package_rate_keys_' . $token);
				if (is_array($rate_keys)) {
					
					foreach ($rate_keys as $rk) {
						
						delete_transient($rk);
						
					}
					delete_transient('booking_package_rate_keys_' . $token);
					
				}
				
				$ip_address = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
				$ip_total_key = 'booking_package_code_ip_' . md5($ip_address);
				$ip_total_count = intval(get_transient($ip_total_key));
				if ($ip_total_count > 1) {
					
					set_transient($ip_total_key, $ip_total_count - 1, HOUR_IN_SECONDS);
					
				} else {
					
					delete_transient($ip_total_key);
					
				}

				$response['status'] = true;
				$response['verificationToken'] = $token;
				unset($response['error_message']);
				
			} else {
				
				set_transient($attempt_key, $attempts + 1, 15 * MINUTE_IN_SECONDS);
				
			}
			
			return $response;
			
		}
		
		/**
		 * Authorize CAPTCHA skip strictly for a verified AI Agent quote execution.
		 *
		 * @param string $quoteToken 48-char hex quote token.
		 * @param mixed  $caller     Must be an instance of booking_package_AiAgent.
		 * @return bool
		 */
		public function setAiAgentVerifiedQuote($quoteToken, $caller) {
			
			$this->aiAgentVerifiedQuoteToken = null;
			$this->aiAgentLastPaymentOutcome = null;
			if (
				defined('BOOKING_PACKAGE_ENABLE_AI_AGENT')
				&& BOOKING_PACKAGE_ENABLE_AI_AGENT === true
				&& ($caller instanceof booking_package_AiAgent)
				&& is_string($quoteToken)
				&& preg_match('/^[a-f0-9]{48}$/', $quoteToken) === 1
			) {
				$quoteData = get_transient('bp_ai_quote_' . $quoteToken);
				if (is_array($quoteData)) {
					$this->aiAgentVerifiedQuoteToken = $quoteToken;
					return true;
				}
			}
			return false;
			
		}
		
		/**
		 * Return sanitized payment outcome metadata for the last verified AI Agent booking.
		 *
		 * @return array<string, mixed>|null
		 */
		public function getAiAgentLastPaymentOutcome() {
			
			return $this->aiAgentLastPaymentOutcome;
			
		}
		
		public function sendBooking($administrator = false) {
			
			$accountKey = 1;
			$accountCalendarKey = 1;
			if (isset($_POST['accountKey'])) {
				
				$accountKey = intval($_POST['accountKey']);
				$accountCalendarKey = intval($_POST['accountKey']);
				
			}
			
			if (isset($_POST['userId']) === false) {
				
				$_POST['userId'] = null;
				
			}
			
			$permalink = home_url('/');
			if (isset($_POST['permalink']) && is_string($_POST['permalink']) && !empty($_POST['permalink'])) {
				
				$raw_permalink = esc_url_raw(wp_unslash($_POST['permalink']));
				$permalink = wp_validate_redirect($raw_permalink, home_url('/'));
				
			}
			
			$this->aiAgentLastPaymentOutcome = null;
			$isAiAgentVerified = false;
			if (
				defined('BOOKING_PACKAGE_ENABLE_AI_AGENT')
				&& BOOKING_PACKAGE_ENABLE_AI_AGENT === true
				&& is_string($this->aiAgentVerifiedQuoteToken)
				&& $this->aiAgentVerifiedQuoteToken !== ''
			) {
				$aiAgentQuoteData = get_transient('bp_ai_quote_' . $this->aiAgentVerifiedQuoteToken);
				if (is_array($aiAgentQuoteData)) {
					$isAiAgentVerified = true;
				}
				$this->aiAgentVerifiedQuoteToken = null;
			}
			
			if ($administrator === false && $isAiAgentVerified === false) {

				$ip_address = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
				$booking_rate_key = 'booking_package_booking_rate_' . md5($ip_address);
				$booking_attempts = intval(get_transient($booking_rate_key));
				if ($booking_attempts >= 20) {
					
					$this->cancelPayment();
					return array(
						'status' => 'error',
						'message' => __('Too many requests. Please try again later.', 'booking-package')
					);
					
				}
				
				if (!isset($_POST['googleReCaptchaToken'])) {
					
					$_POST['googleReCaptchaToken'] = '';
					
				}
				$result = $this->verifyGoogleReCaptchaToken($_POST['googleReCaptchaToken']);
				if ($result['status'] === false) {
					
					$this->cancelPayment();
					$result['status'] = 'error';
					return $result;
					
				}
				
				if (!isset($_POST['hCaptcha'])) {
					
					$_POST['hCaptcha'] = '';
					
				}
				$result = $this->verifyHCaptcha($_POST['hCaptcha']);
				if ($result['status'] === false) {
					
					$this->cancelPayment();
					$result['status'] = 'error';
					return $result;
					
				}
				
				set_transient($booking_rate_key, $booking_attempts + 1, 5 * MINUTE_IN_SECONDS);
				
			}
			
			$lastID = 0;
			$service = null;
			$coupon = null;
			$maintenanceTime = 0;
			$remainderTime = 0;
			$timestamp = intval(date('U'));
			$sendDate = date('U');
			$totalCost = 0;
			$courseKey = null;
			$jsonList = null;
			$ressponse = array();
			$selectedOptions = array();
			$userInformationValues = array();
			$responseGuests = array();
			$services = array();
			$guests = array();
			$taxes = array();
			$sql_start_unixTime = null;
			$sql_max_unixTime = null;
			$currency = get_option($this->prefix."currency", 'usd');
			$dateFormat = intval(get_option($this->prefix."dateFormat", 0));
			$positionOfWeek = get_option($this->prefix."positionOfWeek", "before");
			$courseTime = 0;
			$courseCost = 0;
			$payName = null;
			$payId = null;
			$stripe_konbini = 0;
			$stripe_paypay = 0;
			$payResponse = array();
			$public = true;
			
			global $wpdb;
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			if ($administrator === true && $setting->verifyPermissionRules('sendBooking') === true) {
				
				$public = false;
				if (isset($_POST['public']) && intval($_POST['public']) === 1) {
					
					$public = true;
					
				}
				
			}
			
			
			$calendarAccount = $this->getCalendarAccount($accountKey);
			$accountCalendarKey = $calendarAccount['key'];
			if (empty($calendarAccount) || ($administrator === false && ($calendarAccount['status'] === 'close' || $calendarAccount['status'] === 'closed'))) {

				$this->cancelPayment();
				return array('status' => 'error', 'message' => __('We do not accept reservations for this calendar.', 'booking-package'));

			}
			
			if (intval($calendarAccount['schedulesSharing']) == 1) {
				
				$accountCalendarKey = intval($calendarAccount['targetSchedules']);
				
			}
			
			$function_for_member = (intval($calendarAccount['isExtensionsValid']) === 1) ? intval(get_option($this->prefix . 'function_for_member', 0)) : 0;
			$reject_non_member = intval(get_option($this->prefix . 'reject_non_membder', 0));
			$current_user_info = $this->get_user();
			if ($administrator === false && $function_for_member === 1 && $reject_non_member === 1 && intval($current_user_info['status']) !== 1) {

				$this->cancelPayment();
				return array('status' => 'error', 'message' => __('Only users are allowed to make bookings.', 'booking-package'));

			}
			$required_verification = isset($calendarAccount['bookingVerificationCode']) ? $calendarAccount['bookingVerificationCode'] : 'false';
			if ($function_for_member === 1 && intval($current_user_info['status']) === 1 && isset($calendarAccount['bookingVerificationCodeToUser'])) {
				
				$required_verification = $calendarAccount['bookingVerificationCodeToUser'];
				
			}
			
			$verified_data = false;
			if ($required_verification != 'false' && $administrator === false) {
				
				$token = isset($_POST['verificationToken']) ? sanitize_text_field($_POST['verificationToken']) : '';
				$verified_data = !empty($token) ? get_transient('booking_package_verified_' . $token) : false;
				if (empty($token) || empty($verified_data) || !is_array($verified_data)) {
					
					$this->cancelPayment();
					return array(
						'status' => 'error',
						'message' => __('Please complete verification code verification.', 'booking-package')
					);
					
				}
				
				delete_transient('booking_package_verified_' . $token);
				
			}
			
			$paymentMethod = explode(",", $calendarAccount['paymentMethod']);
			$preparation = array("time" => intval($calendarAccount["preparationTime"]), "position" => $calendarAccount["positionPreparationTime"], "v" => 1);
			$response_user = $this->get_user_id($administrator, $_POST['userId']);
			
			if ($calendarAccount['type'] == 'hotel') {
				
				$timestamp = mktime(0, 0, 0, date('m', $timestamp), date('d', $timestamp), date('Y', $timestamp));
				
			}
			
			$userValues = $this->getUserValues($accountKey, 'add', $administrator, null, $response_user['user_id']);
			if (isset($userValues['status']) && $userValues['status'] == 'error') {
				
				$this->cancelPayment();
				return $userValues;
				
			}
			$form = $userValues['form'];
			$emails = $userValues['emails'];
			
			if ($required_verification != 'false' && $administrator === false && is_array($verified_data)) {
				
				$check_emails = $userValues['emails'];
				if ($function_for_member === 1 && intval($current_user_info['status']) === 1 && !empty($current_user_info['user']['user_email'])) {
					
					$check_emails = array(sanitize_email($current_user_info['user']['user_email']));
					
				}
				
				$expected_emails = ($required_verification === 'email' || $required_verification === 'emailAndSms') ? $check_emails : array();
				$expected_sms = ($required_verification === 'sms' || $required_verification === 'emailAndSms') ? $userValues['sms'] : array();
				$booking_destinations = array_values(array_filter(array_merge($expected_emails, $expected_sms)));
				
				if ($booking_destinations !== $verified_data['destinations'] || intval($accountKey) !== intval($verified_data['accountKey'])) {
					
					$this->cancelPayment();
					return array(
						'status' => 'error',
						'message' => __('Please complete verification code verification.', 'booking-package')
					);
					
				}
				
			}
			
			if ($administrator === false) {
				
				$blocksEmailEesult = $this->blocksEmail($response_user['user_id'], $emails);
				if ($blocksEmailEesult['status'] == 'error') {
					
					$this->cancelPayment();
					return $blocksEmailEesult;
					
				}
				
			}
			
			
			$visitorBookingDate = 'null';
			$visitorEmail = array();
			$visitorName = array();
			foreach ((array) $form as $key => $value) {
				
				if ($value['isName'] == 'true') {
					
					array_push($visitorName, $value['value']);
					
				}
				
				if ($value['isEmail'] == 'true') {
					
					array_push($visitorEmail, $value['value']);
					
				}
				
			}
    		$visitorEmail = implode(" ", $visitorEmail);
    		$visitorName = implode(" ", $visitorName);
    		
    		$table_name = $wpdb->prefix . "booking_package_schedules";
    		$sql = $wpdb->prepare(
    			"SELECT *, `unixTime` - (`deadlineTime` * 60) as `unixTimeDeadline` FROM `".$table_name."` WHERE `key` = %d AND `accountKey` = %d AND `status` = 'open' AND `stop` = 'false';", 
    			array( intval($_POST['timeKey']), intval($accountCalendarKey) )
    		);
    		$row = $wpdb->get_row($sql, ARRAY_A);
			if (is_null($row) === false && $administrator === false && intval($row['publishingDate']) > 0) {
				
				$row = null;
				
			}
			
			if (is_null($row)) {
				
				$this->cancelPayment();
				
				if ($administrator === true) {
					
					$response = $this->getReservationData(intval($_POST['month']), intval($_POST['day']), intval($_POST['year']), false, $public);
					$response['status'] = 'error';
					$response['message'] = __("Schedule was not found", 'booking-package');
					return $response;
					
				}
				
				return array('status'  => 'error', 'message' => __("Schedule was not found", 'booking-package') );
				
			} else {
				
				if (intval($calendarAccount['couponsBool']) == 1 && isset($_POST['couponID'])) {
					
					$couponResponse = $this->serachCoupons($row['unixTime'], $_POST['couponID'], $accountKey);
					if (intval($couponResponse['status']) == 1) {
						
						$coupon = $couponResponse['coupon'];
						
					} else {
						
						$this->cancelPayment();
						return $couponResponse;
						
					}
					
				}
				$row = $this->fixUnixTimeShift($row, $calendarAccount['timezone']);
				$visitorBookingDate = date('r', $row['unixTime']);
				if (isset($row['fixedUnixTime']) && $row['fixedUnixTime'] === true) {
					
					$table_name = $wpdb->prefix . "booking_package_schedules";
					$sql = $wpdb->prepare(
						"SELECT `key`, `unixTime`, `hour`, `min`, `month`, `day`, `year` FROM `".$table_name."` WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `status` = 'open' ORDER BY `unixTime` ASC;", 
						array(intval($calendarAccount['key']), intval($row['year']), intval($row['month']))
					);
					$schedules = $wpdb->get_results($sql, ARRAY_A);
					foreach ((array) $schedules as $key => $value) {
						
						$value = $this->fixUnixTimeShift($value, $calendarAccount['timezone']);
						
					}
					
				}
				
				if ($this->confirmRegularHolidays($accountKey, $row['month'], $row['day'], $row['year']) === true) {
					
					$this->cancelPayment();
					$response = $this->getReservationData(intval($_POST['month']), intval($_POST['day']), intval($_POST['year']), false, $public);
					$response['status'] = 'error';
					$response['reload'] = 0;
					$response['message'] = __("The requested schedule has been closed.", 'booking-package');
					return $response;
					
				}
				
				if (intval($row['unixTimeDeadline']) < $timestamp && $administrator === false) {
					
					$this->cancelPayment();
					$response = $this->getReservationData(intval($_POST['month']), intval($_POST['day']), intval($_POST['year']), false, $public);
					$response['status'] = 'error';
					$response['reload'] = 0;
					$response['timestamp'] = $timestamp;
					$response['unixTimeDeadline'] = $row['unixTimeDeadline'];
					$response['message'] = __("The requested schedule has been closed.", 'booking-package');
					return $response;
					
				}
				
				
				
				//$applicantCount = intval($_POST['applicantCount']);
				$applicantCount = isset($_POST['applicantCount']) ? intval($_POST['applicantCount']) : 0;
				if ($applicantCount <= 0) {
					
					$this->cancelPayment();
					return array('status' => 'error', 'message' => "Invalid number of applicants.");
					
				}
				$startTime = $row['unixTime'];
				$sql_start_unixTime = $row['unixTime'];
				$schedule = $row;
				$scheduleUnixTime = intval($row['unixTime']);
				$scheduleTitle = $row['title'];
				$scheduleCost = intval($row['cost']);
				$totalCost += intval($row['cost']) * $applicantCount;
				$bookingYMD = intval($row['year'] . sprintf('%02d%02d', $row['month'], $row['day']));
				
				$dailyCapLockName = '';
				if ($calendarAccount['type'] != "hotel") {
					
					$needsDailyCapLock = (isset($calendarAccount['maxBookingSlotsPerDay']['maxBookingSlotsPerDayStatus']) && intval($calendarAccount['maxBookingSlotsPerDay']['maxBookingSlotsPerDayStatus']) === 1);
					if ($needsDailyCapLock === false && intval($calendarAccount['schedulesSharing']) === 1 && intval($calendarAccount['targetSchedules']) > 0) {
						
						$targetCalForLock = $this->getCalendarAccount(intval($calendarAccount['targetSchedules']));
						if (is_array($targetCalForLock) && isset($targetCalForLock['maxBookingSlotsPerDay']['maxBookingSlotsPerDayStatus']) && intval($targetCalForLock['maxBookingSlotsPerDay']['maxBookingSlotsPerDayStatus']) === 1) {
							
							$needsDailyCapLock = true;
							
						}
						
					}
					
					if ($needsDailyCapLock === true) {
						
						$dailyCapLockName = sprintf('bp_daycap_%d_%04d%02d%02d', intval($accountCalendarKey), intval($row['year']), intval($row['month']), intval($row['day']));
						$dailyLockAcquired = intval($wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 10);", array($dailyCapLockName))));
						if ($dailyLockAcquired !== 1) {
							
							$this->cancelPayment();
							return array('status' => 'error', 'message' => __('The booking server is currently busy. Please try again.', 'booking-package'));
							
						}
						
					}
					
				}
				
				try {
					
					if ( $row['unixTime'] == $scheduleUnixTime ) {
						
						if ( $calendarAccount['type'] == "hotel" ) {

							if (!isset($_POST['json']) || empty($_POST['json'])) {
								
								$this->cancelPayment();
								return array('status' => 'error', 'message' => __("Invalid booking data.", 'booking-package'));
								
							}
							
							$accommodationDetails = $this->createAccommodationDetails($accountKey, $accountCalendarKey, $_POST['json'], $sql_start_unixTime, $applicantCount, 'book', null);
							
							if (isset($accommodationDetails['status']) && $accommodationDetails['status'] == "error") {
								
								$this->cancelPayment();
								return $accommodationDetails;
								
							} else {
								
								$account_sql = $accommodationDetails['sql'];
								$valueArray = $accommodationDetails['valueArray'];
								$sql_max_unixTime = $accommodationDetails['sql_max_unixTime'];
								unset($accommodationDetails['sql']);
								unset($accommodationDetails['valueArray']);
								unset($accommodationDetails['sql_max_unixTime']);
								$this->setAccommodationDetails($accommodationDetails);
								
							}
							
							$applicantCount = $accommodationDetails['applicantCount'];
							$taxes = $accommodationDetails['taxes'];
							$totalCost = $accommodationDetails['totalCost'];
							$taxes = $this->createTaxesDetails($accountKey, 'hotel', $totalCost, 0, null, null);
							$taxes = $accommodationDetails['taxes'];
							
						} else {
							
							if ( intval($calendarAccount['guestsBool']) == 1 ) {
								
								$raw_guests = isset($_POST['guests']) ? $_POST['guests'] : '';
								$responseGuests = $this->getSelectedGuests($calendarAccount, $raw_guests );
								if ($responseGuests['isGuests'] === true) {
									
									$guests = $responseGuests['guests'];
									$applicantCount = $responseGuests['applicantCount'];
									if ($applicantCount == 0) {
										
										$applicantCount = 1;
										
									}
									
								} else {
									
									$this->cancelPayment();
									$responseGuests['status'] = 'error';
									return $responseGuests;
									
								}
								
								$totalCost += $this->getSelectedGuestTotalAmount($calendarAccount, $responseGuests['guests'], true);
								
							}
							
							$verificationMaxBookingSlotsPerDay = $this->verificationMaxBookingSlotsPerDay($calendarAccount, $row, $applicantCount);
							if ($verificationMaxBookingSlotsPerDay['status'] === false) {
								
								$this->cancelPayment();
								$verificationMaxBookingSlotsPerDay['status'] = 'error';
								return $verificationMaxBookingSlotsPerDay;
								
							}
							
							//if (isset($_POST['courseKey']) || isset($_POST['selectedCourseList'])) {
							if (intval($calendarAccount['courseBool']) == 1) {
								
								$verifyServices = true;
								if ($administrator === true) {
									
									#$verifyServices = false;
									
								}
								
								$postedCourseList = isset($_POST['selectedCourseList']) ? $_POST['selectedCourseList'] : null;
								$servicesDetails = $this->getSelectedServices($calendarAccount, $postedCourseList, $guests, "selectedOptionsList", array(), $applicantCount, $verifyServices, $administrator);
								if ($servicesDetails['status'] === false) {
									
									$this->cancelPayment();
									return array('status' => 'error', 'message' => $servicesDetails['message']);
									
								}
								
								$services = $servicesDetails['object'];
								foreach ((array) $services as $key => $service) {
									
									$row = $this->serachCourse($accountKey, $_POST['timeKey'], $service['key'], $servicesDetails, $bookingYMD);
									if (isset($row['status']) && $row['status'] == 'error') {
										
										$this->cancelPayment();
										$row['message'] = sprintf($row['message'], $service['name']);
										return $row;
									
									}
									
								}
								
								$courseTime += intval($servicesDetails['time']);
								$courseCost += intval($servicesDetails['cost']);
								$totalCost += intval($servicesDetails['cost']);
								$sql_max_unixTime = $sql_start_unixTime + ($courseTime * 60) + ($maintenanceTime * 60);
								
								if (intval($calendarAccount['blockSameTimeBookingByUser']) == 1) {
									
									$blockSameTimeBookingByUser = $this->blockSameTimeBookingByUser($response_user['user_id'], $calendarAccount, $sql_start_unixTime, $sql_max_unixTime, $emails);
									if ($blockSameTimeBookingByUser['status'] == 'error') {
										
										$this->cancelPayment();
										return $blockSameTimeBookingByUser;
										
									}
									
								}
								
								$table_name = $wpdb->prefix . "booking_package_schedules";
								$account_sql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` < %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'before') {
									
									$sql_start_unixTime -= $preparation['time'] * 60;
									
								}
									
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'after') {
									
									$sql_max_unixTime += $preparation['time'] * 60;
									
								}
									
								$valueArray = array(intval($accountCalendarKey), intval($sql_start_unixTime), intval($sql_max_unixTime));
								
							} else {
								
								$sql_max_unixTime = $sql_start_unixTime;
								if (intval($calendarAccount['blockSameTimeBookingByUser']) == 1) {
									
									$blockSameTimeBookingByUser = $this->blockSameTimeBookingByUser($response_user['user_id'], $calendarAccount, $sql_start_unixTime, null, $emails);
									if ($blockSameTimeBookingByUser['status'] == 'error') {
										
										$this->cancelPayment();
										return $blockSameTimeBookingByUser;
										
									}
									
								}
								
								$table_name = $wpdb->prefix . "booking_package_schedules";
								$account_sql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` <= %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'before') {
									
									$sql_start_unixTime = $startTime - $preparation['time'] * 60;
									
								}
								
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'after') {
									
									#$sql_max_unixTime = ($startTime + $preparation['time'] * 60) - 1;
									$sql_max_unixTime = $startTime + $preparation['time'] * 60;
									
								}
								$valueArray = array(intval($accountCalendarKey), intval($sql_start_unixTime), intval($sql_max_unixTime));
								
							}
							
							$totalCost = $this->getDiscountCostByCoupon($coupon, $totalCost);
							$reflectAdditional = (isset($responseGuests['reflectAdditional']) && intval($responseGuests['reflectAdditional']) > 0) ? intval($responseGuests['reflectAdditional']) : 1;
							$taxes = $this->createTaxesDetails($accountKey, 'day', $totalCost, $bookingYMD, $reflectAdditional, null);
							$accommodationDetails['taxes'] = $taxes;
							for ($i = 0; $i < count($taxes); $i++) {
								
								$tax = $taxes[$i];
								if ($tax['type'] == 'tax' && $tax['tax'] == 'tax_exclusive') {
									
									$totalCost += $tax['taxValue'];
									
								} else if ($tax['type'] == 'surcharge') {
									
									$totalCost += $tax['taxValue'] * $reflectAdditional;
									
								}
								
							}
							
						}
						
						$response = apply_filters('booking_package_send_booking', $response_user, $schedule);
						if (empty($response) === false && isset($response['status']) && $response['status'] == 'error') {
							
							$this->cancelPayment();
							return array('status' => $response['status'], 'message' => $response['message']);
							
						}
						
						$souce = array(
							array("mode" => "increase", "sql" => $account_sql, "values" => $valueArray), 
						);
						$increaseSouce = $souce;
						$updateSchedule = $this->updateRemainderSeart($souce, $applicantCount);
						if (isset($updateSchedule['status']) && $updateSchedule['status'] == 'error') {
							
							$this->cancelPayment();
							$response = $this->getReservationData(intval($_POST['month']), intval($_POST['day']), intval($_POST['year']), false, $public);
							$response['status'] = 'error';
							$response['reload'] = 0;
							$response['message'] = $updateSchedule['message'];
							return $response;
							
						}
						
						// Online Payments Start
						$onlinePaymentStatus = true;
						$cardToken = null;
						$payMode = "";
						$payId = "";
						$payName = "";
						$public_key = null;
						$secret_key = null;
						$payment_live = 0;
						$stripe_konbini = 0;
						$stripe_paypay = 0;
						$onlinePaymentErrorResponse = array();
						$raw_methods = array_filter(array_map('trim', explode(",", strtolower($calendarAccount['paymentMethod']))));
						$active_currency = strtolower(trim((string) get_option($this->prefix . "currency", "usd")));
						$stripe_ready = (
							is_ssl() === true
							&& intval(get_option($this->prefix . 'stripe_active', 0)) === 1
							&& !empty(get_option($this->prefix . 'stripe_public_key', null))
							&& !empty(get_option($this->prefix . 'stripe_secret_key', null))
						);
						$paypal_ready = (
							intval(get_option($this->prefix . 'paypal_active', 0)) === 1
							&& !empty(get_option($this->prefix . 'paypal_client_id', null))
							&& !empty(get_option($this->prefix . 'paypal_secret_key', null))
						);
						$available_methods = array();
						foreach ($raw_methods as $m) {
							
							if ($m === 'locally') {
								
								$available_methods[] = $m;
								
							} else if ($m === 'stripe') {
								
								if ($stripe_ready) {
									
									$available_methods[] = $m;
									
								}
								
							} else if ($m === 'stripe_paypay' || $m === 'stripe_konbini') {
								
								if ($stripe_ready && $active_currency === 'jpy') {
									
									$available_methods[] = $m;
									
								}
								
							} else if ($m === 'paypal') {
								
								if ($paypal_ready) {
									
									$available_methods[] = $m;
									
								}
								
							}
							
						}
						if (count($available_methods) === 0) {
							
							$available_methods = array('locally');
							
						}
						$online_methods = array('stripe', 'stripe_paypay', 'stripe_konbini', 'paypal');
						$has_online_method = !empty(array_intersect($available_methods, $online_methods));
						$allows_locally = in_array('locally', $available_methods, true);
						
						$selected_pay_type = isset($_POST['payType']) ? strtolower(sanitize_text_field($_POST['payType'])) : 'locally';
						$amount = $this->getAmount(null, $calendarAccount, $accommodationDetails, $services, $responseGuests, $taxes, $coupon);
						$is_admin_booking = ($administrator === true);
						$requires_online = false;
						
						if (!$is_admin_booking && $has_online_method) {
							
							if ($amount > 0) {
								
								if ($allows_locally === false) {
									
									$requires_online = true;
									if (!in_array($selected_pay_type, $online_methods, true)) {
										
										$onlinePaymentStatus = false;
										$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Online payment is required to complete this booking.', 'booking-package') );
										
									}
									
								} else {
									
									if (in_array($selected_pay_type, $online_methods, true)) {
										
										$requires_online = true;
										
									} else if ($selected_pay_type !== 'locally') {
										
										$onlinePaymentStatus = false;
										$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Please select a valid payment method.', 'booking-package') );
										
									}
									
								}
								
							}else if ($allows_locally === false && empty($coupon)) {
								
								$requires_online = true;
								
							}
							
						}
						
						$payTokenLockName = '';
						$releasePayTokenLock = function() use ($wpdb, &$payTokenLockName) {

							if (!empty($payTokenLockName)) {

								$wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s);", array($payTokenLockName)));
								$payTokenLockName = '';

							}

						};
						
						if ($onlinePaymentStatus === true && $requires_online === true) {
							
							$sanitizedPayToken = isset($_POST['payToken']) ? sanitize_text_field(trim($_POST['payToken'])) : '';
							if (!empty($sanitizedPayToken)) {
								
								$payTokenLockName = 'bp_paytoken_' . substr(hash('sha256', $sanitizedPayToken), 0, 40);
								$lockAcquired = intval($wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 10);", array($payTokenLockName))));
								if ($lockAcquired !== 1) {
									
									$payTokenLockName = '';
									$onlinePaymentStatus = false;
									$onlinePaymentErrorResponse = array('status' => 'error', 'message' => __('Payment is currently being processed. Please wait.', 'booking-package'));
									
								}
								
							}
							
							$isPayTokenUsed = $this->isPayTokenUsed($sanitizedPayToken);
							
							if ($amount <= 0) {
								
								$onlinePaymentStatus = false;
								$onlinePaymentErrorResponse = array( 'status' => 'error', 'message' => __('Online payment is required to complete this booking.', 'booking-package') );
								
							}else if ($isPayTokenUsed === true) {
									
									$onlinePaymentStatus = false;
									$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Invalid Token.', 'booking-package') );
									
							} else if (!isset($_POST['payToken']) || empty(trim($_POST['payToken']))) {
								
								$onlinePaymentStatus = false;
								$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Payment information is required to complete this booking.', 'booking-package') );
								
							} else if ($selected_pay_type === 'stripe') {
								
								$secret_key = get_option($this->prefix . "stripe_secret_key", null);
								if (empty($secret_key)) {
									
									$onlinePaymentStatus = false;
									$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Stripe payment is not properly configured.', 'booking-package') );
									
								}
								
								if (isset($_POST['stripe_konbini']) && intval($_POST['stripe_konbini']) === 1) {
									
									if (in_array('stripe_konbini', $available_methods, true)) {
										
										$stripe_konbini = 1;
										
									} else {
										
										$onlinePaymentStatus = false;
										$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Invalid payment method.', 'booking-package') );
										
									}
									
								} else if (isset($_POST['stripe_paypay']) && intval($_POST['stripe_paypay']) === 1) {
									
									if (in_array('stripe_paypay', $available_methods, true)) {
										
										$stripe_paypay = 1;
										
									} else {
										
										$onlinePaymentStatus = false;
										$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Invalid payment method.', 'booking-package') );
										
									}
									
								} else if (in_array('stripe', $available_methods, true) === false) {
									
									$onlinePaymentStatus = false;
									$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Invalid payment method.', 'booking-package') );
									
								}
								
							} else if ($selected_pay_type === 'paypal') {
								
								$payment_live = get_option($this->prefix . "paypal_live", "0");
								$public_key   = get_option($this->prefix . "paypal_client_id", null);
								$secret_key   = get_option($this->prefix . "paypal_secret_key", null);
								if (!in_array('paypal', $available_methods, true)) {
									
									$onlinePaymentStatus = false;
									$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Invalid payment method.', 'booking-package') );
									
								} else if (empty($secret_key) || empty($public_key)) {
									
									$onlinePaymentStatus = false;
									$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('PayPal payment is not properly configured.', 'booking-package') );
									
								}
								
							} else {
								
								$onlinePaymentStatus = false;
								$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Invalid payment method.', 'booking-package') );
								
							}
							
							$creditCard = new booking_package_CreditCard($this->pluginName, $this->prefix);
							$currency   = get_option($this->prefix . "currency", "usd");
							
							if ( $onlinePaymentStatus === true ) {
								
								$payResponse = $creditCard->pay( $selected_pay_type, $stripe_konbini, $stripe_paypay, $public_key, $secret_key, $_POST['payToken'], $payment_live, $amount, $currency, 0, $visitorName, $visitorEmail, $visitorBookingDate );
								
								if (isset($payResponse['error']) || empty($payResponse['cardToken'])) {
									
									$onlinePaymentStatus = false;
									$err_msg = isset($payResponse['error']) ? $payResponse['error'] : __('Payment processing failed. Please try again.', 'booking-package');
									$onlinePaymentErrorResponse = array( 'status'    => 'error', 'action' => 'pay', 'message'   => $err_msg, 'totalCost' => $totalCost, 'currency'  => $currency );
									
								} else {
									
									$cardToken = sanitize_text_field(trim($payResponse['cardToken']));
									$isPayTokenUsed = $this->isPayTokenUsed($cardToken);
									
									if ($cardToken !== $sanitizedPayToken && $isPayTokenUsed === true) {
										
										$cardToken = null;
										$onlinePaymentStatus = false;
										$onlinePaymentErrorResponse = array( 'status'  => 'error', 'message' => __('Invalid Token.', 'booking-package') );
										
									} else {
										
										$payMode   = "CreditCard";
										$payId     =$selected_pay_type;
										$payName   = ($selected_pay_type === 'paypal') ? 'PayPal' : 'Stripe';
										if ($stripe_konbini == 1) {
											
											$payId   = "stripe_konbini";
											$payMode = "stripeKonbini";
											
										} else if ($stripe_paypay == 1) {
											
											$payId   = "stripe_paypay";
											$payMode = "stripePayPay";
											
										}
										if ($isAiAgentVerified === true) {
											
											$this->aiAgentLastPaymentOutcome = array(
												'status'        => (is_array($payResponse) && isset($payResponse['status'])) ? strtolower((string) $payResponse['status']) : 'succeeded',
												'payId'         => $payId,
												'stripeKonbini' => intval($stripe_konbini),
												'stripePayPay'  => intval($stripe_paypay),
												'captureMethod' => ($selected_pay_type === 'stripe' && intval($stripe_konbini) === 0 && intval($stripe_paypay) === 0)
													? (string) get_option($this->prefix . 'stripe_capture_method', 'automatic')
													: 'automatic',
											);
											
										}
										
									}
									
								}
								
							}
							
						}
						
						if ( $onlinePaymentStatus === false || ($requires_online === true && empty($cardToken)) ) {
							
							if ($isAiAgentVerified === true) {
								
								$this->aiAgentLastPaymentOutcome = array(
									'status'  => 'failed',
									'payId'   => ($stripe_konbini == 1) ? 'stripe_konbini' : (($stripe_paypay == 1) ? 'stripe_paypay' : $selected_pay_type),
									'message' => isset($onlinePaymentErrorResponse['message']) ? (string) $onlinePaymentErrorResponse['message'] : '',
								);
								
							}
							$souce = array( array("mode" => "reduce", "sql" => $account_sql, "values" => $valueArray), );
							$this->updateRemainderSeart($souce, $applicantCount);
							$this->cancelPayment();
							$releasePayTokenLock();
							return $onlinePaymentErrorResponse;
							
						}
						
						// Online Payments End
						if ($this->updateBookingCount('add', intval($_POST['timeKey']), intval($applicantCount)) !== true) {
							
							if (!empty($cardToken)) {
								
								$creditCard->cancel($selected_pay_type, $public_key, $secret_key, $payment_live, $cardToken);
								
							}
							
							$souce = array( array("mode" => "reduce", "sql" => $account_sql, "values" => $valueArray), );
							$this->updateRemainderSeart($souce, $applicantCount);
							$this->cancelPayment();
							$releasePayTokenLock();
							return array('status' => 'error', 'message' => __('Failed to persist booking data.', 'booking-package'));
							
						}
						
						$status = $this->getStatus();
						if (intval($stripe_konbini) === 1 && is_array($payResponse) && isset($payResponse['status']) && in_array($payResponse['status'], array('requires_action', 'requires_payment_method'), true)) {							
							$status = 'pending';
							
						} else if ($selected_pay_type === 'paypal' && is_array($payResponse) && isset($payResponse['status']) && $payResponse['status'] === 'pending') {
							$status = 'pending';
							
						}
						
						$privateResponse = $this->insertPrivateData( $sendDate, $_POST['permission'], $status, $_POST['timeKey'], $scheduleUnixTime, $scheduleTitle, $scheduleCost, $services, $form, $emails, $currency, $selected_pay_type, $cardToken, $accountKey, $permalink, $preparation, $taxes, $responseGuests, $coupon, $administrator, $applicantCount );
						$lastID = $privateResponse['lastID'];
						
						if (empty($lastID)) {
							
							$this->updateBookingCount('remove', intval($_POST['timeKey']), intval($applicantCount));
							
							if (!empty($cardToken)) {
								
								$creditCard->cancel($selected_pay_type, $public_key, $secret_key, $payment_live, $cardToken);
									
							}
							
							$souce = array( array("mode" => "reduce", "sql" => $account_sql, "values" => $valueArray), );
							$this->updateRemainderSeart($souce, $applicantCount);
							$this->cancelPayment();
							$releasePayTokenLock();
							return array('status' => 'error', 'message' => __('Failed to persist booking data.', 'booking-package'));
							
						}
						
						if (!empty($cardToken)) {
							
							$wpdb->update(
								$wpdb->prefix . "booking_package_booked_customers", 
								array(
									'payMode'  => $payMode,
									'payId'    => $payId,
									'payName'  => $payName,
									'payToken' => sanitize_text_field($cardToken),
								),
								array('key' => intval($lastID)),
								array('%s', '%s', '%s', '%s'),
								array('%d')
							);
							$releasePayTokenLock();
							$creditCard->update($selected_pay_type, $public_key, $secret_key, $cardToken, $lastID, $payment_live, $visitorName, $visitorEmail, $visitorBookingDate);
							
						}
						
						$userInformation = $this->setUserInformation($form);
						if(isset($userInformation['values'])){
							
							$userInformationValues = $userInformation['values'];
							
						}
						
						$cancellationToken = $privateResponse['cancellationToken'];
						$cancellationUri = null;
						if ($administrator === false) {
							
							$cancellationUri = $this->getCancellationUri($permalink, $lastID, $cancellationToken);
							
						}
						
					}
					
				}finally {
					
					if (!empty($dailyCapLockName)) {
						
						$wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s);", array($dailyCapLockName)));
						$dailyCapLockName = '';
						
					}
					
				}
    			
    		}
			
			if (intval($_POST['sendEmail']) == 1) {
				
				$email = $this->createEmailMessage($accountKey, 'new_booking_notification', intval($lastID));
				
			}
			
			if ($calendarAccount['type'] == 'hotel') {
				
				$sql_max_unixTime += 1440 * 60;
				
			}
			
			$iCal = false;
			$ressponse = $this->getReservationData(intval($_POST['month']), intval($_POST['day']), intval($_POST['year']), $iCal, $public);
			#$ressponse['account'] = $this->getCalendarAccount($accountKey);
			$ressponse['automaticApprove'] = $this->automaticApprove;
			$ressponse['userInformationValues'] = $userInformationValues;
			#$ressponse['payResponse'] = $payResponse;
			$ressponse['applicantCount'] = $applicantCount;
			$ressponse['lastID'] = $lastID;
			if (isset($email)) {
				
				#$ressponse['sendEmails'] = $email;
				$ressponse['sendVisitor'] = isset($email['sendVisitor']) ? $email['sendVisitor'] : false;
				if (isset($email['sendControl'])) {
					
					$ressponse['sendControl'] = $email['sendControl'];
					
				}
				
			}
			
			$ressponse['selectedOptions'] = $selectedOptions;
			$ressponse['form'] = $form;
			$ressponse['services'] = $services;
			$ressponse['status'] = "success";
			// $ressponse['increaseSouce'] = $increaseSouce;
			$ressponse['response_user'] = $response_user;
			$ressponse['responseGuests'] = $responseGuests;
			
			do_action('booking_package_booking_completed', $lastID);
			
			return $ressponse;
			
		}
		
		public function isPayTokenUsed($token) {
			
			global $wpdb;
			$token = sanitize_text_field(trim((string)$token));
			if (empty($token)) { 		 			
				return false; 		 		
			}
			
			$count = intval(
				$wpdb->get_var($wpdb->prepare(
						"SELECT COUNT(*) FROM `" . $wpdb->prefix . "booking_package_booked_customers" . "` WHERE `payToken` = %s;", 
						array($token)
					)
				)
			);
			
			if (intval($count) > 0) {
				
				return true;
				
			}
			
			return false;
			
		}
		
		public function updateBookingCount($mode, $key, $applicantCount) {
			
			global $wpdb;
			$key = intval($key);
			$applicantCount = intval($applicantCount);
			
			if ($key <= 0 || $applicantCount <= 0 || !in_array($mode, array('add', 'remove'), true)) {
				
				return false;
				
			}
			
			$table_name = $wpdb->prefix . "booking_package_schedules";
			
			if ($mode === 'add') {
				
				$sql = $wpdb->prepare(
					"UPDATE `" . $table_name . "` SET `bookingCount` = COALESCE(`bookingCount`, 0) + %d WHERE `key` = %d AND `status` = 'open';",
					array($applicantCount, $key)
				);
				$updated = $wpdb->query($sql);
				if ($updated === false) {
					
					error_log('[Booking Package] updateBookingCount(add) failed: ' . $wpdb->last_error);
					return false;
					
				}
				return $updated === 1;
				
			} else {
				
				$strict_sql = $wpdb->prepare(
					"UPDATE `" . $table_name . "` SET `bookingCount` = COALESCE(`bookingCount`, 0) - %d WHERE `key` = %d AND `status` = 'open' AND COALESCE(`bookingCount`, 0) >= %d;",
					array($applicantCount, $key, $applicantCount)
				);
				$updated = $wpdb->query($strict_sql);
				if ($updated === false) {
					
					error_log('[Booking Package] updateBookingCount(remove) failed: ' . $wpdb->last_error);
					return false;
					
				}
				if ($updated === 1) {
					
					return true;
					
				}
				
				error_log(sprintf('[Booking Package] updateBookingCount(remove) underflow or unchanged: key=%d, applicantCount=%d', $key, $applicantCount));
				$clamp_sql = $wpdb->prepare(
					"UPDATE `" . $table_name . "` SET `bookingCount` = GREATEST(0, COALESCE(`bookingCount`, 0) - %d) WHERE `key` = %d AND `status` = 'open';",
					array($applicantCount, $key)
				);
				$clamped = $wpdb->query($clamp_sql);
				if ($clamped === false) {
					
					error_log('[Booking Package] updateBookingCount(remove clamp) failed: ' . $wpdb->last_error);
					return false;
					
				}
				return true;
				
			}
			
		}
		
		public function cancelPayment() {

			if (isset($_POST['payType']) && $_POST['payType'] == 'stripe' && !empty($_POST['payToken'])) {

				$sanitizedToken = sanitize_text_field(trim((string) wp_unslash($_POST['payToken'])));
				if (!preg_match('/^[A-Za-z0-9_-]+$/', $sanitizedToken) || $this->isPayTokenUsed($sanitizedToken) === true) {
					
					return;
					
				}

				$transientKey = $this->prefix . 'pi_' . md5($sanitizedToken);
				$piMarker = get_transient($transientKey);
				if ($piMarker === false) {
					
					return;
					
				}
				if (is_array($piMarker) && !empty($piMarker['agentToken'])) {
					
					return;
					
				}

				$creditCard = new booking_package_CreditCard($this->pluginName, $this->prefix);
				$secret_key = get_option($this->prefix . "stripe_secret_key", null);
				if (empty($secret_key) === false) {
					
					$creditCard->cancelStripe(0, $secret_key, $sanitizedToken, false);
					delete_transient($transientKey);
					
				}

			}

		}
		
		public function getCancellationUri($permalink, $id, $token) {
			
			$parse_url = parse_url($permalink);
			if (isset($parse_url['query'])) {
        		
        		$parse_url['query'] .= "&bookingID=".$id."&bookingToken=".$token;
        		
        	} else {
        		
        		$parse_url['query'] = "bookingID=".$id."&bookingToken=".$token;
        		
        	}
        	
        	$permalink = $parse_url['scheme'].'://'.$parse_url['host'];
        	if (isset($parse_url['port'])) {
        		
        		$permalink .= ':'.$parse_url['port'];
        		
        	}
        	
        	if (isset($parse_url['path'])) {
        		
        		$permalink .= $parse_url['path'];
        		
        	}
        	
        	if (isset($parse_url['query'])) {
        		
        		$permalink .= '?'.$parse_url['query'];
        		
        	}
        	
        	if (isset($parse_url['fragment'])) {
        		
        		$permalink .= '#'.$parse_url['fragment'];
        		
        	}
        	
        	return $permalink;
    		
    	}
    	
		public function getSelectedGuests($calendarAccount, $selectedGuestsString, $mode = 'add') {
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$limitNumberOfGuests = $calendarAccount['limitNumberOfGuests'];
			if (is_array($limitNumberOfGuests) === false) {
				
				$limitNumberOfGuests = json_decode($calendarAccount['limitNumberOfGuests'], true);
				
			}
			
			if (empty($limitNumberOfGuests)) {
				
				$limitNumberOfGuests = array(
					'minimumGuests' => array('enabled' => 0, 'included' => 0, 'number' => 0),
					'maximumGuests' => array('enabled' => 0, 'included' => 0, 'number' => 0),
				);
				
			}
			
			$response = array(
				'isGuests' => false, 
				'guests' => array(), 
				'applicantCount' => 0, 
				'requiredTotalNumberOfGuests' => 0, 
				'unrequiredTotalNumberOfGuests' => 0, 
				'reflectService' => 0, 
				'reflectAdditional' => 0, 
				'reflectServiceTitle' => null, 
				'reflectAdditionalTitle' => null,
				'limitNumberOfGuests' => $limitNumberOfGuests,
			);
			$selectedGuests = null;
			if (is_array($selectedGuestsString)) {
				
				$selectedGuests = $selectedGuestsString;
				
			} else {
				
				#$selectedGuests = json_decode(str_replace("\\", "", $selectedGuestsString), true);
				$selectedGuests = json_decode(stripslashes($selectedGuestsString), true);
				
			}
			
			if (!is_array($selectedGuests) || empty($selectedGuests)) {
				
				$response['message'] = "Guest information is required.";
				return $response;
				
			}
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_guests";
			$active_guests_sql =$wpdb->prepare(
				"SELECT `key` FROM " . $table_name . " WHERE `accountKey` = %d AND `active` = 'true' ORDER BY ranking ASC;", 
				array(intval($calendarAccount['key']))
			);
			$active_guests_rows = $wpdb->get_results($active_guests_sql, ARRAY_A);
			if (count($selectedGuests) !== count($active_guests_rows)) {
				
				$response['message'] = "The number of guest categories does not match.";
				return $response;
				
			}
			
			$processed_guest_keys = array();
			for ($guestKey = 0; $guestKey < count($selectedGuests); $guestKey++) {
				
				$selectedGuest = $selectedGuests[$guestKey];
				$current_guest_key = null;
				if (isset($selectedGuest['key'])) {
					
					$current_guest_key = intval($selectedGuest['key']);
					
				} else {
					
					$response['message'] = "The specified guest was not found.";
					return $response;
					
				}
				
				if (in_array($current_guest_key, $processed_guest_keys, true)) {
					
					$response['message'] = "Duplicate guest information.";
					return $response;
					
				}
				
				array_push($processed_guest_keys, $current_guest_key);
				$sql = $wpdb->prepare(
					"SELECT * FROM " . $table_name . " WHERE `key` = %d AND `accountKey` = %d AND `active` = 'true' ORDER BY ranking ASC;", 
					array(intval($selectedGuest['key']), intval($calendarAccount['key']))
				);
				
				$row = $wpdb->get_row($sql, ARRAY_A);
				if (is_null($row)) {
					
					$response['message'] = "The specified guest was not found.";
					return $response;
					
				} else {
					
					$row = $setting->verifyGuest($row, $calendarAccount['isExtensionsValid']);
					$row = $setting->getTranslateGuest($row, intval($calendarAccount['key']) );
					$list = json_decode($row['json'], true);
					array_unshift($list, array("number" => 0, "price" => 0, "name" => __("Select")));
					$selected = 0;
					for ($listKey = 0; $listKey < count($list); $listKey++) {
						
						$list[$listKey]['selected'] = 0;
						
					}
					
					$key = intval($selectedGuest['index']);
					if (isset($list[$key]) && isset($selectedGuest['selectedName']) && $list[$key]['name'] == $selectedGuest['selectedName']) {
						
						$row['index'] = $key;
						$row['number'] = intval($list[$key]['number']);
						$selected = 1;
						$list[$key]['selected'] = 1;
						if ($row['guestsInCapacity'] == 'included' && intval($list[$key]['number']) > 0) {
							
							$response['applicantCount'] += intval($list[$key]['number']);
							
						}
						
						if (intval($row['required']) == 1) {
							
							$response['requiredTotalNumberOfGuests'] += intval($list[$key]['number']);
							
						} else {
							
							$response['unrequiredTotalNumberOfGuests'] += intval($list[$key]['number']);
							
						}
						
						if (intval($row['reflectService']) == 1 && intval($list[$key]['number']) > 0) {
							
							$response['reflectService'] += intval($list[$key]['number']);
							
						}
						
						if (intval($row['reflectAdditional']) == 1 && intval($list[$key]['number']) > 0) {
							
							$response['reflectAdditional'] += intval($list[$key]['number']);
							
						}
						
					}
					
					if ($selected == 0) {
						
						$row['index'] = 0;
						$row['number'] = 0;
						$list[0]['selected'] = 1;
						
					}
					
					if (intval($row['required']) === 1 && intval($row['index']) <= 0) {
						
						$response['message'] = sprintf('%s is required.', $row['name']);
						return $response;
						
					}
					
					$row['json'] = $list;
					
				}
				
				if ($response['reflectService'] == 1) {
					
					$response['reflectServiceTitle'] = sprintf(__('%s guest', 'booking-package'), $response['reflectService']);
				
				} else if ($response['reflectService'] > 1) {
					
					$response['reflectServiceTitle'] = sprintf(__('%s guests', 'booking-package'), $response['reflectService']);
					
				}
				
				if ($response['reflectAdditional'] == 1) {
					
					$response['reflectAdditionalTitle'] = sprintf(__('%s guest', 'booking-package'), $response['reflectAdditional']);
				
				} else if ($response['reflectAdditional'] > 1) {
					
					$response['reflectAdditionalTitle'] = sprintf(__('%s guests', 'booking-package'), $response['reflectAdditional']);
					
				}
				
				array_push($response['guests'], $row);
				
			}
			
			if ($response['reflectService'] == 0) {
				
				$response['reflectService'] = 1;
				$response['reflectServiceTitle'] = 1 . __('guest', 'booking-package');
			
			}
			
			if ($response['reflectAdditional'] == 0) {
				
				$response['reflectAdditional'] = 1;
				$response['reflectAdditionalTitle'] = 1 . __('guest', 'booking-package');
			
			}
			
			$hasIncludedGuest = false;
			foreach ((array) $response['guests'] as $gRow) {
				
				if (isset($gRow['guestsInCapacity']) && $gRow['guestsInCapacity'] === 'included') {
					
					$hasIncludedGuest = true;
					break;
					
				}
				
			}
			
			if ($hasIncludedGuest === true && $response['applicantCount'] <= 0) {
				
				$response['message'] = "Please select at least one guest.";
				return $response;
				
			}
			
			$response['isGuests'] = true;
			
			if ($calendarAccount['type'] == 'day') {
				
				$minimumGuests = $limitNumberOfGuests['minimumGuests'];
				if ($minimumGuests['enabled'] == 1 && $minimumGuests['number'] > 0) {
					
					if ($minimumGuests['included'] == 1 && $minimumGuests['number'] > ($response['requiredTotalNumberOfGuests'] + $response['unrequiredTotalNumberOfGuests'])) {
						
						$response['isGuests'] = false;
						$response['message'] = sprintf(__('The total number of people must be %s or more.', 'booking-package'), $minimumGuests['number']);
						
					} else if ($minimumGuests['included'] == 0 && $minimumGuests['number'] > $response['requiredTotalNumberOfGuests']) {
						
						$response['isGuests'] = false;
						$response['message'] = sprintf(__('The required total number of people must be %s or more.', 'booking-package'), $minimumGuests['number']);
						
					}
					
					if ($response['isGuests'] === false) {
						
						return $response;
						
					}
					
				}
				
				$maximumGuests = $limitNumberOfGuests['maximumGuests'];
				if ($maximumGuests['enabled'] == 1 && $maximumGuests['number'] > 0) {
					
					if ($maximumGuests['included'] == 1 && $maximumGuests['number'] < ($response['requiredTotalNumberOfGuests'] + $response['unrequiredTotalNumberOfGuests'])) {
						
						$response['isGuests'] = false;
						$response['message'] = sprintf(__('The total number of people must be %s or less.', 'booking-package'), $maximumGuests['number']);
						
					} else if ($maximumGuests['included'] == 0 && $maximumGuests['number'] < $response['requiredTotalNumberOfGuests']) {
						
						$response['isGuests'] = false;
						$response['message'] = sprintf(__('The required total number of people must be %s or less.', 'booking-package'), $maximumGuests['number']);
						
					}
					
				}
				
			}
			
			return $response;
			
		}
    	
    	public function getSelectedServices($calendarAccount, $selectedServices, $guests, $targetOptions, $coupon = array(), $applicantCount = 1, $verifyServices = false, $administrator = false) {
    		
    		global $wpdb;
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
    		$time = 0;
    		$cost = 0;
    		$hasKeys = array(
    			"key" => "int", 
    			"accountKey" => "int", 
    			"name" => "string", 
    			"time" => "int", 
    			"cost" => "int", 
    			"cost_1" => "int", 
    			"cost_2" => "int", 
    			"cost_3" => "int", 
    			"cost_4" => "int", 
    			"cost_5" => "int", 
    			"cost_6" => "int", 
    			"active" => "string", 
    			"options" => "object", 
    			"selectedOptionsList" => "object", 
    			"service" => "int", 
    			"selected" => "int",
    			"stopServiceUnderFollowingConditions" => "string", 
    			"doNotStopServiceAsException" => "string", 
    			"stopServiceForDayOfTimes" => "string", 
    			"stopServiceForSpecifiedNumberOfTimes" => "int", 
    		);
			
			$serviceKeys = array( 'time' => 'int', 'cost' => 'int', 'cost_1' => 'int', 'cost_2' => 'int', 'cost_3' => 'int', 'cost_4' => 'int', 'cost_5' => 'int', 'cost_6' => 'int', 'selectOptions' => 'int', 'timeToProvide' => 'object', 'target' => 'string', 'expirationDateTrigger' => 'string', 'expirationDateStatus' => 'int', 'expirationDateFrom' => 'int', 'expirationDateTo' => 'int' );
			$services = array();
    		if (isset($selectedServices)) {
    			
    			$jsonList = $selectedServices;
                if (is_string($selectedServices) === true) {
                	
                	#$jsonList = json_decode(str_replace("\\", "", $selectedServices), true);
                	$jsonList = json_decode(stripslashes($selectedServices), true);
                	
                }
				
				if ($verifyServices === true) {
				
					if (!is_array($jsonList) || empty($jsonList)) {
						
						return array('status' => false, 'message' => 'Invalid service.');
						
					}
				
					if (intval($calendarAccount['hasMultipleServices']) === 0 && count($jsonList) > 1) {
						
						return array('status' => false, 'message' => 'Multiple services cannot be selected.');
						
					}
					
				}
				
				$processed_service_keys = array();
				$current_user_check = $this->get_user();
				$is_logged_in_member = (intval($current_user_check['status']) === 1);
				$is_admin_request = ($administrator === true && $setting->verifyPermissionRules('getSelectedServices') === true);
                if (is_array($jsonList) && !empty($jsonList)) {
					
					$table_name = $wpdb->prefix . "booking_package_services";
					for ($i = 0; $i < count($jsonList); $i++) {
						
						if ($verifyServices === true) {
							
							$sql = $wpdb->prepare(
								"SELECT * FROM " . $table_name . " WHERE `key` = %d AND `accountKey` = %d;", 
								array(intval($jsonList[$i]['key']), intval($calendarAccount['key']))
							);
							$verify_service = $wpdb->get_row($sql, ARRAY_A);
							if (empty($verify_service) === true) {

								return array('status' => false, 'message' => 'Invalid service.');

							}

							if ($verify_service['active'] !== 'true') {

								return array('status' => false, 'message' => 'Service currently suspended.');

							}

							$service_key_int = intval($verify_service['key']);
							if (in_array($service_key_int, $processed_service_keys, true)) {

								return array('status' => false, 'message' => 'Duplicate service.');

							}
							$processed_service_keys[] = $service_key_int;
							/**
							if (($verify_service['target'] === 'users' && !$is_logged_in_member) || ($verify_service['target'] === 'visitors' && $is_logged_in_member)) {

								return array('status' => false, 'message' => 'Invalid service target.');

							}
							 */
							
							if ($is_admin_request === false && (($verify_service['target'] === 'users' && $is_logged_in_member === false) || ($verify_service['target'] === 'visitors' && $is_logged_in_member === true))) {

								return array('status' => false, 'message' => 'Invalid service target.');

							}
							
							$verify_service['timeToProvide'] = json_decode($verify_service['timeToProvide'], true);
							$verify_service = $setting->verifyService($verify_service, $calendarAccount['isExtensionsValid']);
							$verify_service = $setting->getTranslateService($verify_service, $calendarAccount['key']);
							/**
							foreach ($serviceKeys as $key => $type) {
								
								if ($type === 'int') {
									
									$jsonList[$i][$key] = intval($verify_service[$key]);
									
								} else if ($type === 'object') {
									
									$jsonList[$i][$key] = json_encode($verify_service[$key]);
								
								} else {
									
									$jsonList[$i][$key] = $verify_service[$key];
									
								}
								
							}
							*/
							$jsonList[$i]['time'] = intval($verify_service['time']);
							$jsonList[$i]['cost'] = intval($verify_service['cost']);
							$jsonList[$i]['cost_1'] = intval($verify_service['cost_1']);
							$jsonList[$i]['cost_2'] = intval($verify_service['cost_2']);
							$jsonList[$i]['cost_3'] = intval($verify_service['cost_3']);
							$jsonList[$i]['cost_4'] = intval($verify_service['cost_4']);
							$jsonList[$i]['cost_5'] = intval($verify_service['cost_5']);
							$jsonList[$i]['cost_6'] = intval($verify_service['cost_6']);
							$jsonList[$i]['service'] = 1;
							$jsonList[$i]['selected'] = 1;
							/**
							$jsonList[$i]['selectOptions'] = intval($verify_service['selectOptions']);
							$jsonList[$i]['timeToProvide'] = $verify_service['timeToProvide'];
							$jsonList[$i]['target'] = $verify_service['target'];
							$jsonList[$i]['expirationDateTrigger'] = $verify_service['expirationDateTrigger'];
							$jsonList[$i]['expirationDateStatus'] = intval($verify_service['expirationDateStatus']);
							$jsonList[$i]['expirationDateFrom'] = intval($verify_service['expirationDateFrom']);
							$jsonList[$i]['expirationDateTo'] = intval($verify_service['expirationDateTo']);
							*/
							
							$verify_options = json_decode($verify_service['options'], true);
							if (!is_array($verify_options)) {
								
								$verify_options = array();
								
							}
							
							if (!isset($jsonList[$i]['options']) || !is_array($jsonList[$i]['options'])) {
								
								$jsonList[$i]['options'] = array();
								
							}
							
							if (is_array($verify_options) && is_array($jsonList[$i]['options']) && count($verify_options) === count($jsonList[$i]['options'])) {
								
								$jsonList[$i]['options'] = (function($verify_options, $options) {
									
									for ($j = 0; $j < count($verify_options); $j++) {
										
										if ($verify_options[$j]['name'] !== $options[$j]['name']) {
											
											return false;
											
										}
										
										
										$verify_option = $verify_options[$j];
										$options[$j]['time'] = intval($verify_option['time']);
										#$options[$j]['cost'] = intval($verify_option['cost']);
										$options[$j]['cost_1'] = intval($verify_option['cost_1']);
										$options[$j]['cost_2'] = intval($verify_option['cost_2']);
										$options[$j]['cost_3'] = intval($verify_option['cost_3']);
										$options[$j]['cost_4'] = intval($verify_option['cost_4']);
										$options[$j]['cost_5'] = intval($verify_option['cost_5']);
										$options[$j]['cost_6'] = intval($verify_option['cost_6']);
										
									}
									
									return $options;
									
								})($verify_options, $jsonList[$i]['options']);
								
								if ($jsonList[$i]['options'] === false) {
									
									return array('status' => false, 'message' => 'Invalid option name.');
									
								}
								
							} else {
								
								return array('status' => false, 'message' => 'Invalid options.');
								
							}
							
							if (!isset($jsonList[$i]['selectedOptionsList']) || !is_array($jsonList[$i]['selectedOptionsList'])) {
								
								$jsonList[$i]['selectedOptionsList'] = array();
								
							}
							
							if (is_array($verify_options) && is_array($jsonList[$i]['selectedOptionsList']) && count($verify_options) === count($jsonList[$i]['selectedOptionsList'])) {
								
								$jsonList[$i]['selectedOptionsList'] = (function($verify_options, $selectedOptionsList) {
									
									$selected_option_count = 0;
									for ($j = 0; $j < count($verify_options); $j++) {
										
										if ($verify_options[$j]['name'] !== $selectedOptionsList[$j]['name']) {
											
											return false;
											
										}
										
										$is_opt_selected = (isset($selectedOptionsList[$j]['selected']) && intval($selectedOptionsList[$j]['selected']) === 1);
										if (isset($verify_options[$j]['required']) && intval($verify_options[$j]['required']) === 1 && !$is_opt_selected) {
											
											return false;
											
										}
										
										if (isset($selectedOptionsList[$j]['selected']) && intval($selectedOptionsList[$j]['selected']) === 1) {
											
											$selected_option_count++;
											
										}
										
										$verify_option = $verify_options[$j];
										$selectedOptionsList[$j]['time'] = intval($verify_option['time']);
										#$selectedOptionsList[$j]['cost'] = intval($verify_option['cost']);
										$selectedOptionsList[$j]['cost_1'] = intval($verify_option['cost_1']);
										$selectedOptionsList[$j]['cost_2'] = intval($verify_option['cost_2']);
										$selectedOptionsList[$j]['cost_3'] = intval($verify_option['cost_3']);
										$selectedOptionsList[$j]['cost_4'] = intval($verify_option['cost_4']);
										$selectedOptionsList[$j]['cost_5'] = intval($verify_option['cost_5']);
										$selectedOptionsList[$j]['cost_6'] = intval($verify_option['cost_6']);
										
									}
									
									if (count($verify_options) > 0 && $selected_option_count === 0) {
										
										return false;
										
									}
									
									return $selectedOptionsList;
									
								})($verify_options, $jsonList[$i]['selectedOptionsList']);
								
								if ($jsonList[$i]['selectedOptionsList'] === false) {
									
									return array('status' => false, 'message' => 'Invalid option name.');
									
								}
								
							} else {
								
								return array('status' => false, 'message' => 'Invalid options.');
								
							}
							
						}
						
						
						$time += intval($jsonList[$i]['time']);
						//$cost += intval($jsonList[$i]['cost']);
						$responseCostInService = $this->getCostsInService($calendarAccount, $jsonList[$i], $guests);
						$cost += $responseCostInService['totalCost'];
						$service = array('options' => array());
						foreach ((array) $hasKeys as $key => $value) {
							
							if (isset($jsonList[$i][$key])) {
								
								if ($value == 'object') {
									
									if ($key == $targetOptions) {
										
										$optionsDetails = $this->getSelectedOptions($calendarAccount, $jsonList[$i][$key], $guests, $applicantCount);
										//var_dump($optionsDetails);
										$service['options'] = $optionsDetails['object'];   
										$time += $optionsDetails['time'];
										$cost += $optionsDetails['cost'];
										
									}
									
								} else {
									
									$service[sanitize_text_field($key)] = sanitize_text_field($jsonList[$i][$key]);
									if ($value === 'int') {
										
										if (is_null($jsonList[$i][$key]) === true) {
											
											$jsonList[$i][$key] = 0;
											
										}
										$service[sanitize_text_field($key)] = intval($jsonList[$i][$key]);
										
									}
									
								}
								
							}
							
						}
						
						array_push($services, $service);
						
					}
                	
                } else if ($verifyServices === true) {
					
					return array('status' => false, 'message' => 'Invalid service.');
					
				}
            	
			} else if ($verifyServices === true) {
				
				return array('status' => false, 'message' => 'Invalid service.');
				
			}
			
			$cost = $this->getDiscountCostByCoupon($coupon, $cost);
			return array("status" => true, "time" => $time, "cost" => $cost, "object" => $services);
			
		}
		
		public function getDiscountCostByCoupon($coupon, $cost) {
			
			if (!empty($coupon) && is_array($coupon) && isset($coupon['key'])) {
				
				if ($coupon['method'] == 'subtraction') {
					
					if ($cost > intval($coupon['value'])) {
						
						$cost -= intval($coupon['value']);
						
					} else {
						
						$cost = 0;
						
					}
					
				} else {
					
					#totalCost -= totalCost - (totalCost * (100 - parseInt(coupon.value)) / 100);
					$cost -= $cost - ($cost * (100 - intval($coupon['value'])) / 100);
					
				}
				
				return intval($cost);
				
			} else {
				
				return $cost;
				
			}
			
		}
		
		public function getSelectedGuestTotalAmount($calendarAccount, $guests, $onlyTotalAmount = true) {
			
			$totalAmount = 0;
			if (is_array($guests) === false) {
				
				$guests = json_decode(stripslashes($guests), true);
				
			}
			#var_dump($guests);
			
			if (intval($calendarAccount['guestsBool']) == 1 && is_array($guests)) {
				
				foreach ($guests as $key => $guest) {
					
					$index = intval($guest['index']);
					if ($index > 0) {
						
						$totalAmount += intval($guest['json'][$index]['price']);
						#var_dump($totalAmount);
						
					}
					
				}
				
			}
			
			if ($onlyTotalAmount === true) {
				
				return $totalAmount;
				
			}
			
		}
		
		public function getCostsInService($calendarAccount, $service, $guests) {
			
			$currency = get_option($this->prefix."currency", 'usd');
			$hasReflectService = false;
			$totalCost = 0;
			$totalCost1 = 0;
			$totalCost2 = 0;
			$hasMultipleCosts = false;
			if (isset($service['cost_1']) === false) {
				
				if (isset($service['cost']) === true) {
					
					$service['cost_1'] = $service['cost'];
					$service['cost_2'] = $service['cost'];
					$service['cost_3'] = $service['cost'];
					$service['cost_4'] = $service['cost'];
					$service['cost_5'] = $service['cost'];
					$service['cost_6'] = $service['cost'];
					
				} else {
					
					$service['cost_1'] = 0;
					$service['cost_2'] = 0;
					$service['cost_3'] = 0;
					$service['cost_4'] = 0;
					$service['cost_5'] = 0;
					$service['cost_6'] = 0;
					
				}
				
			}
			//start
			if (intval($calendarAccount['guestsBool']) === 1 && is_array($guests)) {
				
				$countActives = 0;
				foreach ($guests as $key => $guest) {
					
					if ($guest['active'] === 'true') {
						
						$countActives++;
						
					}
					
				}
				
				if ($countActives === 0) {
					
					$calendarAccount['guestsBool'] = 0;
					
				}
				
			}
			
			#$costs = array(intval($service['cost_1']), intval($service['cost_2']), intval($service['cost_3']), intval($service['cost_4']), intval($service['cost_5']), intval($service['cost_6']));
			$costsWithKey = array('cost_1' => intval($service['cost_1']), 'cost_2' => intval($service['cost_2']), 'cost_3' => intval($service['cost_3']), 'cost_4' => intval($service['cost_4']), 'cost_5' => intval($service['cost_5']), 'cost_6' => intval($service['cost_6']));
			$costs = array();
			if (intval($calendarAccount['guestsBool']) == 1 && is_array($guests)) {
				
				$hasSelectedReflectService = false;
				$hasSelectedReflectServices = array();
				foreach ($guests as $key => $guest) {
					
					if (isset($guest['costInServices']) === false) {
						
						$guest['costInServices'] = 'cost_1';
						
					}
					
					$costInServices = $guest['costInServices'];
					if ($costsWithKey[$costInServices] != null) {
						
						array_push($costs, $costsWithKey[$costInServices]);
						
					}
					
					$index = intval($guest['index']);
					$option = $guest['json'][$index];
					$number = intval($option['number']);
					$costKey = $guest['costInServices'];
					/**
					if ($number > 0 && intval($guest['reflectService']) == 1) {
						
						array_push($hasSelectedReflectServices, 1);
						$hasSelectedReflectService = true;
						if ($number > 0) {
							
							if (intval($costsWithKey[$costKey]) != 0) {
								
								$guests[$key]['content'] = $guest['name'] . ': ' . $option['name'] . ' * ' . $this->formatCost($costsWithKey[$costKey], $currency);
								$totalCost1 += $costsWithKey[$costKey] * $number;
								
							}
							
						}
						
					} else if ($number >= 0 && intval($guest['reflectService']) == 0) {
						
						array_push($hasSelectedReflectServices, 0);
						if ($totalCost2 == 0) {
							
							$totalCost2 = $costsWithKey['cost_1'];
							
						}
						
					}
					*/
					if ($number > 0 && intval($guest['reflectService']) == 1) {
						
						array_push($hasSelectedReflectServices, 1);
						$hasSelectedReflectService = true;
						if (intval($costsWithKey[$costKey]) != 0) {
							
							$guests[$key]['content'] = $guest['name'] . ': ' . $option['name'] . ' * ' . $this->formatCost($costsWithKey[$costKey], $currency);
							$totalCost1 += $costsWithKey[$costKey] * $number;
							
						} else {
							
							$guests[$key]['content'] = $guest['name'] . ': ' . $option['name'];
							
						}
						
					} else if ($number >= 0 && intval($guest['reflectService']) == 0) {
						
						array_push($hasSelectedReflectServices, 0);
						if ($number > 0) {
							
							$guests[$key]['content'] = $guest['name'] . ': ' . $option['name'];
							
						}
						if ($totalCost2 == 0) {
							
							$totalCost2 = $costsWithKey['cost_1'];
							
						}
						
					}
					
				}
				
				if (count($hasSelectedReflectServices) > 0 && in_array(0, $hasSelectedReflectServices, true) === false) {
					
					$totalCost2 = 0;
					
				} else if ($totalCost2 == 0 && intval($costsWithKey['cost_1']) != 0) {
					
					$totalCost2 = $costsWithKey['cost_1'];
					
				}
				
				if (count($costs) === 0) {
					
					array_push($costs, $costsWithKey['cost_1']);
					
				}
				
				$response = array(
					'hasReflectService' => $hasSelectedReflectService, 
					'hasMultipleCosts' => $hasMultipleCosts, 
					'max' => 0, 
					'min' => 0, 
					'costs' => $costs, 
					'costsWithKey' => $costsWithKey, 
					'totalCost' => $totalCost1 + $totalCost2, 
					'guests' => $guests
				);
				
			} else {
				
				$costs = array($costsWithKey['cost_1']);
				$totalCost += $costsWithKey['cost_1'];
				$response = array(
					'hasReflectService' => false, 
					'hasMultipleCosts' => $hasMultipleCosts, 
					'max' => 0, 
					'min' => 0, 
					'costs' => $costs, 
					'costsWithKey' => $costsWithKey, 
					'totalCost' => $totalCost, 
					'guests' => $guests
				);
				
			}
			
			return $response;
			
		}
		
    	public function getSelectedOptions($calendarAccount, $selectedOptions, $guests, $applicantCount = 1){
    		
    		$time = 0;
    		$cost = 0;
    		$options = array();
            if (isset($selectedOptions)) {
                
                $jsonList = $selectedOptions;
                if (is_string($selectedOptions) === true) {
                	
                	#$jsonList = json_decode(str_replace("\\", "", $selectedOptions), true);
                	$jsonList = json_decode(stripslashes($selectedOptions), true);
                	
                }
                
                if (is_array($jsonList)) {
                	
					for ($i = 0; $i < count($jsonList); $i++) {
						
						$object = array();
						foreach ((array) $jsonList[$i] as $key => $value) {
							
							$object[sanitize_text_field($key)] = sanitize_text_field($value);
							
						}
						
						if (intval($object['selected']) == 1) {
							
							$time += intval($object['time']);
							#$cost += intval($object['cost']) * $applicantCount;
							$responseCostInService = $this->getCostsInService($calendarAccount, $object, $guests);
							$cost += $responseCostInService['totalCost'];
							
						}
						
						array_push($options, $object);
						
					}
                	
                }
                
            }
            
            return array("time" => $time, "cost" => $cost, "object" => $options);
			
		}
		
		public function get_user_id($administrator = false, $request_user_id = null) {
			
			$user_id = null;
			$user_login = null;
			if ($administrator === false) {
				
				$user = $this->get_user();
				if (intval($user['status']) == 1) {
					
					$user = $user['user'];
					$user_id = intval($user['current_member_id']);
					$user_login = $user['user_login'];
					
				}
				
			} else if ($administrator === true && isset($request_user_id)) {
				
				$user = $this->get_user(intval($request_user_id), false, true);
				if (intval($user['status']) === 1) {
					
					$user = $user['user'];
					$user_id = intval($user['current_member_id']);
					$user_login = $user['user_login'];
					
				}
				
			}
			
			return array('user_id' => $user_id, 'user_login' => $user_login);
			
		}
		
		public function insertPrivateData($sendDate, $permission, $status, $timeKey, $scheduleUnixTime, $scheduleTitle, $scheduleCost, $services, $form, $emails, $currency, $payType, $cardToken, $accountKey, $permalink, $preparation, $taxes, $guests, $coupon, $administrator, $applicantCount = 1){
			
			global $wpdb;
			
			$remainderTime = 0;
			$maintenanceTime = 0;
			$remainderBool = 'false';
			$cancellationToken = wp_generate_password(64, false, false);
			if(($sendDate + ($remainderTime * 60)) > $scheduleUnixTime){
				
				$remainderBool = 'true';
				
			}
			
			$courseTitle = get_option($this->prefix . "courseName", "Services");
			$numberOfWeek = ceil(date('d', $scheduleUnixTime) / 7);
			
			$payMode = "";
			$payId = "";
			$payName = "";
			if ($cardToken != null) {
				
				$payMode = "CreditCard";
				if ($payType == 'stripe') {
					
					$payId = "stripe";
					$payName = "Stripe";
					
				} else if ($payType == 'paypal') {
					
					$payId = "paypal";
					$payName = "PayPal";
					
				}
				
			}
			
			$type = "day";
			$checkIn = 0;
			$checkOut = 0;
			$accommodationDetails = $this->getAccommodationDetails();
			if (!is_null($accommodationDetails)) {
				
				$type = "hotel";
				$checkIn = $accommodationDetails['checkIn'];
				$checkOut = $accommodationDetails['checkOut'];
				
			}
			
			$response_user = $this->get_user_id($administrator, $_POST['userId']);
			$user_id = $response_user['user_id'];
			$user_login = $response_user['user_login'];
			
			$couponKey = '';
			if (!empty($coupon) && is_array($coupon) && isset($coupon['key'])) {
				
				$couponKey = $coupon['key'];
				$coupon = json_encode($coupon);
				
			} else {
				
				$coupon = '';
				
			}
			
			$ipAddress = null;
			if ($administrator === false && intval(get_option($this->prefix . 'saveIpAddress', 0)) === 1) {
				
				$ipAddress = booking_package_setting::getNormalizedClientIp();
				
			}
			
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$valueArray = array(
				'reserveTime' => intval($sendDate), 
				'remainderTime' => 0,
				'remainderBool' => $remainderBool, 
				'maintenanceTime' => intval($maintenanceTime),
				'permission' => sanitize_text_field($permission),
				'type' => $type,
				'status' => sanitize_text_field($status),
				'accountKey' => intval($accountKey),
				'accountName' => '',
				'scheduleUnixTime' => intval($scheduleUnixTime),
				'scheduleWeek' => intval($numberOfWeek),
				'scheduleTitle' => sanitize_text_field($scheduleTitle),
				'scheduleKey' => intval($timeKey),
				'scheduleCost' => intval($scheduleCost),
				'applicantCount' => intval($applicantCount),
				'courseTitle' => sanitize_text_field($courseTitle),
				'currency' => sanitize_text_field($currency),
				'payMode' => $payMode,
				'payId' => $payId,
				'payName' => $payName,
				'payToken' => sanitize_text_field($cardToken),
				'praivateData' => sanitize_text_field( json_encode($form) ),
				'checkIn' => intval($checkIn),
				'checkOut' => intval($checkOut),
				'accommodationDetails' => sanitize_text_field( json_encode($accommodationDetails) ),
				'options' => sanitize_text_field( json_encode($services) ),
				'cancellationToken' => $cancellationToken,
				'permalink' => esc_url($permalink),
				'preparation' => sanitize_text_field( json_encode($preparation) ),
				'taxes' => sanitize_text_field( json_encode($taxes) ),
				'guests' => sanitize_text_field( json_encode($guests) ),
				'user_id' => $user_id,
				'user_login' => sanitize_text_field($user_login),
				'couponKey' => sanitize_text_field($couponKey),
				'coupon' => sanitize_text_field($coupon),
				'emails' => sanitize_text_field( json_encode($emails )),
				'locale' => sanitize_text_field( get_locale() ),
				'ipAddress' => $ipAddress,
			);
			
			$bool = $wpdb->insert(
				$table_name, 
				$valueArray, 
				array(	
					'%d', '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%d', 
					'%d', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', 
					'%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', 
					'%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', 
				)
			);
			#$ressponse['insert'] = $bool;
			$lastID = $wpdb->insert_id;
			
			$user = $this->get_user();
			if ($administrator === false && intval($user['status']) == 1) {
				
				$user = $user['user'];
				$table_name = $wpdb->prefix . "booking_package_booked_customers";
				$bool = $wpdb->update(
    				$table_name,
					array(
						'user_id' => intval($user["current_member_id"]),
						'user_login' => sanitize_text_field($user["user_login"]),
					),
					array('key' => intval($lastID)),
					array('%d', '%s'),
					array('%d')
				);
				
			}
			
			return array("lastID" => $lastID, "cancellationToken" => $cancellationToken, "cancellationUri" => "id=".$lastID."&token=".$cancellationToken);
			#return $lastID;
    		
    	}
    	
    	public function getBookingDetailsOnVisitor($key, $token) {
    		
			$token = is_string($token) ? trim($token) : '';
			if (empty($token) || $token === '0') {

				return array("status" => "error", "details" => null);

			}

			$ip_address = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
			$cancel_rate_key = 'booking_package_cancel_rate_' . md5($ip_address);
			$cancel_attempts = intval(get_transient($cancel_rate_key));
			if ($cancel_attempts >= 10) {

				return array("status" => "error", "details" => null);

			}
			
    		global $wpdb;
    		$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$sql = "SELECT * FROM `" . $table_name . "` WHERE `key` = %d;";
			$sql = $wpdb->prepare(
				"SELECT * FROM `" . $table_name . "` WHERE `key` = %d AND `cancellationToken` = %s;", 
				array(
					intval($key), 
					sanitize_text_field( esc_html($token) )
				)
			);
			$row = $wpdb->get_row($sql, ARRAY_A);
        	if (is_null($row) === false) {
        		
        		$row['scheduleMonth'] = date('n', $row['scheduleUnixTime']);
        		$row['scheduleDay'] = date('j', $row['scheduleUnixTime']);
        		$row['scheduleYear'] = date('Y', $row['scheduleUnixTime']);
        		$row['scheduleWeek'] = date('w', $row['scheduleUnixTime']);
        		$row['scheduleHour'] = date('H', $row['scheduleUnixTime']);
        		$row['scheduleMin'] = date('i', $row['scheduleUnixTime']);
        		$accommodationDetails = json_decode($row['accommodationDetails'], true);
        		if (isset($accommodationDetails['rooms']) === false) {
        			
        			$accommodationDetails['rooms'] = null;
        			
        		}
        		if ($row['type'] == 'hotel' && is_null($accommodationDetails) === false && is_null($accommodationDetails['rooms'])) {
        			
        			$accommodationDetails['applicantCount'] = 1;
					$accommodationDetails['rooms'] = $this->createRooms($accommodationDetails);
					$row['accommodationDetails'] = json_encode($accommodationDetails);
        			
        		}
        		
        		$row['accommodationDetailsList'] = $this->bookingDetailsForHotel($row['accountKey'], json_decode($row['accommodationDetails'], true), $row['currency'], 'object');
        		$guests = $row['guests'];
        		if (empty($guests) || is_null($guests)) {
        			
        			$guests = array();
        			
        		} else {
        			
        			$guests = json_decode($guests, true);
        			
        		}
        		$row['guests'] = $guests;
        		unset($row['ipAddress']);
        		
        		return array("status" => "success", "details" => $row);
        		
        	} else {
        		
				set_transient($cancel_rate_key, $cancel_attempts + 1, 15 * MINUTE_IN_SECONDS);
        		return array("status" => "error", "details" => null);
        		
        	}
    		
    	}
    	
		public function verifyCancellation($bookingDetails, $user = 0) {
			
			$response = array("cancel" => false);
			$calendarAccount = $this->getCalendarAccount(intval($bookingDetails['accountKey']));
			if (intval($calendarAccount['cancellationOfBooking']) == 1) {
				
				$unixTime = date('U');
				$current_cancellation_limit_time = intval($calendarAccount['allowCancellationVisitor']);
				$cancellation_limit_time = apply_filters( 'booking_package_override_cancellation_limit_time', $current_cancellation_limit_time, intval($calendarAccount['key']) );
				if ( !is_numeric($cancellation_limit_time) || $cancellation_limit_time <= 0 ) {
					
					$cancellation_limit_time = $current_cancellation_limit_time;
					
				} else {
					
					$cancellation_limit_time = intval($cancellation_limit_time);
					
				}
				
				$unixTime = $unixTime + ($cancellation_limit_time * 60);
				
				if ($unixTime < intval($bookingDetails['scheduleUnixTime'])) {
					
					if ($calendarAccount['refuseCancellationOfBooking'] == 'not_refuse') {
						
						$response['cancel'] = true;
						
					} else if ($bookingDetails['status'] == $calendarAccount['refuseCancellationOfBooking']) {
						
						$response['cancel'] = true;
						
					}
					
				}
				
			}
			
			return $response;
			
		}
		
    	public function cancelBookingData($deleteKey, $token, $status) {
    		
    		global $wpdb;
    		$applicantCount = 1;
    		$response = array("status" => "error", "key" => intval($deleteKey), "token" => esc_html($token), "cancel" => 0, "myBookingDetails" => array());
    		$bookingDetailsOnVisitor = $this->getBookingDetailsOnVisitor($deleteKey, $token);
			if (empty($bookingDetailsOnVisitor) || !isset($bookingDetailsOnVisitor['details']) || empty($bookingDetailsOnVisitor['details'])) {
				
				return array('status' => 'error', 'message' => __('Booking details not found.', 'booking-package'));
				
			}
			
    		$response = apply_filters('booking_package_update_status', $status, $bookingDetailsOnVisitor['details']);
			if (empty($response) === false && isset($response['status']) && $response['status'] == 'error') {
				
				return array('status' => $response['status']);
				
			}
			$response = array("status" => "error", "key" => intval($deleteKey), "token" => esc_html($token), "cancel" => 0, "myBookingDetails" => array());
    		$myBookingDetails = $bookingDetailsOnVisitor['details'];
    		$_POST['accountKey'] = $myBookingDetails['accountKey'];
    		$verifyCancellation = $this->verifyCancellation($myBookingDetails, 0);
    		if ($verifyCancellation['cancel'] === true) {
	    			
	    			$updateResult = $this->updateStatus($deleteKey, $token, $status, false);
	    			if (is_array($updateResult) && isset($updateResult['status']) && $updateResult['status'] === 'error') {
	    				
	    				return $updateResult;
	    				
	    			}
	    			$response['status'] = 'success';
	    			$_POST['sendEmail'] = 0;
	    			
	    		}
			
			unset($myBookingDetails['iCalUIDforGoogleCalendar']);
			unset($myBookingDetails['iCalIDforGoogleCalendar']);
			unset($myBookingDetails['resultOfGoogleCalendar']);
			unset($myBookingDetails['resultModeOfGoogleCalendar']);
			unset($myBookingDetails['payToken']);
			$myBookingDetails['praivateData'] = array();
    		
    		$response['myBookingDetails'] = $myBookingDetails;
    		#$response['accommodationDetails'] = $accommodationDetails;
    		$response['cancel'] = $verifyCancellation['cancel'];
    		
    		return $response;
    		
    	}
		
		public function deleteBookingData($deleteKey = false, $accountKey = 1, $sendGC = true, $deleteVisitorDetails = true, $sendEmail = 1, $forceRelease = false){
			
			global $wpdb;
			$accountCalendarKey = $accountKey;
			$refound = null;
			$options = array();
			$responseGuests = array();
			$calendarAccount = $this->getCalendarAccount($accountKey);
			if (intval($calendarAccount['schedulesSharing']) == 1) {
				
				$accountCalendarKey = intval($calendarAccount['targetSchedules']);
				
			}
			
			$paymentMethod = explode(",", $calendarAccount['paymentMethod']);
			if ($deleteKey !== false) {
				
				$unixTimeStart = 0;
				$accommodationDetails = array();
				$table_name = $wpdb->prefix . "booking_package_booked_customers";
				$sql = "SELECT * FROM `" . $table_name . "` WHERE `key` = %d;";
				$sql = $wpdb->prepare("SELECT * FROM `".$table_name."` WHERE `key` = %d;", array(intval($deleteKey)));
				$row = $wpdb->get_row($sql, ARRAY_A);
				if (is_null($row) === false) {
					
					$coupon = null;
					if (isset($row['coupon']) && !empty($row['coupon'])) {
						
						$coupon = json_decode($row['coupon'], true);
						
					}
					
					$status = $row['status'];
					$unixTimeStart = $row['scheduleUnixTime'];
					$accountKey = $row['accountKey'];
					$table_name = $wpdb->prefix . "booking_package_schedules";
					$sql = null;
					$month = date('m', $row['scheduleUnixTime']);
					$year = date('Y', $row['scheduleUnixTime']);
					$scheduleKey = $row['scheduleKey'];
					$applicantCount = $row['applicantCount'];
					$payId = $row['payId'];
					$payToken = $row['payToken'];
					$options = json_decode($row['options'], true);
					$preparation = json_decode($row['preparation'], true);
					$responseGuests = $this->jsonDecodeForGuests($row['guests']);
					$selectedOptionsObject = $this->getSelectedOptions($calendarAccount, $row['options'], $responseGuests['guests']);
					$servicesDetails = $this->getSelectedServices($calendarAccount, json_decode($row['options'], true), $responseGuests['guests'], "options", $coupon, $applicantCount, false);
					$services = $servicesDetails['object'];
					
					if (empty($responseGuests) === true) {
						
						$responseGuests = array();
						
					}
					
					$setting = new booking_package_setting($this->prefix, $this->pluginName);
					if (isset($_POST['refound']) && intval($_POST['refound']) == 1 && is_user_logged_in() && $setting->verifyPermissionRules('deleteBookingData') === true) {
						
						$normalizedPayId = strtolower(trim((string) $payId));
						$trimmedPayToken = trim((string) $payToken);
						$refundablePayIds = array('stripe', 'stripe_konbini', 'stripe_paypay', 'paypal');
						if (in_array($normalizedPayId, $refundablePayIds, true) && $trimmedPayToken !== '') {
							
							$payment_live = 0;
							$stripe_public_key = null;
							$stripe_secret_key = null;
							if ($normalizedPayId === 'stripe' || $normalizedPayId === 'stripe_konbini' || $normalizedPayId === 'stripe_paypay') {
								
								$stripe_secret_key = get_option($this->prefix . "stripe_secret_key", null);
								if (empty($stripe_secret_key)) {
									
									return array('status' => 'error', 'message' => __('Payment API credentials are not configured for refund.', 'booking-package'));
									
								}
								
							} else if ($normalizedPayId === 'paypal') {
								
								$payment_live = get_option($this->prefix . "paypal_live", "0");
								$stripe_public_key = get_option($this->prefix . "paypal_client_id", null);
								$stripe_secret_key = get_option($this->prefix . "paypal_secret_key", null);
								if (empty($stripe_public_key) || empty($stripe_secret_key)) {
									
									return array('status' => 'error', 'message' => __('Payment API credentials are not configured for refund.', 'booking-package'));
									
								}
								
							}
							
							$creditCard = new booking_package_CreditCard($this->pluginName, $this->prefix);
							$refound = $creditCard->cancel($normalizedPayId, $stripe_public_key, $stripe_secret_key, $payment_live, $trimmedPayToken);
							if ((isset($refound['status']) && $refound['status'] === 'error') || isset($refound['error'])) {
								
								if (!isset($refound['status'])) {
									
									$refound['status'] = 'error';
									
								}
								if (!isset($refound['message']) && isset($refound['error'])) {
									
									$refound['message'] = $refound['error'];
									
								}
								return $refound;
								
							}
							
						}
						
					}
					
					if ($status != 'canceled' || $forceRelease === true) {
						
						if ($calendarAccount['type'] == 'hotel') {
							
							$accommodationDetails = json_decode($row['accommodationDetails'], true);
							$endKey = end($accommodationDetails['scheduleList']);
							$unixTimeStart = $row['scheduleUnixTime'];
							$unixTimeEnd = $accommodationDetails['lastUnixTime'];
							$timestampForUnixTime = $row['reserveTime'];
							$sql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` < %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
							$valueArray = array(intval($accountCalendarKey), intval($unixTimeStart), intval($unixTimeEnd));
							#$sql = $wpdb->prepare($account_sql, $valueArray);
							
						} else {
							
							$decodedTaxes = json_decode($row['taxes'], true);
							$accommodationDetails['taxes'] = is_array($decodedTaxes) ? $decodedTaxes : array();
							$startTime = $row['scheduleUnixTime'];
							$unixTimeStart = $row['scheduleUnixTime'];
							$timestampForUnixTime = $row['reserveTime'];
							
							$hasMultipleServices = 0;
							#$responseGuests = json_decode($row['guests'], true);
							$responseGuests = $this->jsonDecodeForGuests($row['guests']);
							$servicesDetails = $this->getSelectedServices($calendarAccount, json_decode($row['options'], true), $responseGuests['guests'], "options", $coupon, $applicantCount, false);
							$services = $servicesDetails['object'];
							if (is_array($services)) {
								
								foreach ((array) $services as $service) {
									
									if (isset($service['service']) && intval($service['service']) == 1) {
										
										$hasMultipleServices = 1;
										break;
										
									}
									
								}
								
							}
							
							if ($hasMultipleServices == 1) {
								
								$unixTimeEnd = $row['scheduleUnixTime'] + ($servicesDetails['time'] * 60) + ($row['maintenanceTime'] * 60);
								#return array("status" => "error", "servicesDetails" => $servicesDetails, "unixTimeEnd" => $unixTimeEnd);
								
							} else {
								
								$unixTimeEnd = $row['scheduleUnixTime'] + ($row['courseTime'] * 60) + ($row['maintenanceTime'] * 60) + ($selectedOptionsObject['time'] * 60);
								
							}
							
							$valueArray = array();
							if ($hasMultipleServices == 1) {
								
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'before') {
									
									$unixTimeStart -= $preparation['time'] * 60;
									
								}
								
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'after') {
									
									$unixTimeEnd += $preparation['time'] * 60;
									
								}
								$sql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` < %d) AND `status` = 'open' ORDER BY `unixTime` ASC;";
								$valueArray = array(intval($accountCalendarKey), intval($unixTimeStart), intval($unixTimeEnd));
								
							} else {
								
								if (isset($preparation['time']) && intval(isset($preparation['time'])) > 0) {
									
									if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'before') {
										
										$unixTimeStart = $startTime - ($preparation['time'] * 60);
										
									}
									
									if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'after') {
										
										$unixTimeEnd = $startTime + ($preparation['time'] * 60);
										/**
										if (array_key_exists('v', $preparation) === true && $preparation['v'] === 1) {
											
											$unixTimeEnd = ( $startTime + ($preparation['time'] * 60) ) - 1;
											
										}
										**/
										
									}
									$sql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` <= %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
									$valueArray = array(intval($accountCalendarKey), intval($unixTimeStart), intval($unixTimeEnd));
									
								} else {
									
									$sql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `key` = %d AND `status` = 'open';";
									$valueArray = array(intval($accountCalendarKey), intval($row['scheduleKey']));
									
								}
								
							}
							
						}
						
						$souce = array(
							array("mode" => "reduce", "sql" => $sql, "values" => $valueArray), 
						);
						$updateSchedule = $this->updateRemainderSeart($souce, $applicantCount);
						if (isset($updateSchedule['status']) && $updateSchedule['status'] == 'error') {
							
							$updateSchedule['sql'] = $souce;
							return $updateSchedule;
							
						}
						
						$this->updateBookingCount('remove', $scheduleKey, intval($applicantCount));
						
            		}
					
					if (intval($sendEmail) == 1) {
						
						$email = $this->createEmailMessage($accountKey, 'booking_deleted_notification', intval($deleteKey));
						
					}
					
					if ($deleteVisitorDetails === true) {
						
						$table_name = $wpdb->prefix . "booking_package_booked_customers";
						$deleted = $wpdb->delete($table_name, array('key' => intval($deleteKey)), array('%d'));
						if ($deleted === false) {
							
							error_log(sprintf('[Booking Package] Database error: Failed to delete booking record in table %s (booking_key=%d). DB error: %s', $table_name, intval($deleteKey), $wpdb->last_error));
							return array('status' => 'error', 'message' => __('Failed to delete booking record.', 'booking-package'));
							
						}
						
					}
					
					$ressponse = $this->getReservationData($month, 1, $year);
					$ressponse['status'] = "success";
					$ressponse['refound'] = $refound;
					$ressponse['selectedOptions'] = $selectedOptionsObject;
					$ressponse['sql'] = $sql;
					
					do_action('booking_package_deleted_customer', array('id' => intval($deleteKey)));
					
					return $ressponse;
					
				} else {
					
					return array('error' => 'ERROR3', 'status' => 'error');
					
				}
				
			}
			
		}
		
		public function updateBooking($administrator) {
			
			$accountKey = 1;
			$accountCalendarKey = 1;
			if (isset($_POST['accountKey'])) {
				
				$accountKey = $_POST['accountKey'];
				$accountCalendarKey = $_POST['accountKey'];
				
			}
			
			global $wpdb;
			$calendarAccount = $this->getCalendarAccount($accountKey);
			if (intval($calendarAccount['schedulesSharing']) == 1) {
				
				$accountCalendarKey = intval($calendarAccount['targetSchedules']);
				
			}
			
			$selectedServices = array();
			$accommodationDetails = null;
			$oldScheduleKey = null;
			$newScheduleKey = null;
			$bookingID = intval($_POST['updateKey']);
			$response_user = array();
			$selectedOptions = array();
			$resultArray = array();
			$unixTimeStart = 0;
			$unixTimeEnd = 0;
			$maintenanceTime = 0;
			$bookingYMD = null;
			$taxes = array();
			$souce = null;
			$servicesDetails1 = null;
			$servicesDetails2 = null;
			$deleteValueArray = array();
			$updateValueArray = array();
			$updateSchedule = array();
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$sql = $wpdb->prepare("SELECT * FROM `" . $table_name . "` WHERE `key` = %d;", array(intval($_POST['updateKey'])));
			$row = $wpdb->get_row($sql, ARRAY_A);
            if (is_null($row) === false) {
				
				$user_id = null;
				if (is_null($row['user_id']) === false) {
					
					$response_user = $this->get_user_id($administrator, $row['user_id']);
					$user_id = $response_user['user_id'];
					
				}
				
				$coupon = null;
				if (isset($row['coupon']) && !empty($row['coupon'])) {
					
					$coupon = json_decode($row['coupon'], true);
					
				}
				
				$bookingYMD = date('Y', $row['scheduleUnixTime']) . date('m', $row['scheduleUnixTime']) . date('d', $row['scheduleUnixTime']);
				$userValues = $this->getUserValues($accountKey, 'update', $administrator, $row['praivateData'],  $user_id);
				if (isset($userValues['status']) && $userValues['status'] == 'error') {
					
					return $userValues;
					
				}
				$form = $userValues['form'];
				$emails = $userValues['emails'];
				
				if ($calendarAccount['type'] != 'hotel') {
					
					$row = $this->updateVistorService($row);
					
				}
				
				$status = $row['status'];
				$applicantCount = $row['applicantCount'];
				$preparation = json_decode($row['preparation'], true);
				$decodedTaxes = json_decode($row['taxes'], true);
				$taxes = is_array($decodedTaxes) ? $decodedTaxes : array();
				$iCalIDforGoogleCalendar = $row['iCalIDforGoogleCalendar'];
				$startTime = $row['scheduleUnixTime'];
				$unixTimeStart = $row['scheduleUnixTime'];
				
				#$responseGuests = json_decode($row['guests'], true);
				$responseGuests = $this->jsonDecodeForGuests($row['guests']);
				$servicesDetails = $this->getSelectedServices($calendarAccount, json_decode($row['options'], true), $responseGuests['guests'], "options", $coupon, $applicantCount, false);
				$services = $servicesDetails['object'];
				$unixTimeEnd = $row['scheduleUnixTime'] + ($servicesDetails['time'] * 60) + ($row['maintenanceTime'] * 60);
				
				if ($calendarAccount['type'] == 'hotel') {
					
					$accountCalendarKey = $calendarAccount['key'];
					if (intval($calendarAccount['schedulesSharing']) == 1) {
						
						$accountCalendarKey = intval($calendarAccount['targetSchedules']);
						
					}
					
					if (isset($_POST['update_booking_date']) && $_POST['update_booking_date'] !== '' && $_POST['update_booking_date'] !== 'null' && intval($_POST['update_booking_date']) !== intval($row['scheduleKey'])) {
						
						return array( 'status'  => 'error', 'message' => __('Changing booking dates is not supported for accommodation bookings.', 'booking-package'), );
						
					}
					
					$existingAccommodation = json_decode($row['accommodationDetails'], true);
					$postedJson = isset($_POST['json']) ? json_decode(stripslashes($_POST['json']), true) : null;
					if (is_array($existingAccommodation) && is_array($postedJson)) {
						
						if (isset($postedJson['list']) && is_array($postedJson['list']) && !empty($postedJson['list'])) {
							
							$existingKeys = isset($existingAccommodation['scheduleList']) ? array_map('intval', (array) $existingAccommodation['scheduleList']) : array();
							$postedKeys = array();
							foreach ($postedJson['list'] as $item) {
								
								if (is_array($item) && isset($item['key'])) {
									
									$postedKeys[] = intval($item['key']);
									
								}
								
							}
							
							sort($existingKeys);
							sort($postedKeys);
							if (!empty($postedKeys) && $postedKeys !== $existingKeys) {
								
								return array( 'status'  => 'error', 'message' => __('Changing booking dates is not supported for accommodation bookings.', 'booking-package'), );
								
							}
						}
						
						$existingCheckInKey = isset($existingAccommodation['checkInSchedule']['key']) ? intval($existingAccommodation['checkInSchedule']['key']) : 0;
						$existingCheckOutKey = isset($existingAccommodation['checkOutSchedule']['key']) ? intval($existingAccommodation['checkOutSchedule']['key']) : 0;
						if ( (isset($postedJson['checkInKey']) && $existingCheckInKey > 0 && intval($postedJson['checkInKey']) !== $existingCheckInKey) || (isset($postedJson['checkOutKey']) && $existingCheckOutKey > 0 && intval($postedJson['checkOutKey']) !== $existingCheckOutKey) ) {
							
							return array( 'status'  => 'error', 'message' => __('Changing booking dates is not supported for accommodation bookings.', 'booking-package'), );
							
						}
						
						if (isset($postedJson['applicantCount']) && intval($postedJson['applicantCount']) !== intval($row['applicantCount'])) {
							
							return array( 'status'  => 'error', 'message' => __('Changing the number of rooms is not supported when editing a booking.', 'booking-package'), );
							
						}
						
					}
					
					$accommodationDetails = $this->createAccommodationDetails($calendarAccount['key'], $accountCalendarKey, $_POST['json'], $unixTimeStart, $applicantCount, 'update', $existingAccommodation);
					if (isset($accommodationDetails['status']) === true && $accommodationDetails['status'] == "error") {
						
						return $accommodationDetails;
						
					} else {
						
						/**
						$account_sql = $accommodationDetails['sql'];
						$valueArray = $accommodationDetails['valueArray'];
						$unixTimeEnd = $accommodationDetails['sql_max_unixTime'];
						unset($accommodationDetails['sql']);
						unset($accommodationDetails['valueArray']);
						unset($accommodationDetails['sql_max_unixTime']);
						**/
						
						$unsetKeys = array('sql', 'valueArray', 'sql_max_unixTime');
						for ($i = 0; $i < count($unsetKeys); $i++) {
							
							if (array_key_exists($unsetKeys[$i], $accommodationDetails) === true) {
								
								unset($accommodationDetails[$unsetKeys[$i]]);
								
							}
							
						}
						
						$this->setAccommodationDetails($accommodationDetails);
						
					}
					
				}
				
				if (isset($_POST['update_booking_date']) || isset($_POST['update_booking_course'])) {
					
					$table_name = $wpdb->prefix . "booking_package_schedules";
					
					$scheduleKey = $row['scheduleKey'];
					$oldScheduleKey = $row['scheduleKey'];
					$scheduleUnixTime = $row['scheduleUnixTime'];
					$scheduleTitle = $row['scheduleTitle'];
					$scheduleCost = $row['scheduleCost'];
					$scheduleWeek = $row['scheduleWeek'];
					$bookingReminder = intval($row['bookingReminder']);
					
					$courseKey = $row['courseKey'];
					$courseName = $row['courseName'];
					$courseTime = $row['courseTime'];
					$courseCost = $row['courseCost'];
					#$responseGuests = json_decode($row['guests'], true);
					$responseGuests = $this->jsonDecodeForGuests($row['guests']);
					$servicesDetails1 = $this->getSelectedServices($calendarAccount, json_decode($row['options'], true), $responseGuests['guests'], "options", array(), $applicantCount, false);
					$services = $servicesDetails1['object'];
					$courseTime = $servicesDetails1['time'];
					$deleteSql = null;
					$deleteValueArray = array();
					$updateSql = null;
					$updateValueArray = array();
					
					if ($calendarAccount['type'] == 'hotel') {
						
						
						
					} else {
						
						$unixTimeStart = $scheduleUnixTime;
						$unixTimeEnd = intval($scheduleUnixTime + ($courseTime * 60) + ($row['maintenanceTime'] * 60));
						$servicesDetails1['unixTimeEnd'] = $unixTimeEnd;
						$deleteValueArray = array();
						if (count($services) > 0) {
							
							if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'before') {
								
								$unixTimeStart -= $preparation['time'] * 60;
								
							}
							
							if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'after') {
								
								$unixTimeEnd += $preparation['time'] * 60;
								
							}
							
							$deleteSql = "SELECT * FROM `" . $table_name . "` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` < %d) AND `status` = 'open' ORDER BY `unixTime` ASC;";
							$deleteValueArray = array(intval($accountCalendarKey), intval($unixTimeStart), intval($unixTimeEnd));
							
						} else {
							
							if (isset($preparation['time']) && intval(isset($preparation['time'])) > 0) {
								
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'before') {
									
									$unixTimeStart = $startTime - ($preparation['time'] * 60);
									
								}
								
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'after') {
									
									$unixTimeEnd = $startTime + ($preparation['time'] * 60);
									/**
									if (array_key_exists('v', $preparation) === true && $preparation['v'] === 1) {
										
										$unixTimeEnd = ( $startTime + ($preparation['time'] * 60) ) - 1;
										
									}
									**/
									
								}
								
								$deleteSql = "SELECT * FROM `" . $table_name . "` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` <= %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
								$deleteValueArray = array(intval($accountCalendarKey), intval($unixTimeStart), intval($unixTimeEnd));
								
							} else {
								
								$deleteSql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `key` = %d AND `status` = 'open';";
								$deleteValueArray = array(intval($accountCalendarKey), intval($scheduleKey));
								
							}
							
						}
						
						if (isset($_POST['update_booking_date'])) {
							
							$bookingReminder = 0;
							$table_name = $wpdb->prefix . "booking_package_schedules";
							$sql = $wpdb->prepare(
								"SELECT * FROM `".$table_name."` WHERE `key` = %d AND `status` = 'open';", 
								array(intval($_POST['update_booking_date']))
							);
							$rowSchedule = $wpdb->get_row($sql, ARRAY_A);
							if (is_null($rowSchedule)) {
								
								return array('status' => 'error', 'error' => '9016');
								
							} else {
								
								$scheduleKey = $rowSchedule['key'];
								$newScheduleKey = $rowSchedule['key'];
								$scheduleUnixTime = $rowSchedule['unixTime'];
								$scheduleTitle = $rowSchedule['title'];
								$scheduleCost = $rowSchedule['cost'];
								$scheduleWeek = $rowSchedule['weekKey'];
								
							}
							
						}
						
						$servicesDetails2 = $this->getSelectedServices($calendarAccount, $_POST['options'], $responseGuests['guests'], "options", array(), $applicantCount, false);
						$selectedServices = $servicesDetails2['object'];
						$courseTime = $servicesDetails2['time'];
						$totalCost = intval($servicesDetails2['cost']);
						if (intval($calendarAccount['courseBool']) === 1 && count($servicesDetails2['object']) === 0) {
							
							$selectedServices = $servicesDetails1['object'];
							$courseTime = $servicesDetails1['time'];
							$totalCost = intval($servicesDetails1['cost']);
						}
						
						$totalCost += $this->getSelectedGuestTotalAmount($calendarAccount, $responseGuests['guests'], true);
						$totalCost = $this->getDiscountCostByCoupon($coupon, $totalCost);
						$reflectAdditional = (isset($responseGuests['reflectAdditional']) && intval($responseGuests['reflectAdditional']) > 0) ? intval($responseGuests['reflectAdditional']) : 1;
						$taxes = $this->createTaxesDetails($accountKey, 'day', $totalCost, $bookingYMD, $reflectAdditional, null);
						for ($i = 0; $i < count($taxes); $i++) {
							
							$tax = $taxes[$i];
							if ($tax['type'] == 'tax' && $tax['tax'] == 'tax_exclusive') {
								
								$totalCost += $tax['taxValue'];
								
							} else if ($tax['type'] == 'surcharge') {
								
								$totalCost += $tax['taxValue'] * $reflectAdditional;
								
							}
							
						}
						
						
						foreach ((array) $selectedServices as $service) {
							
							$rowCourse = $this->serachCourse($accountKey, $scheduleKey, $service['key'], $servicesDetails2, $bookingYMD, false, $bookingID);
							if (isset($rowCourse['status']) && $rowCourse['status'] == 'error') {
								
								return array('status' => 'error', 'error' => '9020', 'servicesDetails2' => $servicesDetails2, 'rowCourse' => $rowCourse, 'accountKey' => $accountKey, 'message' => $rowCourse['message']);
								
							}
							
						}
						
						$preparation = array("time" => intval($calendarAccount["preparationTime"]), "position" => $calendarAccount["positionPreparationTime"], 'v' => 1);
						$startTime = $scheduleUnixTime;
						$unixTimeStart = $scheduleUnixTime;
						$unixTimeEnd = intval($scheduleUnixTime + ($courseTime * 60) + ($row['maintenanceTime'] * 60));
						$servicesDetails2['unixTimeEnd'] = $unixTimeEnd;
						
						#return array("status" => "error", "servicesDetails" => $servicesDetails2, "unixTimeEnd" => $unixTimeEnd);
						
						$updateValueArray = array();
						if (count($selectedServices) > 0) {
							
							if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'before') {
								
								$unixTimeStart -= $preparation['time'] * 60;
								
							}
							
							if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'after') {
								
								$unixTimeEnd += $preparation['time'] * 60;
								
							}
							
							$updateSql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` < %d) AND `status` = 'open' ORDER BY `unixTime` ASC;";
							$updateValueArray = array(intval($accountCalendarKey), intval($unixTimeStart), intval($unixTimeEnd));
							
						} else {
							
							if (isset($preparation['time']) && intval(isset($preparation['time'])) > 0) {
								
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'before') {
									
									$unixTimeStart = $startTime - ($preparation['time'] * 60);
									
								}
								
								if (isset($preparation['position']) && $preparation['position'] == 'before_after' || $preparation['position'] == 'after') {
									
									$unixTimeEnd = $startTime + ($preparation['time'] * 60);
									/**
									if (array_key_exists('v', $preparation) === true && $preparation['v'] === 1) {
										
										$unixTimeEnd = ( $startTime + ($preparation['time'] * 60) ) - 1;
										
									}
									**/
									
								}
								
								$updateSql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` <= %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
								$updateValueArray = array(intval($accountCalendarKey), intval($unixTimeStart), intval($unixTimeEnd));
								
							} else {
								
								$updateSql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `key` = %d AND `status` = 'open';";
								$updateValueArray = array(intval($accountCalendarKey), intval($scheduleKey));
								
							}
							
						}
						
					}
					
					if ($status === 'canceled') {
						
						return array('status' => 'error', 'message' => __('Cannot change the date or time of a canceled booking.', 'booking-package'));
						
					}
					
					$souce = array(
						array("mode" => "reduce", "sql" => $deleteSql, "values" => $deleteValueArray), 
						array("mode" => "increase", "sql" => $updateSql, "values" => $updateValueArray), 
					);
					
					$updateSchedule = $this->updateRemainderSeart($souce, $applicantCount);
					if (isset($updateSchedule['status']) && $updateSchedule['status'] == 'error') {
						
						return $updateSchedule;
						
					}
					
					$bookingCountMoved = false;
					if (is_null($oldScheduleKey) === false && is_null($newScheduleKey) === false) {
						
						if ($this->updateBookingCount('add', intval($newScheduleKey), intval($applicantCount)) !== true) {
							
							$rollbackSouce = array(
								array("mode" => "reduce", "sql" => $updateSql, "values" => $updateValueArray),
								array("mode" => "increase", "sql" => $deleteSql, "values" => $deleteValueArray),
							);
							$this->updateRemainderSeart($rollbackSouce, $applicantCount);
							return array('status' => 'error', 'message' => __('Failed to update booking data.', 'booking-package'));
							
						}
						
						if ($this->updateBookingCount('remove', intval($oldScheduleKey), intval($applicantCount)) !== true) {
							
							$this->updateBookingCount('remove', intval($newScheduleKey), intval($applicantCount));
							$rollbackSouce = array(
								array("mode" => "reduce", "sql" => $updateSql, "values" => $updateValueArray),
								array("mode" => "increase", "sql" => $deleteSql, "values" => $deleteValueArray),
							);
							$this->updateRemainderSeart($rollbackSouce, $applicantCount);
							return array('status' => 'error', 'message' => __('Failed to update booking data.', 'booking-package'));
							
						}
						$bookingCountMoved = true;
						
					}
					
					$table_name = $wpdb->prefix . "booking_package_booked_customers";
					$bool = $wpdb->update(
						$table_name,
						array(
							'scheduleKey'		=> intval($scheduleKey), 
							'scheduleUnixTime'	=> intval($scheduleUnixTime),
							'scheduleTitle'		=> sanitize_text_field($scheduleTitle), 
							'scheduleCost'		=> intval($scheduleCost), 
							'scheduleWeek'		=> intval($scheduleWeek),
							'courseKey'			=> sanitize_text_field(""), 
							'courseName'		=> sanitize_text_field(""),
							'courseTime'		=> intval(""),
							'courseCost'		=> intval(""),
							'options'			=> sanitize_text_field( json_encode($selectedServices) ),
							'preparation'		=> sanitize_text_field( json_encode($preparation) ),
							'emails'			=> sanitize_text_field( json_encode($emails) ),
							'taxes'				=> sanitize_text_field( json_encode($taxes) ),
							'bookingReminder'	=> intval($bookingReminder),
						),
						array('key' => intval($_POST['updateKey'])),
						array(
							'%d', '%d', '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%s', 
							'%s', '%s', '%s', '%d', 
						),
						array('%d')
					);
					
					if ($bool === false) {
						
						error_log('[Booking Package] updateBooking failed: ' . $wpdb->last_error);
						if ($bookingCountMoved === true) {
							
							$this->updateBookingCount('remove', intval($newScheduleKey), intval($applicantCount));
							$this->updateBookingCount('add', intval($oldScheduleKey), intval($applicantCount));
							
						}
						$rollbackSouce = array(
							array("mode" => "reduce", "sql" => $updateSql, "values" => $updateValueArray),
							array("mode" => "increase", "sql" => $deleteSql, "values" => $deleteValueArray),
						);
						$this->updateRemainderSeart($rollbackSouce, $applicantCount);
						return array('status' => 'error', 'message' => __('Failed to update booking data.', 'booking-package'));
						
					}
					
					
				}
				
				
				$checkIn = 0;
				$checkOut = 0;
				$accommodationDetails = $this->getAccommodationDetails();
				if(!is_null($accommodationDetails)){
					
					$checkIn = $accommodationDetails['checkIn'];
					$checkOut = $accommodationDetails['checkOut'];
					$taxes = $accommodationDetails['taxes'];
					
				}
				
				try {
					
					$table_name = $wpdb->prefix . "booking_package_booked_customers";
					$wpdb->query("START TRANSACTION");
					$wpdb->query("LOCK TABLES `" . $wpdb->prefix . "booking_package_booked_customers" . "` WRITE");
					
					$bool = $wpdb->update(
						$table_name,
						array(
							'praivateData' => sanitize_text_field( json_encode($form) ), 
							'accommodationDetails' => sanitize_text_field( json_encode($accommodationDetails) ), 
							'taxes' => sanitize_text_field( json_encode($taxes) ),
							'checkIn' => intval($checkIn), 
							'checkOut' => intval($checkOut)
						),
						array('key' => intval($_POST['updateKey'])),
						array('%s', '%s', '%s', '%d', '%d'),
						array('%d')
					);
					
					$wpdb->query('COMMIT');
					$wpdb->query('UNLOCK TABLES');
					
				} catch (Exception $e) {
					
					$wpdb->query('ROLLBACK');
					$wpdb->query('UNLOCK TABLES');
					$error = json_decode($e->getMessage(), true);
					return $error;
					
				}
				/** finally {
					
					$wpdb->query('UNLOCK TABLES');
					
				}
				**/
				
            }
            
            $sendEmail = 0;
            if (isset($_POST['sendEmail']) === true) {
            	
            	$sendEmail = intval($_POST['sendEmail']);
            	
            }
            
            if ($sendEmail === 1) {
				
				$email = $this->createEmailMessage($accountKey, 'booking_updated_notification', intval($_POST['updateKey']));
				
			}
			
			$ressponse = $this->getReservationData(intval($_POST['month']), 1, intval($_POST['year']));
			$ressponse['status'] = "success";
			$ressponse['souce'] = $souce;
			$ressponse['accommodationDetails'] = $accommodationDetails;
			$ressponse['servicesDetails1'] = $servicesDetails1;
			$ressponse['servicesDetails2'] = $servicesDetails2;
			$ressponse['deleteValueArray'] = $deleteValueArray;
			$ressponse['updateValueArray'] = $updateValueArray;
			$ressponse['resultArray'] = $resultArray;
			$ressponse['updateSchedule'] = $updateSchedule;
			$ressponse['response_user'] = $response_user;
			return $ressponse;
			
		}
		
		public function updateStatus($bookedKey, $bookedToken, $status = 'pending', $administrator = false){
			
			global $wpdb;
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$sendEmail = $_POST['sendEmail'];
			$status = strtolower($status);
			$bookingDetailsOnVisitor = $this->getBookingDetailsOnVisitor($bookedKey, $bookedToken);
			
			$response = apply_filters('booking_package_update_status', $status, $bookingDetailsOnVisitor['details']);
			if (empty($response) === false && isset($response['status']) && $response['status'] == 'error') {
				
				return array('status' => $response['status']);
				
			}
			
			if ($bookingDetailsOnVisitor['status'] == 'error') {
				
				return $bookingDetailsOnVisitor;
				
			}
			
    		$myBookingDetails = $bookingDetailsOnVisitor['details'];
			$previousStatus = isset($myBookingDetails['status']) ? strtolower($myBookingDetails['status']) : '';
			if ($previousStatus === 'canceled') {
				
				if ($status === 'canceled') {
					
					return array('status' => 'error', 'message' => __('This booking has already been canceled.', 'booking-package'));
					
				}
				return array('status' => 'error', 'message' => __('Cannot change the status of a canceled booking.', 'booking-package'));
				
			}
			
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$row = null;
			$updatedRows = $wpdb->update(
				$table_name,
				array('status' => sanitize_text_field($status)),
				array('key' => intval($bookedKey), 'status' => $previousStatus),
				array('%s'),
				array('%d', '%s')
			);
			
			if ($updatedRows === false) {
				
				error_log(sprintf('[Booking Package] Database error: Failed to update booking status in table %s (booking_key=%d, status=%s). DB error: %s', $table_name, intval($bookedKey), sanitize_text_field($status), $wpdb->last_error));
				return array('status' => 'error', 'message' => __('Failed to update booking status.', 'booking-package'));
				
			}
			
			if ($updatedRows === 0) {
				
				$row = $this->getCustomer($bookedKey, null);
				$currentStatus = (is_array($row) && isset($row['status'])) ? strtolower($row['status']) : null;
				if ($status === 'canceled') {
					
					if ($currentStatus === 'canceled') {
						
						return array('status' => 'error', 'message' => __('This booking has already been canceled.', 'booking-package'));
						
					}
					return array('status' => 'error', 'message' => __('Failed to update booking status.', 'booking-package'));
					
				}
				
				if ($currentStatus !== $status) {
					
					return array('status' => 'error', 'message' => __('Failed to update booking status.', 'booking-package'));
					
				}
				
				$sendEmail = 0;
				
			}
			
			$refundResult = null;
			if ($status === 'canceled') {
				
				$_POST['sendEmail'] = 0;
				$deleteResult = $this->deleteBookingData($bookedKey, $myBookingDetails['accountKey'], false, false, 0, true);
				if (is_array($deleteResult) && isset($deleteResult['status']) && $deleteResult['status'] === 'error') {
					
					$restored = $wpdb->update(
						$table_name,
						array('status' => sanitize_text_field($previousStatus)),
						array('key' => intval($bookedKey), 'status' => 'canceled'),
						array('%s'),
						array('%d', '%s')
					);
					
					if ($restored !== 1) {
						
						error_log(sprintf('[Booking Package] Database error: Failed to restore booking status in table %s (booking_key=%d, previous_status=%s, affected=%s). DB error: %s', $table_name, intval($bookedKey), $previousStatus, var_export($restored, true), $wpdb->last_error));
						return array('status' => 'error', 'message' => __('Failed to update booking status.', 'booking-package'));
						
					}
					return $deleteResult;
					
				}
				if (is_array($deleteResult) && array_key_exists('refound', $deleteResult)) {
					$refundResult = $deleteResult['refound'];
				}
				
			}
			
			$options = array();
			$responseGuests = array();
			$accountKey = intval($myBookingDetails['accountKey']);
			$services = array();
			if (is_null($row) === true) {
				
				$row = $this->getCustomer($bookedKey, null);
				
			}
			
            if (is_null($row) === false) {
            	
            	$applicantCount = $row['applicantCount'];
            	$accountKey = $row['accountKey'];
            	$calendarAccount = $this->getCalendarAccount($accountKey);
            	
            	$coupon = null;
				if (isset($row['coupon']) && !empty($row['coupon'])) {
					
					$coupon = json_decode($row['coupon'], true);
					
				}
            	
				$options = json_decode($row['options'], true);
				$responseGuests = $this->jsonDecodeForGuests($row['guests']);
				$servicesDetails = $this->getSelectedServices($calendarAccount, json_decode($row['options'], true), $responseGuests['guests'], "options", $coupon, $applicantCount, false);
				$services = $servicesDetails['object'];
				
				if (empty($responseGuests) === true) {
					
					$responseGuests = array();
					
				}
				
            }
            
            $email_id = null;
            if ($status == "pending") {
            	
            	$email_id = 'booking_pending_notification';
            	
            } else if ($status == "approved") {
            	
            	$email_id = 'booking_approved_notification';
            	
            } else if ($status == "canceled") {
            	
            	$email_id = 'booking_cancellation_notification';
            	
            }
			
			if (intval($sendEmail) == 1) {
				
				$email = $this->createEmailMessage($accountKey, $email_id, intval($bookedKey));
				
			}
			
			$ressponse = array();
			if ($administrator === true && $setting->verifyPermissionRules('updateStatus') === true && isset($_POST['reload']) && intval($_POST['reload']) == 1) {
				
				$ressponse = $this->getReservationData(intval($_POST['month']), 1, intval($_POST['year']));
				
			}
			
			$ressponse['status'] = "success";
			$ressponse['services'] = $services;
			$ressponse['status'] = $status;
			$ressponse['sendEmail'] = $sendEmail;
			if ($refundResult !== null) {
				$ressponse['refound'] = $refundResult;
			}
			
			if ($updatedRows === 1) {
				
				do_action('booking_package_changed_status', array('id' => intval($bookedKey), 'status' => $status));
				
			}
			
			return $ressponse;
			
		}
    	
    	public function changeBookingTime($mode, $updateKey, $updateScheduleKey, $status, $applicantCount, $newTimeStart, $newTimeEnd, $oldTimeStart, $oldTimeEnd, $accommodationDetails, $accountKey = 1){
    		
    		#var_dump($mode);
    		global $wpdb;
    		$accountCalendarKey = $accountKey;
    		$calendarAccount = $this->getCalendarAccount($accountKey);
    		if (intval($calendarAccount['schedulesSharing']) == 1) {
    			
    			$accountCalendarKey = intval($calendarAccount['targetSchedules']);
    			
    		}
    		$checkIn = 0;
    		$checkOut = 0;
    		$changeBool = true;
    		$scheduleDetail = null;
    		$table_name = $wpdb->prefix . "booking_package_schedules";
    		$updateSql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` < %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
			$updateValue = array(intval($accountCalendarKey), intval($newTimeStart), intval($newTimeEnd));
			if($newTimeStart == $newTimeEnd){
				
				$updateSql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `unixTime` = %d AND `status` = 'open';";
				$updateValue = array(intval($accountCalendarKey), intval($newTimeStart));
				
			}
			
			if(isset($accommodationDetails['sql']) && isset($accommodationDetails['valueArray'])){
				
				$updateSql = $accommodationDetails['sql'];
				$updateValue = $accommodationDetails['valueArray'];
				
			}
			
    		$sql = $wpdb->prepare($updateSql, $updateValue);
    		#var_dump($sql);
			$rows = $wpdb->get_results($sql, ARRAY_A);
			
			if (count($rows) == 0 || $rows[0]['unixTime'] != $newTimeStart) {
				
				return array('status' => 'error', 'event' => 'return', 'message' => 'There is no booking schedule.');
				
			}
			
			
			foreach ((array) $rows as $row) {
				
				if (!is_null($oldTimeStart) && !is_null($oldTimeEnd)) {
					
					if ($oldTimeStart != $oldTimeEnd) {
						
						if($oldTimeStart <= $row['unixTime'] && $oldTimeEnd > $row['unixTime']){
							
							$row['remainder'] += $applicantCount;
							
						}
						
					} else {
						
						if ($oldTimeStart == $row['unixTime']) {
							
							$row['remainder'] += $applicantCount;
							
						}
						
					}
					
				}
				
				$row['remainder'] -= $applicantCount;
				#print "key = ".$row['key']." unixTime = ".$row['unixTime']." time = ".$row['hour'].":".$row['min']." capacity = ".$row['capacity']." remainder = ".$row['remainder']."<br>";
				if($row['remainder'] < 0 || $row['stop'] == 'true'){
					
					$changeBool = false;
					return array('status' => 'error', 'event' => 'return', 'message' => 'The remaining slots in the schedules have an issue.', 'rows' => $rows);
					break;
					
				}else{
					
					if(is_null($scheduleDetail)){
						
						$scheduleDetail = $row;
						
					}
					
				}
				
			}
			
			
			
			if($changeBool === true){
				
				$newCourseTime = ($newTimeEnd - $newTimeStart) / 60;
				$oldCourseTime = ($oldTimeEnd - $oldTimeStart) / 60;
				#print "courseTime = ".$newCourseTime."<br>";
				#var_dump($scheduleDetail);
				
				if ($mode == 'update') {
					
					$checkIn = 0;
					$checkOut = 0;
					$deleteSql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` < %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
					$deleteValue = array(intval($accountCalendarKey), intval($oldTimeStart), intval($oldTimeEnd));
					if ($oldTimeStart == $oldTimeEnd) {
						
						$deleteSql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND `key` = %d AND `status` = 'open';";
						$deleteValue = array(intval($accountCalendarKey), intval($updateScheduleKey));
						
					}
					
					if (isset($accommodationDetails['sql']) && isset($accommodationDetails['valueArray'])) {
						
						$checkIn = $accommodationDetails['checkIn'];
						$checkOut = $accommodationDetails['checkOut'];
						$deleteSql = "SELECT * FROM `".$table_name."` WHERE `accountKey` = %d AND (`unixTime` >= %d AND `unixTime` <= %d) AND `status` = 'open' ORDER BY `unixTime` ASC ;";
						$deleteValue = array(intval($accountCalendarKey), intval($oldTimeStart), intval($oldTimeEnd));
						unset($accommodationDetails['sql']);
						unset($accommodationDetails['valueArray']);
						
					}
					
					$souce = array(
            			array("mode" => "delete", "sql" => $deleteSql, "values" => $deleteValue), 
            			array("mode" => "increase", "sql" => $updateSql, "values" => $updateValue), 
            		);
					$this->updateRemainderSeart($souce, $applicantCount);
					
					$updateValue = array(
                            			'scheduleUnixTime' => intval($scheduleDetail['unixTime']), 
                            			'scheduleWeek' => intval($scheduleDetail['weekKey']), 
                            			'scheduleTitle' => $scheduleDetail['title'], 
                            			'scheduleCost' => intval($scheduleDetail['cost']), 
                            			'scheduleKey' => intval($scheduleDetail['key']),
                            			'checkIn' => intval($checkIn),
                            			'checkOut' => intval($checkOut),
                            			'accommodationDetails' => sanitize_text_field( json_encode($accommodationDetails) )
                            		);
					
					if ($newCourseTime != $oldCourseTime) {
						
						$updateValue['courseKey'] = "exception";
						$updateValue['courseName'] = $newCourseTime." min";
						$updateValue['courseTime'] = intval($newCourseTime);
						
					}
					
					$table_name = $wpdb->prefix . "booking_package_booked_customers";
					$bool = $wpdb->update(  
						$table_name,
						$updateValue,
						array('key' => intval($updateKey)),
						array('%d', '%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%d'),
						array('%d')
					);
					
				} else {
					
					return $changeBool;
					
				}
				
			}
			
		}
		
		public function updatePraivateData($id, $form){
			
			global $wpdb;
			$form = sanitize_text_field( json_encode($form) );
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$bool = $wpdb->update(
				$table_name,
				array(
					'praivateData' => $form
				),
				array('key' => intval($id)),
				array('%s'),
				array('%d')
			);
			
		}
		
		public function updateRemainderSeart($souce, $applicantCount = 1){
			#var_dump($souce);
			global $wpdb;
			$updateSchedule = array();
			$rollbackQueries = array();
			$updateList = array();
			$error = array();
			$mode = '';
			try {
				
				$wpdb->query("START TRANSACTION");
				$wpdb->query("LOCK TABLES `" . $wpdb->prefix . "booking_package_schedules" . "` WRITE");
				for ($i = 0; $i < count($souce); $i++) {
					
					$mode = $souce[$i]['mode'];
					$sql = $souce[$i]['sql'];
					$valueArray = $souce[$i]['values'];
					
					if ($mode == "increase") {
						
						$sql = $wpdb->prepare($sql, $valueArray);
						$rows = $wpdb->get_results($sql, ARRAY_A);
						$updateArray = array();
						foreach ((array) $rows as $row) {
							
							$waitingRemainder = 0;
							$remainder = intval($row['remainder']) - $applicantCount;
							if ($row['stop'] == 'false' && $remainder >= 0) {
								
								if (0 < $row['waitingRemainder']) {
									
									$waitingRemainder = $row['waitingRemainder'] - $applicantCount;
									
								}
								
								array_push($updateArray, array(
									'remainder' => intval($remainder),
									'waitingRemainder' => intval($waitingRemainder),
									'prevRemainder' => intval($row['remainder']),
									'prevWaitingRemainder' => intval($row['waitingRemainder']),
									'key' => intval($row['key'])
								));
								
							} else {
								
								$error = array('status' => 'error', 'error' => '9503', 'mode' => $mode, 'sql' => $sql, 'message' => __('The remaining slots in the schedules have an issue.', 'booking-package'));
								throw new Exception(json_encode($error));
								
							}
							
						}
						
						$table_name = $wpdb->prefix . "booking_package_schedules";
						for ($a = 0; $a < count($updateArray); $a++) {
							
							$data = $updateArray[$a];
							$updateSql = $wpdb->prepare(
								'UPDATE `' . $table_name . '` SET `remainder` = %d, `waitingRemainder` = %d WHERE `key` = %d AND `status` = %s;',
								array(intval($data['remainder']), intval($data['waitingRemainder']), intval($data['key']), 'open')
							);
							$bool = $wpdb->query($updateSql);
							if ($bool === false) {
								
								error_log(sprintf('[Booking Package] Database error: Failed to update remaining slots in table %s (mode=%s, schedule_key=%d). DB error: %s', $table_name, $mode, intval($data['key']), $wpdb->last_error));
								$error = array('status' => 'error', 'error' => '9504', 'mode' => $mode, 'sql' => $sql, 'message' => __('Failed to update remaining slots.', 'booking-package'));
								throw new Exception(json_encode($error));
								
							}
							array_push(
								$rollbackQueries,
								$wpdb->prepare(
									'UPDATE `' . $table_name . '` SET `remainder` = %d, `waitingRemainder` = %d WHERE `key` = %d AND `status` = %s;',
									array(intval($data['prevRemainder']), intval($data['prevWaitingRemainder']), intval($data['key']), 'open')
								)
							);
							array_push($updateSchedule, $bool);
							
						}
						
					} else {
						
						$table_name = $wpdb->prefix . "booking_package_schedules";
						$sql = $wpdb->prepare($sql, $valueArray);
						$rows = $wpdb->get_results($sql, ARRAY_A);
						$updateArray = array();
						foreach ((array) $rows as $row) {
							
							$remainder = intval($row['remainder']) + $applicantCount;
							if (intval($row['capacity']) < $remainder) {
								
								$error = array('status' => 'error', 'error' => '9503', 'mode' => $mode, 'sql' => $sql, 'message' => __('The remaining slots in the schedules have an issue.', 'booking-package'), "data" => $row);
								throw new Exception(json_encode($error));
								
							}
							
							array_push($updateArray, array(
								'remainder' => intval($remainder),
								'prevRemainder' => intval($row['remainder']),
								'key' => intval($row['key']),
								'label' => $row['hour'] . ":" . $row['min']
							));
							
						}
						
						for ($a = 0; $a < count($updateArray); $a++) {
							
							$data = $updateArray[$a];
							$updateSql = $wpdb->prepare(
								'UPDATE `' . $table_name . '` SET `remainder` = %d WHERE `key` = %d AND `status` = %s;',
								array(intval($data['remainder']), intval($data['key']), 'open')
							);
							$bool = $wpdb->query($updateSql);
							if ($bool === false) {
								
								error_log(sprintf('[Booking Package] Database error: Failed to update remaining slots in table %s (mode=%s, schedule_key=%d). DB error: %s', $table_name, $mode, intval($data['key']), $wpdb->last_error));
								$error = array('status' => 'error', 'error' => '9504', 'mode' => $mode, 'sql' => $sql, 'message' => __('Failed to update remaining slots.', 'booking-package'));
								throw new Exception(json_encode($error));
								
							}
							
							array_push(
								$rollbackQueries,
								$wpdb->prepare(
									'UPDATE `' . $table_name . '` SET `remainder` = %d WHERE `key` = %d AND `status` = %s;',
									array(intval($data['prevRemainder']), intval($data['key']), 'open')
								)
							);
							array_push($updateSchedule, $data['label'] . " " . $data['remainder']);
							
						}
						
					}
					
				}
				
				$wpdb->query('COMMIT');
				$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				for ($backKey = count($rollbackQueries) - 1; $backKey >= 0; $backKey--) {
					
					$rollbackResult = $wpdb->query($rollbackQueries[$backKey]);
					if ($rollbackResult === false) {
						
						error_log(sprintf('[Booking Package] Database error: Failed to roll back remaining slots in table %s (mode=%s, step=%d). DB error: %s', $wpdb->prefix . 'booking_package_schedules', $mode, $backKey, $wpdb->last_error));
						
					}
					
				}
				$wpdb->query('ROLLBACK');
				$wpdb->query('UNLOCK TABLES');
				$error = json_decode($e->getMessage(), true);
				return $error;
				
			}
    		/** finally {
    			
    			$wpdb->query('UNLOCK TABLES');
    			
    		}
    		**/
			
			
			
			return $updateSchedule;
			
    	}
    	
		public function getUserList($unixTime, $accountKey = 1){
				
			global $wpdb;
            $table_name = $wpdb->prefix . "booking_package_booked_customers";
			$sql = $wpdb->prepare(
				"SELECT `key`,`scheduleUnixTime`,`scheduleKey`,`courseTime`,`status`,`applicantCount`,`praivateData`,`iCalIDforGoogleCalendar`,`resultOfGoogleCalendar`,`praivateData`,`checkIn`,`checkOut`,`accommodationDetails` FROM ".$table_name." WHERE `iCalIDforGoogleCalendar` IS NOT NULL AND `accountKey` = %d AND `scheduleUnixTime` > %d ORDER BY `key` ASC;", 
				array(intval($accountKey), intval($unixTime))
			);
            $rows = $wpdb->get_results($sql, ARRAY_A);
			return $rows;
			
		}
		
		protected function getUserValues($accountKey, $type, $administrator, $personalInformation = null, $user_id = null) {
			
			global $wpdb;
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$strlen = 0;
			$visitorName = array();
			$emails = array();
			$sms = array();
			$table_name = $wpdb->prefix."booking_package_form";
			$sql = $wpdb->prepare("SELECT * FROM ".$table_name." WHERE `accountKey` = %d;", array(intval($accountKey)));
			$row = $wpdb->get_row($sql, ARRAY_A);
			$form = array();
			if ($type !== 'update' && !is_array($row)) {
				
				return array('status' => 'error', 'message' => __('Invalid booking data.', 'booking-package'));
				
			}
			
			$data = (is_array($row) && isset($row['data']) && is_string($row['data'])) ? json_decode($row['data'], true) : array();
			if ($type == 'update' && empty($personalInformation) === false) {
				
				$data = json_decode($personalInformation, true);
				
			}
			
			if (empty($user_id) === false) {
				
				
				
			}
			
			foreach ((array) $data as $key => $value) {
				
				if (is_int($user_id) === true && isset($value['targetCustomers']) && $value['targetCustomers'] == 'visitors') {
					
					$value['active'] = '';
					
				}
				
				if (is_null($user_id) === true && isset($value['targetCustomers']) && $value['targetCustomers'] == 'users') {
					
					$value['active'] = '';
					
				}
				
				$value = $setting->getTranslateFormField($value, $accountKey, get_locale(), 'form_field');
				
				array_push($form, $value);
				
			}
			
			for ($i = 0; $i < count($form); $i++) {
				
				if (!isset($form[$i]['active'])) {
					
					$form[$i]['active'] = '';
					
				}
				
				if (!isset($_POST['form' . $i]) && $form[$i]['active'] == 'true') {
					
					$_POST['form' . $i] = '';
					
				}
				
				if (!isset($_POST['form' . $i])) {
					
					continue;
					
				}
				
				$value = $_POST['form' . $i];
				if ($form[$i]['type'] == 'TEXTAREA') {
					
					$value = sanitize_textarea_field($value);
					
				} else if ($form[$i]['type'] == 'CHECK') {
					
					$value = stripslashes($value);
					$value = sanitize_text_field($value);
					$value = json_decode($value, true);
					if (is_null($value) || is_bool($value) === true) {
						
						$value = array();
						
					}
					
					$value = implode(',', $value);
					
				} else {
					
					$value = sanitize_text_field($value);
					
				}
				
				if (isset($_POST['form' . $i])) {
					
					if (($form[$i]['required'] == 'true' || $form[$i]['required'] == 'true_frontEnd') && strlen(preg_replace("/( |　)/", "", $value)) == 0) {
						
						if ($administrator === true && $form[$i]['required'] == 'true') {
							
							return array('status' => 'error', "message" => stripslashes('Invalid value in the "' . $form[$i]['name'] . '".'), 'form' => $form[$i]);
							
						} else if ($administrator === false) {
							
							return array('status' => 'error', "message" => stripslashes('Invalid value in the "' . $form[$i]['name'] . '".'), 'form' => $form[$i]);
							
						}
						
					} else {
						
						if ($form[$i]['isEmail'] == 'true' && strlen($value) != 0 && is_email($value) === false) {
							
							return array('status' => 'error', "message" => __('The format of the email address is incorrect.', 'booking-package') . "\n" . $form[$i]['name'], 'form' => $form[$i]);
							
						} else {
							
							if ($form[$i]['type'] === 'CHECK') {
								
								$value = stripslashes($_POST['form' . $i]);
								$value = sanitize_text_field($value);
								$value = json_decode($value, true);
								if (is_null($value) || is_bool($value) === true) {
									
									$value = array();
									
								}
								
							}
							
							if ($form[$i]['isEmail'] === 'true') {
								
								if (is_array($value) === true) {
									
									return array('status' => 'error', "message" => __('The format of the email address is incorrect.', 'booking-package') . "\n" . $form[$i]['name'], 'form' => $form[$i]);
									
								}
								
								$value = sanitize_email($value);
								if (!empty($value)) {
									
									array_push($emails, $value);
									
								}
								
							}
							
							if (isset($form[$i]['isSMS']) && $form[$i]['isSMS'] == 'true') {
								
								$value = sanitize_text_field($value);
								if (!empty($value)) {
									
									array_push($sms, $value);
									
								}
								
							}
							
							if ($form[$i]['isName'] == 'true') {
								
								array_push($visitorName, sanitize_text_field($value));
								
							}
							
							$form[$i]['value'] = $value;
							
						}
					
					}
					
				}
				
			}
			
			return array('form' => $form, 'emails' => $emails, 'sms' => $sms);
			
		}
		
		protected function getExtensionsValid() {
			
			if (is_null($this->isExtensionsValid)) {
				
				$setting = new booking_package_setting($this->prefix, $this->pluginName);
				$this->isExtensionsValid = $setting->getSiteStatus();
				
			}
			
			return $this->isExtensionsValid;
			
		}
		
		public function emailFormat($email, $title = null){
			
			if (empty($email)) {
				
				return null;
				
			}
			
			$email = trim($email);
			$value = $email;
			if (!is_null($title) && strlen($title) != 0) {
				
				$title = stripslashes($title);
				$title = wp_specialchars_decode($title, ENT_QUOTES);
				$value = sprintf("%s <%s>", $title, $email);
				
			}
			return $value;
			
		}
		
		public function dateFormat($dateFormat, $positionOfWeek, $unixTime, $title, $includingTime, $shortString, $responseType){
			
			$dateFormat = intval($dateFormat);
			$comma = ',';
			$clock = get_option($this->prefix . "clock", '24hours');
			$positionTimeDate = get_option($this->prefix . "positionTimeDate", "dateTime");
			if (is_numeric($clock)) {
				
				if (intval($clock) == 12) {
					
					$clock = '12a.m.p.m';
					
				} else if (intval($clock) == 24) {
					
					$clock = '24hours';
					
				}
				
			}
			
			$monthList = array(__('January', 'booking-package'), __('February', 'booking-package'), __('March', 'booking-package'), __('April', 'booking-package'), __('May', 'booking-package'), __('June', 'booking-package'), __('July', 'booking-package'), __('August', 'booking-package'), __('September', 'booking-package'), __('October', 'booking-package'), __('November', 'booking-package'), __('December', 'booking-package'));
			$weekNameList = array(__('Sunday', 'booking-package'), __('Monday', 'booking-package'), __('Tuesday', 'booking-package'), __('Wednesday', 'booking-package'), __('Thursday', 'booking-package'), __('Friday', 'booking-package'), __('Saturday', 'booking-package'));
			$weekName = $weekNameList[date('w', $unixTime)];
			
			if ($shortString == true) {
				
				$monthList = array(__('Jan', 'booking-package'), __('Feb', 'booking-package'), __('Mar', 'booking-package'), __('Apr', 'booking-package'), __('May', 'booking-package'), __('Jun', 'booking-package'), __('Jul', 'booking-package'), __('Aug', 'booking-package'), __('Sep', 'booking-package'), __('Oct', 'booking-package'), __('Nov', 'booking-package'), __('Dec', 'booking-package'));
				$weekNameList = array(__('Sun', 'booking-package'), __('Mon', 'booking-package'), __('Tue', 'booking-package'), __('Wed', 'booking-package'), __('Thu', 'booking-package'), __('Fri', 'booking-package'), __('Sat', 'booking-package'));
				$weekName = $weekNameList[date('w', $unixTime)];
				
			}
			
			if (empty($title)) {
				
				$title = '';
				
			}
			
			$date = date('d/m/Y ', $unixTime);
			$time = date('H:i', $unixTime);
			$hour = intval(date('G', $unixTime));
			if ($clock != '24hours') {
				
				$print_am_pm = 'a.m.';
				if ($clock == '12AMPM') {
					
					$print_am_pm = 'AM';
					
				} else if ($clock == '12ampm') {
					
					$print_am_pm = 'am';
					
				}
					
				if ($hour >= 12) {
					
					$print_am_pm = 'p.m.';
					if ($clock == '12AMPM') {
						
						$print_am_pm = 'PM';
						
					} else if ($clock == '12ampm') {
						
						$print_am_pm = 'pm';
						
					}
					
				}
			
				$time = sprintf(__('%s:%s ' . $print_am_pm, 'booking-package'), date('h', $unixTime), date('i', $unixTime));
			
			}
			
			if ($includingTime == false) {
				
				$time = "";
				$comma = '';
				
			}
			
			if ($dateFormat == 0) {
				
				$date = date('m/d/Y', $unixTime);
				
			} else if ($dateFormat == 1) {
				
				$date = date('m-d-Y', $unixTime);
				
			} else if ($dateFormat == 2) {
				
				#$date = date('F d, Y', $unixTime);
				$date = $monthList[date('n', $unixTime) - 1] . date(' d, Y', $unixTime);
				
			} else if ($dateFormat == 3) {
				
				$date = date('d/m/Y', $unixTime);
				
			} else if ($dateFormat == 4) {
				
				$date = date('d-m-Y', $unixTime);
				
			} else if ($dateFormat == 5) {
				
				#$date = date('d F, Y ', $unixTime);
				$date = date('d', $unixTime) . ' ' . $monthList[date('n', $unixTime) - 1].date(', Y', $unixTime);
				
			} else if ($dateFormat == 6) {
				
				$date = date('Y/m/d', $unixTime);
				
			} else if ($dateFormat == 7) {
				
				$date = date('Y-m-d', $unixTime);
				
			} else if ($dateFormat == 8 || $dateFormat == 9) {
				
				$date = date('d.m.Y', $unixTime);
				
			} else if ($dateFormat == 10) {
				
				$date = date('d', $unixTime) . '.' . $monthList[date('n', $unixTime) - 1] . date('.Y', $unixTime);
				
			} else if ($dateFormat == 11) {
				
				$date = $monthList[date('n', $unixTime) - 1] . ' ' . date('d', $unixTime) . date(' Y', $unixTime);
				
			} else if ($dateFormat == 12) {
				
				$date = date('d', $unixTime) . ' ' . $monthList[date('n', $unixTime) - 1] . date(' Y', $unixTime);
				
			} else if ($dateFormat == 13) {
				
				#$date = date('F d, Y', $unixTime);
				$date = date('d.m.Y', $unixTime);
				
			} else if ($dateFormat == 14) {
				
				#$date = date('F d, Y', $unixTime);
				$date = date('d.', $unixTime) . $monthList[date('n', $unixTime) - 1] . date('.Y', $unixTime);
				
			} else if ($dateFormat == 15) {
				
				$date = date('Y年m月d日', $unixTime);
				
			}
			
			
			if ($responseType == 'text') {
				
				if ($positionTimeDate == 'dateTime') {
					
					if ($positionOfWeek == 'before') {
						
						$date = $weekName . ' ' . $date . $comma . ' ' . $time . ' ' . $title;
						
					} else {
						
						$date = $date . ' ' . $weekName . $comma . ' ' . $time . ' ' . $title;
						
					}
					
				} else {
					
					if (!empty($title)) {
						
						$title = ' ' . $title;
						
					} else {
						
						$title = '';
						
					}
					
					if ($positionOfWeek == 'before') {
						
						$date = $time . $title . $comma . ' ' . $weekName . ' ' . $date;
						
					} else {
						
						$date = $time . $title . $comma . ' ' . $date . ' ' . $weekName;
						
					}
					
				}
				
				
				
				$date = trim($date);
				return $date;
				
			} else {
				
				if ($positionOfWeek == 'before') {
					
					$date = $weekName . ' ' . $date . ' ';
					
				} else {
					
					$date = $date . ' ' . $weekName . ' ';
					
				}
				
				return array('date' => trim($date), 'time' => (trim($time)), 'title' => trim($title));
				
			}
			
		}
		
		public function formatCost($cost = 0, $currency = 'usd'){
			
			$cost = intval($cost);
			if ($this->numberFormatter === true) {
				
				$currencyKey = strtolower($currency);
				$digits = isset($this->currencies[$currencyKey]['ISOdigits']) ? intval($this->currencies[$currencyKey]['ISOdigits']) : 2;
				if ($digits > 0) {

					$cost = $cost / pow(10, $digits);

				}

				$fmt = new NumberFormatter($this->locale, NumberFormatter::CURRENCY);
				$fmt->setAttribute(NumberFormatter::FRACTION_DIGITS, $digits);
				return $fmt->formatCurrency($cost, strtoupper($currencyKey));
				
			}
			
			
			
			if (strtoupper($currency) == 'USD') {
				
				$cost = 'US\$' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'EUR') {
				
				$cost = number_format(($cost / 100), 2, ',', '.') . ' €';
				
			} else if (strtoupper($currency) == 'JPY') {
				
				$cost = '¥' . number_format($cost, 0);
				
			} else if (strtoupper($currency) == 'TRY') {
				
				$cost = number_format($cost, 0) . '₺';
				
			} else if (strtoupper($currency) == 'KRW') {
				
				$cost = '₩' . number_format($cost, 0);
				
			} else if (strtoupper($currency) == 'HUF') {
				
				$cost = 'HUF ' . number_format($cost, 0);
				
			} else if (strtoupper($currency) == 'DKK') {
				
				$cost = number_format(($cost / 100), 2) . 'kr';
				
			} else if (strtoupper($currency) == 'CNY') {
				
				$cost = 'CN¥' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'TWD') {
				
				$cost = 'NT\$' . number_format($cost, 0);
				
			} else if (strtoupper($currency) == 'THB') {
				
				$cost = 'TH฿' . number_format($cost, 0);
				
			} else if (strtoupper($currency) == 'COP') {
				
				$cost = 'COP' . number_format($cost, 0);
				
			} else if (strtoupper($currency) == 'CAD') {
				
				$cost = '\$' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'AUD') {
				
				$cost = '\$' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'GBP') {
				
				$cost = '£' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'PHP') {
				
				$cost = 'PHP ' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'CHF') {
				
				$cost = 'CHF ' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'CZK') {
				
				$cost = 'Kč' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'RUB') {
				
				$cost = number_format(($cost / 100), 2) . '₽';
				
			} else if (strtoupper($currency) == 'NZD') {
				
				$cost = 'NZ\$' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'HRK') {
				
				$cost = number_format(($cost / 100), 2) . ' Kn';
				
			} else if (strtoupper($currency) == 'UAH') {
				
				$cost = number_format(($cost / 100), 2) . 'грн.';
				
			} else if (strtoupper($currency) == 'BRL') {
				
				$cost = 'R\$' . number_format(($cost / 100), 2, ',', '.');
				
			} else if (strtoupper($currency) == 'AED') {
				
				$cost = number_format(($cost / 100), 2, ',', '.') . ' AED';
				
			} else if (strtoupper($currency) == 'GTQ') {
				
				$cost = 'Q' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'MXN') {
				
				$cost = '$' . number_format(($cost / 100), 2) . " MXN";
				
			} else if (strtoupper($currency) == 'ARS') {
				
				$cost = '$' . number_format($cost, 0, '.', '.');
				
			} else if (strtoupper($currency) == 'ZAR') {
				
				$cost = 'R' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'SEK') {
				
				$cost = number_format(($cost / 100), 2, '.', ' ') . ' kr';
				
			} else if (strtoupper($currency) == 'RON') {
				
				$cost = number_format(($cost / 100), 2, ',', '') . ' lei';
				
			} else if (strtoupper($currency) == 'INR') {
				
				$cost = number_format(($cost / 1000), 3, '.', '');
				$parts = explode(".", $cost);
				if (intval($parts[0]) > 0) {
					
					$formattedIntegerPart = preg_replace("/\B(?=(\d{2})+(?!\d))/", " ", $parts[0]);
					$cost = $formattedIntegerPart . (isset($parts[1]) ? "." . $parts[1] : "");
					
				} else {
					
					$cost = $parts[1];
					
				}
				
				$cost = '₹' . str_replace(".", " ", $cost);
				
			} else if (strtoupper($currency) == 'SGD') {
				
				$cost = '\$ ' . number_format(($cost / 100), 2);
				
			} else if (strtoupper($currency) == 'IDR') {
				
				$cost = 'Rp ' . number_format($cost, 0, '.', '.');
				
			}
			
			return $cost;
			
		}
		
		public function bookingDetailsForHotel($accountKey, $accommodationDetails, $currency, $mode = 'array'){
			
			if (is_null($accommodationDetails) || $accommodationDetails === false) {
				
				return array();
				
			}
			
			$setting = new booking_package_setting($this->prefix, $this->pluginName);
			$numberKeys = $setting->getObjectOfDaysOfWeek();
			
			$calendarAccount = $this->getCalendarAccount($accountKey);
			$applicantCount = intval($accommodationDetails['applicantCount']);
			$dateFormat = intval(get_option($this->prefix."dateFormat", 0));
			$positionOfWeek = get_option($this->prefix."positionOfWeek", "before");
			$formatNigh = __('nights', 'booking-package');
			$nights = __('nights', 'booking-package');
    		if (intval($calendarAccount['formatNightDay']) == 1) {
				
				$nights = __('%s nights %s days', 'booking-package');
				
			}
			
			$lengthOfStay = $accommodationDetails['nights'] . " " . $nights . " (".$this->formatCost($accommodationDetails['accommodationFee'], $currency) . ")";
			if (intval($accommodationDetails['nights']) == 1) {
				
				$formatNigh = __('night', 'booking-package');
				$nights = __('night', 'booking-package');
				if (intval($calendarAccount['formatNightDay']) == 1) {
					
					$nights = __('%s night %s days', 'booking-package');
					
				}
				
			}
			
			$multipleRooms = false;
			$roomStr = __('room', 'booking-package');
			if ($applicantCount > 1) {
				
				$multipleRooms = true;
				$roomStr = __('rooms', 'booking-package');
				
			}
			
			$formatNigh = $accommodationDetails['nights'] . " " . $formatNigh;
			$formatNightDay = $accommodationDetails['nights'] . " " . $nights;
			if (intval($calendarAccount['formatNightDay']) == 1) {
				
				$formatNightDay = sprintf($nights, $accommodationDetails['nights'], $accommodationDetails['nights'] + 1);
				
			}
			
			$detailsList = array(__('Total number of nights', 'booking-package') . ": " . $formatNightDay . " ".$this->formatCost($accommodationDetails['accommodationFee'], $currency) . ", " . $accommodationDetails['applicantCount'] . ' ' . $roomStr);
			#$detailsList = array(__('Total number of nights', 'booking-package') . ": " . sprintf($nights, $accommodationDetails['nights'], $accommodationDetails['nights'] + 1) . " ".$this->formatCost($accommodationDetails['accommodationFee'], $currency) . ", " . $accommodationDetails['applicantCount'] . ' ' . $roomStr);
			$objectList = array(
				'totalLengthOfStay' => array(
					#'main' => $accommodationDetails['nights'] . " " . $nights . " " . $this->formatCost(($accommodationDetails['accommodationFee']), $currency),
					'main' => $formatNightDay . " " . $this->formatCost(($accommodationDetails['accommodationFee']), $currency), 
					'sub' => array(),
				), 
				'totalLengthOfOptions' => array(
					'main' => array(), 
					'sub' => array(),
				),
				'totalLengthOfGuests' => array(
					'main' => array(), 
					'sub' => array(),
				),
				'totalLengthOfTaxes' => array(
					'main' => array(),
					'sub' => array(),
				),
			);
			$scheduleDetails = $accommodationDetails['scheduleDetails'];
			$no = 0;
			foreach ((array) $scheduleDetails as $key => $value) {
				
				$no++;
				$details = "#" . $no . " " . $this->dateFormat($dateFormat, $positionOfWeek, $value['unixTime'], null, false, false, 'text') . " ";
				if (intval($value['cost']) > 0) {
					
					$details .= $this->formatCost($value['cost'] * $applicantCount, $currency);
					
				}
				
				if ($multipleRooms === true) {
					
					$details .= ' (' . $this->formatCost($value['cost'], $currency) . ' * ' . $applicantCount . ' ' . $roomStr . ')';
					
				}
				
				array_push($detailsList, $details);
				array_push($objectList['totalLengthOfStay']['sub'], $details);
				
				if (isset($value['priceKeyByDayOfWeek'])) {
					
					$priceKeyByDayOfWeek = $value['priceKeyByDayOfWeek'];
					if (isset($numberKeys[$priceKeyByDayOfWeek])) {
						
						$numberKeys[$priceKeyByDayOfWeek]++;
						
					}
					
				}
				
			}
			
			if (isset($accommodationDetails['adult']) === false) {
				
				$accommodationDetails['adult'] = 0;
				
			}
			
			if (isset($accommodationDetails['children']) === false) {
				
				$accommodationDetails['children'] = 0;
				
			}
			
			$people = intval($accommodationDetails['adult']) + intval($accommodationDetails['children']);
			$personAmount = 0;
			$optionsAmount = 0;
			$additionalFee = 0;
			$people = 0;
			$totalNumberOfOptions = 0;
			if (isset($accommodationDetails['rooms']) === false) {
				
				$accommodationDetails['rooms'] = array();
				
			}
			$rooms = $accommodationDetails['rooms'];
			foreach ((array) $rooms as $room) {
				
				$personAmount += intval($room['personAmount']);
				$optionsAmount += intval($room['optionsAmount']);
				if (isset($room['additionalFee'])) {

					$additionalFee += intval($room['additionalFee']) * intval($accommodationDetails['nights']);

				}
				$people += intval($room['person']);
				if (isset($room['totalNumberOfOptions'])) {
					
					$totalNumberOfOptions += intval($room['totalNumberOfOptions']);
					
				}
				
			}
			
			/** Options **/
			
			if ($optionsAmount > 0) {
				
				$totalNumberOfOptions .= ", " . $this->formatCost($optionsAmount, $currency) . "";
				
			}
			
			array_push($detailsList, "\n" . __('Total Number of Options', 'booking-package') . ": " . $totalNumberOfOptions);
			$objectList['totalLengthOfOptions']['main'] = $totalNumberOfOptions;
			
			$roomNo = 0;
			foreach ((array) $rooms as $room) {
				
				if ($multipleRooms === true) {
					
					$roomNo++;
					array_push($detailsList, __('Room', 'booking-package') . ': ' . $roomNo);
					array_push($objectList['totalLengthOfOptions']['sub'], __('Room', 'booking-package') . ': ' . $roomNo);
					
				}
				
				$optionsList = array();
				if (isset($room['optionsList'])) {
					
					$optionsList = $room['optionsList'];
					
				}
				$no = 0;
				foreach ((array) $optionsList as $key => $value) {
					
					$no++;
					$name = $value['name'];
					$options = $value['json'];
					for ($i = 0; $i < count($options); $i++) {
						
						if (intval($options[$i]['selected']) == 1) {
							
							$details = "#" . $no . " " . $name . ": " . $options[$i]['name'] . "";
							if ($i === 0) {
								
								$details = "#" . $no . " " . $name . ": " . __('Unselected', 'booking-package') . "";
								
							}
							
							$extraCharge = $this->getExtraChargeForHotelOption($value, $options[$i], intval($accommodationDetails['nights']), intval($room['adult']), intval($room['children']));
							if (intval($extraCharge) > 0) {
								
								$details .= ", " . $this->formatCost($extraCharge, $currency);
								
							}
							
							array_push($detailsList, $details);
							array_push($objectList['totalLengthOfOptions']['sub'], $details);
							break;
							
						}
						
					}
					
				}
				
			}
			
			
			if (isset($objectList['totalLengthOfOptions']) === true) {
				
				unset($objectList['totalLengthOfOptions']);
				
			}
			
			/** Options **/
			
			/** Guests **/
			if ($people == 1) {
				
				//$people = $people . " " . __("person", 'booking-package') . "";
				$people = sprintf(__("%s guest", 'booking-package'), $people);
				
				
			} else {
				
				//$people = $people . " " . __("people", 'booking-package') . "";
				$people = sprintf(__("%s guests", 'booking-package'), $people);
				
			}
			
			if ($personAmount > 0) {
				
				$people .= ", " . $this->formatCost($personAmount, $currency) . "";
				
			} else {
				/**
				if ($additionalFee > 0) {
					
					$people .= ", " . $this->formatCost($additionalFee, $currency) . "";
					
				}
				**/
			}
			
			array_push($detailsList, "\n" . __('Total Number of Guests', 'booking-package') . ": " . $people);
			$objectList['totalLengthOfGuests']['main'] = $people;
			
			$roomNo = 0;
			foreach ((array) $rooms as $room) {
				
				if ($multipleRooms === true) {
					
					$roomNo++;
					array_push($detailsList, __('Room', 'booking-package') . ': ' . $roomNo);
					array_push($objectList['totalLengthOfGuests']['sub'], __('Room', 'booking-package') . ': ' . $roomNo);
					
				}
				
				$guestsList = array();
				if (isset($room['guestsList'])) {
					
					$guestsList = $room['guestsList'];
					
				}
				$no = 0;
				foreach ((array) $guestsList as $key => $value) {
					
					$no++;
					$name = $value['name'];
					$guests = $value['json'];
					for ($i = 0; $i < count($guests); $i++) {
						
						if (intval($guests[$i]['selected']) == 1) {
							
							$details = "#" . $no . " " . $name . ": " . $guests[$i]['name'] . "";
							if ($i === 0) {
								
								$details = "#" . $no . " " . $name . ": " . __('Unselected', 'booking-package') . "";
								
							}
							
							
							if (intval($guests[$i]['price']) > 0) {
								
								#$details .= ", ".$this->formatCost($guests[$i]['price'], $currency) . " * " . $accommodationDetails['nights']." ".$nights."";
								$details .= ", " . $this->formatCost($guests[$i]['price'], $currency) . " * " . $formatNigh;
								
							}
							
							if (isset($room['personAmount']) && intval($room['personAmount']) > 0) {
								
								$isGuestsPrice = true;
								$guestPrice = 0;
								$details = "#" . $no . " " . $name . ": " . $guests[$i]['name'] . "";
								if ($i === 0) {
									
									$isGuestsPrice = false;
									$details = "#" . $no . " " . $name . ": " . __('Unselected', 'booking-package') . "";
									
								}
								
								foreach ((array) $numberKeys as $nmuberKey => $numberValue) {
									
									if (intval($guests[$i][$nmuberKey]) == 0 && ($nmuberKey == 'priceOnDayBeforeNationalHoliday' || $nmuberKey == 'priceOnNationalHoliday')) {
										
										$changePriceForGuest = function($schedules, $numberKeys, $nmuberKey, $guest) {
											
											$personAmount = 0;
											foreach ((array) $schedules as $schedule) {
												
												if ($schedule['priceKeyByDayOfWeek'] == $nmuberKey) {
													
													$weekKey = intval($schedule['weekKey']);
													if ($weekKey == 0) {
														
														$weekKey = 6;
														
													} else {
														
														$weekKey--;
														
													}
													
													$personAmount += $guest[$numberKeys[$weekKey]];
													
												}
												
											}
											
											return $personAmount;
											
										};
										$guestPrice += $changePriceForGuest($scheduleDetails, array_keys($numberKeys), $nmuberKey, $guests[$i]);
										
									} else {
										
										$guestPrice += $guests[$i][$nmuberKey] * $numberValue;
										
									}
									
									
								}
								
								if ($isGuestsPrice === true) {
									
									$details .= ", " . $this->formatCost($guestPrice, $currency);
									
								}
								
							}
							
							array_push($detailsList, $details);
							array_push($objectList['totalLengthOfGuests']['sub'], $details);
							break;
							
						}
						
					}
					
				}
				
				
			}
			/** Guests **/
			
			$taxes = array();
			$surcharges = array();
			$taxesList = $accommodationDetails['taxes'];
			foreach ((array) $taxesList as $key => $tax) {
				
				$details = $tax['name'] . " " . $this->formatCost($tax['taxValue'], $currency);
				if ($tax['type'] == 'tax' && $tax['tax'] == 'tax_inclusive') {
					
					array_push($taxes, $details);
					
				} else if($tax['type'] == 'tax' && $tax['tax'] == 'tax_exclusive') {
					
					array_push($taxes, $details);
					
				} else if($tax['type'] == 'surcharge') {
					
					array_push($surcharges, $details);
					
				}
				
				#$details = $tax['name']." ".$this->formatCost($tax['taxValue'], $currency);
				#array_push($detailsList, $details);
				array_push($objectList['totalLengthOfTaxes']['sub'], $details);
				
			}
			
			if (count($surcharges) > 0) {
				
				array_push($detailsList, "\n".__('Surcharges', 'booking-package'));
				for ($i = 0; $i < count($surcharges); $i++) {
					
					array_push($detailsList, $surcharges[$i]);
					
				}
				
			}
			
			if (count($taxes) > 0) {
				
				array_push($detailsList, "\n".__('Taxes', 'booking-package'));
				for ($i = 0; $i < count($taxes); $i++) {
					
					array_push($detailsList, $taxes[$i]);
					
				}
				
			}
			
			if ($mode == 'array') {
				
				return $detailsList;
				
			} else {
				
				return $objectList;
				
			}
    		
    	}
		
		
		public function getAmount($bookingID, $calendarAccount, $accommodationDetails, $services = null, $guests = null, $taxes = null, $coupon = null) {
			
			$amount = 0;
			$reflectAdditional = 1;
			$reflectAdditionalTitle = null;
			$reflectService = 1;
			$reflectServiceTitle = null;
			$guestsList = array();
			if (is_null($guests) === false && array_key_exists('guests', $guests) === true && is_null($guests['guests']) === false ) {
				
				$reflectAdditional = intval($guests['reflectAdditional']);
				$reflectAdditionalTitle = $guests['reflectAdditionalTitle'];
				$reflectService = intval($guests['reflectService']);
				$reflectServiceTitle = $guests['reflectServiceTitle'];
				$guestsList = $guests['guests'];

			}
			
			if ($reflectAdditional == 0) {
				
				$reflectAdditional = 1;
				
			}
			
			if ($calendarAccount['type'] == 'day') {
				
				if (is_array($services)) {
					
					foreach ((array) $services as $key => $service) {
						
						#$amount += intval($service['cost']) * $reflectService;
						$responseCostInService = $this->getCostsInService($calendarAccount, $service, $guestsList);
						$amount += $responseCostInService['totalCost'];
						foreach ((array) $service['options'] as $option) {
							
							if (intval($option['selected']) == 1) {
								
								#$amount += intval($option['cost']) * $reflectService;
								$responseCostInOption = $this->getCostsInService($calendarAccount, $option, $guestsList);
								$amount += $responseCostInOption['totalCost'];
								
							}
							
						}
						
					}
					
					#$amount = $this->getDiscountCostByCoupon($coupon, $amount);
					
				}
				
				$amount += $this->getSelectedGuestTotalAmount($calendarAccount, $guestsList, true);
				$amount = $this->getDiscountCostByCoupon($coupon, $amount);
				
				$taxes = $this->getTaxesDetailsForVisitor($bookingID, $reflectAdditional, $taxes, $amount);
				for ($i = 0; $i < count($taxes); $i++) {
					
					$tax = $taxes[$i];
					if ($tax['type'] == 'tax' && $tax['tax'] == 'tax_exclusive') {
						
						$amount += $tax['taxValue'];
						
					} else if ($tax['type'] == 'surcharge') {
						
						$amount += $tax['taxValue'] * $reflectAdditional;
						
					}
					
				}
				
				#$amount = $this->formatCost($amount, $currency);
				
			} else {
				
				#$amount = $this->formatCost((intval($accommodationDetails['accommodationFee']) + intval($accommodationDetails['taxesFee']) + intval($accommodationDetails['additionalFee'])), $currency);
				$amount = (intval($accommodationDetails['accommodationFee']) + intval($accommodationDetails['taxesFee']) + intval($accommodationDetails['additionalFee']));
				
				if (isset($accommodationDetails['personAmount']) === false) {
					
					$accommodationDetails['personAmount'] = 0;
					
				}
				
				if (isset($accommodationDetails['optionsAmount']) === false) {
					
					$accommodationDetails['optionsAmount'] = 0;
					
				}
				
				if (intval($accommodationDetails['personAmount']) > 0 || intval($accommodationDetails['optionsAmount']) > 0) {
					
					$amount = (intval($accommodationDetails['accommodationFee']) + intval($accommodationDetails['taxesFee']) + intval($accommodationDetails['personAmount']) + intval($accommodationDetails['optionsAmount']));
					
				}
				
				
			}
			
			return intval($amount);
			
		}
		
		public static function isIndexedArray($array) {
			
			if (!is_array($array)) {
				return false;
			}
			
			if ($array === []) {
				return true;
			}
			
			return array_keys($array) === range(0, count($array) - 1);
			
		}
		
		public function getNotificationContents($calendarAccount, $customer, $email_id, $emailKey, $notificationContents, $emailFormat) {
			
			$accountKey = $calendarAccount['key'];
			$bookingID  = $customer['key'];
			$unixTime = $customer['scheduleUnixTime'];
			$scheduleTitle = $customer['scheduleTitle'];
			$timestampForUnixTime = $customer['reserveTime'];
			$currency = $customer['currency'];
			$payName = $customer['payName'];
			$payId = $customer['payId'];
			$form = json_decode($customer['praivateData'], true);
			$options = json_decode($customer['options'], true);
			$coupon = null;
			$positionTimeDate = get_option($this->prefix . "positionTimeDate", "dateTime");
			
			$paymentMethod = array('locally' => __('Local Payment', 'booking-package'), 'stripe' => __('Pay with Credit Card', 'booking-package'), 'stripe_paypay' => sprintf(__('Pay with %s', 'booking-package'), 'PayPay'), 'stripe_konbini' => __('Pay at Convenience Store', 'booking-package'), 'paypal' => __('Pay with PayPal', 'booking-package'));
			
			if (intval($calendarAccount['customizeLabelsBool']) === 1) {
				
				$customizeLabels = $calendarAccount['customizeLabels'];
				$paymentMethod = array('locally' => $customizeLabels['Local Payment'], 'stripe' => $customizeLabels['Pay with Stripe'], 'stripe_paypay' => $customizeLabels['Pay with PayPay'], 'stripe_konbini' => $customizeLabels['Pay at Convenience Store (via Stripe)'], 'paypal' => $customizeLabels['Pay with PayPal']);
				
			}
			
			if (empty($payName)) {
				
				$payName = $paymentMethod['locally'];
				
			}
			
			if (isset($customer['coupon']) && !empty($customer['coupon'])) {
				
				$coupon = json_decode($customer['coupon'], true);
				
			}
			
			$accommodationDetails = array();
			if ($calendarAccount['type'] == 'hotel') {
				
				$accommodationDetails = json_decode($customer['accommodationDetails'], true);
				if (!is_array($accommodationDetails)) {
					
					$accommodationDetails = array();
					
				}
				if (!isset($accommodationDetails['taxes']) || !is_array($accommodationDetails['taxes'])) {
					
					$accommodationDetails['taxes'] = array();
					
				}
				
			} else {
				
				$decodedTaxes = json_decode($customer['taxes'], true);
				$accommodationDetails['taxes'] = is_array($decodedTaxes) ? $decodedTaxes : array();
				
			}
			
			$guests = $this->jsonDecodeForGuests($customer['guests']);
			$servicesDetails = $this->getSelectedServices($calendarAccount, json_decode($customer['options'], true), $guests['guests'], "options", $coupon, $customer['applicantCount'], false);
			$services = $servicesDetails['object'];
			#$guests = $responseGuests['guests'];
			#var_dump($servicesDetails);
			$cancellationUri = null;
			if (!empty($customer['permalink']) && !empty($customer['cancellationToken'])) {
				
				$cancellationUri = $this->getCancellationUri($customer['permalink'], $customer['key'], $customer['cancellationToken']);
				
			}
			
			$response = array('emailSubject' => array(), 'emailBody' => array(), 'visitorEmail' => array(), 'visitorSMS' => array());
			
			$customerDetailsUrl = admin_url('admin.php?page=booking-package%2Findex.php&key=' . $bookingID . '&calendar=' . $accountKey . '&month=' . date('n', $unixTime) . '&day=' . date('j', $unixTime) . '&year=' . date('Y', $unixTime));

			$reflectAdditional = 1;
			$reflectAdditionalTitle = null;
			$reflectService = 1;
			$reflectServiceTitle = null;
			$guestsList = array();
			
			if (is_null($guests) === false && array_key_exists('guests', $guests) === true && is_null($guests['guests']) === false ) {
				
				$reflectAdditional = intval($guests['reflectAdditional']);
				$reflectAdditionalTitle = $guests['reflectAdditionalTitle'];
				$reflectService = intval($guests['reflectService']);
				$reflectServiceTitle = $guests['reflectServiceTitle'];
				$guestsList = $guests['guests'];

			}
			
			if ($reflectAdditional == 0) {
				
				$reflectAdditional = 1;
				
			}
			
			$emailSubject = null;
			$emailBody = null;
            foreach ((array) $notificationContents as $contentsKey => $contents) {
				
				$site_name = get_option($this->prefix."site_name", "");
				$dateFormat = intval(get_option($this->prefix."dateFormat", 0));
				$positionOfWeek = get_option($this->prefix."positionOfWeek", "before");
				$date = $this->dateFormat($dateFormat, $positionOfWeek, $unixTime, $scheduleTitle, true, false, 'object');
				$contents = str_replace('[date]', $date['date'] . ' ' . $date['time'], $contents);
				$contents = str_replace('[bookingDate]', $date['date'], $contents);
				$contents = str_replace('[bookingTime]', $date['time'], $contents);
				$contents = str_replace('[bookingTitle]', $date['title'], $contents);
				
				if ($positionTimeDate == 'dateTime') {
					
					$contents = str_replace('[bookingDateAndTime]', $date['date'] . ', ' . $date['time'] . ' ' . $date['title'], $contents);
					
				} else {
					
					if (!empty($date['title'])) {
						
						$date['title'] = ' ' . $date['title'];
						
					}
					$contents = str_replace('[bookingDateAndTime]', $date['time'] . $date['title'] . ', ' . $date['date'], $contents);
					
				}
				
				
				$timestamp = $this->dateFormat($dateFormat, $positionOfWeek, $timestampForUnixTime, '', true, false, 'text');
				$contents = str_replace('[receptionDate]', $timestamp, $contents);
				$contents = str_replace('[submissionDate]', $timestamp, $contents);
				
				if ($calendarAccount['type'] == 'hotel') {
					
					$checkInDate = $this->dateFormat($dateFormat, $positionOfWeek, $accommodationDetails['checkIn'], $scheduleTitle, false, false, 'text');
					$contents = str_replace('[checkIn]', $checkInDate, $contents);
					
					$checkOutDate = $this->dateFormat($dateFormat, $positionOfWeek, $accommodationDetails['checkOut'], $scheduleTitle, false, false, 'text');
					$contents = str_replace('[checkOut]', $checkOutDate, $contents);
					
					$detailsList = $this->bookingDetailsForHotel($accountKey, $accommodationDetails, $currency, 'array');
					$contents = str_replace('[bookingDetails]', implode("\n", $detailsList), $contents);
					
				}
				
				$amount = $this->getAmount($bookingID, $calendarAccount, $accommodationDetails, $services, $guests, null, $coupon);
				$amount = $this->formatCost($amount, $currency);
				$contents = str_replace('[totalPaymentAmount]', $amount, $contents);
				$contents = str_replace('[totalAmount]', $amount, $contents);
				
				if (intval($calendarAccount['cancellationOfBooking']) == 1 && !is_null($cancellationUri)) {
					
					$contents = str_replace('[cancellationUri]', $cancellationUri, $contents);
					$contents = str_replace('[bookingCancellationUrl]', $cancellationUri, $contents);
					
				} else {
					
					$contents = str_replace('[cancellationUri]', "", $contents);
					$contents = str_replace('[bookingCancellationUrl]', "", $contents);
					
				}
				
				if (!empty($coupon) && is_array($coupon) && isset($coupon['key'])) {
					
					$contents = str_replace('[couponCode]', $coupon['id'], $contents);
					
				} else {
					
					$contents = str_replace('[couponCode]', __('None', 'booking-package'), $contents);
					
				}
				
				if (!empty($coupon) && is_array($coupon) && isset($coupon['key'])) {
					
					$contents = str_replace('[couponName]', $coupon['name'], $contents);
					
				} else {
					
					$contents = str_replace('[couponName]', __('None', 'booking-package'), $contents);
					
				}
				
				if (!empty($coupon) && is_array($coupon) && isset($coupon['key'])) {
					
					$discountValue = $this->formatCost($coupon['value'], $currency);
					if ($coupon['method'] == 'multiplication') {
						
						$discountValue = $coupon['value'] . '%';
						
					}
					
					$contents = str_replace('[couponDiscount]', $discountValue, $contents);
					
				} else {
					
					$contents = str_replace('[couponDiscount]', __('None', 'booking-package'), $contents);
					
				}
				
				$receivedUrl = '';
				if (!empty($customer['permalink'])) {
					
					$receivedUrl = wp_validate_redirect(esc_url_raw($customer['permalink']), home_url('/'));
					
				} else if (isset($_POST['receivedUri']) && is_string($_POST['receivedUri'])) {

					$receivedUrl = wp_validate_redirect(esc_url_raw(wp_unslash($_POST['receivedUri'])), home_url('/'));

				} else if (isset($_POST['receivedUrl']) && is_string($_POST['receivedUrl'])) {

					$receivedUrl = wp_validate_redirect(esc_url_raw(wp_unslash($_POST['receivedUrl'])), home_url('/'));
					
				}
				
				$contents = str_replace('[receivedUri]', $receivedUrl, $contents);
				$contents = str_replace('[receivedUrl]', $receivedUrl, $contents);
				
				$guestsDetails = array();
				$optionsDetails = array();
				if ($calendarAccount['type'] == 'hotel') {
					
					if (isset($accommodationDetails['rooms']) === false) {
						
						$accommodationDetails['rooms'] = array();
						
					}
					$rooms = $accommodationDetails['rooms'];
					if (is_null($rooms)) {
						
						$rooms = array();
						
					}
					
					if (count($rooms) > 0) {
						
						foreach ((array) $rooms as $roomKey => $room) {
							
							if (count($rooms) > 1) {
								
								array_push($optionsDetails, __('Room', 'booking-package') . ': ' . ($roomKey + 1));
								array_push($guestsDetails, __('Room', 'booking-package') . ': ' . ($roomKey + 1));
								
							}
							$guestsList = array();
							if (isset($room['guestsList'])) {
								
								$guestsList = $room['guestsList'];
								
							}
							foreach ((array) $guestsList as $key => $value) {
								
								$name = $value['name'];
								$guests = $value['json'];
								for ($i = 0; $i < count($guests); $i++) {
									
									if (intval($guests[$i]['selected']) == 1) {
										
										if ($i === 0) {
											
											array_push($guestsDetails, $name . ": " . __('Unselected', 'booking-package'));
											
										} else {
											
											array_push($guestsDetails, $name . ": " . $guests[$i]['name']);
											
										}
										
										break;
										
									}
									
								}
								
							}
							
							$optionsList = array();
							if (isset($room['optionsList']) === true) {
								
								$optionsList = $room['optionsList'];
								
							}
							
							foreach ((array) $optionsList as $key => $value) {
								
								$name = $value['name'];
								$options = $value['json'];
								for ($i = 0; $i < count($options); $i++) {
									
									if (intval($options[$i]['selected']) == 1) {
										
										if ($i === 0) {
											
											array_push($optionsDetails, $name . ": " . __('Unselected', 'booking-package'));
											
										} else {
											
											array_push($optionsDetails, $name . ": " . $options[$i]['name']);
											
										}
										
										break;
										
									}
									
								}
								
							}
							
						}
						
					} else {
						
						$guestsList = $accommodationDetails['guestsList'];
						foreach ((array) $guestsList as $key => $value) {
							
							$name = $value['name'];
							$guests = $value['json'];
							for($i = 0; $i < count($guests); $i++){
								
								if (intval($guests[$i]['selected']) == 1) {
									
									array_push($guestsDetails, $name.": ".$guests[$i]['name']);
									break;
									
								}
								
							}
							
						}
						
					}
					
				} else if ($calendarAccount['type'] == 'day') {
					
					for ($i = 0; $i < count($guestsList); $i++) {
						
						$guest = $guestsList[$i];
						$index = intval($guest['index']);
						if ($index > 0) {
							
							$label = $guest['name'] . ": " . $guest['json'][$index]['name'];
							if (intval($guest['json'][$index]['price']) > 0) {
								
								$label .= ' ' . $this->formatCost(intval($guest['json'][$index]['price']), $currency);
								
							}
							
							array_push($guestsDetails, $label);
							
						}
						
					}
					
				}
				
				$optionsDetails = implode("\n", $optionsDetails);
				$contents = str_replace('[options]', $optionsDetails, $contents);
				
				$guestsDetails = implode("\n", $guestsDetails);
				$contents = str_replace('[guests]', $guestsDetails, $contents);
				
				$surchargesDetails = array();
				$surcharges = (isset($accommodationDetails['taxes']) && is_array($accommodationDetails['taxes'])) ? $accommodationDetails['taxes'] : array();
				for ($i = 0; $i < count($surcharges); $i++) {
					
					$tax = $surcharges[$i];
					if ($tax['type'] == 'surcharge' && $tax['active'] == 'true') {
						
						$cost = $this->formatCost($tax['taxValue'], $currency);
						
						if ($reflectAdditional > 1) {
							
							#$details .= ' * ' . $reflectAdditionalTitle;
							$details = $tax['name'] . ': ' . $reflectAdditionalTitle . ' * ' . $cost;
							array_push($surchargesDetails, $details);
							
						} else {
							
							$details = $tax['name'] . ' ' . $cost;
    						array_push($surchargesDetails, $details);
							
						}
						
					}
					
				}
				$surchargesDetails = implode("\n", $surchargesDetails);
				$contents = str_replace('[surcharges]', $surchargesDetails, $contents);
				
				$taxesDetails = array();
				$taxes = (isset($accommodationDetails['taxes']) && is_array($accommodationDetails['taxes'])) ? $accommodationDetails['taxes'] : array();
				for ($i = 0; $i < count($taxes); $i++) {
					
					$tax = $taxes[$i];
					if ($tax['type'] == 'tax' && $tax['active'] == 'true') {
						
						$cost = $this->formatCost($tax['taxValue'], $currency);
						array_push($taxesDetails, $tax['name'] . ' ' . $cost);
						
					}
					
				}
				$taxesDetails = implode("\n", $taxesDetails);
				$contents = str_replace('[taxes]', $taxesDetails, $contents);
				$contents = str_replace('[id]', $bookingID, $contents);
				$contents = str_replace('[site_name]', $site_name, $contents);
				
				$payName = $paymentMethod['locally'];
				if ($payId == 'stripe') {
					
					$payName = $paymentMethod['stripe'];
					
				} else if ($payId == 'stripe_konbini') {
					
					$payName = $paymentMethod['stripe_konbini'];
					
				} else if ($payId == 'stripe_paypay') {
					
					$payName = $paymentMethod['stripe_paypay'];
					
				} else if ($payId == 'paypal') {
					
					$payName = $paymentMethod['paypal'];
					
				}
				$contents = str_replace('[paymentMethod]', $payName, $contents);
				
				if (!is_null($services)) {
					
					$detailsListExcludedGuests = array();
					$detailsListExcludedGuestsAndCosts = array();
					$detailsList = array();
					$service = is_string($services) ? $services : '';
					if (is_array($services)) {
						
						foreach ((array) $services as $key => $service) {
							
							$responseCostInService = $this->getCostsInService($calendarAccount, $service, $guestsList);
							#$costs = $responseCostInService['costs'];
							$subtotalInService = $responseCostInService['totalCost'];
							$details = $service['name'];
							$detailsExcludedGuests = $service['name'];
							$detailsExcludedGuestsAndCosts = $service['name'];
							if ($subtotalInService > 0) {
								
								$details .= ' ' .  $this->formatCost($subtotalInService, $currency);
								$detailsExcludedGuests .= ' ' .  $this->formatCost($subtotalInService, $currency);
								
							}
							
							if ($reflectService > 0) {
								
								foreach ($responseCostInService['guests'] as $guestsInServiceKey => $guestsInService) {
									
									if (isset($guestsInService['content'])) {
										
										$details .= "\n " . $guestsInService['content'];
										
									}
									
								}
								
							}
							
							array_push($detailsList, $details);
							array_push($detailsListExcludedGuests, $detailsExcludedGuests);
							array_push($detailsListExcludedGuestsAndCosts, $detailsExcludedGuestsAndCosts);
							
							$no = 0;
							foreach ((array) $service['options'] as $option) {
								
								if (intval($option['selected']) == 1) {
									
									$no++;
									$details = "#".$no." ".$option['name']." ";
									$detailsExcludedGuests = "#".$no." ".$option['name']." ";
									$detailsExcludedGuestsAndCosts = "#".$no." ".$option['name']." ";
									$responseCostInOption = $this->getCostsInService($calendarAccount, $option, $guestsList);
									#$costs = $responseCostInOption['costs'];
									$subtotalInOption = $responseCostInOption['totalCost'];
									if ($subtotalInOption > 0) {
										
										$details .= ' ' . $this->formatCost($subtotalInOption, $currency);
										$detailsExcludedGuests .= ' ' . $this->formatCost($subtotalInOption, $currency);
										
									}
									
									/**
									if (is_int(intval($costs[0])) === true && intval($costs[0]) != 0) {
										
										#$details .= $this->formatCost($option['cost'], $currency);
										if ($responseCostInOption['hasMultipleCosts'] === true) {
											
											#$details .= ' ' . sprintf(__('%s to %s', 'booking-package'), $this->formatCost($responseCostInOption['min'], $currency), $this->formatCost($responseCostInOption['max'], $currency));
											#$detailsExcludedGuests .= ' ' . sprintf(__('%s to %s', 'booking-package'), $this->formatCost($responseCostInOption['min'], $currency), $this->formatCost($responseCostInOption['max'], $currency));
											$details .= ' ' . $this->formatCost($subtotalInOption, $currency);
											$detailsExcludedGuests .= ' ' . $this->formatCost($subtotalInOption, $currency);
											
										} else {
											
											#$details .= ' ' . $this->formatCost($costs[0], $currency);
											#$detailsExcludedGuests .= ' ' . $this->formatCost($costs[0], $currency);
											$details .= ' ' . $this->formatCost($subtotalInOption, $currency);
											$detailsExcludedGuests .= ' ' . $this->formatCost($subtotalInOption, $currency);
											
										}
										
									}
									**/
									
									if ($reflectService > 0) {
										
										foreach ($responseCostInOption['guests'] as $guestsInServiceKey => $guestsInService) {
											
											if (isset($guestsInService['content'])) {
												
												$details .= "\n " . $guestsInService['content'];
												
											}
											
										}
										
									}
									
									array_push($detailsList, $details);
									array_push($detailsListExcludedGuests, $detailsExcludedGuests);
									array_push($detailsListExcludedGuestsAndCosts, $detailsExcludedGuestsAndCosts);
									
								}
								
							}
							
						}
						
						$contents = str_replace('[service]', implode("\n", $detailsList), $contents);
						$contents = str_replace('[services]', implode("\n", $detailsList), $contents);
						$contents = str_replace('[servicesExcludedGuests]', implode("\n", $detailsListExcludedGuests), $contents);
						$contents = str_replace('[servicesExcludedGuestsAndCosts]', implode("\n", $detailsListExcludedGuestsAndCosts), $contents);
						
					} else {
						
						$contents = str_replace('[service]', $service, $contents);
						$contents = str_replace('[services]', $service, $contents);
						$contents = str_replace('[servicesExcludedGuests]', implode("\n", $detailsListExcludedGuests), $contents);
						$contents = str_replace('[servicesExcludedGuestsAndCosts]', implode("\n", $detailsListExcludedGuestsAndCosts), $contents);
						
					}
				
				}
				
				$visitorEmail = array();
				$visitorSMS = array();
				$content = "";
				for ($i = 0; $i < count($form); $i++) {
					
					if ($form[$i]['active'] == '') {
						
						continue;
						
					}
					
					$value = $form[$i]['value'];
					if (is_array($value)) {
						
						$value = implode("\r\n", $form[$i]['value']);
						
					}
					
					if ($emailFormat == "text") {
						
						$content .= $form[$i]['name'] . "\r\n" . $value . "\r\n";
						
					} else {
						
						//$content .= '<div style="width: 100%; display: table;"><div style="width: 30%; display: table-cell; vertical-align: middle;">' . $form[$i]['name'] . '</div><div style="width: 70%; display: table-cell; vertical-align: middle;">' . $value . '</div></div>';
						$safe_name = esc_html($form[$i]['name']);
    					$safe_val  = esc_html($value);
						$content .= '<div style="width: 100%; display: table;"><div style="width: 30%; display: table-cell; vertical-align: middle;">' . $safe_name . '</div><div style="width: 70%; display: table-cell; vertical-align: middle;">' . $safe_val . '</div></div>';
						
					}
					
					if ($form[$i]['isEmail'] == 'true' && !empty($form[$i]['value'])) {
						
						if (array_search($form[$i]['value'], $response['visitorEmail']) === false) {
							
							array_push($response['visitorEmail'], $form[$i]['value']);
							
						}
						
					}
					
					if (isset($form[$i]['isSMS']) && $form[$i]['isSMS'] == 'true' && !empty($form[$i]['value'])) {
						
						if (array_search($form[$i]['value'], $response['visitorSMS']) === false) {
							
							array_push($response['visitorSMS'], $form[$i]['value']);
							
						}
						
					}
					
				}
				
				$contents = str_replace('[customerDetails]', $content, $contents);
				
				for ($i = 0; $i < count($form); $i++) {
					
					$id = '[' . $form[$i]['id'] . ']';
					$value = $form[$i]['value'];
					if (is_array($value)) {
						
						$value = implode("\r\n", $form[$i]['value']);
						
					}
					
					$contents = str_replace($id, esc_html( $value ), $contents);
					
				}
				
				//if ($contentsKey == 'body' && $emailKey == 'admin' && $email_id != 'booking_deleted_notification') {
				if ($contentsKey == 'body' && $emailKey == 'admin') {
					
					$contents = str_replace('[customerDetailsUrl]', $customerDetailsUrl, $contents);
					
				}
				
				$contents = stripslashes($contents);
				
				if ($contentsKey == 'subject') {
					
					$emailSubject = $contents;
					
				} else {
					
					$emailBody = $contents;
					
				}
				
			}
			
			
			$response['emailSubject'] = $emailSubject;
			$response['emailBody'] = $emailBody;
			$response['servicesDetails'] = $servicesDetails;
			return $response;
			
		}

		protected function sendNotificationMail($type, $bookingID, $role, $to, $subject, $body, $headers, $attachments) {
			
			if ($type !== 'booking_reminder_notification') {
				
				return wp_mail($to, $subject, $body, $headers, $attachments);
				
			}
			
			$key = 'booking_package_reminder_accepted_' . intval($bookingID) . '_' . $role;
			if (get_transient($key) === 'yes') {
				
				return true;
				
			}
			
			if (!wp_mail($to, $subject, $body, $headers, $attachments)) {
				
				return false;
				
			}
			
			if (!set_transient($key, 'yes', 15 * DAY_IN_SECONDS) && get_transient($key) !== 'yes') {
				
				error_log('[Booking Package] Failed to record reminder acceptance: ' . $key);
				
			}
			
			return true;
			
		}
		
    	protected function createEmailMessage($accountKey, $email_id, $bookingID) {
			
			global $wpdb;
			
			$enableEmail = 0;
			$enableSMS = 0;
			$attachICalendarInEmail = 0;
			$notifyAdministrator = 1;
			$calendarAccount = $this->getCalendarAccount($accountKey);
			$to = trim( get_option($this->prefix . "email_to", '') );
			if (!empty($to) || !empty($calendarAccount['email_to'])) {
				
				$to = explode(',', str_replace(" ", "", $to) );
				$calendarToEmail = array();
				if (!empty($calendarAccount['email_to']) ) {
					
					$calendarToEmail = explode(',', str_replace(" ", "", trim($calendarAccount['email_to']) ) );
					
				}
				$to_emails = array_merge($to, $calendarToEmail);
				$to_emails = array_values($to_emails);
				$to_emails = array_unique($to_emails);
				$to_emails = array_filter($to_emails, function ($value) {
					
					return $value !== null && trim($value) !== '';
					
				});
				$to = implode(',', $to_emails);
				
			}
			
			if (empty($to)) {
				
				$to = get_bloginfo('admin_email');
				
			}
			
			$from = $this->emailFormat(get_option($this->prefix . "email_from", null), get_option($this->prefix . "email_title_from", null));
			if (!empty($calendarAccount['email_from'])) {
				
				$from = $this->emailFormat($calendarAccount['email_from'], $calendarAccount['email_from_title']);
				
			}
			
			if (empty($from)) {
				
				$from = $this->emailFormat(get_bloginfo('admin_email'), get_bloginfo('name'));
				
			}
			
			$customer = $this->getCustomer($bookingID, null);
			$local = $customer['locale'];
			$table_name = $wpdb->prefix . "booking_package_email_settings";
			$sql = $wpdb->prepare(
				"SELECT * FROM " . $table_name . " WHERE `accountKey` = %d AND `mail_id` = %s;", 
				array(intval($accountKey), $email_id)
			);
			$row = $wpdb->get_row($sql, ARRAY_A);
			if (!is_array($row)) {
				
				return array('sendVisitor' => false);
				
			}
			
			$event_data = array(
				'ical_subject' => !empty($row['subjectForIcalendar']) ? $row['subjectForIcalendar'] : $row['subject'],
				'ical_location' => $row['locationForIcalendar'],
				'ical_description' => htmlspecialchars_decode((string)($row['contentForIcalendar'] ?? ''), ENT_QUOTES|ENT_HTML5),
			);
			$string_array = array('customer_email_subject' => $row['subject'], 'customer_email_body' => $row['content'], 'admin_email_subject' => $row['subjectForAdmin'], 'admin_email_body' => $row['contentForAdmin'], 'ical_subject' => $event_data['ical_subject'], 'ical_location' => $row['locationForIcalendar'], 'ical_description' => $row['contentForIcalendar'],  'options' => array() );
			$translated_texts = apply_filters('booking_package_get_translate_text', $string_array, 'notification', $row['mail_id'], intval($accountKey), $local);
            if (is_array($translated_texts) && array_key_exists('customer_email_subject', $translated_texts) && array_key_exists('customer_email_body', $translated_texts) && array_key_exists('admin_email_subject', $translated_texts) && array_key_exists('admin_email_body', $translated_texts) && array_key_exists('ical_subject', $translated_texts) && array_key_exists('ical_location', $translated_texts) && array_key_exists('ical_description', $translated_texts) ) {
				
				$row['subject'] = $translated_texts['customer_email_subject'];
				$row['content'] = $translated_texts['customer_email_body'];
				$row['subjectForAdmin'] = $translated_texts['admin_email_subject'];
				$row['contentForAdmin'] = $translated_texts['admin_email_body'];
				
				$event_data['ical_subject'] = !empty($translated_texts['ical_subject']) ? $translated_texts['ical_subject'] : $row['subject'];
				$event_data['ical_location'] = $translated_texts['ical_location'];
				$event_data['ical_description'] = htmlspecialchars_decode((string)($translated_texts['ical_description'] ?? ''), ENT_QUOTES|ENT_HTML5);
				
            }
            
			$emailSubject = $row['subject'];
			$emailBody = $row['content'];
			$emailFormat = $row['format'];
			$enableEmail = intval($row['enable']);
			$enableSMS = intval($row['enableSMS']);
			$attachICalendarInEmail = intval($row['attachICalendar']);
			$notifyAdministrator = intval($row['notifyAdministrator']);
			if (empty($row['subjectForAdmin'])) {
				
				$row['subjectForAdmin'] = $row['subject'];
				
			}
			
			if (empty($row['contentForAdmin'])) {
				
				$row['contentForAdmin'] = $row['content'];
				
			}
			
			$sendEamilList = array(
				'visitor' => array("subject" => $row['subject'], 'content' => $row['content']),
				'admin' => array("subject" => $row['subjectForAdmin'], 'content' => $row['contentForAdmin']),
			);
			
			if ($enableEmail == 0 && $enableSMS == 0) {
				
				return null;
				
			}
			
			
			/**
			for ($i = 0; $i < count($email_id); $i++) {
				
				$sql = $wpdb->prepare(
					"SELECT * FROM " . $table_name . " WHERE `accountKey` = %d AND `mail_id` = %s;", 
					array(intval($accountKey), $email_id[$i])
				);
				$row = $wpdb->get_row($sql, ARRAY_A);
				
				$string_array = array('customer_email_subject' => $row['subject'], 'customer_email_body' => $row['content'], 'admin_email_subject' => $row['subjectForAdmin'], 'admin_email_body' => $row['contentForAdmin'], 'options' => array() );
				$translated_texts = apply_filters('booking_package_get_translate_text', $string_array, 'notification', $row['mail_id'], intval($accountKey), get_locale() );
	            if (is_array($translated_texts) && array_key_exists('customer_email_subject', $translated_texts) && array_key_exists('customer_email_body', $translated_texts) && array_key_exists('admin_email_subject', $translated_texts) && array_key_exists('admin_email_body', $translated_texts) ) {
					
					$row['subject'] = $translated_texts['customer_email_subject'];
					$row['content'] = $translated_texts['customer_email_body'];
					$row['subjectForAdmin'] = $translated_texts['admin_email_subject'];
					$row['contentForAdmin'] = $translated_texts['admin_email_body'];
					
	            }
	            
	            
				$emailSubject = $row['subject'];
				$emailBody = $row['content'];
				$emailFormat = $row['format'];
				$enableEmail = intval($row['enable']);
				$enableSMS = intval($row['enableSMS']);
				$attachICalendarInEmail = intval($row['attachICalendar']);
				$notifyAdministrator = intval($row['notifyAdministrator']);
				if (empty($row['subjectForAdmin'])) {
					
					$row['subjectForAdmin'] = $row['subject'];
					
				}
				
				if (empty($row['contentForAdmin'])) {
					
					$row['contentForAdmin'] = $row['content'];
					
				}
				
				$sendEamilList = array(
					'visitor' => array("subject" => $row['subject'], 'content' => $row['content']),
					'admin' => array("subject" => $row['subjectForAdmin'], 'content' => $row['contentForAdmin']),
				);
				
				if ($enableEmail == 0 && $enableSMS == 0) {
					
					return null;
					
				}
				
			}
			**/
			
			if ($notifyAdministrator === 0) {
				
				unset($sendEamilList['admin']);
				
			}
			
			$responseList = array('body' => null, 'to' => $to, 'from' => $from, 'sendVisitor' => null, 'sendControl' => null, 'headers' => array(), 'visitorEmail' => array(), 'response' => array(), 'params' => array(), 'enabledSMS' => $enableSMS);
			foreach ((array) $sendEamilList as $emailKey => $target) {
				
				$emailSubject = $target['subject'];
				$emailSubject = stripslashes($emailSubject);
				$emailBody = $target['content'];
				
				$emailBody = htmlspecialchars_decode($emailBody, ENT_QUOTES|ENT_HTML5);
				if ($emailFormat != "text") {
					
					$emailBody = str_replace(array("\r\n", "\r", "\n"), '', $emailBody);
					
				}
				
				if (strpos($emailBody, '[stop_email]') !== false) {
					
					continue;
					
				}
				
				$emailData = array('subject' => $emailSubject, 'body' => $emailBody);
				
				$notificationContents = $this->getNotificationContents($calendarAccount, $customer, $email_id, $emailKey, $emailData, $emailFormat);
				$emailSubject = $notificationContents['emailSubject'];
				$emailBody = $notificationContents['emailBody'];
				$visitorEmail = $notificationContents['visitorEmail'];
				$visitorSMS = $notificationContents['visitorSMS'];
				$smsBody = strip_tags($emailBody);
				
				$emailSubject = str_replace(array("\r\n", "\r", "\n"), '', $emailSubject);
				
				$headers = array("From: " . $from . "\r\n", "Reply-To: " . $from . "\r\n");
				$attachments = array();
				$attachICalendar = array();
				if ($attachICalendarInEmail === 1 && $email_id !== 'booking_cancellation_notification' && $email_id !== 'booking_deleted_notification') {
					
					$ical = new booking_package_iCal($this->prefix, $this->pluginName, $this->currencies);
					$attachICalendar = $ical->attachICalendar($calendarAccount, $event_data, $email_id, $bookingID, null, 'attach');
					if ($attachICalendar['status'] === true) {
						
						array_push($attachments, $attachICalendar['temp_file']);
						
					}
					
				}
				
				if ($emailFormat == "text") {
					
					$emailBody = strip_tags($emailBody);
					
				} else {
					
					array_push($headers, "Content-Type: text/html; charset=UTF-8");
					$emailBody = nl2br($emailBody);
					
				}
				
				$responseList['body'] = $emailBody;
				$responseList['headers'] = $headers;
				$responseList['visitorEmail'] = $visitorEmail;
				if (function_exists('mb_language')) {
					
					mb_language("uni");
					
				}
				
				if (function_exists('mb_internal_encoding')) {
					
					mb_internal_encoding("UTF-8");
					
				}
				
				if ($enableEmail == 1) {
					/**
					if (count($visitorEmail) != 0 && $emailKey == 'visitor') {
						
						$sendVisitor = wp_mail($visitorEmail, $emailSubject, $emailBody, $headers, $attachments);
						$responseList['sendVisitor'] = $sendVisitor;
						
					} else if ($emailKey == 'admin') {
						
						if (!empty($to)) {
							
							$sendControl = wp_mail($to, $emailSubject, $emailBody, $headers, $attachments);
							$responseList['sendControl'] = $sendControl;
							
						}
						
					}
					*/
					if (count($visitorEmail) != 0 && $emailKey == 'visitor') {
						
						$sendVisitor = $this->sendNotificationMail($email_id, $bookingID, 'visitor', $visitorEmail, $emailSubject, $emailBody, $headers, $attachments);
						$responseList['sendVisitor'] = $sendVisitor;
						
					} else if ($email_id === 'booking_reminder_notification' && $emailKey === 'visitor') {
						
						error_log('[Booking Package] Missing reminder recipient for key=' . intval($bookingID));
						$responseList['sendVisitor'] = false;
						
					} else if ($emailKey == 'admin') {
						
						if (!empty($to)) {
							
							$sendControl = $this->sendNotificationMail($email_id, $bookingID, 'admin', $to, $emailSubject, $emailBody, $headers, $attachments);
							$responseList['sendControl'] = $sendControl;
							
						}
						
					}
					
				}
				
				if ($attachICalendarInEmail === 1 && isset($attachICalendar['status']) && $attachICalendar['status'] === true) {
					
					unlink($attachICalendar['temp_file']);
					
				}
				
				if ($enableSMS == 1 && $emailKey == 'visitor') {
					
					$responseList['twilioSMS'] = $this->twilioSMS($visitorSMS, $smsBody);
					
				}
				
			}
			
			return $responseList;
			
		}
		
		protected function sendMessagingServices($calendarAccount, $customers, $subject, $body) {
			
			$messagingServices = $calendarAccount['messagingService'];
			
			if ($messagingServices === 'whatsApp') {
				
				$this->sendWhatsApp($customers, $body);
				
			} else if ($messagingServices === 'twilio') {
				
				$response = $this->twilioSMS($customers, $body);
				
			}
			
		}
		
		protected function sendWhatsApp($customers, $body) {
			
			return false;
			
		}
		
		protected function twilioSMS($visitorSMS, $body) {
			
			$body = str_replace(PHP_EOL, "\n", $body);
			
			$twilio_active = get_option($this->prefix . "twilio_active", 0);
			$twilio_sendingMethod = get_option($this->prefix . "twilio_sendingMethod", "phoneNumber");
			$twilio_sid = get_option($this->prefix . "twilio_sid", null);
			$twilio_service_sid = get_option($this->prefix . "twilio_service_sid", null);
			$twilio_token = get_option($this->prefix . "twilio_token", null);
			$twilio_countryCode = get_option($this->prefix . "twilio_countryCode", '');
			$twilio_number = get_option($this->prefix . "twilio_number", null);
			if (intval($twilio_active) == 1 && !empty($twilio_sid) && !empty($twilio_token)) {
				
				for ($i = 0; $i < count($visitorSMS); $i++) {
					
					$phoneNumber = $twilio_countryCode . $visitorSMS[$i];
					if (preg_match( '/^\+/', $visitorSMS[$i])) {
						
						$phoneNumber = $visitorSMS[$i];
						
					}
					$phoneNumber = preg_replace('/[- ()]/', '', $phoneNumber);
					
					$send = true;
					$params = array();
					if ($twilio_sendingMethod == 'phoneNumber' && !empty($twilio_number)) {
						
						$twilio_number = preg_replace('/[- ()]/', '', $twilio_number);
						$params = array('Body' => $body, 'From' => $twilio_number, 'To' => $phoneNumber);
						
					} else if ($twilio_sendingMethod == 'senderID') {
						
						$params = array('Body' => $body, 'To' => $phoneNumber, 'MessagingServiceSid' => $twilio_service_sid);
						
					} else {
						
						$send = false;
						
					}
					
					if ($send === true) {
						
						$args = array(
							'method' => 'POST',
							'timeout' => $this->request_timeout, 
							'body' => $params,
							'headers' => array(
								'Authorization' => 'Basic ' . base64_encode($twilio_sid . ':' . $twilio_token)
							)
						);
						$response = wp_remote_request("https://api.twilio.com/2010-04-01/Accounts/". $twilio_sid . "/Messages.json", $args);
						$statusCode = wp_remote_retrieve_response_code($response);
        				$response = json_decode(wp_remote_retrieve_body($response), true);
						
					} else {
						
						#return false;
						
					}
					
				}
				
				return true;
				
			} else {
				
				return false;
				
			}
			
		}
		
		public function sendMail($user_email, $subject, $body, $emailFormat = 'text', $accountKey = null){
			
			$to = get_option($this->prefix . "email_to", null);
			$from = $this->emailFormat(get_option($this->prefix . "email_from", null), get_option($this->prefix . "email_title_from", null));
			
			if (!is_null($accountKey)) {
				
				$calendarAccount = $this->getCalendarAccount($accountKey);
				if (!empty($calendarAccount['email_to'])) {
					
					$to = $calendarAccount['email_to'];
					
				}
				
				if (!empty($calendarAccount['email_from'])) {
					
					$from = $this->emailFormat($calendarAccount['email_from'], $calendarAccount['email_from_title']);
					
				}
				
			}
			
			if (empty($to)) {
				
				$to = get_bloginfo('admin_email');
				
			}
			
			if (empty($from)) {
				
				$from = $this->emailFormat(get_bloginfo('admin_email'), get_bloginfo('name'));
				
			}
			
			$headers = array("From: ".$from."\r\n", "Return-Path: ".$from."\r\n", "Reply-To: ".$from."\r\n");
			if ($emailFormat === 'html') {

				$headers[] = "Content-Type: text/html; charset=UTF-8\r\n";

			}
			$responseList = array('body' => $body, 'to' => $to, 'from' => $from, 'sendVisitor' => null, 'headers' => $headers, 'visitorEmail' => null, 'response' => array(), 'params' => array());
			
			if (function_exists('mb_language')) {
				
				mb_language("uni");
				
			}
			
			if (function_exists('mb_internal_encoding')) {
				
				mb_internal_encoding("UTF-8");
				
			}
			
			$sendVisitor = false;
			$sendVisitor = wp_mail($user_email, $subject, $body, $headers);
			$responseList['sendVisitor'] = $sendVisitor;
			return $responseList;
			
		}
		
		protected function sendUserNotificationEmail($eventType, $userData, $accountKey = null) {

			$allowedTypes = array('registered', 'updated', 'deleted');
			if (!in_array($eventType, $allowedTypes, true)) {

				return false;

			}

			$rawOption = get_option('_' . $this->prefix . 'user_email_' . $eventType, null);
			if (empty($rawOption)) {

				return false;

			}

			$template = json_decode($rawOption, true);
			if (!is_array($template) || !isset($template['enable']) || intval($template['enable']) !== 1) {

				return false;

			}

			$format = (isset($template['format']) && $template['format'] === 'html') ? 'html' : 'text';
			$userEmail = isset($userData['user_email']) ? sanitize_email($userData['user_email']) : '';
			$replacements = array(
				'[id]' => isset($userData['user_id']) ? strval(intval($userData['user_id'])) : '',
				'[user_login]' => isset($userData['user_login']) ? strval($userData['user_login']) : '',
				'[user_email]' => $userEmail,
			);

			if (isset($userData['profile']) && is_array($userData['profile'])) {

				foreach ($userData['profile'] as $fieldType => $fields) {

					if (!is_array($fields)) {

						continue;

					}
					foreach ($fields as $fieldId => $fieldItem) {

						if ($fieldId === 'user_pass') {

							continue;

						}
						$val = '';
						if (is_array($fieldItem) && array_key_exists('value', $fieldItem)) {

							$val = is_array($fieldItem['value']) ? implode(', ', $fieldItem['value']) : strval($fieldItem['value']);

						} else if (is_scalar($fieldItem)) {

							$val = strval($fieldItem);

						}
						$replacements['[' . $fieldId . ']'] = $val;

					}

				}

			}

			$renderText = function($rawText, $isHtml) use ($replacements) {

				$text = html_entity_decode(strval($rawText), ENT_QUOTES | ENT_HTML5, 'UTF-8');
				foreach ($replacements as $tag => $val) {

					$safeVal = $isHtml ? nl2br(esc_html($val)) : $val;
					$text = str_replace($tag, $safeVal, $text);

				}
				return $text;

			};

			$result = array('user' => null, 'admin' => null);
			$adminTo = null;
			if (!empty($userEmail) && is_email($userEmail)) {

				$subject = $renderText(isset($template['subject']) ? $template['subject'] : '', false);
				$content = $renderText(isset($template['content']) ? $template['content'] : '', $format === 'html');
				$result['user'] = $this->sendMail($userEmail, $subject, $content, $format, $accountKey);
				if (isset($result['user']['to'])) {

					$adminTo = $result['user']['to'];

				}

			}

			if (isset($template['notifyAdministrator']) && intval($template['notifyAdministrator']) === 1) {

				if (empty($adminTo)) {

					$adminTo = get_option($this->prefix . 'email_to', '');
					if (empty($adminTo)) {

						$adminTo = get_bloginfo('admin_email');

					}

				}

				if (!empty($adminTo)) {

					$subjectForAdmin = $renderText(isset($template['subjectForAdmin']) ? $template['subjectForAdmin'] : '', false);
					$contentForAdmin = $renderText(isset($template['contentForAdmin']) ? $template['contentForAdmin'] : '', $format === 'html');
					$result['admin'] = $this->sendMail($adminTo, $subjectForAdmin, $contentForAdmin, $format, $accountKey);

				}

			}

			return $result;

		}
		
    	public function changeMaxAccountScheduleDay(){
    		
			global $wpdb;
			$maxAccountScheduleDay = get_option($this->prefix."maxAccountScheduleDay", 14);
			$unavailableDaysFromToday = get_option($this->prefix."unavailableDaysFromToday", 1);
			
        	$table_name = $wpdb->prefix . "booking_package_calendar_accounts";
			#$sql = $wpdb->prepare("SELECT * FROM `".$table_name."`;", array());
			$rows = $wpdb->get_results("SELECT * FROM `".$table_name."`;", ARRAY_A);
			foreach ((array) $rows as $row) {
				
				$bool = $wpdb->update(
					$table_name,
					array(
						'maxAccountScheduleDay' => intval($maxAccountScheduleDay),
						'unavailableDaysFromToday' => intval($unavailableDaysFromToday),
					),
					array('key' => intval($row['key'])),
					array('%d', '%d'),
					array('%d')
				);
				
			}
    		
    	}
        
		public function booking_notification() {
			
			if (has_filter('booking_package_schedule_booking_notification')) {
                
                return apply_filters('booking_package_schedule_booking_notification', array('status' => false));
                
            }
			
			global $wpdb;
			$calendarAccountList = $this->getCalendarAccountListData();
			for ($i = 0; $i < count($calendarAccountList); $i++) {
				
				$calendarAccount = $calendarAccountList[$i];
				if ($calendarAccount['status'] != 'open') {
					
					continue;
					
				}
				
				date_default_timezone_set($calendarAccount['timezone']);
				$current_reminder_notification_time = intval($calendarAccount['bookingReminder']);
				$reminder_notification_time = apply_filters( 'booking_package_override_reminder_notification_time', $current_reminder_notification_time, intval($calendarAccount['key']) );
				$max_reminder_minutes = 14 * 1440;
				if ( !is_numeric( $reminder_notification_time ) || $reminder_notification_time < 60 || $reminder_notification_time > $max_reminder_minutes || $reminder_notification_time % 60 !== 0 ) {
					
					$reminder_notification_time = $current_reminder_notification_time;
					
				} else {
					
					$reminder_notification_time = intval($reminder_notification_time);
					
				}
				
				$unixTime = date('U') + $reminder_notification_time * 60;
				$month = date('m', $unixTime);
				$day = date('d', $unixTime);
				$year = date('Y', $unixTime);
				$hour = date('H', $unixTime);
				
				$table_name = $wpdb->prefix . "booking_package_email_settings";
				$sql = $wpdb->prepare(
					"SELECT * FROM ".$table_name." WHERE `accountKey` = %d AND `mail_id` = %s;", 
					array(intval($calendarAccount['key']), 'booking_reminder_notification')
				);
				$row = $wpdb->get_row($sql, ARRAY_A);
				if (empty($row) || (intval($row['enable']) == 0 && intval($row['enableSMS']) == 0)) {
					
					if (empty($row)) {
						
						error_log('[Booking Package] Reminder email settings not found for accountKey=' . intval($calendarAccount['key']));
						
					}
					continue;
					
				}
				
				$table_name = $wpdb->prefix . "booking_package_booked_customers";
				$sql = $wpdb->prepare(
					"SELECT * FROM `" . $table_name . "` WHERE `status` = 'approved' AND `bookingReminder` = 0 AND `accountKey` = %d AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d;", 
					array(
						intval($calendarAccount['key']),
						intval(date('U')),
						intval(mktime($hour, 59, 59, $month, $day, $year)),
					)
				);
				$rows = $wpdb->get_results($sql, ARRAY_A);
				if (!is_null($rows)) {
					
					foreach ((array) $rows as $row) {
						
						$bookingKey = intval($row['key']);
						$reminderLockName = 'bp_reminder_' . $bookingKey;
						$lockAcquired = intval($wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 0);", array($reminderLockName))));
						if ($lockAcquired !== 1) {
							
							continue;
							
						}
						
						try {
							
							$currentFlag = $wpdb->get_var($wpdb->prepare(
								"SELECT `bookingReminder` FROM `" . $table_name . "` WHERE `key` = %d;",
								array($bookingKey)
							));
							if (intval($currentFlag) !== 0) {
								
								continue;
								
							}
							
							$email = $this->createEmailMessage($calendarAccount['key'], 'booking_reminder_notification', $bookingKey);
							$mailFailed = !is_array($email) || ($email['sendVisitor'] ?? null) === false || ($email['sendControl'] ?? null) === false;
							if ($mailFailed) {
								
								error_log('[Booking Package] Reminder email delivery failed for key=' . $bookingKey);
								continue;
								
							}
							if (is_array($email) && empty($email['visitorEmail']) && empty($email['enabledSMS'])) {
								
								error_log('[Booking Package] Reminder skipped: no visitor email for key=' . $bookingKey);
								
							}
							
							$updated = $wpdb->update(
								$table_name,
								array('bookingReminder' => 1),
								array('key' => $bookingKey),
								array('%d'),
								array('%d')
							);
							
							if ($updated === false) {
								
								error_log('[Booking Package] Failed to update bookingReminder for key=' . $bookingKey . ': ' . $wpdb->last_error);
								
							} else if ($updated === 1) {
								
								foreach (array('visitor', 'admin') as $role) {
									
									delete_transient('booking_package_reminder_accepted_' . $bookingKey . '_' . $role);
									
								}
								
							}
							
						} finally {
							
							$wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s);", array($reminderLockName)));
							
						}
						
					}
					
				}
				
			}
			
		}
		
		protected function jsonDecodeForGuests($json) {
			
			$responseGuests = json_decode($json, true);
			if (isset($responseGuests['guests']) === false) {
				
				$responseGuests['guests'] = null;
				
			}
			
			return $responseGuests;
			
		}
		
		public function getCustomer($bookingID, $token = null) {
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$sql = $wpdb->prepare("SELECT * FROM `" . $table_name . "` WHERE `key` = %d;", array(intval($bookingID)));
			$customer = $wpdb->get_row($sql, ARRAY_A);
			return $customer;
			
		}
		
		public function deleteCustomers() {
			
			$period = get_option($this->prefix . 'dataRetentionPeriod', 0);
			if (intval($period) <= 0) {
				
				return null;
				
			}
			
			$periodUnixTime = date('U') - ($period * 1440 * 60);
			
			global $wpdb;
			$table_name = $wpdb->prefix . "booking_package_booked_customers";
			$wpdb->query("START TRANSACTION");
			#$wpdb->query("LOCK TABLES `" . $table_name . "` WRITE");
			try {
				
				$sql = $wpdb->prepare(
					"DELETE FROM `" . $table_name . "` WHERE `scheduleUnixTime` <= %d;", 
					array(intval($periodUnixTime))
				);
				$wpdb->query($sql);
				$wpdb->query('COMMIT');
				#$wpdb->query('UNLOCK TABLES');
				
			} catch (Exception $e) {
				
				$wpdb->query('ROLLBACK');
				#$wpdb->query('UNLOCK TABLES');
				
			}/** finally {
				
				$wpdb->query('UNLOCK TABLES');
				
			}**/
			
		}
		
		public function getOnlyNumbers($value) {
			
			if (function_exists('mb_convert_kana')) {
                
                $value = mb_convert_kana($value, 'n');
                
            }
            $value = preg_replace('/[^0-9]/', '', $value);
            return $value;
		    
		}
		
		public function requestAjaxFrontEnd($prefix, $mode) {
			
        	$response = array('status' => 'error', 'mode' => $mode);
        	
        	if ($mode == $prefix . 'getReservationData') {
        		
				$response = $this->getReservationData(intval($_POST['month']), intval($_POST['day']), intval($_POST['year']), false, true);
        		
        	}
        	
        	if ($mode == $prefix . 'sendVerificationCode') {
        		
        		$response = $this->sendVerificationCode();
        		
        	}
        	
        	if ($mode == $prefix . 'checkVerificationCode') {
        		
        		$response = $this->checkVerificationCode();
        		
        	}
        	
        	if ($mode == 'getReservationData') {
        		
				$response = $this->getReservationData(intval($_POST['month']), intval($_POST['day']), intval($_POST['year']), false, true);
        		
        	}
        	
        	if ($mode == 'serachCoupons') {
        		
        		$response = $this->serachCoupons(intval($_POST['unixTime']), $_POST['couponID'], intval($_POST['accountKey']));
        		
        	}
        	
        	if ($mode == 'intentForStripe') {
        		
        		$response = $this->intentForStripe();
        		
        	}
        	
        	if ($mode == 'intentForStripeExpressCheckout') {
        		
        		$response = $this->intentForStripeExpressCheckout();
        		
        	}
        	
        	if ($mode == 'intentForStripeKonbini') {
        		
        		$response = $this->intentForStripeKonbini();
        		
        	}
        	
        	if ($mode == 'intentForStripePayPay') {
        		
        		$response = $this->intentForStripePayPay();
        		
        	}
        	
        	if ($mode == 'updateIntentForStripe') {
        		
        		#$response = $this->updateIntentForStripe();
        		
        	}
        	
        	if ($mode == 'sendBooking') {
        		
				$response = $this->sendBooking();
        		
        	}
        	
			if ($mode == 'createUser') {
				
				$response = $this->createUser(0, intval($_POST['accountKey']));
				
			}
			
			if ($mode == 'user_login_for_frontend') {
				
				$response = $this->user_login_for_frontend($_POST['user_login'], $_POST['user_password'], $_POST['remember']);
				
			}
			
			if ($mode == 'logout') {
				
				$response = $this->logout();
				
			}
			
			if ($mode == 'updateUser') {
				
				$response = $this->updateUser(0, $_POST['accountKey']);
				
			}
			
			if ($mode == 'deleteUser') {
				
				$response = $this->deleteUser(0);
				
			}
			
			if ($mode == 'cancelBookingData' && isset($_POST['key']) && isset($_POST['token'])) {
				
				$response = $this->cancelBookingData(intval($_POST['key']), $_POST['token'], 'canceled');
				
			}
			
			if ($mode == 'getUsersBookedList') {
				
				$user = $this->get_user();
				if (intval($user['status']) == 1 && intval($user['user']['current_member_id']) == intval($_POST['user_id'])) {
					
					$response = $this->getUsersBookedList($_POST['user_id'], $_POST['locale'], intval($_POST['offset']), true);
					$response['reload'] = 0;
					
				} else {
					
					$response = array('status' => 'error', 'reload' => 1);
					
				}
				
			}
			
			if ($mode == 'cancelUserBooking') {
				
				$user = $this->get_user();
				if (intval($user['status']) == 1 && intval($user['user']['current_member_id']) == intval($_POST['user_id'])) {
					
					$key = intval($_POST['key']);
					$token = sanitize_text_field($_POST['token']);
					$customer = $this->getCustomer($key);
					
					if ($customer && intval($customer['user_id']) === intval($user['user']['current_member_id'])) {
						
						$verifyCancellation = $this->verifyCancellation($customer, intval($user['user']['current_member_id']));
						
						if ($verifyCancellation['cancel'] === true) {
							
							$response = $this->updateStatus($key, $token, 'canceled');
							$response['reload'] = 0;
							
						} else {
							
							$response = array(
								'status' => 'error',
								'message' => __('Cancellation period has expired.', 'booking-package'),
								'reload' => 0
							);
							
						}
						
					} else {
						
						$response = array('status' => 'error', 'reload' => 1);
						
					}
					
					/**
					$response = $this->updateStatus(intval($_POST['key']), $_POST['token'], 'canceled');
					$response['reload'] = 0;
					**/

				} else {
					
					$response = array('status' => 'error', 'reload' => 1);
					
				}
				
			}
			
			return $response;
			
		}
		
	}
    
    
    
    
    
    
?>