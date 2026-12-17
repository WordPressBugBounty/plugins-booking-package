<?php
    if(!defined('ABSPATH')){
    	exit;
	}
    
    class booking_package_database {
        
        public $prefix = null;
        
        public $db_version = null;
        
        public $db_list = array();
        
        public $db_object = array();
        
        public function __construct($prefix, $db_version){
            
            $this->prefix = $prefix;
            $this->db_version = $db_version;
            
            global $wpdb;
			global $jal_db_version;
            $charset_collate = $wpdb->get_charset_collate();
            
            $table_name = $wpdb->prefix . 'booking_package_calendar_accounts';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"old_table_name" => $wpdb->prefix . 'booking_package_calendarAccount',
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"											=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"name"											=> "`name` VARCHAR(255) NOT NULL",
					"type"											=> "`type` VARCHAR(50) DEFAULT 'day'",
					"schedulesSharing"								=> "`schedulesSharing` INT(11) DEFAULT 0",
					"targetSchedules"								=> "`targetSchedules` INT(11) DEFAULT 0",
					"cost"											=> "`cost` INT(11) DEFAULT 0",
					"hotelChargeOnSunday"							=> "`hotelChargeOnSunday` INT(11) DEFAULT 0",
					"hotelChargeOnMonday"							=> "`hotelChargeOnMonday` INT(11) DEFAULT 0",
					"hotelChargeOnTuesday"							=> "`hotelChargeOnTuesday` INT(11) DEFAULT 0",
					"hotelChargeOnWednesday"						=> "`hotelChargeOnWednesday` INT(11) DEFAULT 0",
					"hotelChargeOnThursday"							=> "`hotelChargeOnThursday` INT(11) DEFAULT 0",
					"hotelChargeOnFriday"							=> "`hotelChargeOnFriday` INT(11) DEFAULT 0",
					"hotelChargeOnSaturday"							=> "`hotelChargeOnSaturday` INT(11) DEFAULT 0",
					"hotelChargeOnDayBeforeNationalHoliday"			=> "`hotelChargeOnDayBeforeNationalHoliday` INT(11) DEFAULT 0",
					"hotelChargeOnNationalHoliday"					=> "`hotelChargeOnNationalHoliday` INT(11) DEFAULT 0",
					"maximumNights"									=> "`maximumNights` INT(11) DEFAULT 0",
					"minimumNights"									=> "`minimumNights` INT(11) DEFAULT 0",
					"multipleRooms"									=> "`multipleRooms` INT(11) DEFAULT 0",
					"maxAccountScheduleDay" 						=> "`maxAccountScheduleDay` INT(11) DEFAULT 30",
					"unavailableDaysFromToday"						=> "`unavailableDaysFromToday` INT(11) DEFAULT 1",
					"autoPublish"									=> "`autoPublish` INT(11) DEFAULT 0",
					"numberOfRoomsAvailable"						=> "`numberOfRoomsAvailable` INT(11) DEFAULT 1",
					"numberOfPeopleInRoom"							=> "`numberOfPeopleInRoom` INT(11) DEFAULT 2",
					"includeChildrenInRoom" 						=> "`includeChildrenInRoom` INT(1) DEFAULT 0",
					"formatNightDay"								=> "`formatNightDay` INT(1) DEFAULT 0",
					"expressionsCheck"								=> "`expressionsCheck` INT(1) DEFAULT 0",
					"status"										=> "`status` VARCHAR(50) DEFAULT NULL",
					"courseTitle"									=> "`courseTitle` VARCHAR(255) DEFAULT NULL",
					"courseBool"									=> "`courseBool` INT(1) DEFAULT 0",
					"hasMultipleServices"							=> "`hasMultipleServices` INT(1) DEFAULT 0",
					"couponsBool"									=> "`couponsBool` INT(1) DEFAULT 0",
					"guestsBool"									=> "`guestsBool` INT(1) DEFAULT 0",
					/**
					"minimumGuests"									=> "`minimumGuests` VARCHAR(255) DEFAULT '{}'",
					"maximumGuests"									=> "`maximumGuests` VARCHAR(255) DEFAULT '{}'",
					**/
					"limitNumberOfGuests"							=> "`limitNumberOfGuests` VARCHAR(255) DEFAULT '{}'",
					"created"										=> "`created` INT(11) DEFAULT NULL",
					"googleCalendarID"								=> "`googleCalendarID` VARCHAR(255) DEFAULT NULL",
					"idForGoogleWebhook"							=> "`idForGoogleWebhook` VARCHAR(255) DEFAULT NULL",
					"expirationForGoogleWebhook"					=> "`expirationForGoogleWebhook` INT(1) DEFAULT 0",
					"uploadDate"									=> "`uploadDate` INT(11) DEFAULT NULL",
					"enableFixCalendar" 							=> "`enableFixCalendar` INT(11) DEFAULT 0",
					"yearForFixCalendar"							=> "`yearForFixCalendar` INT(11) DEFAULT 0",
					"monthForFixCalendar"							=> "`monthForFixCalendar` INT(11) DEFAULT 0",
					"displayRemainingCapacity"						=> "`displayRemainingCapacity` INT(11) DEFAULT 0",
					"subscriptionIdForStripe"						=> "`subscriptionIdForStripe` VARCHAR(255) DEFAULT ''",
					"enableSubscriptionForStripe"					=> "`enableSubscriptionForStripe` INT(11) DEFAULT 0",
					"termsOfServiceForSubscription" 				=> "`termsOfServiceForSubscription` VARCHAR(255) DEFAULT ''",
					"enableTermsOfServiceForSubscription"			=> "`enableTermsOfServiceForSubscription` INT(11) DEFAULT 0",
					"privacyPolicyForSubscription"					=> "`privacyPolicyForSubscription` VARCHAR(255) DEFAULT ''",
					"enablePrivacyPolicyForSubscription"			=> "`enablePrivacyPolicyForSubscription` INT(11) DEFAULT 0",
					"displayRemainingCapacityInCalendar"			=> "`displayRemainingCapacityInCalendar` INT(1) DEFAULT 0",
					"displayThresholdOfRemainingCapacity"			=> "`displayThresholdOfRemainingCapacity` INT(3) DEFAULT 50",
					"displayRemainingCapacityInCalendarAsNumber"	=> "`displayRemainingCapacityInCalendarAsNumber` INT(1) DEFAULT 0",
					"displayRemainingCapacityHasMoreThenThreshold"	=> "`displayRemainingCapacityHasMoreThenThreshold` VARCHAR(255) DEFAULT ''",
					"displayRemainingCapacityHasLessThenThreshold"	=> "`displayRemainingCapacityHasLessThenThreshold` VARCHAR(255) DEFAULT ''",
					"displayRemainingCapacityHas0"					=> "`displayRemainingCapacityHas0` VARCHAR(255) DEFAULT ''",
					"startOfWeek"									=> "`startOfWeek` INT(1) DEFAULT 0",
					"ical"											=> "`ical` INT(1) DEFAULT 0",
					"icalToken"										=> "`icalToken` VARCHAR(255) DEFAULT '0'",
					"syncPastCustomersForIcal"						=> "`syncPastCustomersForIcal` INT(10) DEFAULT 7",
					"cancellationOfBooking"							=> "`cancellationOfBooking` INT(1) DEFAULT 0",
					"displayDetailsOfCanceled"						=> "`displayDetailsOfCanceled` INT(1) DEFAULT 1",
					"allowCancellationVisitor"						=> "`allowCancellationVisitor` INT(1) DEFAULT 0",
					"allowCancellationUser"							=> "`allowCancellationUser` INT(1) DEFAULT 0",
					"refuseCancellationOfBooking"					=> "`refuseCancellationOfBooking` VARCHAR(20) DEFAULT 'not_refuse'",
					"preparationTime"								=> "`preparationTime` INT(1) DEFAULT 0",
					"positionPreparationTime"						=> "`positionPreparationTime` VARCHAR(20) DEFAULT 'before_after'",
					"timezone"										=> "`timezone` VARCHAR(100) DEFAULT 'none'",
					"flowOfBooking"									=> "`flowOfBooking` VARCHAR(100) DEFAULT 'calendar'",
					"paymentMethod"									=> "`paymentMethod` TEXT DEFAULT NULL",
					"email_from"									=> "`email_from` VARCHAR(255) DEFAULT NULL",
					"email_to"										=> "`email_to` VARCHAR(255) DEFAULT NULL",
					"email_from_title"								=> "`email_from_title` VARCHAR(255) DEFAULT NULL",
					"email_to_title"								=> "`email_to_title` VARCHAR(255) DEFAULT NULL",
					"servicesPage"									=> "`servicesPage` INT(11) DEFAULT NULL",
					"calenarPage"									=> "`calenarPage` INT(11) DEFAULT NULL",
					"schedulesPage"									=> "`schedulesPage` INT(11) DEFAULT NULL",
					"visitorDetailsPage"							=> "`visitorDetailsPage` INT(11) DEFAULT NULL",
					"confirmDetailsPage"							=> "`confirmDetailsPage` INT(11) DEFAULT NULL",
					"thanksPage"									=> "`thanksPage` INT(11) DEFAULT NULL",
					"redirectPage"									=> "`redirectPage` INT(11) DEFAULT NULL",
					"redirectURL"									=> "`redirectURL` VARCHAR(255) DEFAULT NULL",
					"redirectMode"									=> "`redirectMode` VARCHAR(255) DEFAULT 'page'",
					"blockSameTimeBookingByUser"					=> "`blockSameTimeBookingByUser` INT(1) DEFAULT 0",
					"bookingVerificationCode"						=> "`bookingVerificationCode` VARCHAR(20) DEFAULT 'false'",
					"bookingVerificationCodeToUser"					=> "`bookingVerificationCodeToUser` VARCHAR(20) DEFAULT 'false'",
					"bookingReminder"								=> "`bookingReminder` INT(11) DEFAULT 60",
					"insertConfirmedPage"							=> "`insertConfirmedPage` INT(1) DEFAULT 0",
					"attachICalendar"								=> "`attachICalendar` INT(1) DEFAULT 0",
					"messagingService"								=> "`messagingService` VARCHAR(255) DEFAULT NULL",
					"customizeLabelsBool"							=> "`customizeLabelsBool` INT(1) DEFAULT 0",
					"customizeLabels"								=> "`customizeLabels` TEXT DEFAULT NULL",
					"customizeButtonsBool"							=> "`customizeButtonsBool` INT(1) DEFAULT 0",
					"customizeButtons"								=> "`customizeButtons` TEXT DEFAULT NULL",
					"customizeLayoutsBool"							=> "`customizeLayoutsBool` INT(1) DEFAULT 0",
					"customizeLayouts"								=> "`customizeLayouts` TEXT DEFAULT NULL",
					"maxBookingSlotsPerDay"							=> "`maxBookingSlotsPerDay` TEXT DEFAULT NULL",
					"aiAgentMode"									=> "`aiAgentMode` VARCHAR(32) NOT NULL DEFAULT 'disabled'",
					"aiAgentNotes"									=> "`aiAgentNotes` TEXT DEFAULT NULL",
				),
			);
			
			$table_name = $wpdb->prefix . 'booking_package_template_schedules';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"old_table_name" => $wpdb->prefix . 'booking_package_templateSchedule',
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"			=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"	=> "`accountKey` INT(11) NOT NULL",
					"weekKey"		=> "`weekKey` INT(11) NOT NULL",
					"hour"			=> "`hour` INT(11) NOT NULL",
					"min"			=> "`min` INT(11) NOT NULL",
					"title" 		=> "`title` VARCHAR(255) DEFAULT NULL",
					"cost"			=> "`cost` INT DEFAULT NULL",
					"capacity"		=> "`capacity` INT(11) NOT NULL",
					"deadlineTime"	=> "`deadlineTime` INT(11) NOT NULL DEFAULT 0",
					"stop"			=> "`stop` VARCHAR(255) DEFAULT NULL",
					"holiday"		=> "`holiday` VARCHAR(255) DEFAULT NULL",
					"uploadDate"	=> "`uploadDate` INT(11) DEFAULT NULL",
				),
			);
			
			          	
			$table_name = $wpdb->prefix . 'booking_package_schedules';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"old_table_name" => $wpdb->prefix . 'booking_package_schedule',
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"					=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"			=> "`accountKey` INT(11) NOT NULL",
					"unixTime"				=> "`unixTime` INT(11) NOT NULL",
					"year"					=> "`year` INT(11) NOT NULL",
					"month" 				=> "`month` INT(11) NOT NULL",
					"day"					=> "`day` INT(11) NOT NULL",
					"weekKey"				=> "`weekKey` INT(11) NOT NULL",
					"hour"					=> "`hour` INT(11) NOT NULL",
					"min"					=> "`min` INT(11) NOT NULL",
					"title" 				=> "`title` VARCHAR(255) DEFAULT NULL",
					"status" 				=> "`status` VARCHAR(255) DEFAULT 'open'",
					"cost"					=> "`cost` FLOAT DEFAULT NULL",
					"bookingCount"			=> "`bookingCount` INT(11) DEFAULT 0",
					"capacity"				=> "`capacity` INT(11) NOT NULL",
					"remainder" 			=> "`remainder` INT(11) NOT NULL",
					"deadlineTime"			=> "`deadlineTime` INT(11) NOT NULL DEFAULT 0",
					"waitingRemainder"		=> "`waitingRemainder` INT(11) NOT NULL DEFAULT 0",
					"stop"					=> "`stop` VARCHAR(255) DEFAULT 'false'",
					"holiday"				=> "`holiday` VARCHAR(255) DEFAULT NULL",
					"uploadDate"			=> "`uploadDate` INT(11) DEFAULT NULL",
					"expirationDateTrigger"	=> "`expirationDateTrigger` VARCHAR(255) DEFAULT 'dateBooked'",
					"expirationDateStatus"	=> "`expirationDateStatus` INT(11) DEFAULT 0",
					"expirationDateFrom"	=> "`expirationDateFrom` INT(11) DEFAULT 0",
					"expirationDateTo"		=> "`expirationDateTo` INT(11) DEFAULT 0",
					"publishingDate"		=> "`publishingDate` INT(11) DEFAULT 0",
				),
			);
		                		        	
			$table_name = $wpdb->prefix . 'booking_package_services';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"old_table_name" => $wpdb->prefix . 'booking_package_courseData',
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"									=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"							=> "`accountKey` INT(11) NOT NULL",
					"name"									=> "`name` VARCHAR(255) DEFAULT NULL",
					"description"							=> "`description` TEXT DEFAULT NULL",
					"time"									=> "`time` INT(11) DEFAULT NULL",
					"cost"									=> "`cost` FLOAT DEFAULT NULL",
					"cost_1"								=> "`cost_1` FLOAT DEFAULT NULL",
					"cost_2"								=> "`cost_2` FLOAT DEFAULT NULL",
					"cost_3"								=> "`cost_3` FLOAT DEFAULT NULL",
					"cost_4"								=> "`cost_4` FLOAT DEFAULT NULL",
					"cost_5"								=> "`cost_5` FLOAT DEFAULT NULL",
					"cost_6"								=> "`cost_6` FLOAT DEFAULT NULL",
					"active"								=> "`active` VARCHAR(255) DEFAULT NULL",
					"target"								=> "`target` VARCHAR(255) DEFAULT 'visitors_users'", 
					"stopServiceUnderFollowingConditions"	=> "`stopServiceUnderFollowingConditions` VARCHAR(255) DEFAULT 'doNotStop'", 
					"doNotStopServiceAsException"			=> "`doNotStopServiceAsException` VARCHAR(255) DEFAULT 'hasNotException'", 
					"stopServiceForDayOfTimes"				=> "`stopServiceForDayOfTimes` VARCHAR(255) DEFAULT 'timeSlot'", 
					"stopServiceForSpecifiedNumberOfTimes"	=> "`stopServiceForSpecifiedNumberOfTimes` INT(11) DEFAULT 0", 
					"ranking"								=> "`ranking` INT(11) NOT NULL",
					"selectOptions" 						=> "`selectOptions` INT(11) DEFAULT 0",
					"options"								=> "`options` TEXT DEFAULT NULL",
					"timeToProvide" 						=> "`timeToProvide` TEXT DEFAULT NULL",
					"expirationDateTrigger"					=> "`expirationDateTrigger` VARCHAR(255) DEFAULT 'dateBooked'",
					"expirationDateStatus"					=> "`expirationDateStatus` INT(11) DEFAULT 0",
					"expirationDateFrom"					=> "`expirationDateFrom` INT(11) DEFAULT 0",
					"expirationDateTo"						=> "`expirationDateTo` INT(11) DEFAULT 0",
				),
			);
			
			$table_name = $wpdb->prefix . 'booking_package_guests';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"				=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"		=> "`accountKey` INT(11) NOT NULL",
					"active"			=> "`active` VARCHAR(255) DEFAULT 'true'",
					"name"				=> "`name` VARCHAR(255) DEFAULT NULL",
					"costInServices"	=> "`costInServices` VARCHAR(255) DEFAULT 'cost_1'",
					"target"			=> "`target` VARCHAR(255) DEFAULT 'adult'",
					"guestsInCapacity"	=> "`guestsInCapacity` VARCHAR(255) DEFAULT 'included'",
					"reflectService"	=> "`reflectService` INT(1) DEFAULT 0",
					"reflectAdditional"	=> "`reflectAdditional` INT(1) DEFAULT 0",
					"json"				=> "`json` TEXT DEFAULT NULL",
					"ranking"			=> "`ranking` INT(11) NOT NULL",
					"required"			=> "`required` INT(1) DEFAULT 0",
					"description"		=> "`description` TEXT DEFAULT NULL",
				),
			);
				
			$table_name = $wpdb->prefix . 'booking_package_form';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"				=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"		=> "`accountKey` INT(11) NOT NULL",
					"data"				=> "`data` TEXT DEFAULT NULL",
				),
			);
			
			$table_name = $wpdb->prefix . 'booking_package_email_settings';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"old_table_name" => $wpdb->prefix . 'booking_package_emailSetting',
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"					=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"			=> "`accountKey` INT(11) NOT NULL",
					"mail_id"				=> "`mail_id` VARCHAR(255) NOT NULL",
					"enable"				=> "`enable` INT(1) DEFAULT 1",
					"enableSMS"				=> "`enableSMS` INT(1) DEFAULT 0",
					"format"				=> "`format` VARCHAR(255) DEFAULT 'text'",
					"notifyAdministrator"	=> "`notifyAdministrator` INT(1) DEFAULT 1",
					"attachICalendar"		=> "`attachICalendar` INT(1) DEFAULT 0",
					"subject"				=> "`subject` VARCHAR(255) DEFAULT NULL",
					"content"				=> "`content` TEXT DEFAULT NULL",
					"subjectForAdmin"		=> "`subjectForAdmin` VARCHAR(255) DEFAULT NULL",
					"contentForAdmin"		=> "`contentForAdmin` TEXT DEFAULT NULL",
					"subjectForIcalendar"	=> "`subjectForIcalendar` TEXT DEFAULT NULL",
					"locationForIcalendar"	=> "`locationForIcalendar` TEXT DEFAULT NULL",
					"contentForIcalendar"	=> "`contentForIcalendar` TEXT DEFAULT NULL",
					"data"					=> "`data` TEXT DEFAULT NULL",
				),
			);
			     	
			$table_name = $wpdb->prefix . 'booking_package_booked_customers';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"old_table_name" => $wpdb->prefix . 'booking_package_userPraivateData',
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"							=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"reserveTime"					=> "`reserveTime` INT(11) NOT NULL",
					"remainderTime" 				=> "`remainderTime` INT(11) NULL",
					"remainderBool" 				=> "`remainderBool` VARCHAR(255) DEFAULT 'false'",
					"maintenanceTime"				=> "`maintenanceTime` INT(11) DEFAULT 0",
					"permission"					=> "`permission` VARCHAR(255) DEFAULT 'private'",
					"status"						=> "`status` VARCHAR(255) DEFAULT NULL",
					"type"							=> "`type` VARCHAR(255) DEFAULT 'day'",
					"accountKey"					=> "`accountKey` INT(11) NOT NULL",
					"accountName"					=> "`accountName` VARCHAR(255) DEFAULT NULL",
					"accountCost"					=> "`accountCost` INT(11) DEFAULT NULL",
					"checkIn"						=> "`checkIn` INT(11) DEFAULT 0",
					"checkOut"						=> "`checkOut` INT(11) DEFAULT 0",
					"scheduleUnixTime"				=> "`scheduleUnixTime` INT(11) DEFAULT 0",
					"scheduleWeek"					=> "`scheduleWeek` INT(11) DEFAULT 0",
					"scheduleTitle" 				=> "`scheduleTitle` VARCHAR(255) DEFAULT NULL",
					"scheduleCost"					=> "`scheduleCost` INT(11) DEFAULT NULL",
					"scheduleKey"					=> "`scheduleKey` INT(11) DEFAULT NULL",
					"applicantCount"				=> "`applicantCount` INT(11) DEFAULT 1",
					"courseKey" 					=> "`courseKey` VARCHAR(255) DEFAULT NULL",
					"courseTitle"					=> "`courseTitle` VARCHAR(255) DEFAULT NULL",
					"courseName"					=> "`courseName` VARCHAR(255) DEFAULT NULL",
					"courseTime"					=> "`courseTime` INT(11) DEFAULT NULL",
					"courseCost"					=> "`courseCost` INT(11) DEFAULT NULL",
					"options"						=> "`options` TEXT DEFAULT NULL",
					"tax"							=> "`tax` INT(11) DEFAULT 0",
					"payMode"						=> "`payMode` VARCHAR(255) DEFAULT NULL",
					"payId" 						=> "`payId` VARCHAR(255) DEFAULT NULL",
					"payName"						=> "`payName` VARCHAR(255) DEFAULT NULL",
					"payToken"						=> "`payToken` VARCHAR(255) DEFAULT NULL",
					"currency"						=> "`currency` VARCHAR(3) DEFAULT 'usd'",
					"praivateData"					=> "`praivateData` TEXT DEFAULT NULL",
					"emails"						=> "`emails` TEXT DEFAULT NULL",
					"accommodationDetails"			=> "`accommodationDetails` TEXT DEFAULT NULL",
					"guests"						=> "`guests` TEXT DEFAULT NULL",
					"iCalUIDforGoogleCalendar"		=> "`iCalUIDforGoogleCalendar` VARCHAR(60) DEFAULT NULL",
					"iCalIDforGoogleCalendar"		=> "`iCalIDforGoogleCalendar` VARCHAR(60) DEFAULT NULL",
					"resultOfGoogleCalendar"		=> "`resultOfGoogleCalendar` INT(1) DEFAULT NULL",
					"resultModeOfGoogleCalendar"	=> "`resultModeOfGoogleCalendar` VARCHAR(60) DEFAULT NULL",
					"cancellationToken"				=> "`cancellationToken` VARCHAR(255) DEFAULT NULL",
					"permalink"						=> "`permalink` TEXT DEFAULT NULL",
					"preparation"					=> "`preparation` VARCHAR(255) DEFAULT NULL",
					"taxes"							=> "`taxes` TEXT DEFAULT NULL",
					"user_id"						=> "`user_id` INT(11) NULL",
					"user_login"					=> "`user_login` VARCHAR(100) NULL",
					"couponKey"						=> "`couponKey` VARCHAR(255) DEFAULT NULL",
					"coupon"						=> "`coupon` TEXT DEFAULT NULL",
					"bookingReminder"				=> "`bookingReminder` INT(11) DEFAULT 0",
					"locale"						=> "`locale` VARCHAR(10) DEFAULT 'en_US'",
					"ipAddress"						=> "`ipAddress` VARCHAR(45) DEFAULT NULL",
				),
			);
			
			
			$table_name = $wpdb->prefix . 'booking_package_webhook';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"		=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"target"	=> "`target` VARCHAR(20) DEFAULT NULL",
					"server"	=> "`server` TEXT DEFAULT NULL",
					"post"		=> "`post` TEXT DEFAULT NULL",
					"json"		=> "`json` TEXT DEFAULT NULL",
					"date"		=> "`date` INT(11) NOT NULL",
				),
			);
											
			$table_name = $wpdb->prefix . 'booking_package_users';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"					=> "`key` INT(11) NOT NULL PRIMARY KEY",
					"user_login"			=> "`user_login` VARCHAR(100) NOT NULL",
					"status"				=> "`status` INT(1) DEFAULT NULL",
					"firstname" 			=> "`firstname` VARCHAR(100) NOT NULL",
					"lastname"				=> "`lastname` VARCHAR(100) NOT NULL",
					"email" 				=> "`email` VARCHAR(100) NOT NULL",
					"profile" 				=> "`profile` longtext DEFAULT NULL",
					"value" 				=> "`value` longtext DEFAULT NULL",
					"user_activation_key"	=> "`user_activation_key` VARCHAR(100) DEFAULT ''",
					"subscription_list" 	=> "`subscription_list` longtext NULL",
					"user_registered"		=> "`user_registered` VARCHAR(100) DEFAULT 0",
					"locale"				=> "`locale` VARCHAR(100) DEFAULT '". get_locale() . "'",
				),
			);
			
			$table_name = $wpdb->prefix . 'booking_package_regular_holidays';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"			=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"	=> "`accountKey` VARCHAR(100) NOT NULL",
					"day"			=> "`day` INT(1) DEFAULT NULL",
					"month" 		=> "`month` INT(2) NOT NULL",
					"year"			=> "`year` INT(4) NOT NULL",
					"unixTime"		=> "`unixTime` VARCHAR(100) NOT NULL",
					"status"		=> "`status` VARCHAR(100) NOT NULL",
					"update"		=> "`update` VARCHAR(100) DEFAULT ''",
				),
			);
			
            $table_name = $wpdb->prefix . 'booking_package_subscriptions';
            $this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"			=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"	=> "`accountKey` VARCHAR(100) NOT NULL",
					"name"			=> "`name` VARCHAR(255) NOT NULL",
					"subscription" 	=> "`subscription` VARCHAR(255) NOT NULL",
					"active"		=> "`active` VARCHAR(255) DEFAULT NULL",
					"ranking"		=> "`ranking` INT(11) DEFAULT 1",
					"renewal"		=> "`renewal` INT(11) DEFAULT 1",
					"limit"			=> "`limit` INT(11) DEFAULT 1",
					"numberOfTimes"	=> "`numberOfTimes` INT(11) DEFAULT 1",
				),
			);
			
			$table_name = $wpdb->prefix . 'booking_package_taxes';
            $this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE ".$table_name." (%s) ".$charset_collate.";",
				"columns" => array(
					"key"					=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"			=> "`accountKey` VARCHAR(100) NOT NULL",
					"name"					=> "`name` VARCHAR(255) NOT NULL",
					"active"				=> "`active` VARCHAR(255) DEFAULT NULL",
					"type" 					=> "`type` VARCHAR(20) DEFAULT 'tax'",
					"tax" 					=> "`tax` VARCHAR(20) DEFAULT 'tax_inclusive'",
					"method"				=> "`method` VARCHAR(20) DEFAULT 'addition'",
					"target"				=> "`target` VARCHAR(20) DEFAULT 'guest'",
					"scope"					=> "`scope` VARCHAR(20) DEFAULT 'day'",
					"value"					=> "`value` FLOAT DEFAULT 0",
					"ranking"				=> "`ranking` INT(11) NOT NULL",
					"expirationDateTrigger"	=> "`expirationDateTrigger` VARCHAR(255) DEFAULT 'dateBooked'",
					"expirationDateStatus"	=> "`expirationDateStatus` INT(11) DEFAULT 0",
					"expirationDateFrom"	=> "`expirationDateFrom` INT(11) DEFAULT 0",
					"expirationDateTo"		=> "`expirationDateTo` INT(11) DEFAULT 0",
					"generation"			=> "`generation` INT(11) DEFAULT 1",
				),
			);
			
			$table_name = $wpdb->prefix . 'booking_package_hotel_options';
            $this->db_object[$table_name] = array(
				"table" => $table_name,
				"old_table_name" => $wpdb->prefix . 'booking_package_optionsForHotel',
				"sql" => "CREATE TABLE ".$table_name." (%s) ".$charset_collate.";",
				/** "uniqueKey" => "", **/
				"columns" => array(
					"key"					=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"accountKey"			=> "`accountKey` VARCHAR(100) NOT NULL",
					"name"					=> "`name` VARCHAR(255) NOT NULL",
					"active"				=> "`active` VARCHAR(255) DEFAULT NULL",
					"required" 				=> "`required` INT(1) DEFAULT 0",
					"description"			=> "`description` TEXT DEFAULT NULL",
					"target" 				=> "`target` VARCHAR(20) DEFAULT 'guests'",
					"range" 				=> "`range` VARCHAR(20) DEFAULT 'allDays'",
					"chargeForAdults"		=> "`chargeForAdults` FLOAT DEFAULT 0",
					"chargeForChildren"		=> "`chargeForChildren` FLOAT DEFAULT 0",
					"chargeForRoom"			=> "`chargeForRoom` FLOAT DEFAULT 0",
					"json"					=> "`json` TEXT DEFAULT NULL",
					"ranking"				=> "`ranking` INT(11) NOT NULL",
				),
			);
			
			$table_name = $wpdb->prefix . 'booking_package_coupons';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE ".$table_name." (%s) ".$charset_collate.";",
				/** "uniqueKey" => "UNIQUE KEY id (`key`)", **/
				"columns" => array(
					"key"					=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"id"					=> "`id` VARCHAR(255) DEFAULT NULL",
					"name"					=> "`name` VARCHAR(255) DEFAULT NULL",
					"active"				=> "`active` INT(11) DEFAULT 1",
					"status"				=> "`status` VARCHAR(20) DEFAULT 'active'",
					"value"					=> "`value` FLOAT DEFAULT 0",
					"accountKey"			=> "`accountKey` VARCHAR(100) NOT NULL",
					"method"				=> "`method` VARCHAR(20) DEFAULT 'subtraction'",
					"target"				=> "`target` VARCHAR(255) DEFAULT 'visitors'",
					"limited"				=> "`limited` VARCHAR(255) DEFAULT 'unlimited'",
					"expirationDateStatus"	=> "`expirationDateStatus` INT(11) DEFAULT 0",
					"expirationDateFrom"	=> "`expirationDateFrom` INT(11) DEFAULT 0",
					"expirationDateTo"		=> "`expirationDateTo` INT(11) DEFAULT 0",
					"description"			=> "`description` TEXT DEFAULT NULL",
				),
			);
			
			$table_name = $wpdb->prefix . 'booking_package_block_list';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"old_table_name" => $wpdb->prefix . 'booking_package_blockList',
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"					=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"type"					=> "`type` VARCHAR(255) DEFAULT 'email'",
					"value"					=> "`value` VARCHAR(255) NOT NULL",
					"date"					=> "`date` INT(11) NOT NULL",
				),
			);
			
			$table_name = $wpdb->prefix . 'booking_package_error';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"					=> "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"file"					=> "`file` VARCHAR(255) DEFAULT NULL",
					"url"					=> "`url` VARCHAR(255) NOT NULL",
					"line"					=> "`line` INT(11) NOT NULL",
					"col"					=> "`col` INT(11) NOT NULL",
					"code"					=> "`code` VARCHAR(255) NOT NULL",
					"version"				=> "`version` VARCHAR(255) NOT NULL",
					"browser"				=> "`browser` VARCHAR(255) NOT NULL",
					"message"				=> "`message` TEXT NOT NULL",
					"date"					=> "`date` INT(11) DEFAULT NULL",
				),
			);

			$table_name = $wpdb->prefix . 'booking_package_ai_logs';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key"                  => "`key` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY",
					"created"              => "`created` INT(11) NOT NULL",
					"channel"              => "`channel` VARCHAR(20) NOT NULL DEFAULT ''",
					"ability"              => "`ability` VARCHAR(100) NOT NULL DEFAULT ''",
					"booking_context"      => "`booking_context` VARCHAR(20) NOT NULL DEFAULT ''",
					"actor_user_id"        => "`actor_user_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0",
					"actor_role"           => "`actor_role` VARCHAR(50) NOT NULL DEFAULT ''",
					"client_ip"            => "`client_ip` VARCHAR(64) DEFAULT NULL",
					"user_agent"           => "`user_agent` VARCHAR(255) DEFAULT NULL",
					"calendar_key"         => "`calendar_key` INT(11) NOT NULL DEFAULT 0",
					"booking_key"          => "`booking_key` INT(11) NOT NULL DEFAULT 0",
					"schedule_key"         => "`schedule_key` INT(11) NOT NULL DEFAULT 0",
					"idempotency_key"      => "`idempotency_key` VARCHAR(128) DEFAULT NULL",
					"request_hash"         => "`request_hash` CHAR(64) DEFAULT NULL",
					"result_status"        => "`result_status` VARCHAR(20) NOT NULL DEFAULT ''",
					"error_code"           => "`error_code` VARCHAR(64) DEFAULT NULL",
					"http_status"          => "`http_status` SMALLINT(3) NOT NULL DEFAULT 200",
					"payment_method"       => "`payment_method` VARCHAR(30) DEFAULT NULL",
					"payment_token_type"   => "`payment_token_type` VARCHAR(30) DEFAULT NULL",
					"approval_protocol"    => "`approval_protocol` VARCHAR(30) DEFAULT NULL",
					"approval_mandate_id"  => "`approval_mandate_id` VARCHAR(255) DEFAULT NULL",
					"approval_verified_at" => "`approval_verified_at` INT(11) DEFAULT NULL",
					"amount_minor"         => "`amount_minor` BIGINT(20) DEFAULT NULL",
					"currency"             => "`currency` VARCHAR(10) DEFAULT NULL",
					"duration_ms"          => "`duration_ms` INT(11) NOT NULL DEFAULT 0",
					"summary_json"         => "`summary_json` TEXT DEFAULT NULL",
				),
				"indexes" => array(
					"idx_created"          => "KEY `idx_created` (`created`)",
					"idx_calendar_created" => "KEY `idx_calendar_created` (`calendar_key`, `created`)",
					"idx_booking_key"      => "KEY `idx_booking_key` (`booking_key`)",
					"idx_idempotency"      => "KEY `idx_idempotency` (`ability`, `idempotency_key`)",
					"idx_approval_mandate" => "KEY `idx_approval_mandate` (`approval_mandate_id`(191))",
				),
			);
			
			/**
			$table_name = $wpdb->prefix . 'booking_package_test';
			$this->db_object[$table_name] = array(
				"table" => $table_name,
				"old_table_name" => $wpdb->prefix . 'booking_package_test1',
				"sql" => "CREATE TABLE " . $table_name . " (%s) " . $charset_collate . ";",
				"columns" => array(
					"key" => "`key` INT(11) NOT NULL PRIMARY KEY AUTO_INCREMENT",
					"message" => "`message` text NOT NULL",
					"date" => "`date` int(11) DEFAULT NULL",
				),
			);
			**/
			
        }
        
		public function getTableList() {
			
			return $this->db_object;
			
		}
		
		public function new_create() {
			
			global $wpdb;
			require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
			
			$queries = array('tables' => array(), 'columns' => array(), 'indexes' => array(), 'lastUpdate' => date('r'));
			update_option('_' . $this->prefix . 'databaseUpdateErrors', json_encode($queries));
			
			/**
			if (is_null(get_option('_' . $this->prefix . 'databaseUpdateErrors', null))) {
				add_option('_' . $this->prefix . 'databaseUpdateErrors', json_encode($queries));
			}
			**/
			
			
			/**
			$all_existing_tables = $wpdb->get_col("SHOW TABLES LIKE '" . $wpdb->prefix . "booking_package_%'");
			foreach ((array) $this->db_object as $new_table_name => $table_object) {
				
				if (isset($table_object['old_table_name'])) {
					$old_table_name = $table_object['old_table_name'];
					
					if (in_array($old_table_name, $all_existing_tables) && in_array($new_table_name, $all_existing_tables) === false) {
						
						$rename_query = sprintf('RENAME TABLE `%s` TO `%s`;', $old_table_name, $new_table_name);
						$wpdb->query($rename_query);
						
					}
				}
				
			}
			
			foreach ((array) $this->db_object as $table_name => $table_object) {
				
				$table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
				
				if (!$table_exists) {
					
					$columns = array_values($table_object['columns']);
					if (!empty($table_object['uniqueKey'])) {
						#$columns[] = $table_object['uniqueKey'];
					}
					
					$columns_sql = implode(",\n", $columns);
					$create_sql = sprintf($table_object['sql'], $columns_sql);
					$wpdb->query($create_sql);
					
				} else {
					
					$defined_column_names = array_keys($table_object['columns']);
					$existing_columns = $wpdb->get_col("DESCRIBE `" . $table_name . "`;");
					
					$columns_to_add = array_diff($defined_column_names, $existing_columns);
					if (!empty($columns_to_add)) {
						$add_clauses = [];
						foreach ($columns_to_add as $column_name) {
							
							$column_sql = $table_object['columns'][$column_name];
							$add_clauses[] = "ADD COLUMN " . $column_sql;
							
						}
						$alter_sql = "ALTER TABLE `" . $table_name . "` " . implode(', ', $add_clauses);
						$wpdb->query($alter_sql);
					}
					
					$columns_to_delete = array_diff($existing_columns, $defined_column_names);
					if (!empty($columns_to_delete)) {
						$drop_clauses = [];
						foreach ($columns_to_delete as $column_name) {
							$drop_clauses[] = "DROP COLUMN `{$column_name}`";
						}
						
						$alter_sql = "ALTER TABLE `" . $table_name . "` " . implode(', ', $drop_clauses);
						$wpdb->query($alter_sql);
					}
					
					$columns_to_modify = array_intersect($defined_column_names, $existing_columns);
					if (!empty($columns_to_modify)) {
						foreach ($columns_to_modify as $column_name) {
							
							if ($column_name === 'key') {
								continue;
							}
							
							$column_sql = $table_object['columns'][$column_name];
							$alter_sql = "ALTER TABLE `" . $table_name . "` MODIFY COLUMN " . $column_sql;
							$wpdb->query($alter_sql);
							
						}
						
					}
					
				}
				
			}
			**/
			
			$all_existing_tables = $wpdb->get_col("SHOW TABLES LIKE '" . $wpdb->prefix . "booking_package_%'");
			$table_columns_map = [];
			foreach ($all_existing_tables as $table_name) {
				
				$table_columns_map[$table_name] = $wpdb->get_col("DESCRIBE `" . $table_name . "`");
				
			}
			
			$sql_to_execute = [];
			
			foreach ((array) $this->db_object as $new_table_name => $table_object) {
				
				if (isset($table_object['old_table_name'])) {
					
					$old_table_name = $table_object['old_table_name'];
					if (in_array($old_table_name, $all_existing_tables) && !in_array($new_table_name, $all_existing_tables)) {
						
						$rename_query = sprintf('RENAME TABLE `%s` TO `%s`;', $old_table_name, $new_table_name);
						$wpdb->query($rename_query);
						
						$table_columns_map[$new_table_name] = $table_columns_map[$old_table_name];
						unset($table_columns_map[$old_table_name]);
						
						$key = array_search($old_table_name, $all_existing_tables, true);
						if ($key !== false) {
							
							unset($all_existing_tables[$key]);
							
						}
						$all_existing_tables[] = $new_table_name;
						
					}
					
				}
				
			}
			
			foreach ((array) $this->db_object as $table_name => $table_object) {
				
				if (!in_array($table_name, $all_existing_tables)) {
					
					$columnDefs = array_values($table_object['columns']);
					if (isset($table_object['indexes']) && is_array($table_object['indexes'])) {
						$columnDefs = array_merge($columnDefs, array_values($table_object['indexes']));
					}
					$columns = implode(", ", $columnDefs);
					$create_sql = sprintf($table_object['sql'], $columns);
					dbDelta($create_sql);
					if (isset($table_object['indexes']) && is_array($table_object['indexes'])) {
						$indexErrors = $this->syncTableIndexes($table_name, $table_object['indexes']);
						if (!empty($indexErrors)) {
							foreach ($indexErrors as $idxErrKey => $idxErrVal) {
								$queries['indexes'][$table_name . '_' . $idxErrKey] = $idxErrVal;
							}
							update_option('_' . $this->prefix . 'databaseUpdateErrors', json_encode($queries));
						}
					}
					
				} else {
					
					$defined_columns = $table_object['columns'];
					$existing_columns = isset($table_columns_map[$table_name]) ? $table_columns_map[$table_name] : [];
					$columns_to_add = [];
					foreach ($defined_columns as $column_key => $column_sql) {
						
						
						if (!in_array($column_key, $existing_columns)) {
							
							$columns_to_add[] = 'ADD COLUMN ' . str_replace("\t", " ", $column_sql);
							
						}
						
					}
					
					if (!empty($columns_to_add)) {
						
						$alter_sql = sprintf('ALTER TABLE `%s` %s;', $table_name, implode(', ', $columns_to_add));
						$result = $wpdb->query($alter_sql);
						if ($result === false) {
							
							$queries['columns'][$table_name] = 'Table: ' . $table_name . ', ' . $wpdb->last_error;
							update_option('_' . $this->prefix . 'databaseUpdateErrors', json_encode($queries));
							
						}
						
					}
					
					if (isset($table_object['indexes']) && is_array($table_object['indexes'])) {
						$indexErrors = $this->syncTableIndexes($table_name, $table_object['indexes']);
						if (!empty($indexErrors)) {
							foreach ($indexErrors as $idxErrKey => $idxErrVal) {
								$queries['indexes'][$table_name . '_' . $idxErrKey] = $idxErrVal;
							}
							update_option('_' . $this->prefix . 'databaseUpdateErrors', json_encode($queries));
						}
					}
					
				}
				
			}
			
			return $queries;
			
		}
        
        public function create() {
			
			if (!function_exists('dbDelta')) {
				
				require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
				
			}
			
			$queries = array('tables' => array(), 'columns' => array(), 'indexes' => array(), 'lastUpdate' => date('r'));
			if (is_null(get_option('_' . $this->prefix . 'databaseUpdateErrors', null))) {
				
				add_option('_' . $this->prefix . 'databaseUpdateErrors', json_encode($queries));
				
			}
			
			$queries = $this->updateTableName($queries);
			
			global $wpdb;
			$charset_collate = $wpdb->get_charset_collate();
			$createdTables = array();
			$lockTables = array();
			$rows = $wpdb->get_results("SHOW TABLES;", ARRAY_N);
			for ($i = 0; $i < count($rows); $i++) {
				
				array_push($createdTables, $rows[$i][0]);
				array_push($lockTables, '`' . $rows[$i][0] . '` WRITE');
				
			}
			
			$lockTableNames = implode(', ', $lockTables);
			foreach ((array) $this->db_object as $key => $value) {
				
				if (array_key_exists($key, $queries['tables']) === false) {
					
					if (array_search($key, $createdTables) === false) {
						
						$columnDefs = array_values($value['columns']);
						if (isset($value['indexes']) && is_array($value['indexes'])) {
							$columnDefs = array_merge($columnDefs, array_values($value['indexes']));
						}
						$columns = implode(", ", $columnDefs);
						$columns = str_replace("\t", " ", $columns);
						#$columns = str_replace('`', '', $columns);
						$sql = sprintf($value['sql'], $columns);
						$wpdb->query('START TRANSACTION');
						#$wpdb->query("LOCK TABLES `" . $key . "` WRITE");
						try {
							
							dbDelta($sql);
							$wpdb->query('COMMIT');
							
						} catch (Exception $e) {
							
							$wpdb->query('ROLLBACK');
							
						}
						
						$showSql = $wpdb->prepare(
							"SHOW TABLES LIKE '%s';",
							array($value['table'])
						);
						$result = $wpdb->get_var($showSql);
						if (is_null($result) === true) {
							
							$queries['tables'][$value['table']] = $sql;
							
						} else if (isset($value['indexes']) && is_array($value['indexes'])) {
							
							$indexErrors = $this->syncTableIndexes($value['table'], $value['indexes']);
							if (!empty($indexErrors)) {
								foreach ($indexErrors as $idxErrKey => $idxErrVal) {
									$queries['indexes'][$value['table'] . '_' . $idxErrKey] = $idxErrVal;
								}
							}
							
						}
						
					} else {
						
						$columns = $this->getUncreateColumnsInTable($key, $value['columns']);
						if (count($columns) > 0) {
							
							$wpdb->query('START TRANSACTION');
							#$wpdb->query("LOCK TABLES " . $lockTableNames);
							try {
								
								#for ($i = 0; $i < count($columns); $i++) {
								foreach ((array) $columns as $columnKey => $column) {
									
									#$sql = sprintf('ALTER TABLE %s ADD COLUMN %s, ALGORITHM=INPLACE, LOCK=DEFAULT;', $value['table'], $column);
									$sql = sprintf('ALTER TABLE %s ADD COLUMN %s;', $value['table'], $column);
									$wpdb->query($sql);
									
								}
								
								$wpdb->query('COMMIT');
								
							} catch (Exception $e) {
								
								$wpdb->query('ROLLBACK');
								
							}
							
							foreach ((array) $columns as $columnKey => $column) {
								
								$result = $wpdb->get_col(sprintf("DESCRIBE %s;", $value['table']));
								if (in_array($columnKey, $result) === false) {
									
									#$column = str_replace('`', '', $column);
									#$sql = sprintf('ALTER TABLE %s ADD COLUMN %s, ALGORITHM=INPLACE, LOCK=DEFAULT;', $value['table'], $column);
									$sql = sprintf('ALTER TABLE %s ADD COLUMN %s;', $value['table'], $column);
									$queries['columns'][$value['table'] . '_' . $columnKey] = $sql;
									
								}
								
							}
							
						}
						
						if (isset($value['indexes']) && is_array($value['indexes'])) {
							$indexErrors = $this->syncTableIndexes($value['table'], $value['indexes']);
							if (!empty($indexErrors)) {
								foreach ($indexErrors as $idxErrKey => $idxErrVal) {
									$queries['indexes'][$value['table'] . '_' . $idxErrKey] = $idxErrVal;
								}
							}
						}
						
					}
					
				}
				
			}
			
			add_option($this->prefix . "db_version", $this->db_version);
			update_option('_' . $this->prefix . 'databaseUpdateErrors', sanitize_text_field( json_encode( $queries ) ) );
			return $queries;
			
        }
        
		public function updateTableName($queries) {
			
			global $wpdb;
            #$mysqlVersion = $wpdb->get_var("SELECT VERSION()");
			foreach ((array) $this->db_object as $key => $tableObject) {
				
				$renameQuery = null;
				if (array_key_exists('old_table_name', $tableObject) === true) {
					
					$sql = $wpdb->prepare(
						"SHOW TABLES LIKE '%s';",
						array($tableObject['old_table_name'])
					);
					$result = $wpdb->get_var($sql);
					if ($result === $tableObject['old_table_name']) {
						
						$wpdb->query('START TRANSACTION');
						try {
							
							$renameQuery = sprintf('RENAME TABLE %s TO %s;', $tableObject['old_table_name'], $tableObject['table']);
							$result = $wpdb->query($renameQuery);
							
							$wpdb->query('COMMIT');
							
						} catch (Exception $e) {
							
							$wpdb->query('ROLLBACK');
							
						}
						
						$sql = $wpdb->prepare(
							"SHOW TABLES LIKE '%s';",
							array($tableObject['table'])
						);
						$result = $wpdb->get_var($sql);
						if (is_null($result) === true) {
							
							$queries['tables'][$tableObject['table']] = $renameQuery;
							
						}
						
					}
					
				}
				
			}
			
			return $queries;
			
		}
        
        public function getUncreateColumnsInTable($table_name, $columns){
        	
        	global $wpdb;
        	/**
        	$createdColumns = array();
			$rows = $wpdb->get_results("SHOW COLUMNS FROM `".$table_name."`;", ARRAY_N);
			for ($i = 0; $i < count($rows); $i++) {
				
				$key = $rows[$i][0];
				array_push($createdColumns, $key);
				if (isset($columns[$key])) {
					
					unset($columns[$key]);
					
				}
				
			}
			
			return array_values($columns);
			**/
			
			$unregisteredColumns = array();
			$result = $wpdb->get_col(sprintf("DESCRIBE %s;", $table_name));
			foreach ((array) $columns as $key => $column) {
				
				if (in_array($key, $result) === false) {
					
					$column = str_replace("\t", " ", $column);
					$unregisteredColumns[$key] = $column;
					
				}
				
			}
			
			return $unregisteredColumns;
			
        	
        }
		
		/**
		 * Normalize an index definition string into ordered column descriptors ("col" or "col(len)").
		 *
		 * @param string $indexSql Index SQL fragment (e.g., "KEY `idx_name` (`col1`, `col2`(191))").
		 * @return array<int, string>
		 */
		private function parseIndexColumnSpecs($indexSql) {
			if (!is_string($indexSql)) {
				return array();
			}
			$pos = strpos($indexSql, '(');
			$end = strrpos($indexSql, ')');
			if ($pos === false || $end === false || $end <= $pos) {
				return array();
			}
			$inner = substr($indexSql, $pos + 1, $end - $pos - 1);
			if (!is_string($inner) || trim($inner) === '') {
				return array();
			}
			$parts = explode(',', $inner);
			$specs = array();
			foreach ($parts as $part) {
				$clean = trim(str_replace('`', '', (string) $part));
				$clean = preg_replace('/\s+/', '', $clean);
				if (is_string($clean) && $clean !== '') {
					if (preg_match('/^([A-Za-z0-9_]+)\((\d+)\)/', $clean, $m)) {
						$specs[] = strtolower($m[1]) . '(' . intval($m[2]) . ')';
					} else if (preg_match('/^([A-Za-z0-9_]+)/', $clean, $m)) {
						$specs[] = strtolower($m[1]);
					}
				}
			}
			return $specs;
		}

		/**
		 * Synchronize table indexes with exact ordered column/prefix comparison and failure reporting.
		 *
		 * @param string               $table_name Table name.
		 * @param array<string,string> $indexes    Map of index name => KEY SQL definition.
		 * @return array<string, string> Map of index name => error details for failed ALTER statements.
		 */
		private function syncTableIndexes($table_name, $indexes) {
			$errors = array();
			if (!is_array($indexes) || empty($indexes)) {
				return $errors;
			}
			global $wpdb;
			$existingRows = $wpdb->get_results("SHOW INDEX FROM `" . $table_name . "`;", ARRAY_A);
			if ($existingRows === null && !empty($wpdb->last_error)) {
				$errors['_show_index'] = 'Table: ' . $table_name . ', ' . $wpdb->last_error;
				return $errors;
			}
			$existingByIndex = array();
			if (is_array($existingRows)) {
				foreach ($existingRows as $idxRow) {
					if (!isset($idxRow['Key_name']) || !isset($idxRow['Column_name'])) {
						continue;
					}
					$kName = (string) $idxRow['Key_name'];
					$seq = isset($idxRow['Seq_in_index']) ? intval($idxRow['Seq_in_index']) : 0;
					$colName = strtolower((string) $idxRow['Column_name']);
					$subPart = (isset($idxRow['Sub_part']) && $idxRow['Sub_part'] !== null && intval($idxRow['Sub_part']) > 0)
						? '(' . intval($idxRow['Sub_part']) . ')'
						: '';
					if (!isset($existingByIndex[$kName])) {
						$existingByIndex[$kName] = array();
					}
					$existingByIndex[$kName][$seq] = $colName . $subPart;
				}
			}
			foreach ($existingByIndex as $kName => $seqMap) {
				ksort($seqMap, SORT_NUMERIC);
				$existingByIndex[$kName] = array_values($seqMap);
			}

			foreach ($indexes as $indexName => $indexSql) {
				$addSql = preg_replace('/^KEY\s+/i', 'ADD INDEX ', trim((string) $indexSql));
				if (!is_string($addSql) || $addSql === '') {
					continue;
				}
				if (!isset($existingByIndex[$indexName])) {
					$alterSql = "ALTER TABLE `" . $table_name . "` " . $addSql . ";";
					$res = $wpdb->query($alterSql);
					if ($res === false) {
						$errors[$indexName] = 'Table: ' . $table_name . ', ' . $alterSql . (!empty($wpdb->last_error) ? ' (' . $wpdb->last_error . ')' : '');
					}
				} else {
					$expectedSpecs = $this->parseIndexColumnSpecs($indexSql);
					$actualSpecs = $existingByIndex[$indexName];
					if (!empty($expectedSpecs) && $expectedSpecs !== $actualSpecs) {
						$alterSql = "ALTER TABLE `" . $table_name . "` DROP INDEX `" . str_replace('`', '', (string) $indexName) . "`, " . $addSql . ";";
						$res = $wpdb->query($alterSql);
						if ($res === false) {
							$errors[$indexName] = 'Table: ' . $table_name . ', ' . $alterSql . (!empty($wpdb->last_error) ? ' (' . $wpdb->last_error . ')' : '');
						}
					}
				}
			}
			return $errors;
		}

        public function uninstall($delete = true){
        	
        	if ($delete === false) {
        		
        		return false;
        		
        	}
        	
        	global $wpdb;
        	$tableList = $this->getTableList();
        	foreach ((array) $tableList as $key => $value) {
				
				$wpdb->query("DROP TABLE `".$key."`;");
				
			}
			
			delete_option($this->prefix . "db_version");
        	
        }
        
    }
?>