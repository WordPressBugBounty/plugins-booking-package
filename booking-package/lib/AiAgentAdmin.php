<?php

if (!defined('ABSPATH')) {
	exit;
}

require_once __DIR__ . '/AiAgentSchemas.php';

/**
 * Dashboard Admin AI Assistant & Schedule Bulk Operations (Phase 1).
 *
 * Operates independently under BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT without
 * requiring public/external BOOKING_PACKAGE_ENABLE_AI_AGENT to be enabled.
 */
class booking_package_AiAgentAdmin {

	/** @var int */
	const MAX_RANGE_DAYS = 90;

	/** @var int */
	const MAX_BULK_SLOTS = 500;

	/** @var int */
	const MAX_SYSTEM_PROMPT_BYTES = 65535;

	/** @var int */
	const MAX_USER_PROMPT_BYTES = 16384;

	/** @var string */
	private $prefix;

	/** @var string */
	private $pluginName;

	/** @var array */
	private $currencies;

	/** @var string */
	private $userRoleName;

	/** @var booking_package_setting */
	private $setting;

	/** @var booking_package_AiAgent */
	private $aiAgent;

	/**
	 * Constructor.
	 *
	 * @param string                  $prefix       Plugin option/table prefix.
	 * @param string                  $pluginName   Plugin slug.
	 * @param array                   $currencies   Currency definitions map.
	 * @param string                  $userRoleName Member role name.
	 * @param booking_package_setting $setting      Setting instance.
	 * @param booking_package_AiAgent $aiAgent      Parent AI Agent coordinator.
	 */
	public function __construct($prefix, $pluginName, $currencies, $userRoleName, $setting, $aiAgent) {
		$this->prefix = (string) $prefix;
		$this->pluginName = (string) $pluginName;
		$this->currencies = is_array($currencies) ? $currencies : array();
		$this->userRoleName = (string) $userRoleName;
		$this->setting = $setting;
		$this->aiAgent = $aiAgent;
	}

	/**
	 * Build a structured WP_Error compatible with REST error responses.
	 *
	 * @param string      $code         Error code.
	 * @param string      $message      Human-readable error message.
	 * @param int         $status       HTTP status code.
	 * @param string|null $field        Optional parameter field name.
	 * @param string|null $recoveryHint Optional recovery instruction.
	 * @return WP_Error
	 */
	private function makeError($code, $message, $status = 400, $field = null, $recoveryHint = null) {
		$data = array('status' => intval($status));
		if ($field !== null && $field !== '') {
			$data['field'] = (string) $field;
		}
		if ($recoveryHint !== null && $recoveryHint !== '') {
			$data['recoveryHint'] = (string) $recoveryHint;
		}
		return new WP_Error((string) $code, (string) $message, $data);
	}

	/**
	 * Check whether a BOOKING_PACKAGE feature flag property is enabled.
	 * Returns true if the property has been removed (standard feature).
	 *
	 * @param string $propertyName Property name on BOOKING_PACKAGE.
	 * @return bool
	 */
	public static function isPluginFeatureFlagEnabled($propertyName) {
		if (class_exists('BOOKING_PACKAGE')) {
			$vars = get_class_vars('BOOKING_PACKAGE');
			if (array_key_exists($propertyName, $vars)) {
				return intval($vars[$propertyName]) === 1;
			}
		}
		return true;
	}

	/**
	 * Whether tax expiration date fields are enabled by plugin feature flag.
	 *
	 * @return bool
	 */
	public function isTaxExpirationDateEnabled() {
		return self::isPluginFeatureFlagEnabled('expirationDateForTax');
	}

	/**
	 * Whether Hotel guest day-of-week / holiday rate fields are enabled by plugin feature flag.
	 *
	 * @return bool
	 */
	public function isGuestDayOfTheWeekRatesEnabled() {
		return self::isPluginFeatureFlagEnabled('guestForDayOfTheWeekRates');
	}

	/**
	 * Whether form field groupId is enabled by plugin feature flag.
	 *
	 * @return bool
	 */
	public function isGroupOfInputFieldEnabled() {
		return self::isPluginFeatureFlagEnabled('groupOfInputField');
	}

	/**
	 * Whether service availability stop rules are enabled by plugin feature flag.
	 *
	 * @return bool
	 */
	public function isStopServiceEnabled() {
		return self::isPluginFeatureFlagEnabled('stopService');
	}

	/**
	 * Whether SMS messaging settings are enabled by plugin feature flag.
	 *
	 * @return bool
	 */
	public function isMessagingAppEnabled() {
		return self::isPluginFeatureFlagEnabled('messagingApp');
	}

	/**
	 * Whether Users Management v2 tabs (Form Fields, Notifications, Settings) are enabled.
	 *
	 * @return bool
	 */
	public function isManagementUsersV2Enabled() {
		return self::isPluginFeatureFlagEnabled('managementUsersV2');
	}

	/**
	 * Whether User Notifications tab is enabled.
	 *
	 * @return bool
	 */
	public function isNotificationsForUserEnabled() {
		return self::isPluginFeatureFlagEnabled('notificationsForUser');
	}

	/**
	 * Resolve the first present key from an associative array.
	 *
	 * @param array<string, mixed> $source Source array.
	 * @param array<int, string>   $keys   Candidate keys in priority order.
	 * @return array{0: bool, 1: mixed} Tuple of [found, value].
	 */
	private static function pickKey($source, $keys) {
		foreach ($keys as $k) {
			if (array_key_exists($k, $source)) {
				return array(true, $source[$k]);
			}
		}
		return array(false, null);
	}

	/**
	 * Sanitize a form field URL, allowing empty strings or safe http(s) URLs.
	 *
	 * @param string $rawUrl Raw URL input.
	 * @return string
	 */
	private static function sanitizeFieldUrl($rawUrl) {
		$cleaned = preg_replace('/[\x00-\x1F\x7F]+/', '', (string) $rawUrl);
		$trimmed = trim($cleaned !== null ? $cleaned : (string) $rawUrl);
		if ($trimmed === '') {
			return '';
		}
		$pathPart = strpbrk($trimmed, '?#') !== false ? substr($trimmed, 0, strcspn($trimmed, '?#')) : $trimmed;
		if (strpos($trimmed, '//') !== 0 && strpos($pathPart, ':') === false && strpos($pathPart, '\\') === false) {
			return sanitize_text_field($trimmed);
		}
		return esc_url_raw($trimmed, array('http', 'https'));
	}
	
	/**
	 * Sanitize and HTML-encode a notification email body for DB/option storage.
	 *
	 * @param string $rawBody Raw notification body.
	 * @return string
	 */
	private static function sanitizeNotificationBody($rawBody) {
		return sanitize_textarea_field(htmlspecialchars((string) $rawBody, ENT_QUOTES | ENT_HTML5));
	}

	/**
	 * Normalize common notification fields shared by calendar and user notifications.
	 *
	 * @param array<string, mixed> $item Input notification payload.
	 * @param array<string, mixed> $existing Existing stored notification row.
	 * @param WP_Error             $invalid Error object to return on validation failure.
	 * @param bool                 $strictBool Whether to enforce strict boolean parsing and enableEmail alias.
	 * @return array<string, mixed>|WP_Error
	 */
	private function normalizeCommonNotificationFields($item, $existing, $invalid, $strictBool = false) {
		if (array_key_exists('format', $item)) {
			if (!is_string($item['format']) || !in_array($item['format'], array('html', 'text'), true)) {
				return $invalid;
			}
			$format = $item['format'];
		} else {
			$existingFormat = isset($existing['format']) ? (string) $existing['format'] : 'text';
			$format = in_array($existingFormat, array('html', 'text'), true) ? $existingFormat : 'text';
		}

		if ($strictBool) {
			list($hasEnable, $rawEnable) = self::pickKey($item, array('enable', 'enableEmail'));
			if ($hasEnable) {
				$enableBool = self::parseStrictBoolValue($rawEnable, false, true);
				if ($enableBool === null) {
					return $invalid;
				}
				$enable = $enableBool ? 1 : 0;
			} else {
				$enable = intval($existing['enable'] ?? 0);
			}

			if (array_key_exists('notifyAdministrator', $item)) {
				$notifyBool = self::parseStrictBoolValue($item['notifyAdministrator'], false, true);
				if ($notifyBool === null) {
					return $invalid;
				}
				$notifyAdmin = $notifyBool ? 1 : 0;
			} else {
				$notifyAdmin = intval($existing['notifyAdministrator'] ?? 0);
			}
		} else {
			$enable = array_key_exists('enable', $item) ? ($this->toBool($item['enable']) ? 1 : 0) : intval($existing['enable'] ?? 0);
			$notifyAdmin = array_key_exists('notifyAdministrator', $item) ? ($this->toBool($item['notifyAdministrator']) ? 1 : 0) : intval($existing['notifyAdministrator'] ?? 0);
		}

		foreach (array('subject', 'content', 'subjectForAdmin', 'contentForAdmin') as $textKey) {
			if (array_key_exists($textKey, $item) && !is_string($item[$textKey])) {
				return $invalid;
			}
		}

		return array(
			'enable'              => $enable,
			'notifyAdministrator' => $notifyAdmin,
			'format'              => $format,
			'subject'             => array_key_exists('subject', $item) ? sanitize_text_field((string) $item['subject']) : (string) ($existing['subject'] ?? ''),
			'content'             => array_key_exists('content', $item) ? self::sanitizeNotificationBody((string) $item['content']) : (string) ($existing['content'] ?? ''),
			'subjectForAdmin'     => array_key_exists('subjectForAdmin', $item) ? sanitize_text_field((string) $item['subjectForAdmin']) : (string) ($existing['subjectForAdmin'] ?? ''),
			'contentForAdmin'     => array_key_exists('contentForAdmin', $item) ? self::sanitizeNotificationBody((string) $item['contentForAdmin']) : (string) ($existing['contentForAdmin'] ?? ''),
		);
	}

	/**
	 * Convert DB form field required flag into canonical value (true | 'frontend_only' | false).
	 *
	 * @param mixed $raw DB required value.
	 * @return bool|string
	 */
	public static function formatFormRequired($raw) {
		if ($raw === true || $raw === 'true') {
			return true;
		}
		if ($raw === 'true_frontEnd' || $raw === 'frontend_only') {
			return 'frontend_only';
		}
		return false;
	}

	/**
	 * Parse canonical or legacy form field required value into DB string ('true'|'true_frontEnd'|'false').
	 *
	 * @param mixed $raw Input required value.
	 * @return string|false
	 */
	public static function parseFormRequired($raw) {
		if ($raw === true || $raw === 'true') {
			return 'true';
		}
		if ($raw === false || $raw === 'false') {
			return 'false';
		}
		if ($raw === 'frontend_only' || $raw === 'true_frontEnd') {
			return 'true_frontEnd';
		}
		return false;
	}

	/**
	 * Convert DB form targetCustomers into canonical target ('all'|'customers'|'users').
	 *
	 * @param mixed $raw DB targetCustomers value.
	 * @return string
	 */
	public static function formatFormTarget($raw) {
		$val = is_string($raw) ? $raw : '';
		if ($val === 'visitors' || $val === 'customers') {
			return 'customers';
		}
		if ($val === 'users') {
			return 'users';
		}
		return 'all';
	}

	/**
	 * Parse canonical or legacy form target into DB targetCustomers ('customersAndUsers'|'visitors'|'users').
	 *
	 * @param mixed $raw Input target value.
	 * @return string|false
	 */
	public static function parseFormTarget($raw) {
		if (!is_string($raw)) {
			return false;
		}
		$map = array(
			'all'               => 'customersAndUsers',
			'customersAndUsers' => 'customersAndUsers',
			'customers'         => 'visitors',
			'visitors'          => 'visitors',
			'users'             => 'users',
		);
		return isset($map[$raw]) ? $map[$raw] : false;
	}

	/**
	 * Convert DB service target into canonical target ('all'|'customers'|'users').
	 *
	 * @param mixed $raw DB target value.
	 * @return string
	 */
	public static function formatServiceTarget($raw) {
		$map = array(
			'visitors_users' => 'all',
			'all'            => 'all',
			'visitors'       => 'customers',
			'customers'      => 'customers',
			'users'          => 'users',
		);
		return (is_string($raw) && isset($map[$raw])) ? $map[$raw] : 'all';
	}

	/**
	 * Parse canonical or legacy service target into DB target ('visitors_users'|'visitors'|'users').
	 *
	 * @param mixed $raw Input target value.
	 * @return string|false
	 */
	public static function parseServiceTarget($raw) {
		if (!is_string($raw)) {
			return false;
		}
		$map = array(
			'all'            => 'visitors_users',
			'visitors_users' => 'visitors_users',
			'customers'      => 'visitors',
			'visitors'       => 'visitors',
			'users'          => 'users',
		);
		return isset($map[$raw]) ? $map[$raw] : false;
	}

	/**
	 * Convert DB stopServiceUnderFollowingConditions into canonical availabilityRule.
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatServiceAvailabilityRule($raw) {
		$map = array(
			'doNotStop'              => 'always_available',
			'always_available'       => 'always_available',
			'isNotEqual'             => 'stop_when_booked',
			'stop_when_booked'       => 'stop_when_booked',
			'isEqual'                => 'stop_when_unbooked',
			'stop_when_unbooked'     => 'stop_when_unbooked',
			'specifiedNumberOfTimes' => 'booking_limit',
			'booking_limit'          => 'booking_limit',
		);
		return (is_string($raw) && isset($map[$raw])) ? $map[$raw] : 'always_available';
	}

	/**
	 * Parse canonical or legacy availabilityRule into DB stopServiceUnderFollowingConditions.
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseServiceAvailabilityRule($raw) {
		if (!is_string($raw)) {
			return false;
		}
		$map = array(
			'always_available'       => 'doNotStop',
			'doNotStop'              => 'doNotStop',
			'stop_when_booked'       => 'isNotEqual',
			'isNotEqual'             => 'isNotEqual',
			'stop_when_unbooked'     => 'isEqual',
			'isEqual'                => 'isEqual',
			'booking_limit'          => 'specifiedNumberOfTimes',
			'specifiedNumberOfTimes' => 'specifiedNumberOfTimes',
		);
		return isset($map[$raw]) ? $map[$raw] : false;
	}

	/**
	 * Convert DB stopServiceForDayOfTimes into canonical bookingLimitScope.
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatServiceBookingLimitScope($raw) {
		$map = array(
			'day'            => 'per_day',
			'per_day'        => 'per_day',
			'timeSlot'       => 'per_time_slot',
			'per_time_slot'  => 'per_time_slot',
			'startTimeSlot'  => 'per_start_time',
			'per_start_time' => 'per_start_time',
		);
		return (is_string($raw) && isset($map[$raw])) ? $map[$raw] : 'per_time_slot';
	}

	/**
	 * Parse canonical or legacy bookingLimitScope into DB stopServiceForDayOfTimes.
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseServiceBookingLimitScope($raw) {
		if (!is_string($raw)) {
			return false;
		}
		$map = array(
			'per_day'        => 'day',
			'day'            => 'day',
			'per_time_slot'  => 'timeSlot',
			'timeSlot'       => 'timeSlot',
			'per_start_time' => 'startTimeSlot',
			'startTimeSlot'  => 'startTimeSlot',
		);
		return isset($map[$raw]) ? $map[$raw] : false;
	}

	/**
	 * Convert DB timeToProvide array into canonical availableHoursByDay map (or empty object when unset).
	 *
	 * @param mixed $raw Decoded timeToProvide array.
	 * @return array<string, array<int, int>>|stdClass
	 */
	public static function formatAvailableHoursByDay($raw) {
		if (!is_array($raw) || empty($raw)) {
			return new stdClass();
		}
		$dayLabels = array(
			0 => 'sun',
			1 => 'mon',
			2 => 'tue',
			3 => 'wed',
			4 => 'thu',
			5 => 'fri',
			6 => 'sat',
			7 => 'holiday',
		);
		$out = array();
		foreach ($dayLabels as $idx => $label) {
			$hours = array();
			if (isset($raw[$idx]) && is_array($raw[$idx])) {
				for ($h = 0; $h < 24; $h++) {
					$minKey = (string) ($h * 60);
					if (isset($raw[$idx][$minKey]) && intval($raw[$idx][$minKey]) === 1) {
						$hours[] = $h;
					}
				}
			}
			$out[$label] = $hours;
		}
		return $out;
	}

	/**
	 * Parse canonical availableHoursByDay or legacy timeToProvide into DB JSON string.
	 * When $existingRaw is provided (on update), only weekdays present in $raw are overwritten
	 * while untouched weekdays retain their existing hours.
	 *
	 * @param mixed                  $raw         Input value.
	 * @param array<int, mixed>|null $existingRaw Existing decoded timeToProvide array on update.
	 * @return string|false JSON string or false if invalid.
	 */
	public static function parseAvailableHoursByDay($raw, $existingRaw = null) {
		if ($raw === null || $raw === '' || (is_array($raw) && empty($raw))) {
			return '[]';
		}
		if (!is_array($raw)) {
			return false;
		}
		$dayKeyMap = array(
			'0' => 0, 'sun' => 0, 'sunday' => 0,
			'1' => 1, 'mon' => 1, 'monday' => 1,
			'2' => 2, 'tue' => 2, 'tuesday' => 2,
			'3' => 3, 'wed' => 3, 'wednesday' => 3,
			'4' => 4, 'thu' => 4, 'thursday' => 4,
			'5' => 5, 'fri' => 5, 'friday' => 5,
			'6' => 6, 'sat' => 6, 'saturday' => 6,
			'7' => 7, 'holiday' => 7, 'publicholiday' => 7, 'public_holiday' => 7,
		);
		$emptyHours = array();
		for ($h = 0; $h < 24; $h++) {
			$emptyHours[(string) ($h * 60)] = '0';
		}
		$days = array();
		for ($d = 0; $d < 8; $d++) {
			$days[$d] = $emptyHours;
			if (is_array($existingRaw) && isset($existingRaw[$d]) && is_array($existingRaw[$d])) {
				for ($h = 0; $h < 24; $h++) {
					$mk = (string) ($h * 60);
					if (isset($existingRaw[$d][$mk]) && intval($existingRaw[$d][$mk]) === 1) {
						$days[$d][$mk] = '1';
					}
				}
			}
		}
		foreach ($raw as $dayKey => $dayVal) {
			$normDayKey = strtolower(trim((string) $dayKey));
			if (!isset($dayKeyMap[$normDayKey])) {
				return false;
			}
			$dIdx = $dayKeyMap[$normDayKey];
			if (!is_array($dayVal)) {
				return false;
			}
			$days[$dIdx] = $emptyHours;
			if (empty($dayVal)) {
				continue;
			}
			if (array_values($dayVal) === $dayVal) {
				foreach ($dayVal as $entry) {
					$hr = -1;
					if (is_int($entry) || (is_string($entry) && preg_match('/^\d{1,2}$/', trim($entry)) === 1)) {
						$hr = intval($entry);
					} elseif (is_string($entry) && preg_match('/^(\d{1,2}):(\d{2})$/', trim($entry), $m) === 1) {
						$hr = intval($m[1]);
						if (intval($m[2]) !== 0) {
							return false;
						}
					} else {
						return false;
					}
					if ($hr < 0 || $hr > 23) {
						return false;
					}
					$days[$dIdx][(string) ($hr * 60)] = '1';
				}
			} else {
				foreach ($dayVal as $slotKey => $slotFlag) {
					$minKey = null;
					$skStr = trim((string) $slotKey);
					if (preg_match('/^\d+$/', $skStr) === 1) {
						$skInt = intval($skStr);
						if ($skInt >= 60 && $skInt <= 1380 && ($skInt % 60) === 0) {
							$minKey = (string) $skInt;
						} elseif ($skInt >= 0 && $skInt <= 23) {
							$minKey = (string) ($skInt * 60);
						}
					} elseif (preg_match('/^(\d{1,2}):(\d{2})$/', $skStr, $m) === 1) {
						$h = intval($m[1]);
						if ($h >= 0 && $h <= 23 && intval($m[2]) === 0) {
							$minKey = (string) ($h * 60);
						}
					}
					if ($minKey === null) {
						return false;
					}
					$enabled = ($slotFlag === true || $slotFlag === 1 || $slotFlag === '1' || (is_string($slotFlag) && strtolower(trim($slotFlag)) === 'true'));
					$days[$dIdx][$minKey] = $enabled ? '1' : '0';
				}
			}
		}
		return (string) wp_json_encode($days);
	}

	/**
	 * Convert DB costInServices into canonical priceLevel.
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatGuestPriceLevel($raw) {
		$map = array(
			'cost_1' => 'base',
			'base'   => 'base',
			'cost_2' => 'price2',
			'price2' => 'price2',
			'cost_3' => 'price3',
			'price3' => 'price3',
			'cost_4' => 'price4',
			'price4' => 'price4',
			'cost_5' => 'price5',
			'price5' => 'price5',
			'cost_6' => 'price6',
			'price6' => 'price6',
		);
		return (is_string($raw) && isset($map[$raw])) ? $map[$raw] : 'base';
	}

	/**
	 * Parse canonical priceLevel or legacy costInServices into DB value ('cost_1'..'cost_6').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseGuestPriceLevel($raw) {
		if (!is_string($raw)) {
			return false;
		}
		$map = array(
			'base'   => 'cost_1',
			'cost_1' => 'cost_1',
			'price2' => 'cost_2',
			'cost_2' => 'cost_2',
			'price3' => 'cost_3',
			'cost_3' => 'cost_3',
			'price4' => 'cost_4',
			'cost_4' => 'cost_4',
			'price5' => 'cost_5',
			'cost_5' => 'cost_5',
			'price6' => 'cost_6',
			'cost_6' => 'cost_6',
		);
		return isset($map[$raw]) ? $map[$raw] : false;
	}

	/**
	 * Convert DB guest target ('adult'|'children') into canonical guestType ('adult'|'child').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatGuestType($raw) {
		return ($raw === 'children' || $raw === 'child') ? 'child' : 'adult';
	}

	/**
	 * Parse canonical guestType or legacy target into DB value ('adult'|'children').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseGuestType($raw) {
		if ($raw === 'adult') {
			return 'adult';
		}
		if ($raw === 'child' || $raw === 'children') {
			return 'children';
		}
		return false;
	}

	/**
	 * Convert DB hotel option range into canonical pricingBasis ('per_day'|'per_booking').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatHotelOptionPricingBasis($raw) {
		return ($raw === 'oneBooking' || $raw === 'per_booking') ? 'per_booking' : 'per_day';
	}

	/**
	 * Parse canonical pricingBasis or legacy range into DB value ('allDays'|'oneBooking').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseHotelOptionPricingBasis($raw) {
		if ($raw === 'per_day' || $raw === 'allDays') {
			return 'allDays';
		}
		if ($raw === 'per_booking' || $raw === 'oneBooking') {
			return 'oneBooking';
		}
		return false;
	}

	/**
	 * Convert DB hotel option target into canonical calculationBasis ('per_guest'|'per_room').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatHotelOptionCalculationBasis($raw) {
		return ($raw === 'room' || $raw === 'per_room') ? 'per_room' : 'per_guest';
	}

	/**
	 * Parse canonical calculationBasis or legacy target into DB value ('guests'|'room').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseHotelOptionCalculationBasis($raw) {
		if ($raw === 'per_guest' || $raw === 'guests') {
			return 'guests';
		}
		if ($raw === 'per_room' || $raw === 'room') {
			return 'room';
		}
		return false;
	}

	/**
	 * Convert DB coupon target into canonical target ('customers'|'users').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatCouponTarget($raw) {
		return ($raw === 'users') ? 'users' : 'customers';
	}

	/**
	 * Parse canonical or legacy coupon target into DB value ('visitors'|'users').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseCouponTarget($raw) {
		if ($raw === 'customers' || $raw === 'visitors') {
			return 'visitors';
		}
		if ($raw === 'users') {
			return 'users';
		}
		return false;
	}

	/**
	 * Convert DB coupon limited into canonical usageLimit ('unlimited'|'once_per_user').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatCouponUsageLimit($raw) {
		return ($raw === 'limited' || $raw === 'once_per_user') ? 'once_per_user' : 'unlimited';
	}

	/**
	 * Parse canonical usageLimit or legacy limited into DB value ('unlimited'|'limited').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseCouponUsageLimit($raw) {
		if ($raw === 'unlimited') {
			return 'unlimited';
		}
		if ($raw === 'once_per_user' || $raw === 'limited') {
			return 'limited';
		}
		return false;
	}

	/**
	 * Convert DB coupon method into canonical discountType ('fixed'|'percentage').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatCouponDiscountType($raw) {
		return ($raw === 'multiplication' || $raw === 'percentage') ? 'percentage' : 'fixed';
	}

	/**
	 * Parse canonical discountType or legacy method into DB value ('subtraction'|'multiplication').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseCouponDiscountType($raw) {
		if ($raw === 'fixed' || $raw === 'subtraction') {
			return 'subtraction';
		}
		if ($raw === 'percentage' || $raw === 'multiplication') {
			return 'multiplication';
		}
		return false;
	}

	/**
	 * Convert DB tax mode into canonical taxMode ('exclusive'|'inclusive').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatTaxMode($raw) {
		return ($raw === 'tax_exclusive' || $raw === 'exclusive') ? 'exclusive' : 'inclusive';
	}

	/**
	 * Parse canonical taxMode or legacy tax into DB value ('tax_exclusive'|'tax_inclusive').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseTaxMode($raw) {
		if ($raw === 'exclusive' || $raw === 'tax_exclusive') {
			return 'tax_exclusive';
		}
		if ($raw === 'inclusive' || $raw === 'tax_inclusive') {
			return 'tax_inclusive';
		}
		return false;
	}

	/**
	 * Convert DB tax method into canonical calculationMethod ('fixed'|'percentage').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatTaxCalculationMethod($raw) {
		return ($raw === 'multiplication' || $raw === 'percentage') ? 'percentage' : 'fixed';
	}

	/**
	 * Parse canonical calculationMethod or legacy method into DB value ('addition'|'multiplication').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseTaxCalculationMethod($raw) {
		if ($raw === 'fixed' || $raw === 'addition') {
			return 'addition';
		}
		if ($raw === 'percentage' || $raw === 'multiplication') {
			return 'multiplication';
		}
		return false;
	}

	/**
	 * Convert DB tax target into canonical calculationBasis ('per_room'|'per_guest').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatTaxCalculationBasis($raw) {
		return ($raw === 'guest' || $raw === 'per_guest') ? 'per_guest' : 'per_room';
	}

	/**
	 * Parse canonical calculationBasis or legacy target into DB value ('room'|'guest').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseTaxCalculationBasis($raw) {
		if ($raw === 'per_room' || $raw === 'room') {
			return 'room';
		}
		if ($raw === 'per_guest' || $raw === 'guest') {
			return 'guest';
		}
		return false;
	}

	/**
	 * Convert DB tax scope into canonical pricingBasis ('per_day'|'per_booking'|'per_booking_per_guest').
	 *
	 * @param mixed $raw DB value.
	 * @return string
	 */
	public static function formatTaxPricingBasis($raw) {
		$map = array(
			'day'                   => 'per_day',
			'per_day'               => 'per_day',
			'booking'               => 'per_booking',
			'per_booking'           => 'per_booking',
			'bookingEachGuests'     => 'per_booking_per_guest',
			'per_booking_per_guest' => 'per_booking_per_guest',
		);
		return (is_string($raw) && isset($map[$raw])) ? $map[$raw] : 'per_booking';
	}

	/**
	 * Parse canonical pricingBasis or legacy scope into DB value ('day'|'booking'|'bookingEachGuests').
	 *
	 * @param mixed $raw Input value.
	 * @return string|false
	 */
	public static function parseTaxPricingBasis($raw) {
		if (!is_string($raw)) {
			return false;
		}
		$map = array(
			'per_day'               => 'day',
			'day'                   => 'day',
			'per_booking'           => 'booking',
			'booking'               => 'booking',
			'per_booking_per_guest' => 'bookingEachGuests',
			'bookingEachGuests'     => 'bookingEachGuests',
		);
		return isset($map[$raw]) ? $map[$raw] : false;
	}

	/**
	 * Create a Schedule instance.
	 *
	 * @return booking_package_schedule
	 */
	private function createSchedule() {
		return new booking_package_schedule($this->prefix, $this->pluginName, $this->currencies, $this->userRoleName);
	}

	/**
	 * Create a DateTimeZone safely with UTC fallback.
	 *
	 * @param string $timezoneName Timezone identifier.
	 * @return DateTimeZone
	 */
	private function createDateTimeZone($timezoneName) {
		$tzStr = (is_string($timezoneName) && $timezoneName !== '' && $timezoneName !== 'none') ? $timezoneName : 'UTC';
		try {
			return new DateTimeZone($tzStr);
		} catch (Exception $e) {
			return new DateTimeZone('UTC');
		}
	}

	/**
	 * Parse strict YYYY-MM-DD date string.
	 *
	 * @param string       $dateStr Date string.
	 * @param DateTimeZone $tz      Calendar timezone.
	 * @return DateTimeImmutable|false
	 */
	private function parseStrictDate($dateStr, $tz) {
		if (!is_string($dateStr) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($dateStr), $m) !== 1) {
			return false;
		}
		$year = intval($m[1]);
		$month = intval($m[2]);
		$day = intval($m[3]);
		if (!checkdate($month, $day, $year)) {
			return false;
		}
		try {
			return new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $year, $month, $day), $tz);
		} catch (Exception $e) {
			return false;
		}
	}

	/**
	 * Parse strict HH:MM (24-hour) time string to minutes from midnight (0..1439).
	 *
	 * @param string $timeStr Time string.
	 * @return int|false
	 */
	private function parseTimeMinutes($timeStr) {
		if (!is_string($timeStr) || preg_match('/^(\d{1,2}):(\d{2})$/', trim($timeStr), $m) !== 1) {
			return false;
		}
		$hour = intval($m[1]);
		$min = intval($m[2]);
		if ($hour < 0 || $hour > 23 || $min < 0 || $min > 59) {
			return false;
		}
		return ($hour * 60) + $min;
	}

	/**
	 * Parse boolean-like input strictly.
	 *
	 * @param mixed $val Input value.
	 * @return bool
	 */
	private function toBool($val) {
		if ($val === true || $val === 1 || $val === '1') {
			return true;
		}
		if (is_string($val) && strtolower(trim($val)) === 'true') {
			return true;
		}
		return false;
	}

	/**
	 * Parse a strict non-negative integer (rejects commas, decimals, negative numbers, and non-digit strings).
	 *
	 * @param mixed $val Input value.
	 * @return int|false
	 */
	private function parseStrictNonNegInt($val) {
		if (is_int($val)) {
			return ($val >= 0) ? $val : false;
		}
		if (is_string($val) && preg_match('/^\s*\d+\s*$/', $val) === 1) {
			$trimmed = trim($val);
			$parsed = intval($trimmed);
			if ($parsed < 0 || (string) $parsed !== ltrim($trimmed, '0') && !($parsed === 0 && preg_match('/^0+$/', $trimmed) === 1)) {
				return false;
			}
			return $parsed;
		}
		return false;
	}

	/**
	 * Resolve calendar account timezone as DateTimeZone.
	 *
	 * @param array<string, mixed> $account Calendar account row.
	 * @return DateTimeZone
	 */
	private function resolveAccountTimezone($account) {
		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '')
			? $account['timezone']
			: 'UTC';
		if ($tzName === 'none') {
			$optTz = get_option($this->prefix . 'timezone', get_option('timezone_string', 'UTC'));
			$tzName = (is_string($optTz) && $optTz !== '' && $optTz !== 'none') ? $optTz : 'UTC';
		}
		return $this->createDateTimeZone($tzName);
	}

	/**
	 * Resolve upper-case site currency code.
	 *
	 * @return string
	 */
	private function getSiteCurrencyUpper() {
		$currency = get_option($this->prefix . 'currency', 'USD');
		if (!is_string($currency) || trim($currency) === '') {
			$currency = 'USD';
		}
		return strtoupper(trim($currency));
	}

	/**
	 * Temporarily bind $_POST and PHP timezone for legacy Schedule methods.
	 *
	 * @param array<string, mixed> $postOverrides Values to inject into $_POST.
	 * @param string               $timezoneName  Calendar timezone identifier.
	 * @param callable             $callback      Callback to run.
	 * @return mixed
	 */
	private function withScheduleContext($postOverrides, $timezoneName, $callback) {
		$savedPost = $_POST;
		$savedTz = date_default_timezone_get();
		try {
			foreach ($postOverrides as $k => $v) {
				if ($v === null) {
					unset($_POST[$k]);
				} else {
					$_POST[$k] = $v;
				}
			}
			if (is_string($timezoneName) && $timezoneName !== '' && $timezoneName !== 'none') {
				date_default_timezone_set($timezoneName);
			}
			return $callback();
		} finally {
			$_POST = $savedPost;
			if (is_string($savedTz) && $savedTz !== '') {
				date_default_timezone_set($savedTz);
			}
		}
	}

	/**
	 * Verify admin dashboard AI kill-switch, authentication, capability, and setting toggle.
	 *
	 * @param bool $requireEnabledSetting Whether to enforce ai_agent_admin_assistant_enabled === 1.
	 * @return true|WP_Error
	 */
	public function checkAdminAccess($requireEnabledSetting = true) {
		if (!booking_package_AiAgent::isAdminKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'Dashboard AI Assistant is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT.'
			);
		}
		if (!is_user_logged_in()) {
			return $this->makeError(
				'AUTHENTICATION_REQUIRED',
				'Administrator login is required.',
				401,
				null,
				'Sign in to WordPress admin.'
			);
		}
		if ($this->setting->verifyPermissionRules('calendarSettings') !== true) {
			return $this->makeError(
				'INSUFFICIENT_PERMISSION',
				'Calendar settings permission is required.',
				403,
				null,
				'Use an administrator, WordPress editor or Booking Package manager account.'
			);
		}
		if ($requireEnabledSetting) {
			$settings = $this->aiAgent->getSettings();
			if (intval($settings['ai_agent_admin_assistant_enabled']) !== 1) {
				return $this->makeError(
					'FEATURE_DISABLED',
					'Dashboard AI Assistant is disabled in Booking Package General Settings.',
					403,
					null,
					'Enable Dashboard AI Assistant in General Settings > AI Agent.'
				);
			}
		}
		return true;
	}

	/**
	 * List all calendars for the dashboard AI selector.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function listCalendars() {
		$access = $this->checkAdminAccess(true);
		if (is_wp_error($access)) {
			return $access;
		}

		$schedule = $this->createSchedule();
		$rows = $schedule->getCalendarAccountListData();
		$currency = $this->getSiteCurrencyUpper();
		$calendars = array();

		foreach ((array) $rows as $row) {
			if (!is_array($row) || !isset($row['key'])) {
				continue;
			}
			$keyInt = intval($row['key']);
			$account = $schedule->getCalendarAccount($keyInt);
			$source = is_array($account) ? $account : $row;
			$type = (isset($source['type']) && is_string($source['type']) && $source['type'] !== '') ? $source['type'] : 'day';
			$tzName = (isset($source['timezone']) && is_string($source['timezone']) && $source['timezone'] !== '' && $source['timezone'] !== 'none')
				? $source['timezone']
				: 'UTC';
			$calendars[] = array(
				'calendarKey'      => $keyInt,
				'name'             => isset($source['name']) ? (string) $source['name'] : '',
				'type'             => $type,
				'timezone'         => $tzName,
				'currency'         => $currency,
				'status'           => isset($source['status']) ? (string) $source['status'] : 'closed',
				'isExtensionsValid' => (isset($source['isExtensionsValid']) && intval($source['isExtensionsValid']) === 1),
				'schedulesSharing' => isset($source['schedulesSharing']) ? intval($source['schedulesSharing']) : 0,
				'targetSchedules'  => isset($source['targetSchedules']) ? intval($source['targetSchedules']) : 0,
			);
		}

		return array(
			'schemaVersion' => '1.0',
			'currency'      => $currency,
			'calendars'     => $calendars,
		);
	}

	/**
	 * Fetch regular holiday dates (YYYY-MM-DD) for a calendar across a date range.
	 *
	 * @param int               $calendarKey Calendar account key.
	 * @param DateTimeImmutable $startDt     Start date.
	 * @param DateTimeImmutable $endDt       End date.
	 * @return array<int, string>
	 */
	private function getRegularHolidayDates($calendarKey, $startDt, $endDt) {
		global $wpdb;
		$table = $wpdb->prefix . 'booking_package_regular_holidays';
		$startYmdInt = intval($startDt->format('Ymd'));
		$endYmdInt = intval($endDt->format('Ymd'));

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT `year`, `month`, `day` FROM `{$table}` WHERE `status` = 1 AND `accountKey` IN (%s, 'share', 'national') AND ((`year` * 10000) + (`month` * 100) + `day`) >= %d AND ((`year` * 10000) + (`month` * 100) + `day`) <= %d;",
				array((string) intval($calendarKey), $startYmdInt, $endYmdInt)
			),
			ARRAY_A
		);

		$dates = array();
		foreach ((array) $rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			$dateIso = sprintf('%04d-%02d-%02d', intval($row['year']), intval($row['month']), intval($row['day']));
			if (!in_array($dateIso, $dates, true)) {
				$dates[] = $dateIso;
			}
		}
		sort($dates);
		return $dates;
	}

	/**
	 * Read-only: Get selected calendar settings, current schedule slots, regular holidays, form fields, and services.
	 *
	 * @param int|string $calendarKey Calendar account key.
	 * @param string     $startDate   Optional YYYY-MM-DD start date.
	 * @param string     $endDate     Optional YYYY-MM-DD end date.
	 * @return array<string, mixed>|WP_Error
	 */
	public function getCalendarState($calendarKey, $startDate = '', $endDate = '', $channel = 'admin_dashboard') {
		$access = $channel === 'abilities' ? $this->aiAgent->checkCalendarReadPermission() : $this->checkAdminAccess(true);
		if (is_wp_error($access)) {
			return $access;
		}

		$calKeyInt = intval($calendarKey);
		if ($calKeyInt <= 0) {
			return $this->makeError('INVALID_CALENDAR_KEY', 'calendarKey must be a positive integer.', 400, 'calendarKey', 'Select a valid calendar.');
		}

		$schedule = $this->createSchedule();
		global $wpdb;
		// Legacy getters may persist missing settings or migrate old rows.
		$prefix = $wpdb->prefix . 'booking_package_';
		$account = $wpdb->get_row(
			$wpdb->prepare("SELECT * FROM `{$prefix}calendar_accounts` WHERE `key` = %d", $calKeyInt),
			ARRAY_A
		);
		if ($account === false || !is_array($account)) {
			return $this->makeError('CALENDAR_NOT_FOUND', 'The requested calendar was not found.', 404, 'calendarKey', 'Select an existing calendar.');
		}

		$account = $schedule->applyFreePlanLimits($account);
		if (($account['timezone'] ?? '') === 'none') {
			$account['timezone'] = get_option($this->prefix . 'timezone', get_option('timezone_string', 'UTC'));
		}
		$type = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
			? $account['timezone']
			: 'UTC';
		$tz = $this->createDateTimeZone($tzName);
		$todayDt = new DateTimeImmutable('today', $tz);
		$currencyUpper = $this->getSiteCurrencyUpper();
		$currencyLower = strtolower($currencyUpper);
		$isExtensionsValid = (isset($account['isExtensionsValid']) && intval($account['isExtensionsValid']) === 1);
		$taxExpirationEnabled = $this->isTaxExpirationDateEnabled();
		$guestDowEnabled = $this->isGuestDayOfTheWeekRatesEnabled();
		$groupOfInputFieldEnabled = $this->isGroupOfInputFieldEnabled();
		$stopServiceEnabled = $this->isStopServiceEnabled();
		$messagingAppEnabled = $this->isMessagingAppEnabled();

		if (is_string($startDate) && trim($startDate) !== '') {
			$startDt = $this->parseStrictDate(trim($startDate), $tz);
			if ($startDt === false) {
				return $this->makeError('INVALID_DATE_FORMAT', 'startDate must be in YYYY-MM-DD format.', 400, 'startDate', 'Use YYYY-MM-DD.');
			}
		} else {
			$startDt = new DateTimeImmutable('today', $tz);
		}

		if (is_string($endDate) && trim($endDate) !== '') {
			$endDt = $this->parseStrictDate(trim($endDate), $tz);
			if ($endDt === false) {
				return $this->makeError('INVALID_DATE_FORMAT', 'endDate must be in YYYY-MM-DD format.', 400, 'endDate', 'Use YYYY-MM-DD.');
			}
		} else {
			$endDt = $startDt->modify('+30 days');
		}

		if ($endDt < $startDt) {
			return $this->makeError('INVALID_DATE_RANGE', 'endDate must be on or after startDate.', 400, 'endDate', 'Set endDate >= startDate.');
		}
		if ((intval($startDt->diff($endDt)->days) + 1) > self::MAX_RANGE_DAYS) {
			return $this->makeError('DATE_RANGE_EXCEEDED', 'Date range cannot exceed 90 days.', 400, 'endDate', 'Limit range to 90 days or fewer.');
		}

		$schedulesTable = $wpdb->prefix . 'booking_package_schedules';
		$targetCalKey = (isset($account['schedulesSharing']) && intval($account['schedulesSharing']) === 1 && intval($account['targetSchedules']) > 0)
			? intval($account['targetSchedules'])
			: $calKeyInt;

		$startYmdInt = intval($startDt->format('Ymd'));
		$endYmdInt = intval($endDt->format('Ymd'));

		$slotRows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT `key`, `accountKey`, `unixTime`, `year`, `month`, `day`, `hour`, `min`, `title`, `capacity`, `remainder`, `stop`, `cost`, `deadlineTime`, `publishingDate`, `status` FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `status` = 'open' AND ((`year` * 10000) + (`month` * 100) + `day`) >= %d AND ((`year` * 10000) + (`month` * 100) + `day`) <= %d ORDER BY `year` ASC, `month` ASC, `day` ASC, `hour` ASC, `min` ASC;",
				array($targetCalKey, $startYmdInt, $endYmdInt)
			),
			ARRAY_A
		);

		$bookedCountsBySlotKey = $this->countActiveBookingsForSlots($targetCalKey, (array) $slotRows, $schedule);
		$schedules = array();
		foreach ((array) $slotRows as $slot) {
			if (!is_array($slot)) {
				continue;
			}
			$slotKeyInt = intval($slot['key']);
			$cap = intval($slot['capacity']);
			$rem = intval($slot['remainder']);
			$bookedCount = isset($bookedCountsBySlotKey[$slotKeyInt]) ? intval($bookedCountsBySlotKey[$slotKeyInt]) : max(0, $cap - $rem);
			$hour = intval($slot['hour']);
			$min = intval($slot['min']);
			$timeStr = sprintf('%02d:%02d', $hour, $min);
			$pubTs = isset($slot['publishingDate']) ? intval($slot['publishingDate']) : 0;
			$isPaused = (isset($slot['stop']) && (string) $slot['stop'] === 'true');
			$publishAt = $this->formatPublishingDate($pubTs, $tz);
			$dateIso = sprintf('%04d-%02d-%02d', intval($slot['year']), intval($slot['month']), intval($slot['day']));
			if ($type === 'hotel') {
				$schedules[] = array(
					'scheduleKey' => $slotKeyInt,
					'date'        => $dateIso,
					'time'        => $timeStr,
					'rooms'       => $cap,
					'remainder'   => $rem,
					'bookedCount' => $bookedCount,
					'nightlyRate' => isset($slot['cost']) ? intval($slot['cost']) : 0,
					'paused'      => $isPaused,
					'publishAt'   => $publishAt,
				);
			} else {
				$schedules[] = array(
					'scheduleKey'            => $slotKeyInt,
					'date'                   => $dateIso,
					'hour'                   => $hour,
					'min'                    => $min,
					'time'                   => $timeStr,
					'title'                  => (isset($slot['title']) && $slot['title'] !== null) ? (string) $slot['title'] : '',
					'capacity'               => $cap,
					'remainder'              => $rem,
					'bookedCount'            => $bookedCount,
					'paused'                 => $isPaused,
					'bookingDeadlineMinutes' => isset($slot['deadlineTime']) ? intval($slot['deadlineTime']) : 0,
					'publishAt'              => $publishAt,
				);
			}
		}

		$regularHolidays = $this->getRegularHolidayDates($calKeyInt, $startDt, $endDt);

		$formRow = $wpdb->get_row(
			$wpdb->prepare("SELECT data FROM `{$prefix}form` WHERE accountKey = %d", $calKeyInt),
			ARRAY_A
		);
		$rawForm = $formRow ? json_decode((string) $formRow['data'], true) : $this->setting->defaultFrom();
		$formFields = array();
		foreach ((array) $rawForm as $field) {
			if (!is_array($field)) {
				continue;
			}
			$optionsList = array();
			if (is_string($field['options'] ?? null)) {
				$field['options'] = explode(',', $field['options']);
			}
			if (isset($field['options']) && is_array($field['options'])) {
				foreach ($field['options'] as $optVal) {
					$optStr = trim((string) $optVal);
					if ($optStr !== '') {
						$optionsList[] = $optStr;
					}
				}
			}
			$fieldEntry = array(
				'id'            => isset($field['id']) ? (string) $field['id'] : '',
				'name'          => isset($field['name']) ? (string) $field['name'] : '',
				'url'           => isset($field['uri']) ? (string) $field['uri'] : '',
				'placeholder'   => isset($field['placeholder']) ? (string) $field['placeholder'] : '',
				'description'   => isset($field['description']) ? (string) $field['description'] : '',
				'active'        => (isset($field['active']) && $field['active'] === 'true'),
				'required'      => self::formatFormRequired($field['required'] ?? 'false'),
				'isName'        => (isset($field['isName']) && $field['isName'] === 'true'),
				'isEmail'       => (isset($field['isEmail']) && $field['isEmail'] === 'true'),
				'isSms'         => (isset($field['isSMS']) && $field['isSMS'] === 'true'),
				'isLocation'    => (isset($field['isAddress']) && $field['isAddress'] === 'true'),
				'isTerms'       => (isset($field['isTerms']) && $field['isTerms'] === 'true'),
				'saveUserInput' => isset($field['isAutocomplete']) ? ($field['isAutocomplete'] === 'true') : true,
				'target'        => self::formatFormTarget($field['targetCustomers'] ?? 'customersAndUsers'),
				'type'          => isset($field['type']) ? (string) $field['type'] : 'TEXT',
				'options'       => $optionsList,
			);
			if ($groupOfInputFieldEnabled) {
				$fieldEntry['groupId'] = isset($field['groupId']) ? (string) $field['groupId'] : '';
			}
			$formFields[] = $fieldEntry;
		}

		$rawCourses = ($type === 'day')
			? $wpdb->get_results(
				$wpdb->prepare("SELECT * FROM `{$prefix}services` WHERE accountKey = %d ORDER BY ranking ASC", $calKeyInt),
				ARRAY_A
			)
			: array();
		$services = array();
		foreach ((array) $rawCourses as $course) {
			if (!is_array($course)) {
				continue;
			}
			$course['timeToProvide'] = json_decode((string) $course['timeToProvide'], true) ?: array();
			$course = $this->setting->verifyService($course, $isExtensionsValid);
			$costMinor = isset($course['cost_1']) ? intval($course['cost_1']) : intval(isset($course['cost']) ? $course['cost'] : 0);
			$serviceItem = array(
				'serviceKey'      => intval($course['key']),
				'name'            => isset($course['name']) ? (string) $course['name'] : '',
				'description'     => isset($course['description']) ? (string) $course['description'] : '',
				'active'          => (isset($course['active']) && $course['active'] === 'true'),
				'target'          => self::formatServiceTarget($course['target'] ?? 'visitors_users'),
				'basePrice'       => $costMinor,
				'durationMinutes' => isset($course['time']) ? intval($course['time']) : 0,
			);
			if ($isExtensionsValid) {
				$serviceItem['expirationDateEnabled'] = (isset($course['expirationDateStatus']) && intval($course['expirationDateStatus']) === 1);
				$serviceItem['expirationDateFrom'] = $this->formatExpirationDateYmd(isset($course['expirationDateFrom']) ? intval($course['expirationDateFrom']) : 0);
				$serviceItem['expirationDateTo'] = $this->formatExpirationDateYmd(isset($course['expirationDateTo']) ? intval($course['expirationDateTo']) : 0);
				for ($ci = 2; $ci <= 6; $ci++) {
					$serviceItem['price' . $ci] = isset($course['cost_' . $ci]) ? intval($course['cost_' . $ci]) : 0;
				}
				$serviceItem['availableHoursByDay'] = self::formatAvailableHoursByDay($course['timeToProvide']);
				$serviceItem['allowMultipleOptions'] = (isset($course['selectOptions']) && intval($course['selectOptions']) === 1);
				if ($stopServiceEnabled) {
					$serviceItem['availabilityRule'] = self::formatServiceAvailabilityRule($course['stopServiceUnderFollowingConditions'] ?? 'doNotStop');
					$serviceItem['allowSameStartTimeException'] = (isset($course['doNotStopServiceAsException']) && $course['doNotStopServiceAsException'] === 'sameServiceIsNotStopped');
					$serviceItem['bookingLimitScope'] = self::formatServiceBookingLimitScope($course['stopServiceForDayOfTimes'] ?? 'timeSlot');
					$serviceItem['bookingLimitCount'] = isset($course['stopServiceForSpecifiedNumberOfTimes']) ? intval($course['stopServiceForSpecifiedNumberOfTimes']) : 0;
				}
				$options = array();
				if (isset($course['options'])) {
					$decodedOptions = is_string($course['options']) ? json_decode($course['options'], true) : $course['options'];
					if (is_array($decodedOptions)) {
						foreach ($decodedOptions as $opt) {
							if (!is_array($opt)) {
								continue;
							}
							$optCost = isset($opt['cost_1']) ? intval($opt['cost_1']) : intval(isset($opt['cost']) ? $opt['cost'] : 0);
							$optActive = !isset($opt['active']) || $opt['active'] === 'true' || $opt['active'] === true || $opt['active'] === 1 || $opt['active'] === '1';
							$optItem = array(
								'key'               => isset($opt['key']) ? intval($opt['key']) : 0,
								'name'              => isset($opt['name']) ? (string) $opt['name'] : '',
								'active'            => $optActive,
								'description'       => isset($opt['description']) ? (string) $opt['description'] : '',
								'additionalMinutes' => isset($opt['time']) ? intval($opt['time']) : 0,
								'basePrice'         => $optCost,
							);
							for ($ci = 2; $ci <= 6; $ci++) {
								$optItem['price' . $ci] = isset($opt['cost_' . $ci]) ? intval($opt['cost_' . $ci]) : 0;
							}
							$options[] = $optItem;
						}
					}
				}
				$serviceItem['options'] = $options;
			}
			$services[] = $serviceItem;
		}

		$guestWeekdayMap = array(
			'mon' => 'priceOnMonday',
			'tue' => 'priceOnTuesday',
			'wed' => 'priceOnWednesday',
			'thu' => 'priceOnThursday',
			'fri' => 'priceOnFriday',
			'sat' => 'priceOnSaturday',
			'sun' => 'priceOnSunday',
		);
		$guestHolidayMap = array(
			'dayBeforeHoliday' => 'priceOnDayBeforeNationalHoliday',
			'holiday'          => 'priceOnNationalHoliday',
		);
		$rawGuests = $this->setting->getGuestsList($calKeyInt);
		$guests = array();
		foreach ((array) $rawGuests as $guest) {
			if (!is_array($guest)) {
				continue;
			}
			$guestOpts = isset($guest['json']) ? json_decode((string) $guest['json'], true) : array();
			$guestOptionsSummary = array();
			if (is_array($guestOpts)) {
				foreach ($guestOpts as $gOpt) {
					if (!is_array($gOpt)) {
						continue;
					}
					$gOptItem = array(
						'count' => isset($gOpt['number']) ? intval($gOpt['number']) : 0,
						'label' => isset($gOpt['name']) ? (string) $gOpt['name'] : '',
					);
					if ($type === 'hotel' && $guestDowEnabled) {
						$dailyRates = array();
						foreach ($guestWeekdayMap as $canonKey => $legacyKey) {
							$dailyRates[$canonKey] = (isset($gOpt[$legacyKey]) && is_numeric($gOpt[$legacyKey])) ? max(0, intval($gOpt[$legacyKey])) : 0;
						}
						if ($isExtensionsValid) {
							foreach ($guestHolidayMap as $canonKey => $legacyKey) {
								$dailyRates[$canonKey] = (isset($gOpt[$legacyKey]) && is_numeric($gOpt[$legacyKey])) ? max(0, intval($gOpt[$legacyKey])) : 0;
							}
						}
						$gOptItem['dailyRates'] = $dailyRates;
					} else {
						$gOptItem['extraCharge'] = isset($gOpt['price']) ? intval($gOpt['price']) : (isset($gOpt['cost']) ? intval($gOpt['cost']) : 0);
					}
					$guestOptionsSummary[] = $gOptItem;
				}
			}
			$guestItem = array(
				'guestKey'    => intval($guest['key']),
				'name'        => isset($guest['name']) ? (string) $guest['name'] : '',
				'description' => isset($guest['description']) ? (string) $guest['description'] : '',
				'active'      => (isset($guest['active']) && $guest['active'] === 'true'),
				'required'    => (isset($guest['required']) && intval($guest['required']) === 1),
			);
			if ($type === 'hotel') {
				$guestItem['guestType'] = self::formatGuestType($guest['target'] ?? 'adult');
			} else {
				$guestItem['countTowardCapacity'] = !(isset($guest['guestsInCapacity']) && $guest['guestsInCapacity'] === 'excluded');
				if ($isExtensionsValid) {
					$guestItem['priceLevel'] = self::formatGuestPriceLevel($guest['costInServices'] ?? 'cost_1');
					$guestItem['multiplyServicePrice'] = (isset($guest['reflectService']) && intval($guest['reflectService']) === 1);
					$guestItem['multiplyExtraCharge'] = (isset($guest['reflectAdditional']) && intval($guest['reflectAdditional']) === 1);
				}
			}
			$guestItem['options'] = $guestOptionsSummary;
			$guests[] = $guestItem;
		}

		$rawCoupons = ($type === 'day') ? $this->setting->getCouponsList($calKeyInt) : array();
		$coupons = array();
		foreach ((array) $rawCoupons as $coupon) {
			if (!is_array($coupon)) {
				continue;
			}
			$couponItem = array(
				'couponKey'     => intval($coupon['key']),
				'code'          => isset($coupon['id']) ? (string) $coupon['id'] : '',
				'name'          => isset($coupon['name']) ? (string) $coupon['name'] : '',
				'description'   => isset($coupon['description']) ? (string) $coupon['description'] : '',
				'active'        => (isset($coupon['active']) && intval($coupon['active']) === 1),
				'target'        => self::formatCouponTarget($coupon['target'] ?? 'visitors'),
				'usageLimit'    => self::formatCouponUsageLimit($coupon['limited'] ?? 'unlimited'),
				'discountType'  => self::formatCouponDiscountType($coupon['method'] ?? 'subtraction'),
				'discountValue' => isset($coupon['value']) ? floatval($coupon['value']) : 0.0,
			);
			if ($isExtensionsValid) {
				$couponItem['expirationDateEnabled'] = (isset($coupon['expirationDateStatus']) && intval($coupon['expirationDateStatus']) === 1);
				$couponItem['expirationDateFrom'] = $this->formatExpirationDateYmd(isset($coupon['expirationDateFrom']) ? intval($coupon['expirationDateFrom']) : 0);
				$couponItem['expirationDateTo'] = $this->formatExpirationDateYmd(isset($coupon['expirationDateTo']) ? intval($coupon['expirationDateTo']) : 0);
			}
			$coupons[] = $couponItem;
		}

		$rawHotelOptions = ($type === 'hotel') ? $this->setting->getOptionsForHotel($calKeyInt) : array();
		$hotelOptions = array();
		foreach ((array) $rawHotelOptions as $optRow) {
			if (!is_array($optRow)) {
				continue;
			}
			$optChoices = isset($optRow['json']) ? json_decode((string) $optRow['json'], true) : array();
			$hotelOptionsSummary = array();
			if (is_array($optChoices)) {
				foreach ($optChoices as $ch) {
					if (!is_array($ch)) {
						continue;
					}
					$hotelOptionsSummary[] = array(
						'label'      => isset($ch['name']) ? (string) $ch['name'] : '',
						'adultPrice' => isset($ch['adult']) ? intval($ch['adult']) : 0,
						'childPrice' => isset($ch['child']) ? intval($ch['child']) : 0,
						'roomPrice'  => isset($ch['room']) ? intval($ch['room']) : 0,
					);
				}
			}
			$hotelOptions[] = array(
				'optionKey'        => intval($optRow['key']),
				'name'             => isset($optRow['name']) ? (string) $optRow['name'] : '',
				'description'      => isset($optRow['description']) ? (string) $optRow['description'] : '',
				'active'           => (isset($optRow['active']) && $optRow['active'] === 'true'),
				'required'         => (isset($optRow['required']) && intval($optRow['required']) === 1),
				'pricingBasis'     => self::formatHotelOptionPricingBasis($optRow['range'] ?? 'allDays'),
				'calculationBasis' => self::formatHotelOptionCalculationBasis($optRow['target'] ?? 'guests'),
				'options'          => $hotelOptionsSummary,
			);
		}

		$rawTaxes = $this->setting->getTaxes($calKeyInt);
		$taxes = array();
		foreach ((array) $rawTaxes as $taxRow) {
			if (!is_array($taxRow)) {
				continue;
			}
			$taxEntry = array(
				'taxKey'            => intval($taxRow['key']),
				'name'              => isset($taxRow['name']) ? (string) $taxRow['name'] : '',
				'active'            => (isset($taxRow['active']) && $taxRow['active'] === 'true'),
				'type'              => isset($taxRow['type']) ? (string) $taxRow['type'] : 'tax',
				'taxMode'           => self::formatTaxMode($taxRow['tax'] ?? 'tax_inclusive'),
				'calculationMethod' => self::formatTaxCalculationMethod($taxRow['method'] ?? 'addition'),
				'value'             => isset($taxRow['value']) ? floatval($taxRow['value']) : 0.0,
				'generation'        => isset($taxRow['generation']) ? intval($taxRow['generation']) : 1,
			);
			if ($type === 'hotel') {
				$taxEntry['calculationBasis'] = self::formatTaxCalculationBasis($taxRow['target'] ?? 'room');
				$taxEntry['pricingBasis'] = self::formatTaxPricingBasis($taxRow['scope'] ?? 'booking');
			}
			if ($isExtensionsValid && $taxExpirationEnabled) {
				$taxEntry['expirationDateEnabled'] = (isset($taxRow['expirationDateStatus']) && intval($taxRow['expirationDateStatus']) === 1);
				$taxEntry['expirationDateFrom'] = $this->formatExpirationDateYmd(isset($taxRow['expirationDateFrom']) ? intval($taxRow['expirationDateFrom']) : 0);
				$taxEntry['expirationDateTo'] = $this->formatExpirationDateYmd(isset($taxRow['expirationDateTo']) ? intval($taxRow['expirationDateTo']) : 0);
			}
			$taxes[] = $taxEntry;
		}

		$emailRows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT mail_id, enable, enableSMS, format, notifyAdministrator, attachICalendar, subject, content, subjectForAdmin, contentForAdmin, subjectForIcalendar, locationForIcalendar, contentForIcalendar
				FROM `{$prefix}email_settings` WHERE accountKey = %d ORDER BY `key` ASC",
				$calKeyInt
			),
			OBJECT_K
		);
		$notifications = array();
		foreach ($this->setting->email_message as $mailKey => $definition) {
			if (!$isExtensionsValid && $mailKey === 'booking_reminder_notification') {
				continue;
			}
			$mailRow = $definition;
			if (isset($emailRows[$mailKey])) {
				$mailRow = (array) $emailRows[$mailKey] + $definition;
			} else {
				// Match the values inserted by Setting::getEmailMessageList and the table defaults.
				$mailRow['notifyAdministrator'] = 1;
				if ($mailKey === 'new_booking_notification') {
					$mailRow['enable'] = 1;
					$mailRow['subject'] = 'Booking notification for your visitors [Booking Package]';
				}
			}
			$attachIcalVal = (isset($mailRow['attachICalendar']) && intval($mailRow['attachICalendar']) === 1);
			if (in_array((string) $mailKey, array('booking_cancellation_notification', 'booking_deleted_notification'), true)) {
				$attachIcalVal = false;
			}
			$notifItem = array(
				'mailId'               => isset($mailRow['key']) ? (string) $mailRow['key'] : (string) $mailKey,
				'title'                => isset($mailRow['title']) ? (string) $mailRow['title'] : '',
				'enable'               => (isset($mailRow['enable']) && intval($mailRow['enable']) === 1),
				'format'               => isset($mailRow['format']) ? (string) $mailRow['format'] : 'text',
				'notifyAdministrator'  => (isset($mailRow['notifyAdministrator']) && intval($mailRow['notifyAdministrator']) === 1),
				'attachICalendar'      => $attachIcalVal,
				'subject'              => isset($mailRow['subject']) ? (string) $mailRow['subject'] : '',
				'content'              => isset($mailRow['content']) ? html_entity_decode((string) $mailRow['content'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '',
				'subjectForAdmin'      => isset($mailRow['subjectForAdmin']) ? (string) $mailRow['subjectForAdmin'] : '',
				'contentForAdmin'      => isset($mailRow['contentForAdmin']) ? html_entity_decode((string) $mailRow['contentForAdmin'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '',
				'subjectForIcalendar'  => isset($mailRow['subjectForIcalendar']) ? (string) $mailRow['subjectForIcalendar'] : '',
				'locationForIcalendar' => isset($mailRow['locationForIcalendar']) ? (string) $mailRow['locationForIcalendar'] : '',
				'contentForIcalendar'  => isset($mailRow['contentForIcalendar']) ? html_entity_decode((string) $mailRow['contentForIcalendar'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '',
			);
			if ($isExtensionsValid && $messagingAppEnabled) {
				$notifItem['enableSMS'] = (isset($mailRow['enableSMS']) && intval($mailRow['enableSMS']) === 1);
			}
			$notifications[] = $notifItem;
		}

		return array(
			'schemaVersion' => '1.0',
			'calendar'      => array(
				'calendarKey'               => $calKeyInt,
				'name'                      => isset($account['name']) ? (string) $account['name'] : '',
				'type'                      => $type,
				'timezone'                  => $tzName,
				'today'                     => $todayDt->format('Y-m-d'),
				'weekday'                   => $todayDt->format('l'),
				'currency'                  => $currencyUpper,
				'status'                    => isset($account['status']) ? (string) $account['status'] : 'closed',
				'isExtensionsValid'         => $isExtensionsValid,
				'expirationDateForTax'      => $taxExpirationEnabled,
				'guestForDayOfTheWeekRates' => $guestDowEnabled,
				'groupOfInputField'         => $groupOfInputFieldEnabled,
				'stopService'               => $stopServiceEnabled,
				'messagingApp'              => $messagingAppEnabled,
				'schedulesSharing'          => isset($account['schedulesSharing']) ? intval($account['schedulesSharing']) : 0,
				'targetSchedules'           => isset($account['targetSchedules']) ? intval($account['targetSchedules']) : 0,
				'maxAccountScheduleDay'     => isset($account['maxAccountScheduleDay']) ? intval($account['maxAccountScheduleDay']) : 30,
				'unavailableDaysFromToday'  => isset($account['unavailableDaysFromToday']) ? intval($account['unavailableDaysFromToday']) : 0,
				'startOfWeek'               => isset($account['startOfWeek']) ? intval($account['startOfWeek']) : 0,
				'courseBool'                => isset($account['courseBool']) && intval($account['courseBool']) === 1,
				'hasMultipleServices'       => isset($account['hasMultipleServices']) && intval($account['hasMultipleServices']) === 1,
				'guestsBool'                => isset($account['guestsBool']) && intval($account['guestsBool']) === 1,
				'couponsBool'               => isset($account['couponsBool']) && intval($account['couponsBool']) === 1,
				'cost'                      => isset($account['cost']) ? intval($account['cost']) : 0,
			),
			'dateRange'       => array(
				'startDate' => $startDt->format('Y-m-d'),
				'endDate'   => $endDt->format('Y-m-d'),
			),
			'schedules'       => $schedules,
			'weeklyTemplates' => ($type === 'day') ? $this->loadWeeklyTemplates($calKeyInt) : array(),
			'regularHolidays' => $regularHolidays,
			'formFields'      => $formFields,
			'services'        => $services,
			'guests'          => $guests,
			'coupons'         => $coupons,
			'hotelOptions'    => $hotelOptions,
			'taxes'           => $taxes,
			'notifications'   => $notifications,
		);
	}

	/**
	 * Normalize weekdays array (supports 0..6 integers or day names like 'mon').
	 *
	 * @param mixed $rawWeekdays Raw weekdays parameter.
	 * @return array<int, int>|WP_Error
	 */
	private function normalizeWeekdays($rawWeekdays) {
		if ($rawWeekdays === null || $rawWeekdays === '') {
			return array(0, 1, 2, 3, 4, 5, 6);
		}
		if (!is_array($rawWeekdays)) {
			return $this->makeError('INVALID_WEEKDAYS', 'weekdays must be an array of integers (0=Sun..6=Sat).', 400, 'weekdays', 'Pass e.g. [1,2,3,4,5].');
		}
		$nameMap = array(
			'sun' => 0, 'sunday' => 0,
			'mon' => 1, 'monday' => 1,
			'tue' => 2, 'tuesday' => 2,
			'wed' => 3, 'wednesday' => 3,
			'thu' => 4, 'thursday' => 4,
			'fri' => 5, 'friday' => 5,
			'sat' => 6, 'saturday' => 6,
		);
		$normalized = array();
		foreach ($rawWeekdays as $wd) {
			if (is_numeric($wd)) {
				$wdInt = intval($wd);
				if ((float) $wd !== (float) $wdInt) {
					return $this->makeError('INVALID_WEEKDAYS', 'Each weekday integer must be between 0 (Sun) and 6 (Sat).', 400, 'weekdays', 'Use integers 0-6.');
				}
				if ($wdInt === 7) {
					$wdInt = 0;
				}
				if ($wdInt < 0 || $wdInt > 6) {
					return $this->makeError('INVALID_WEEKDAYS', 'Each weekday integer must be between 0 (Sun) and 6 (Sat).', 400, 'weekdays', 'Use integers 0-6.');
				}
				if (!in_array($wdInt, $normalized, true)) {
					$normalized[] = $wdInt;
				}
			} elseif (is_string($wd) && isset($nameMap[strtolower(trim($wd))])) {
				$wdInt = $nameMap[strtolower(trim($wd))];
				if (!in_array($wdInt, $normalized, true)) {
					$normalized[] = $wdInt;
				}
			} else {
				return $this->makeError('INVALID_WEEKDAYS', 'Invalid weekday entry.', 400, 'weekdays', 'Use integers 0-6.');
			}
		}
		if (empty($normalized)) {
			return $this->makeError('INVALID_WEEKDAYS', 'At least one weekday must be selected.', 400, 'weekdays', 'Include at least one weekday (0-6).');
		}
		sort($normalized);
		return $normalized;
	}

	/**
	 * Format a stored Unix timestamp publishingDate in the calendar timezone.
	 *
	 * @param int          $timestamp Stored Unix timestamp (0 means immediate/unset).
	 * @param DateTimeZone $tz        Calendar timezone.
	 * @return string|null
	 */
	private function formatPublishingDate($timestamp, $tz) {
		$ts = intval($timestamp);
		if ($ts <= 0) {
			return null;
		}
		try {
			return (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('Y-m-d H:i');
		} catch (Exception $e) {
			return null;
		}
	}

	/**
	 * Parse a publishingDate input (date/datetime string, Unix timestamp, YmdHi, or null/empty/0 to clear).
	 *
	 * @param mixed        $raw Raw publishingDate input value.
	 * @param DateTimeZone $tz  Calendar timezone.
	 * @return array<string, mixed>|WP_Error
	 */
	private function parsePublishingDate($raw, $tz) {
		if ($raw === null || $raw === '' || $raw === false || $raw === 0 || $raw === '0') {
			return array(
				'timestamp' => 0,
				'postValue' => '0',
				'formatted' => null,
			);
		}
		if (is_int($raw) || (is_string($raw) && preg_match('/^\d+$/', trim($raw)) === 1)) {
			$digits = is_string($raw) ? trim($raw) : (string) $raw;
			if (strlen($digits) === 12 && preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})$/', $digits, $m) === 1) {
				$yr = intval($m[1]);
				$mo = intval($m[2]);
				$dy = intval($m[3]);
				$hr = intval($m[4]);
				$mn = intval($m[5]);
				if (!($yr >= 1970 && $yr <= 2100 && checkdate($mo, $dy, $yr) && $hr >= 0 && $hr <= 23 && $mn >= 0 && $mn <= 59)) {
					return $this->makeError('INVALID_PUBLISHING_DATE', 'publishingDate contains an invalid 12-digit YYYYMMDDHHMM date or time.', 400, 'publishingDate', 'Provide a valid calendar date/time in YYYY-MM-DD HH:MM or YYYYMMDDHHMM format.');
				}
				try {
					$dt = new DateTimeImmutable(sprintf('%04d-%02d-%02d %02d:%02d:00', $yr, $mo, $dy, $hr, $mn), $tz);
					return array(
						'timestamp' => $dt->getTimestamp(),
						'postValue' => $dt->format('Y-m-d H:i:s'),
						'formatted' => $dt->format('Y-m-d H:i'),
					);
				} catch (Exception $e) {
					return $this->makeError('INVALID_PUBLISHING_DATE', 'Invalid publishingDate value.', 400, 'publishingDate', 'Use YYYY-MM-DD HH:MM, a Unix timestamp, or null/empty to clear.');
				}
			}
			$ts = intval($digits);
			if ($ts <= 0) {
				return array(
					'timestamp' => 0,
					'postValue' => '0',
					'formatted' => null,
				);
			}
			try {
				$dt = (new DateTimeImmutable('@' . $ts))->setTimezone($tz);
				return array(
					'timestamp' => $dt->getTimestamp(),
					'postValue' => $dt->format('Y-m-d H:i:s'),
					'formatted' => $dt->format('Y-m-d H:i'),
				);
			} catch (Exception $e) {
				return $this->makeError('INVALID_PUBLISHING_DATE', 'Invalid publishingDate timestamp.', 400, 'publishingDate', 'Use YYYY-MM-DD HH:MM, a Unix timestamp, or null/empty to clear.');
			}
		}
		if (!is_string($raw)) {
			return $this->makeError('INVALID_PUBLISHING_DATE', 'publishingDate must be a date/datetime string, Unix timestamp, or null/empty to clear.', 400, 'publishingDate', 'Use YYYY-MM-DD HH:MM, a Unix timestamp, or null/empty to clear.');
		}
		$trimmed = trim($raw);
		if ($trimmed === '' || $trimmed === '0') {
			return array(
				'timestamp' => 0,
				'postValue' => '0',
				'formatted' => null,
			);
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $trimmed, $m) === 1) {
			$yr = intval($m[1]);
			$mo = intval($m[2]);
			$dy = intval($m[3]);
			if (!checkdate($mo, $dy, $yr)) {
				return $this->makeError('INVALID_PUBLISHING_DATE', 'publishingDate contains an invalid calendar date.', 400, 'publishingDate', 'Provide a valid YYYY-MM-DD or YYYY-MM-DD HH:MM date.');
			}
			try {
				$dt = new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $yr, $mo, $dy), $tz);
				return array(
					'timestamp' => $dt->getTimestamp(),
					'postValue' => $dt->format('Y-m-d H:i:s'),
					'formatted' => $dt->format('Y-m-d H:i'),
				);
			} catch (Exception $e) {
				return $this->makeError('INVALID_PUBLISHING_DATE', 'Invalid publishingDate value.', 400, 'publishingDate', 'Use YYYY-MM-DD HH:MM, a Unix timestamp, or null/empty to clear.');
			}
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{1,2}):(\d{2})(?::(\d{2}))?$/', $trimmed, $m) === 1) {
			$yr = intval($m[1]);
			$mo = intval($m[2]);
			$dy = intval($m[3]);
			$hr = intval($m[4]);
			$mn = intval($m[5]);
			$sc = isset($m[6]) && $m[6] !== '' ? intval($m[6]) : 0;
			if (!checkdate($mo, $dy, $yr) || $hr < 0 || $hr > 23 || $mn < 0 || $mn > 59 || $sc < 0 || $sc > 59) {
				return $this->makeError('INVALID_PUBLISHING_DATE', 'publishingDate contains an invalid date or time.', 400, 'publishingDate', 'Provide a valid YYYY-MM-DD HH:MM date/time.');
			}
			try {
				$dt = new DateTimeImmutable(sprintf('%04d-%02d-%02d %02d:%02d:%02d', $yr, $mo, $dy, $hr, $mn, $sc), $tz);
				return array(
					'timestamp' => $dt->getTimestamp(),
					'postValue' => $dt->format('Y-m-d H:i:s'),
					'formatted' => $dt->format('Y-m-d H:i'),
				);
			} catch (Exception $e) {
				return $this->makeError('INVALID_PUBLISHING_DATE', 'Invalid publishingDate value.', 400, 'publishingDate', 'Use YYYY-MM-DD HH:MM, a Unix timestamp, or null/empty to clear.');
			}
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{1,2}):(\d{2})(?::(\d{2}))?(?:Z|[+-]\d{2}:?\d{2})$/i', $trimmed) === 1) {
			try {
				$dt = (new DateTimeImmutable($trimmed))->setTimezone($tz);
				return array(
					'timestamp' => $dt->getTimestamp(),
					'postValue' => $dt->format('Y-m-d H:i:s'),
					'formatted' => $dt->format('Y-m-d H:i'),
				);
			} catch (Exception $e) {
				return $this->makeError('INVALID_PUBLISHING_DATE', 'Invalid ISO-8601 publishingDate value.', 400, 'publishingDate', 'Use YYYY-MM-DD HH:MM, a Unix timestamp, or null/empty to clear.');
			}
		}
		return $this->makeError('INVALID_PUBLISHING_DATE', 'publishingDate must be YYYY-MM-DD, YYYY-MM-DD HH:MM, a Unix timestamp, or null/empty to clear.', 400, 'publishingDate', 'Use e.g. "2026-12-20 09:00", a Unix timestamp, or null to publish immediately.');
	}

	/**
	 * Load existing open schedule rows for a list of ISO dates (YYYY-MM-DD), grouped by date.
	 *
	 * @param int                 $calKey      Calendar key.
	 * @param array<int, string>  $dateIsoList List of YYYY-MM-DD strings.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function loadExistingOpenSlotsForDates($calKey, $dateIsoList) {
		if (empty($dateIsoList)) {
			return array();
		}
		$dateSet = array();
		$minYmd = null;
		$maxYmd = null;
		foreach ($dateIsoList as $iso) {
			$dateSet[$iso] = true;
			$ymd = intval(str_replace('-', '', $iso));
			if ($minYmd === null || $ymd < $minYmd) {
				$minYmd = $ymd;
			}
			if ($maxYmd === null || $ymd > $maxYmd) {
				$maxYmd = $ymd;
			}
		}
		global $wpdb;
		$schedulesTable = $wpdb->prefix . 'booking_package_schedules';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT `key`, `unixTime`, `year`, `month`, `day`, `hour`, `min`, `title`, `capacity`, `remainder`, `stop`, `cost`, `deadlineTime`, `publishingDate` FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `status` = 'open' AND ((`year` * 10000) + (`month` * 100) + `day`) >= %d AND ((`year` * 10000) + (`month` * 100) + `day`) <= %d ORDER BY `year` ASC, `month` ASC, `day` ASC, `hour` ASC, `min` ASC;",
				array(intval($calKey), intval($minYmd), intval($maxYmd))
			),
			ARRAY_A
		);
		$byDate = array();
		foreach ((array) $rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			$iso = sprintf('%04d-%02d-%02d', intval($row['year']), intval($row['month']), intval($row['day']));
			if (!isset($dateSet[$iso])) {
				continue;
			}
			$byDate[$iso][] = $row;
		}
		return $byDate;
	}

	/**
	 * Build slot plans from either explicit slots array or date/time generation parameters.
	 *
	 * @param array<string, mixed> $input   Request payload.
	 * @param array<string, mixed> $account Calendar account row.
	 * @param DateTimeZone         $tz      Calendar timezone.
	 * @param int                  $calKey  Calendar key.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function buildBulkSlotPlans($input, $account, $tz, $calKey) {
		$type = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		$hasDefaultDelete = array_key_exists('delete', $input) && $input['delete'] !== null && $input['delete'] !== '';
		$defaultDelete = $hasDefaultDelete ? $this->toBool($input['delete']) : false;
		$hasDefaultTitle = array_key_exists('title', $input) && $input['title'] !== null;
		$defaultTitle = $hasDefaultTitle ? sanitize_text_field((string) $input['title']) : '';
		list($hasDeadlineKey, $rawDefaultDeadline) = self::pickKey($input, array('bookingDeadlineMinutes', 'deadlineTime'));
		$hasDefaultDeadline = $hasDeadlineKey && $rawDefaultDeadline !== null && $rawDefaultDeadline !== '';
		$defaultDeadline = 0;
		if ($hasDefaultDeadline) {
			$parsedDefaultDeadline = $this->parseStrictNonNegInt($rawDefaultDeadline);
			if ($parsedDefaultDeadline === false) {
				return $this->makeError('INVALID_DEADLINE', 'bookingDeadlineMinutes must be a non-negative integer.', 400, 'bookingDeadlineMinutes', 'Provide a non-negative integer without commas or decimals.');
			}
			$defaultDeadline = $parsedDefaultDeadline;
		}
		list($hasStopKey, $rawDefaultStop) = self::pickKey($input, array('paused', 'stop'));
		$hasDefaultStop = $hasStopKey && $rawDefaultStop !== null && $rawDefaultStop !== '';
		$defaultStop = $hasDefaultStop ? $this->toBool($rawDefaultStop) : false;
		list($hasCostKey, $rawDefaultCost) = self::pickKey($input, array('nightlyRate', 'cost'));
		$hasDefaultCost = false;
		$defaultCost = null;
		if ($type === 'hotel' && $hasCostKey && $rawDefaultCost !== null && $rawDefaultCost !== '') {
			$parsedDefaultCost = $this->parseStrictNonNegInt($rawDefaultCost);
			if ($parsedDefaultCost === false) {
				return $this->makeError('INVALID_NIGHTLY_RATE', 'nightlyRate must be a non-negative integer without commas or decimals.', 400, 'nightlyRate', 'Provide a non-negative integer such as 10000.');
			}
			$hasDefaultCost = true;
			$defaultCost = $parsedDefaultCost;
		}

		$capKeys = ($type === 'hotel') ? array('rooms', 'capacity') : array('capacity');
		list($hasCapKey, $rawDefaultCap) = self::pickKey($input, $capKeys);
		$hasDefaultCap = $hasCapKey && $rawDefaultCap !== null && $rawDefaultCap !== '';
		$defaultCap = null;
		if ($hasDefaultCap) {
			$parsedDefaultCap = $this->parseStrictNonNegInt($rawDefaultCap);
			if ($parsedDefaultCap === false) {
				$capField = ($type === 'hotel') ? 'rooms' : 'capacity';
				return $this->makeError('INVALID_CAPACITY', $capField . ' (>= 0) must be a non-negative integer without commas or decimals.', 400, $capField, 'Provide a non-negative integer.');
			}
			$defaultCap = $parsedDefaultCap;
		}

		list($hasDefaultPub, $rawDefaultPub) = self::pickKey($input, array('publishAt', 'publishingDate'));
		$defaultPub = null;
		if ($hasDefaultPub) {
			$defaultPub = $this->parsePublishingDate($rawDefaultPub, $tz);
			if (is_wp_error($defaultPub)) {
				return $defaultPub;
			}
		}

		$plans = array();
		$planIndexByUnix = array();
		$upsertPlan = function ($planEntry) use (&$plans, &$planIndexByUnix) {
			$uTime = intval($planEntry['unixTime']);
			if (isset($planIndexByUnix[$uTime])) {
				$idx = $planIndexByUnix[$uTime];
				$existingPlan = $plans[$idx];
				if (!empty($planEntry['hasDelete'])) {
					$existingPlan['delete'] = !empty($planEntry['delete']);
					$existingPlan['hasDelete'] = true;
				}
				if (!empty($planEntry['hasCapacity'])) {
					$existingPlan['capacity'] = $planEntry['capacity'];
					$existingPlan['hasCapacity'] = true;
				}
				if (!empty($planEntry['hasTitle'])) {
					$existingPlan['title'] = $planEntry['title'];
					$existingPlan['hasTitle'] = true;
				}
				if (!empty($planEntry['hasDeadlineTime'])) {
					$existingPlan['deadlineTime'] = $planEntry['deadlineTime'];
					$existingPlan['hasDeadlineTime'] = true;
				}
				if (!empty($planEntry['hasStop'])) {
					$existingPlan['stop'] = $planEntry['stop'];
					$existingPlan['hasStop'] = true;
				}
				if (!empty($planEntry['hasCost'])) {
					$existingPlan['cost'] = $planEntry['cost'];
					$existingPlan['hasCost'] = true;
				}
				if (!empty($planEntry['hasPublishingDate'])) {
					$existingPlan['hasPublishingDate'] = true;
					$existingPlan['publishingDate'] = $planEntry['publishingDate'];
					$existingPlan['publishingDatePost'] = $planEntry['publishingDatePost'];
				}
				$plans[$idx] = $existingPlan;
				return true;
			}
			$planIndexByUnix[$uTime] = count($plans);
			$plans[] = $planEntry;
			if (count($plans) > self::MAX_BULK_SLOTS) {
				return $this->makeError('TOO_MANY_SLOTS', sprintf('A single bulk operation cannot exceed %d slots.', self::MAX_BULK_SLOTS), 400, 'slots', 'Split into smaller date ranges.');
			}
			return true;
		};

		if (isset($input['slots']) && is_array($input['slots'])) {
			if (empty($input['slots'])) {
				return $this->makeError('INVALID_SLOTS', 'slots array cannot be empty.', 400, 'slots', 'Provide at least one slot.');
			}
			$defaultSkipHolidays = isset($input['skipRegularHolidays']) ? $this->toBool($input['skipRegularHolidays']) : false;
			$dateOnlyLookupDates = array();
			$holidayMinDt = null;
			$holidayMaxDt = null;
			foreach ($input['slots'] as $slotChk) {
				if (!is_array($slotChk) || !isset($slotChk['date']) || !is_string($slotChk['date'])) {
					continue;
				}
				$chkDt = $this->parseStrictDate(trim($slotChk['date']), $tz);
				if ($chkDt === false) {
					continue;
				}
				$slotSkipHol = array_key_exists('skipRegularHolidays', $slotChk) ? $this->toBool($slotChk['skipRegularHolidays']) : $defaultSkipHolidays;
				if ($slotSkipHol) {
					if ($holidayMinDt === null || $chkDt < $holidayMinDt) {
						$holidayMinDt = $chkDt;
					}
					if ($holidayMaxDt === null || $chkDt > $holidayMaxDt) {
						$holidayMaxDt = $chkDt;
					}
				}
				if ($type !== 'hotel') {
					$chkHasTime = (isset($slotChk['time']) && is_string($slotChk['time']) && trim($slotChk['time']) !== '');
					$chkHasHour = (array_key_exists('hour', $slotChk) && $slotChk['hour'] !== null && $slotChk['hour'] !== '');
					if (!$chkHasTime && !$chkHasHour) {
						$dateOnlyLookupDates[] = $chkDt->format('Y-m-d');
					}
				}
			}
			$existingByDateCache = !empty($dateOnlyLookupDates) ? $this->loadExistingOpenSlotsForDates($calKey, $dateOnlyLookupDates) : array();
			$slotHolidayMap = array();
			if ($holidayMinDt !== null && $holidayMaxDt !== null) {
				foreach ($this->getRegularHolidayDates($calKey, $holidayMinDt, $holidayMaxDt) as $holDate) {
					$slotHolidayMap[$holDate] = true;
				}
			}

			foreach ($input['slots'] as $slotIn) {
				if (!is_array($slotIn)) {
					return $this->makeError('INVALID_SLOT', 'Each slot entry must be an object.', 400, 'slots', 'Provide valid slot objects.');
				}
				$dateStr = isset($slotIn['date']) && is_string($slotIn['date']) ? trim($slotIn['date']) : '';
				$dt = $this->parseStrictDate($dateStr, $tz);
				if ($dt === false) {
					return $this->makeError('INVALID_DATE_FORMAT', 'Each slot must include a valid YYYY-MM-DD date.', 400, 'slots', 'Provide date in YYYY-MM-DD format.');
				}
				$dateIso = $dt->format('Y-m-d');
				$slotSkipHol = array_key_exists('skipRegularHolidays', $slotIn) ? $this->toBool($slotIn['skipRegularHolidays']) : $defaultSkipHolidays;
				if ($slotSkipHol && isset($slotHolidayMap[$dateIso])) {
					continue;
				}

				$slotHasDelete = (array_key_exists('delete', $slotIn) && $slotIn['delete'] !== null && $slotIn['delete'] !== '') || $hasDefaultDelete;
				$slotDelete = (array_key_exists('delete', $slotIn) && $slotIn['delete'] !== null && $slotIn['delete'] !== '') ? $this->toBool($slotIn['delete']) : $defaultDelete;
				$slotHasTitle = (array_key_exists('title', $slotIn) && $slotIn['title'] !== null) || $hasDefaultTitle;
				$slotTitle = (array_key_exists('title', $slotIn) && $slotIn['title'] !== null) ? sanitize_text_field((string) $slotIn['title']) : $defaultTitle;
				list($slHasDeadKey, $slRawDead) = self::pickKey($slotIn, array('bookingDeadlineMinutes', 'deadlineTime'));
				$slotHasDeadline = false;
				$slotDeadline = $defaultDeadline;
				if ($slHasDeadKey && $slRawDead !== null && $slRawDead !== '') {
					$parsedSlDead = $this->parseStrictNonNegInt($slRawDead);
					if ($parsedSlDead === false) {
						return $this->makeError('INVALID_DEADLINE', 'bookingDeadlineMinutes must be a non-negative integer.', 400, 'bookingDeadlineMinutes', 'Provide a non-negative integer without commas or decimals.');
					}
					$slotHasDeadline = true;
					$slotDeadline = $parsedSlDead;
				} elseif ($hasDefaultDeadline) {
					$slotHasDeadline = true;
				}
				list($slHasStopKey, $slRawStop) = self::pickKey($slotIn, array('paused', 'stop'));
				$slotHasStop = ($slHasStopKey && $slRawStop !== null && $slRawStop !== '') || $hasDefaultStop;
				$slotStop = ($slHasStopKey && $slRawStop !== null && $slRawStop !== '') ? $this->toBool($slRawStop) : $defaultStop;

				$slotHasCost = false;
				$slotCost = null;
				if ($type === 'hotel') {
					list($slHasCostKey, $slRawCost) = self::pickKey($slotIn, array('nightlyRate', 'cost'));
					if ($slHasCostKey && $slRawCost !== null && $slRawCost !== '') {
						$parsedSlCost = $this->parseStrictNonNegInt($slRawCost);
						if ($parsedSlCost === false) {
							return $this->makeError('INVALID_NIGHTLY_RATE', 'nightlyRate must be a non-negative integer without commas or decimals.', 400, 'nightlyRate', 'Provide a non-negative integer such as 10000.');
						}
						$slotHasCost = true;
						$slotCost = $parsedSlCost;
					} elseif ($hasDefaultCost) {
						$slotHasCost = true;
						$slotCost = $defaultCost;
					}
				}

				$slotHasCap = false;
				$slotCap = null;
				list($slHasCapKey, $slRawCap) = self::pickKey($slotIn, $capKeys);
				if ($slHasCapKey && $slRawCap !== null && $slRawCap !== '') {
					$parsedSlCap = $this->parseStrictNonNegInt($slRawCap);
					if ($parsedSlCap === false) {
						$capField = ($type === 'hotel') ? 'rooms' : 'capacity';
						return $this->makeError('INVALID_CAPACITY', $capField . ' (>= 0) must be a non-negative integer without commas or decimals.', 400, $capField, 'Provide a non-negative integer.');
					}
					$slotHasCap = true;
					$slotCap = $parsedSlCap;
				} elseif ($hasDefaultCap) {
					$slotHasCap = true;
					$slotCap = $defaultCap;
				}

				$slotHasPub = false;
				$slotPub = null;
				list($slHasPubKey, $slRawPub) = self::pickKey($slotIn, array('publishAt', 'publishingDate'));
				if ($slHasPubKey) {
					$slotPub = $this->parsePublishingDate($slRawPub, $tz);
					if (is_wp_error($slotPub)) {
						return $slotPub;
					}
					$slotHasPub = true;
				} elseif ($hasDefaultPub) {
					$slotHasPub = true;
					$slotPub = $defaultPub;
				}

				$slotTimes = array();
				if ($type === 'hotel') {
					$slotTimes[] = array('hour' => 0, 'min' => 0);
				} else {
					$hasTimeField = (isset($slotIn['time']) && is_string($slotIn['time']) && trim($slotIn['time']) !== '');
					$hasHourField = (array_key_exists('hour', $slotIn) && $slotIn['hour'] !== null && $slotIn['hour'] !== '');
					if (!$hasTimeField && !$hasHourField) {
						if ($slotDelete || $slotHasStop || $slotHasCap || $slotHasPub || $slotHasTitle || $slotHasDeadline) {
							$seenDayPair = array();
							$dayExisting = isset($existingByDateCache[$dateIso]) ? $existingByDateCache[$dateIso] : array();
							foreach ($dayExisting as $exRow) {
								$pHr = intval($exRow['hour']);
								$pMn = intval($exRow['min']);
								$pairKey = $pHr . ':' . $pMn;
								if (!isset($seenDayPair[$pairKey])) {
									$seenDayPair[$pairKey] = true;
									$slotTimes[] = array('hour' => $pHr, 'min' => $pMn);
								}
							}
							foreach ($plans as $priorPlan) {
								if ($priorPlan['date'] === $dateIso && empty($priorPlan['delete'])) {
									$pHr = intval($priorPlan['hour']);
									$pMn = intval($priorPlan['min']);
									$pairKey = $pHr . ':' . $pMn;
									if (!isset($seenDayPair[$pairKey])) {
										$seenDayPair[$pairKey] = true;
										$slotTimes[] = array('hour' => $pHr, 'min' => $pMn);
									}
								}
							}
							if (empty($slotTimes)) {
								continue;
							}
						} else {
							return $this->makeError('INVALID_TIME', 'hour (0-23) and min (0-59) must be valid integers.', 400, 'slots', 'Specify valid hour/min or HH:MM time.');
						}
					} else {
						if ($hasTimeField) {
							$mins = $this->parseTimeMinutes($slotIn['time']);
							if ($mins === false) {
								return $this->makeError('INVALID_TIME', 'slot time must be HH:MM.', 400, 'slots', 'Use 24-hour HH:MM.');
							}
							$hour = intdiv($mins, 60);
							$min = $mins % 60;
						} else {
							$hour = intval($slotIn['hour']);
							$minRaw = array_key_exists('min', $slotIn) ? $slotIn['min'] : (array_key_exists('minute', $slotIn) ? $slotIn['minute'] : 0);
							$min = intval($minRaw);
						}
						if ($hour < 0 || $hour > 23 || $min < 0 || $min > 59) {
							return $this->makeError('INVALID_TIME', 'hour (0-23) and min (0-59) must be valid integers.', 400, 'slots', 'Specify valid hour/min or HH:MM time.');
						}
						$slotTimes[] = array('hour' => $hour, 'min' => $min);
					}
				}

				if (!$slotDelete && !$slotHasCap && !$slotHasStop && !$slotHasPub && !$slotHasTitle && !$slotHasDeadline && !$slotHasCost) {
					return $this->makeError('INVALID_CAPACITY', 'capacity (>= 0) is required.', 400, 'capacity', 'Provide a non-negative capacity or a field to update.');
				}

				foreach ($slotTimes as $stPair) {
					$unixTime = $dt->setTime($stPair['hour'], $stPair['min'], 0)->getTimestamp();
					$upsertRes = $upsertPlan(array(
						'date'               => $dateIso,
						'year'               => intval($dt->format('Y')),
						'month'              => intval($dt->format('n')),
						'day'                => intval($dt->format('j')),
						'hour'               => $stPair['hour'],
						'min'                => $stPair['min'],
						'unixTime'           => $unixTime,
						'capacity'           => $slotHasCap ? $slotCap : null,
						'hasCapacity'        => $slotHasCap,
						'title'              => $slotTitle,
						'hasTitle'           => $slotHasTitle,
						'deadlineTime'       => $slotDeadline,
						'hasDeadlineTime'    => $slotHasDeadline,
						'stop'               => $slotStop,
						'hasStop'            => $slotHasStop,
						'cost'               => $slotCost,
						'hasCost'            => $slotHasCost,
						'delete'             => $slotDelete,
						'hasDelete'          => $slotHasDelete,
						'hasPublishingDate'  => $slotHasPub,
						'publishingDate'     => $slotHasPub ? intval($slotPub['timestamp']) : null,
						'publishingDatePost' => $slotHasPub ? (string) $slotPub['postValue'] : null,
					));
					if (is_wp_error($upsertRes)) {
						return $upsertRes;
					}
				}
			}
			if (empty($plans)) {
				return $this->makeError('NO_SLOTS_GENERATED', 'No existing schedule slots matched the specified dates.', 400, 'slots', 'Verify existing schedule slots on the target dates.');
			}
			return $plans;
		}

		$startDateStr = isset($input['startDate']) && is_string($input['startDate']) ? trim($input['startDate']) : '';
		$endDateStr = isset($input['endDate']) && is_string($input['endDate']) ? trim($input['endDate']) : $startDateStr;
		$startDt = $this->parseStrictDate($startDateStr, $tz);
		if ($startDt === false) {
			return $this->makeError('INVALID_DATE_FORMAT', 'startDate must be in YYYY-MM-DD format.', 400, 'startDate', 'Provide startDate in YYYY-MM-DD format.');
		}
		$endDt = $this->parseStrictDate($endDateStr, $tz);
		if ($endDt === false) {
			return $this->makeError('INVALID_DATE_FORMAT', 'endDate must be in YYYY-MM-DD format.', 400, 'endDate', 'Provide endDate in YYYY-MM-DD format.');
		}
		if ($endDt < $startDt) {
			return $this->makeError('INVALID_DATE_RANGE', 'endDate must be on or after startDate.', 400, 'endDate', 'Set endDate >= startDate.');
		}
		if ((intval($startDt->diff($endDt)->days) + 1) > self::MAX_RANGE_DAYS) {
			return $this->makeError('DATE_RANGE_EXCEEDED', sprintf('Date range cannot exceed %d days.', self::MAX_RANGE_DAYS), 400, 'endDate', 'Use a smaller date range.');
		}

		$isSingleDay = ($startDt->format('Y-m-d') === $endDt->format('Y-m-d'));
		if ($isSingleDay) {
			$singleWeekday = (int) $startDt->format('w');
			if (!isset($input['weekdays']) || $input['weekdays'] === '' || (is_array($input['weekdays']) && empty($input['weekdays']))) {
				$weekdays = array($singleWeekday);
			} else {
				$weekdays = $this->normalizeWeekdays($input['weekdays']);
				if (is_wp_error($weekdays)) {
					return $weekdays;
				}
				if (!in_array($singleWeekday, $weekdays, true)) {
					$weekdays = array($singleWeekday);
				}
			}
		} else {
			$weekdays = $this->normalizeWeekdays(isset($input['weekdays']) ? $input['weekdays'] : null);
			if (is_wp_error($weekdays)) {
				return $weekdays;
			}
		}

		$excludeMap = array();
		if (isset($input['excludeDates']) && is_array($input['excludeDates'])) {
			foreach ($input['excludeDates'] as $ex) {
				if (!is_string($ex) || trim($ex) === '') {
					continue;
				}
				$exDt = $this->parseStrictDate(trim($ex), $tz);
				if ($exDt === false) {
					return $this->makeError('INVALID_EXCLUDE_DATE', 'excludeDates entries must be in YYYY-MM-DD format.', 400, 'excludeDates', 'Provide valid YYYY-MM-DD dates.');
				}
				$excludeMap[$exDt->format('Y-m-d')] = true;
			}
		}

		$skipRegularHolidays = isset($input['skipRegularHolidays']) ? $this->toBool($input['skipRegularHolidays']) : false;
		if ($skipRegularHolidays) {
			foreach ($this->getRegularHolidayDates($calKey, $startDt, $endDt) as $holDate) {
				$excludeMap[$holDate] = true;
			}
		}

		$targetDates = array();
		$targetDateIsos = array();
		$cursor = $startDt;
		while ($cursor <= $endDt) {
			$dateIso = $cursor->format('Y-m-d');
			$wDay = intval($cursor->format('w'));
			if (in_array($wDay, $weekdays, true) && !isset($excludeMap[$dateIso])) {
				$targetDates[] = $cursor;
				$targetDateIsos[] = $dateIso;
			}
			$cursor = $cursor->modify('+1 day');
		}
		if (empty($targetDates)) {
			return $this->makeError('NO_SLOTS_GENERATED', 'No schedule slots matched the given dates, weekdays, and exclusions.', 400, 'startDate', 'Adjust date range, weekdays, or excludeDates.');
		}

		$breaks = array();
		if (isset($input['breakTimes']) && is_array($input['breakTimes'])) {
			foreach ($input['breakTimes'] as $brk) {
				if (!is_array($brk)) {
					continue;
				}
				$bStartStr = isset($brk['start']) ? (string) $brk['start'] : (isset($brk['startTime']) ? (string) $brk['startTime'] : '');
				$bEndStr = isset($brk['end']) ? (string) $brk['end'] : (isset($brk['endTime']) ? (string) $brk['endTime'] : '');
				$bStart = $this->parseTimeMinutes($bStartStr);
				$bEnd = $this->parseTimeMinutes($bEndStr);
				if ($bStart === false || $bEnd === false || $bEnd <= $bStart) {
					return $this->makeError('INVALID_BREAK_TIME', 'Each breakTimes entry must have valid HH:MM start and end with end > start.', 400, 'breakTimes', 'Provide e.g. {"start":"12:00","end":"13:00"}.');
				}
				$breaks[] = array('start' => $bStart, 'end' => $bEnd);
			}
		}

		$hasAnyMutation = ($defaultDelete || $hasDefaultStop || $hasDefaultCap || $hasDefaultPub || $hasDefaultTitle || $hasDefaultDeadline || $hasDefaultCost);

		$emitExistingPlans = function ($existingByDate, $minTimeMins = null, $maxTimeMins = null, $maxExclusive = false) use (
			$upsertPlan, $targetDates, $breaks,
			$hasDefaultCap, $defaultCap, $hasDefaultTitle, $defaultTitle,
			$hasDefaultDeadline, $defaultDeadline, $hasDefaultStop, $defaultStop,
			$hasDefaultCost, $defaultCost, $hasDefaultDelete, $defaultDelete, $hasDefaultPub, $defaultPub
		) {
			foreach ($targetDates as $dtObj) {
				$iso = $dtObj->format('Y-m-d');
				$dayRows = isset($existingByDate[$iso]) ? $existingByDate[$iso] : array();
				foreach ($dayRows as $exRow) {
					$hr = intval($exRow['hour']);
					$mn = intval($exRow['min']);
					$slotMin = ($hr * 60) + $mn;
					if ($minTimeMins !== null && $slotMin < $minTimeMins) {
						continue;
					}
					if ($maxTimeMins !== null && ($maxExclusive ? ($slotMin >= $maxTimeMins) : ($slotMin > $maxTimeMins))) {
						continue;
					}
					$inBreak = false;
					foreach ($breaks as $b) {
						if ($slotMin >= $b['start'] && $slotMin < $b['end']) {
							$inBreak = true;
							break;
						}
					}
					if ($inBreak) {
						continue;
					}
					$unixTime = $dtObj->setTime($hr, $mn, 0)->getTimestamp();
					$upsertRes = $upsertPlan(array(
						'date'               => $iso,
						'year'               => intval($dtObj->format('Y')),
						'month'              => intval($dtObj->format('n')),
						'day'                => intval($dtObj->format('j')),
						'hour'               => $hr,
						'min'                => $mn,
						'unixTime'           => $unixTime,
						'capacity'           => $hasDefaultCap ? $defaultCap : null,
						'hasCapacity'        => $hasDefaultCap,
						'title'              => $defaultTitle,
						'hasTitle'           => $hasDefaultTitle,
						'deadlineTime'       => $defaultDeadline,
						'hasDeadlineTime'    => $hasDefaultDeadline,
						'stop'               => $defaultStop,
						'hasStop'            => $hasDefaultStop,
						'cost'               => $defaultCost,
						'hasCost'            => $hasDefaultCost,
						'delete'             => $defaultDelete,
						'hasDelete'          => $hasDefaultDelete,
						'hasPublishingDate'  => $hasDefaultPub,
						'publishingDate'     => $hasDefaultPub ? intval($defaultPub['timestamp']) : null,
						'publishingDatePost' => $hasDefaultPub ? (string) $defaultPub['postValue'] : null,
					));
					if (is_wp_error($upsertRes)) {
						return $upsertRes;
					}
				}
			}
			return true;
		};

		if ($type === 'hotel') {
			if ($defaultDelete || !$hasDefaultCap) {
				if (!$hasAnyMutation) {
					return $this->makeError('INVALID_CAPACITY', 'capacity (>= 0) is required.', 400, 'capacity', 'Provide a non-negative integer capacity or a field to update.');
				}
				$existingByDate = $this->loadExistingOpenSlotsForDates($calKey, $targetDateIsos);
				$emitRes = $emitExistingPlans($existingByDate, null, null);
				if (is_wp_error($emitRes)) {
					return $emitRes;
				}
				if (empty($plans)) {
					return $this->makeError('NO_SLOTS_GENERATED', 'No existing schedule slots matched the given dates.', 400, 'startDate', 'Verify existing schedule slots on the target dates.');
				}
				return $plans;
			}
			$timePairs = array(array('hour' => 0, 'min' => 0));
		} else {
			$startTimeStr = isset($input['startTime']) && is_string($input['startTime']) ? trim($input['startTime']) : '';
			$endTimeStr = isset($input['endTime']) && is_string($input['endTime']) ? trim($input['endTime']) : '';
			$hasTimeRange = ($startTimeStr !== '' || $endTimeStr !== '');
			$hasInterval = (
				(array_key_exists('intervalMinutes', $input) && $input['intervalMinutes'] !== null && $input['intervalMinutes'] !== '')
				|| (array_key_exists('slotIntervalMinutes', $input) && $input['slotIntervalMinutes'] !== null && $input['slotIntervalMinutes'] !== '')
			);

			if (!$hasTimeRange) {
				if (!$hasAnyMutation) {
					return $this->makeError('INVALID_TIME', 'startTime and endTime must be valid 24-hour HH:MM strings.', 400, 'startTime', 'Provide e.g. startTime="09:00", endTime="17:00", or specify stop/delete/capacity/publishingDate for existing slots.');
				}
				$existingByDate = $this->loadExistingOpenSlotsForDates($calKey, $targetDateIsos);
				$emitRes = $emitExistingPlans($existingByDate, null, null);
				if (is_wp_error($emitRes)) {
					return $emitRes;
				}
				if (empty($plans)) {
					return $this->makeError('NO_SLOTS_GENERATED', 'No existing schedule slots matched the given dates.', 400, 'startDate', 'Create slots first or verify existing schedule dates.');
				}
				return $plans;
			}

			$resolvedEndStr = ($endTimeStr !== '') ? $endTimeStr : $startTimeStr;
			$startMins = $this->parseTimeMinutes($startTimeStr);
			$endMins = $this->parseTimeMinutes($resolvedEndStr);
			if ($startMins === false || $endMins === false) {
				return $this->makeError('INVALID_TIME', 'startTime and endTime must be valid 24-hour HH:MM strings.', 400, 'startTime', 'Provide e.g. startTime="09:00", endTime="17:00".');
			}
			if ($endMins < $startMins) {
				return $this->makeError('INVALID_TIME_RANGE', 'endTime must be on or after startTime.', 400, 'endTime', 'Set endTime >= startTime.');
			}

			$isModifyOnly = ($defaultDelete || !$hasDefaultCap);
			$preferExisting = !$hasInterval && ($isModifyOnly || ($hasDefaultCap && $defaultCap === 0) || ($hasDefaultStop && $defaultStop === true));
			if ($preferExisting) {
				$existingByDate = $this->loadExistingOpenSlotsForDates($calKey, $targetDateIsos);
				$maxExclusive = ($endMins > $startMins);
				$emitRes = $emitExistingPlans($existingByDate, $startMins, $endMins, $maxExclusive);
				if (is_wp_error($emitRes)) {
					return $emitRes;
				}
				if (!empty($plans)) {
					return $plans;
				}
				if ($isModifyOnly) {
					return $this->makeError('NO_SLOTS_GENERATED', 'No existing schedule slots matched the specified date and time range.', 400, 'startTime', 'Verify existing slots in the requested time window.');
				}
			}

			if (!$hasDefaultCap) {
				return $this->makeError('INVALID_CAPACITY', 'capacity (>= 0) is required.', 400, 'capacity', 'Provide a non-negative integer capacity.');
			}

			$intervalRaw = array_key_exists('intervalMinutes', $input) ? $input['intervalMinutes'] : (array_key_exists('slotIntervalMinutes', $input) ? $input['slotIntervalMinutes'] : 60);
			$intervalMinutes = $this->parseStrictNonNegInt($intervalRaw);
			if ($intervalMinutes === false || $intervalMinutes < 1 || $intervalMinutes > 1440) {
				return $this->makeError('INVALID_INTERVAL', 'intervalMinutes must be between 1 and 1440.', 400, 'intervalMinutes', 'Use a positive interval in minutes (e.g. 30, 60).');
			}

			if ($startMins === $endMins) {
				$candidates = array($startMins);
			} else {
				$candidates = array();
				for ($t = $startMins; ($t + $intervalMinutes) <= $endMins; $t += $intervalMinutes) {
					$candidates[] = $t;
				}
				if (empty($candidates)) {
					$candidates[] = $startMins;
				}
			}

			$timePairs = array();
			foreach ($candidates as $tMin) {
				$inBreak = false;
				$slotEndMin = $tMin + $intervalMinutes;
				foreach ($breaks as $b) {
					if ($tMin < $b['end'] && $slotEndMin > $b['start']) {
						$inBreak = true;
						break;
					}
				}
				if (!$inBreak) {
					$timePairs[] = array(
						'hour' => intdiv($tMin, 60),
						'min'  => $tMin % 60,
					);
				}
			}
		}

		if (empty($timePairs)) {
			return $this->makeError('NO_SLOTS_GENERATED', 'No time slots matched the specified time range and break settings.', 400, 'startTime', 'Adjust startTime, endTime, intervalMinutes, or breakTimes.');
		}

		foreach ($targetDates as $dtObj) {
			$dateIso = $dtObj->format('Y-m-d');
			foreach ($timePairs as $tp) {
				$unixTime = $dtObj->setTime($tp['hour'], $tp['min'], 0)->getTimestamp();
				$upsertRes = $upsertPlan(array(
					'date'               => $dateIso,
					'year'               => intval($dtObj->format('Y')),
					'month'              => intval($dtObj->format('n')),
					'day'                => intval($dtObj->format('j')),
					'hour'               => $tp['hour'],
					'min'                => $tp['min'],
					'unixTime'           => $unixTime,
					'capacity'           => $defaultCap,
					'hasCapacity'        => $hasDefaultCap,
					'title'              => $defaultTitle,
					'hasTitle'           => $hasDefaultTitle,
					'deadlineTime'       => $defaultDeadline,
					'hasDeadlineTime'    => $hasDefaultDeadline,
					'stop'               => $defaultStop,
					'hasStop'            => $hasDefaultStop,
					'cost'               => $defaultCost,
					'hasCost'            => $hasDefaultCost,
					'delete'             => $defaultDelete,
					'hasDelete'          => $hasDefaultDelete,
					'hasPublishingDate'  => $hasDefaultPub,
					'publishingDate'     => $hasDefaultPub ? intval($defaultPub['timestamp']) : null,
					'publishingDatePost' => $hasDefaultPub ? (string) $defaultPub['postValue'] : null,
				));
				if (is_wp_error($upsertRes)) {
					return $upsertRes;
				}
			}
		}

		if (empty($plans)) {
			return $this->makeError('NO_SLOTS_GENERATED', 'No schedule slots matched the given dates, weekdays, and exclusions.', 400, 'startDate', 'Adjust date range, weekdays, or excludeDates.');
		}

		return $plans;
	}

	/**
	 * Count active non-canceled bookings protecting a schedule slot.
	 *
	 * @param int                       $calendarKey Calendar account key.
	 * @param array<string, mixed>|null $existingRow Existing schedules table row.
	 * @param int                       $unixTime    Slot unix timestamp.
	 * @param booking_package_schedule  $schedule    Schedule instance.
	 * @return int
	 */
	private function countActiveBookingsForSlot($calendarKey, $existingRow, $unixTime, $schedule) {
		if (!is_array($existingRow)) {
			return 0;
		}
		$rowBooked = max(0, intval($existingRow['capacity']) - intval($existingRow['remainder']));

		global $wpdb;
		$bookedTable = $wpdb->prefix . 'booking_package_booked_customers';
		$accountKeys = array(intval($calendarKey));
		$sharingAccounts = $schedule->getCalendarAccountsWithHavingSchedulesSharing($calendarKey);
		foreach ((array) $sharingAccounts as $sharingAcc) {
			if (is_array($sharingAcc) && isset($sharingAcc['key'])) {
				$accountKeys[] = intval($sharingAcc['key']);
			}
		}
		$placeholders = implode(',', array_fill(0, count($accountKeys), '%d'));
		$params = array_merge($accountKeys, array(intval($unixTime), intval($existingRow['key'])));
		$bookedSum = intval($wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(`applicantCount`), 0) FROM `{$bookedTable}` WHERE `accountKey` IN ({$placeholders}) AND (`scheduleUnixTime` = %d OR `scheduleKey` = %d) AND `status` != 'canceled';",
				$params
			)
		));

		return max($rowBooked, $bookedSum);
	}

	/**
	 * Batch-count active non-canceled bookings across a list of schedule rows (including sharing calendars).
	 *
	 * @param int                               $calendarKey Source calendar account key.
	 * @param array<int, array<string, mixed>>  $slotRows    Schedule rows loaded from DB.
	 * @param booking_package_schedule          $schedule    Schedule instance.
	 * @return array<int, int> Map of scheduleKey => bookedCount.
	 */
	private function countActiveBookingsForSlots($calendarKey, $slotRows, $schedule) {
		$counts = array();
		if (empty($slotRows)) {
			return $counts;
		}
		$unixList = array();
		$keyList = array();
		$validRows = array();
		foreach ($slotRows as $row) {
			if (!is_array($row) || !isset($row['key'])) {
				continue;
			}
			$sKey = intval($row['key']);
			$cap = isset($row['capacity']) ? intval($row['capacity']) : 0;
			$rem = isset($row['remainder']) ? intval($row['remainder']) : 0;
			$counts[$sKey] = max(0, $cap - $rem);
			$keyList[] = $sKey;
			$unixList[] = isset($row['unixTime']) ? intval($row['unixTime']) : 0;
			$validRows[] = $row;
		}
		if (empty($validRows)) {
			return $counts;
		}

		global $wpdb;
		$bookedTable = $wpdb->prefix . 'booking_package_booked_customers';
		$accountKeys = array(intval($calendarKey));
		$sharingAccounts = $schedule->getCalendarAccountsWithHavingSchedulesSharing($calendarKey);
		foreach ((array) $sharingAccounts as $sharingAcc) {
			if (is_array($sharingAcc) && isset($sharingAcc['key'])) {
				$accountKeys[] = intval($sharingAcc['key']);
			}
		}
		$accountKeys = array_values(array_unique($accountKeys));
		$unixList = array_values(array_unique($unixList));
		$keyList = array_values(array_unique($keyList));

		$accPlaceholders = implode(',', array_fill(0, count($accountKeys), '%d'));
		$unixPlaceholders = implode(',', array_fill(0, count($unixList), '%d'));
		$keyPlaceholders = implode(',', array_fill(0, count($keyList), '%d'));
		$params = array_merge($accountKeys, $unixList, $keyList);
		$bookedRows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT `scheduleUnixTime`, `scheduleKey`, `applicantCount` FROM `{$bookedTable}` WHERE `accountKey` IN ({$accPlaceholders}) AND (`scheduleUnixTime` IN ({$unixPlaceholders}) OR `scheduleKey` IN ({$keyPlaceholders})) AND `status` != 'canceled';",
				$params
			),
			ARRAY_A
		);
		if (is_array($bookedRows) && !empty($bookedRows)) {
			foreach ($validRows as $row) {
				$sKey = intval($row['key']);
				$sUnix = isset($row['unixTime']) ? intval($row['unixTime']) : 0;
				$bookedSum = 0;
				foreach ($bookedRows as $bRow) {
					if (!is_array($bRow)) {
						continue;
					}
					$bUnix = isset($bRow['scheduleUnixTime']) ? intval($bRow['scheduleUnixTime']) : 0;
					$bKey = isset($bRow['scheduleKey']) ? intval($bRow['scheduleKey']) : 0;
					if ($bUnix === $sUnix || $bKey === $sKey) {
						$bookedSum += isset($bRow['applicantCount']) ? intval($bRow['applicantCount']) : 0;
					}
				}
				if ($bookedSum > $counts[$sKey]) {
					$counts[$sKey] = $bookedSum;
				}
			}
		}

		return $counts;
	}

	/**
	 * Load weekly schedule templates for a Day calendar ordered by weekday and time.
	 *
	 * @param int $calendarKey Calendar account key.
	 * @return array<int, array<string, mixed>>
	 */
	private function loadWeeklyTemplates($calendarKey) {
		global $wpdb;
		$templateTable = $wpdb->prefix . 'booking_package_template_schedules';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT `key`, `weekKey`, `hour`, `min`, `title`, `capacity`, `deadlineTime`, `stop` FROM `{$templateTable}` WHERE `accountKey` = %d ORDER BY `weekKey` ASC, `hour` ASC, `min` ASC;",
				intval($calendarKey)
			),
			ARRAY_A
		);
		$templates = array();
		foreach ((array) $rows as $tpl) {
			if (!is_array($tpl)) {
				continue;
			}
			$hour = intval($tpl['hour']);
			$min = intval($tpl['min']);
			$templates[] = array(
				'templateKey'  => intval($tpl['key']),
				'weekday'      => intval($tpl['weekKey']),
				'time'         => sprintf('%02d:%02d', $hour, $min),
				'hour'         => $hour,
				'min'          => $min,
				'title'        => (isset($tpl['title']) && $tpl['title'] !== null) ? (string) $tpl['title'] : '',
				'capacity'     => isset($tpl['capacity']) ? intval($tpl['capacity']) : 0,
				'deadlineTime' => isset($tpl['deadlineTime']) ? intval($tpl['deadlineTime']) : 0,
				'paused'       => (isset($tpl['stop']) && (string) $tpl['stop'] === 'true'),
			);
		}
		return $templates;
	}

	/**
	 * Expand and validate weeklyTemplates entries into normalized (weekKey, hour, min) plans.
	 *
	 * @param mixed $rawTemplates Raw weeklyTemplates input array.
	 * @param int   $calendarKey  Calendar account key.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function buildWeeklyTemplatePlans($rawTemplates, $calendarKey) {
		if (!is_array($rawTemplates) || empty($rawTemplates)) {
			return $this->makeError(
				'INVALID_WEEKLY_TEMPLATES',
				'weeklyTemplates must be a non-empty array.',
				400,
				'weeklyTemplates',
				'Provide at least one weekly template rule object.'
			);
		}

		$plans = array();
		$indexByKey = array();
		$existingByWeekday = null;

		foreach ($rawTemplates as $tplIn) {
			if (!is_array($tplIn)) {
				return $this->makeError(
					'INVALID_WEEKLY_TEMPLATE',
					'Each weeklyTemplates entry must be an object.',
					400,
					'weeklyTemplates',
					'Provide valid weekly template objects.'
				);
			}

			if (array_key_exists('weekdays', $tplIn) && $tplIn['weekdays'] !== null && $tplIn['weekdays'] !== '') {
				$weekdays = $this->normalizeWeekdays($tplIn['weekdays']);
			} elseif (array_key_exists('weekday', $tplIn) && $tplIn['weekday'] !== null && $tplIn['weekday'] !== '') {
				$weekdays = $this->normalizeWeekdays(array($tplIn['weekday']));
			} else {
				return $this->makeError(
					'INVALID_WEEKDAYS',
					'Each weeklyTemplates entry must specify weekday (0-6) or weekdays ([0-6]).',
					400,
					'weeklyTemplates',
					'Specify weekday (0=Sun..6=Sat) or weekdays array.'
				);
			}
			if (is_wp_error($weekdays)) {
				return $weekdays;
			}

			$hasTitle = array_key_exists('title', $tplIn) && $tplIn['title'] !== null;
			$title = $hasTitle ? sanitize_text_field((string) $tplIn['title']) : '';

			$hasCapacity = array_key_exists('capacity', $tplIn) && $tplIn['capacity'] !== null && $tplIn['capacity'] !== '';
			$capacity = 1;
			if ($hasCapacity) {
				$parsedCap = $this->parseStrictNonNegInt($tplIn['capacity']);
				if ($parsedCap === false) {
					return $this->makeError('INVALID_CAPACITY', 'capacity (>= 0) must be a non-negative integer.', 400, 'weeklyTemplates', 'Provide a non-negative integer capacity.');
				}
				$capacity = $parsedCap;
			}

			list($hasDeadKey, $rawDead) = self::pickKey($tplIn, array('deadlineTime', 'bookingDeadlineMinutes'));
			$hasDeadlineTime = $hasDeadKey && $rawDead !== null && $rawDead !== '';
			$deadlineTime = 0;
			if ($hasDeadlineTime) {
				$parsedDead = $this->parseStrictNonNegInt($rawDead);
				if ($parsedDead === false) {
					return $this->makeError('INVALID_DEADLINE', 'deadlineTime must be a non-negative integer.', 400, 'weeklyTemplates', 'Provide a non-negative integer deadlineTime.');
				}
				$deadlineTime = $parsedDead;
			}

			list($hasStopKey, $rawStop) = self::pickKey($tplIn, array('paused', 'stop'));
			$hasStop = $hasStopKey && $rawStop !== null && $rawStop !== '';
			$stop = $hasStop ? $this->toBool($rawStop) : false;

			$hasDelete = array_key_exists('delete', $tplIn) && $tplIn['delete'] !== null && $tplIn['delete'] !== '';
			$delete = $hasDelete ? $this->toBool($tplIn['delete']) : false;

			$timePairs = array();
			$seenTime = array();
			$addPair = function ($hr, $mn) use (&$timePairs, &$seenTime) {
				$k = sprintf('%02d:%02d', $hr, $mn);
				if (!isset($seenTime[$k])) {
					$seenTime[$k] = true;
					$timePairs[] = array('hour' => $hr, 'min' => $mn);
				}
			};
			$targetSlots = array();

			if (array_key_exists('times', $tplIn) && $tplIn['times'] !== null) {
				if (!is_array($tplIn['times']) || empty($tplIn['times'])) {
					return $this->makeError('INVALID_TIME', 'times must be a non-empty array of HH:MM strings.', 400, 'weeklyTemplates', 'Provide e.g. ["09:00", "10:00"].');
				}
				foreach ($tplIn['times'] as $tStr) {
					$mins = is_string($tStr) ? $this->parseTimeMinutes($tStr) : false;
					if ($mins === false) {
						return $this->makeError('INVALID_TIME', 'Each time in times[] must be a valid 24-hour HH:MM string.', 400, 'weeklyTemplates', 'Use 24-hour HH:MM format.');
					}
					$addPair(intdiv($mins, 60), $mins % 60);
				}
			} elseif (array_key_exists('time', $tplIn) && $tplIn['time'] !== null && $tplIn['time'] !== '') {
				$mins = is_string($tplIn['time']) ? $this->parseTimeMinutes($tplIn['time']) : false;
				if ($mins === false) {
					return $this->makeError('INVALID_TIME', 'time must be a valid 24-hour HH:MM string.', 400, 'weeklyTemplates', 'Use 24-hour HH:MM format.');
				}
				$addPair(intdiv($mins, 60), $mins % 60);
			} elseif (array_key_exists('startTime', $tplIn) && is_string($tplIn['startTime']) && trim($tplIn['startTime']) !== '') {
				$startMins = $this->parseTimeMinutes($tplIn['startTime']);
				$endTimeStr = (isset($tplIn['endTime']) && is_string($tplIn['endTime']) && trim($tplIn['endTime']) !== '') ? trim($tplIn['endTime']) : trim($tplIn['startTime']);
				$endMins = $this->parseTimeMinutes($endTimeStr);
				if ($startMins === false || $endMins === false) {
					return $this->makeError('INVALID_TIME', 'startTime and endTime must be valid 24-hour HH:MM strings.', 400, 'weeklyTemplates', 'Provide e.g. startTime="09:00", endTime="17:00".');
				}
				if ($endMins < $startMins) {
					return $this->makeError('INVALID_TIME_RANGE', 'endTime must be on or after startTime.', 400, 'weeklyTemplates', 'Set endTime >= startTime.');
				}
				list($hasIntKey, $rawInt) = self::pickKey($tplIn, array('intervalMinutes', 'slotIntervalMinutes'));
				$intervalRaw = ($hasIntKey && $rawInt !== null && $rawInt !== '') ? $rawInt : 60;
				$intervalMinutes = $this->parseStrictNonNegInt($intervalRaw);
				if ($intervalMinutes === false || $intervalMinutes < 1 || $intervalMinutes > 1440) {
					return $this->makeError('INVALID_INTERVAL', 'intervalMinutes must be between 1 and 1440.', 400, 'weeklyTemplates', 'Use a positive interval in minutes (e.g. 30, 60).');
				}
				$breaks = array();
				if (isset($tplIn['breakTimes']) && is_array($tplIn['breakTimes'])) {
					foreach ($tplIn['breakTimes'] as $brk) {
						if (!is_array($brk)) {
							continue;
						}
						$bStartStr = isset($brk['start']) ? (string) $brk['start'] : (isset($brk['startTime']) ? (string) $brk['startTime'] : '');
						$bEndStr = isset($brk['end']) ? (string) $brk['end'] : (isset($brk['endTime']) ? (string) $brk['endTime'] : '');
						$bStart = $this->parseTimeMinutes($bStartStr);
						$bEnd = $this->parseTimeMinutes($bEndStr);
						if ($bStart === false || $bEnd === false || $bEnd <= $bStart) {
							return $this->makeError('INVALID_BREAK_TIME', 'Each breakTimes entry must have valid HH:MM start and end with end > start.', 400, 'weeklyTemplates', 'Provide e.g. {"start":"12:00","end":"13:00"}.');
						}
						$breaks[] = array('start' => $bStart, 'end' => $bEnd);
					}
				}
				if ($startMins === $endMins) {
					$candidates = array($startMins);
				} else {
					$candidates = array();
					for ($t = $startMins; ($t + $intervalMinutes) <= $endMins; $t += $intervalMinutes) {
						$candidates[] = $t;
					}
					if (empty($candidates)) {
						$candidates[] = $startMins;
					}
				}
				foreach ($candidates as $tMin) {
					$inBreak = false;
					$slotEndMin = $tMin + $intervalMinutes;
					foreach ($breaks as $b) {
						if ($tMin < $b['end'] && $slotEndMin > $b['start']) {
							$inBreak = true;
							break;
						}
					}
					if (!$inBreak) {
						$addPair(intdiv($tMin, 60), $tMin % 60);
					}
				}
			} elseif (array_key_exists('hour', $tplIn) && $tplIn['hour'] !== null && $tplIn['hour'] !== '') {
				$hr = $this->parseStrictNonNegInt($tplIn['hour']);
				$mnRaw = array_key_exists('min', $tplIn) ? $tplIn['min'] : (array_key_exists('minute', $tplIn) ? $tplIn['minute'] : 0);
				$mn = $this->parseStrictNonNegInt($mnRaw);
				if ($hr === false || $mn === false || $hr > 23 || $mn > 59) {
					return $this->makeError('INVALID_TIME', 'hour (0-23) and min (0-59) must be valid integers.', 400, 'weeklyTemplates', 'Specify valid hour/min or HH:MM time.');
				}
				$addPair($hr, $mn);
			} else {
				$hasModProp = ($hasTitle || $hasCapacity || $hasDeadlineTime || $hasStop || $hasDelete);
				if (!$hasModProp) {
					return $this->makeError('INVALID_TIME', 'Each weeklyTemplates entry must specify time, times, or startTime.', 400, 'weeklyTemplates', 'Provide time="09:00", times=["09:00"], or startTime/endTime.');
				}
				if ($existingByWeekday === null) {
					global $wpdb;
					$templateTable = $wpdb->prefix . 'booking_package_template_schedules';
					$existingRows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT `weekKey`, `hour`, `min` FROM `{$templateTable}` WHERE `accountKey` = %d ORDER BY `weekKey` ASC, `hour` ASC, `min` ASC;",
							intval($calendarKey)
						),
						ARRAY_A
					);
					$existingByWeekday = array();
					foreach ((array) $existingRows as $exRow) {
						if (!is_array($exRow)) {
							continue;
						}
						$exWk = intval($exRow['weekKey']);
						if (!isset($existingByWeekday[$exWk])) {
							$existingByWeekday[$exWk] = array();
						}
						$existingByWeekday[$exWk][] = array(
							'hour' => intval($exRow['hour']),
							'min'  => intval($exRow['min']),
						);
					}
				}
				foreach ($weekdays as $wk) {
					$wkInt = intval($wk);
					if (!empty($existingByWeekday[$wkInt])) {
						foreach ($existingByWeekday[$wkInt] as $exPair) {
							$targetSlots[] = array(
								'weekKey' => $wkInt,
								'hour'    => intval($exPair['hour']),
								'min'     => intval($exPair['min']),
							);
						}
					}
				}
				if (empty($targetSlots)) {
					return $this->makeError(
						'NO_MATCHING_WEEKLY_TEMPLATES',
						'No existing weekly templates matched the specified weekday(s).',
						400,
						'weeklyTemplates',
						'Specify time, times, or startTime to create new weekly templates, or target a weekday with existing templates.'
					);
				}
			}

			if (empty($targetSlots)) {
				if (empty($timePairs)) {
					return $this->makeError('NO_SLOTS_GENERATED', 'No weekly template times matched the specified range and breakTimes.', 400, 'weeklyTemplates', 'Adjust startTime, endTime, intervalMinutes, or breakTimes.');
				}
				foreach ($weekdays as $wk) {
					foreach ($timePairs as $pair) {
						$targetSlots[] = array(
							'weekKey' => intval($wk),
							'hour'    => intval($pair['hour']),
							'min'     => intval($pair['min']),
						);
					}
				}
			}

			foreach ($targetSlots as $tSlot) {
				$mapKey = $tSlot['weekKey'] . '|' . $tSlot['hour'] . '|' . $tSlot['min'];
				if (isset($indexByKey[$mapKey])) {
					$idx = $indexByKey[$mapKey];
					$existingPlan = $plans[$idx];
					if ($hasDelete) {
						$existingPlan['delete'] = $delete;
						$existingPlan['hasDelete'] = true;
					}
					if ($hasTitle) {
						$existingPlan['title'] = $title;
						$existingPlan['hasTitle'] = true;
					}
					if ($hasCapacity) {
						$existingPlan['capacity'] = $capacity;
						$existingPlan['hasCapacity'] = true;
					}
					if ($hasDeadlineTime) {
						$existingPlan['deadlineTime'] = $deadlineTime;
						$existingPlan['hasDeadlineTime'] = true;
					}
					if ($hasStop) {
						$existingPlan['stop'] = $stop;
						$existingPlan['hasStop'] = true;
					}
					$plans[$idx] = $existingPlan;
				} else {
					$indexByKey[$mapKey] = count($plans);
					$plans[] = array(
						'weekKey'         => intval($tSlot['weekKey']),
						'hour'            => intval($tSlot['hour']),
						'min'             => intval($tSlot['min']),
						'title'           => $title,
						'hasTitle'        => $hasTitle,
						'capacity'        => $capacity,
						'hasCapacity'     => $hasCapacity,
						'deadlineTime'    => $deadlineTime,
						'hasDeadlineTime' => $hasDeadlineTime,
						'stop'            => $stop,
						'hasStop'         => $hasStop,
						'delete'          => $delete,
						'hasDelete'       => $hasDelete,
					);
					if (count($plans) > self::MAX_BULK_SLOTS) {
						return $this->makeError('TOO_MANY_SLOTS', sprintf('A single bulk operation cannot exceed %d weekly template slots.', self::MAX_BULK_SLOTS), 400, 'weeklyTemplates', 'Split into smaller sets.');
					}
				}
			}
		}

		return $plans;
	}

	/**
	 * Apply validated weekly template plans to booking_package_template_schedules.
	 *
	 * @param int                             $calendarKey       Calendar account key.
	 * @param array<int, array<string,mixed>> $tplPlans          Validated weekly template plans.
	 * @param bool                            $overwriteExisting Whether to overwrite existing matching templates.
	 * @return array<string, int>|WP_Error
	 */
	private function applyWeeklyTemplatePlans($calendarKey, $tplPlans, $overwriteExisting) {
		global $wpdb;
		$templateTable = $wpdb->prefix . 'booking_package_template_schedules';
		$created = 0;
		$updated = 0;
		$deleted = 0;
		$skipped = 0;
		$uploadDate = time();

		foreach ($tplPlans as $plan) {
			$existingRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `{$templateTable}` WHERE `accountKey` = %d AND `weekKey` = %d AND `hour` = %d AND `min` = %d ORDER BY `key` ASC LIMIT 1;",
					array(intval($calendarKey), intval($plan['weekKey']), intval($plan['hour']), intval($plan['min']))
				),
				ARRAY_A
			);
			$isDelete = !empty($plan['delete']);

			if (is_array($existingRow)) {
				$rowKey = intval($existingRow['key']);
				if ($isDelete) {
					$res = $wpdb->query(
						$wpdb->prepare(
							"DELETE FROM `{$templateTable}` WHERE `key` = %d;",
							$rowKey
						)
					);
					if ($res === false) {
						return $this->makeError('TEMPLATE_DELETE_FAILED', 'Failed to delete weekly schedule template.', 500, 'weeklyTemplates');
					}
					$deleted++;
				} elseif (!$overwriteExisting) {
					$skipped++;
				} else {
					$newTitle = !empty($plan['hasTitle']) ? (string) $plan['title'] : (isset($existingRow['title']) ? (string) $existingRow['title'] : '');
					$newCap = !empty($plan['hasCapacity']) ? intval($plan['capacity']) : intval($existingRow['capacity']);
					$newDeadline = !empty($plan['hasDeadlineTime']) ? intval($plan['deadlineTime']) : intval($existingRow['deadlineTime']);
					$newStop = !empty($plan['hasStop'])
						? (!empty($plan['stop']) ? 'true' : 'false')
						: ((isset($existingRow['stop']) && (string) $existingRow['stop'] === 'true') ? 'true' : 'false');

					$res = $wpdb->query(
						$wpdb->prepare(
							"UPDATE `{$templateTable}` SET `title` = %s, `capacity` = %d, `deadlineTime` = %d, `stop` = %s, `uploadDate` = %d WHERE `key` = %d;",
							array($newTitle, $newCap, $newDeadline, $newStop, $uploadDate, $rowKey)
						)
					);
					if ($res === false) {
						return $this->makeError('TEMPLATE_UPDATE_FAILED', 'Failed to update weekly schedule template.', 500, 'weeklyTemplates');
					}
					$updated++;
				}
			} else {
				if ($isDelete) {
					$skipped++;
				} else {
					$newTitle = !empty($plan['hasTitle']) ? (string) $plan['title'] : '';
					$newCap = !empty($plan['hasCapacity']) ? intval($plan['capacity']) : 1;
					$newDeadline = !empty($plan['hasDeadlineTime']) ? intval($plan['deadlineTime']) : 0;
					$newStop = (!empty($plan['hasStop']) && !empty($plan['stop'])) ? 'true' : 'false';

					$res = $wpdb->query(
						$wpdb->prepare(
							"INSERT INTO `{$templateTable}` (`accountKey`, `weekKey`, `hour`, `min`, `title`, `cost`, `capacity`, `deadlineTime`, `stop`, `holiday`, `uploadDate`) VALUES (%d, %d, %d, %d, %s, %d, %d, %d, %s, %s, %d);",
							array(intval($calendarKey), intval($plan['weekKey']), intval($plan['hour']), intval($plan['min']), $newTitle, 0, $newCap, $newDeadline, $newStop, 'false', $uploadDate)
						)
					);
					if ($res === false) {
						return $this->makeError('TEMPLATE_INSERT_FAILED', 'Failed to create weekly schedule template.', 500, 'weeklyTemplates');
					}
					$created++;
				}
			}
		}

		return array(
			'created' => $created,
			'updated' => $updated,
			'deleted' => $deleted,
			'skipped' => $skipped,
		);
	}

	/**
	 * Bulk generate and upsert schedule slots across multiple days and time windows.
	 *
	 * Enforces:
	 * - Channel-specific authentication, calendar settings permission and feature flags
	 * - Strict humanConfirmed === true requirement
	 * - Free plan (isExtensionsValid) guard for multi-day bulk generation
	 * - Overwrite protection for slots with existing active bookings
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function bulkUpsertSchedules($input, $channel = 'admin_dashboard') {
		$access = $channel === 'abilities' ? $this->aiAgent->checkAdminScheduleWritePermission() : $this->checkAdminAccess(true);
		if (is_wp_error($access)) {
			return $access;
		}

		$input = is_array($input) ? $input : array();
		if (empty($input['humanConfirmed']) || $input['humanConfirmed'] !== true) {
			return $this->makeError(
				'HUMAN_CONFIRMATION_REQUIRED',
				'Explicit administrator confirmation (humanConfirmed=true) is required before applying bulk schedule changes.',
				400,
				'humanConfirmed',
				'Review the preview table and confirm to apply.'
			);
		}

		$calendarKey = isset($input['calendarKey']) ? intval($input['calendarKey']) : 0;
		if ($calendarKey <= 0) {
			return $this->makeError('INVALID_CALENDAR_KEY', 'calendarKey must be a positive integer.', 400, 'calendarKey', 'Select a valid calendar.');
		}

		$schedule = $this->createSchedule();
		$account = $schedule->getCalendarAccount($calendarKey);
		if ($account === false || !is_array($account)) {
			return $this->makeError('CALENDAR_NOT_FOUND', 'The requested calendar was not found.', 404, 'calendarKey', 'Select an existing calendar.');
		}

		if (isset($account['schedulesSharing']) && intval($account['schedulesSharing']) === 1) {
			return $this->makeError(
				'SHARED_SCHEDULE_READONLY',
				'This calendar shares schedules from another calendar and cannot be modified directly.',
				400,
				'calendarKey',
				'Select the source calendar instead.'
			);
		}

		$calType = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		$hasWeeklyTemplates = array_key_exists('weeklyTemplates', $input) && $input['weeklyTemplates'] !== null;
		if ($hasWeeklyTemplates && $calType !== 'day') {
			return $this->makeError(
				'WEEKLY_TEMPLATE_UNSUPPORTED_FOR_HOTEL',
				'Weekly schedule templates are only supported on Day calendars.',
				400,
				'weeklyTemplates',
				'Use date-based schedule fields (startDate, endDate, rooms, nightlyRate) for Hotel calendars.'
			);
		}

		$hasDateScheduleInput = (
			array_key_exists('slots', $input)
			|| (isset($input['startDate']) && is_string($input['startDate']) && trim($input['startDate']) !== '')
			|| (isset($input['endDate']) && is_string($input['endDate']) && trim($input['endDate']) !== '')
		);

		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
			? $account['timezone']
			: 'UTC';
		$tz = $this->createDateTimeZone($tzName);

		$tplPlans = array();
		if ($hasWeeklyTemplates) {
			$tplPlans = $this->buildWeeklyTemplatePlans($input['weeklyTemplates'], $calendarKey);
			if (is_wp_error($tplPlans)) {
				return $tplPlans;
			}
		}

		$plans = array();
		if ($hasDateScheduleInput || !$hasWeeklyTemplates) {
			$plans = $this->buildBulkSlotPlans($input, $account, $tz, $calendarKey);
			if (is_wp_error($plans)) {
				return $plans;
			}

			$distinctDates = array();
			foreach ($plans as $plan) {
				$distinctDates[$plan['date']] = true;
			}

			$isExtensionsValid = (isset($account['isExtensionsValid']) && intval($account['isExtensionsValid']) === 1);
			if (!$isExtensionsValid && count($distinctDates) > 1) {
				return $this->makeError(
					'PAID_PLAN_REQUIRED',
					'Paid plan subscription required for multi-day bulk schedule creation.',
					403,
					'endDate',
					'Upgrade to a paid plan or limit bulk generation to a single day.'
				);
			}
		}

		$overwriteExisting = array_key_exists('overwriteExisting', $input) ? $this->toBool($input['overwriteExisting']) : true;
		$conflictPolicy = isset($input['conflictPolicy']) && is_string($input['conflictPolicy']) ? strtolower(trim($input['conflictPolicy'])) : 'skip_booked';
		if (!in_array($conflictPolicy, array('skip_booked', 'error'), true)) {
			$conflictPolicy = 'skip_booked';
		}

		global $wpdb;
		$schedulesTable = $wpdb->prefix . 'booking_package_schedules';

		$toInsertGroups = array();
		$toUpdateGroups = array();
		$skippedBookedSlots = array();
		$skippedExistingCount = 0;

		foreach ($plans as $plan) {
			$existingRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `unixTime` = %d AND `status` = 'open';",
					array($calendarKey, $plan['unixTime'])
				),
				ARRAY_A
			);

			if (is_array($existingRow)) {
				$bookedCount = $this->countActiveBookingsForSlot($calendarKey, $existingRow, $plan['unixTime'], $schedule);
				if ($bookedCount > 0) {
					if ($conflictPolicy === 'error') {
						return $this->makeError(
							'SLOT_HAS_BOOKINGS',
							sprintf('Schedule slot %s %02d:%02d has %d active booking(s) and cannot be overwritten.', $plan['date'], $plan['hour'], $plan['min'], $bookedCount),
							409,
							'slots',
							'Exclude booked slots or use conflictPolicy="skip_booked".'
						);
					}
					$skippedBookedSlots[] = array(
						'scheduleKey' => intval($existingRow['key']),
						'date'        => $plan['date'],
						'time'        => sprintf('%02d:%02d', $plan['hour'], $plan['min']),
						'bookedCount' => $bookedCount,
						'reason'      => 'existing_bookings',
					);
					continue;
				}
				$isDelete = !empty($plan['delete']);
				if (!$isDelete && !$overwriteExisting) {
					$skippedExistingCount++;
					continue;
				}
				$plan['scheduleKey'] = intval($existingRow['key']);
				if (empty($plan['hasCapacity'])) {
					$plan['capacity'] = intval($existingRow['capacity']);
				}
				if (empty($plan['hasTitle'])) {
					$plan['title'] = isset($existingRow['title']) ? (string) $existingRow['title'] : '';
				}
				if (empty($plan['hasDeadlineTime'])) {
					$plan['deadlineTime'] = intval($existingRow['deadlineTime']);
				}
				if (empty($plan['hasStop'])) {
					$plan['stop'] = (isset($existingRow['stop']) && (string) $existingRow['stop'] === 'true');
				}
				if ($calType !== 'hotel') {
					$plan['cost'] = 0;
					$plan['hasCost'] = false;
				} elseif (empty($plan['hasCost'])) {
					$plan['cost'] = isset($existingRow['cost']) ? intval($existingRow['cost']) : 0;
				}
				$pubGroupKey = !empty($plan['hasPublishingDate']) ? (string) $plan['publishingDatePost'] : '__KEEP__';
				$toUpdateGroups[$plan['date'] . '|' . $pubGroupKey][] = $plan;
			} else {
				if (!empty($plan['delete'])) {
					$skippedExistingCount++;
					continue;
				}
				if (empty($plan['hasCapacity']) || $plan['capacity'] === null) {
					return $this->makeError('INVALID_CAPACITY', 'capacity (>= 0) is required when creating new schedule slots.', 400, 'capacity', 'Provide a non-negative integer capacity.');
				}
				if ($calType !== 'hotel') {
					$plan['cost'] = 0;
					$plan['hasCost'] = false;
				}
				$pubInsertKey = (!empty($plan['hasPublishingDate']) && intval($plan['publishingDate']) > 0) ? (string) $plan['publishingDatePost'] : '__NONE__';
				$toInsertGroups[$plan['date'] . '|' . $pubInsertKey][] = $plan;
			}
		}

		$createdCount = 0;
		$updatedCount = 0;
		$deletedCount = 0;
		$costOverrides = array();
		$plannedInsertUnix = array();
		$plannedUpdateUnix = array();
		$plannedDeleteUnix = array();

		foreach ($toInsertGroups as $dayPlans) {
			$first = $dayPlans[0];
			$pubPostVal = (!empty($first['hasPublishingDate']) && intval($first['publishingDate']) > 0)
				? (string) $first['publishingDatePost']
				: null;
			$postOverrides = array(
				'accountKey'     => $calendarKey,
				'multipleDays'   => str_replace('-', '', $first['date']),
				'timeCount'      => count($dayPlans),
				'publishingDate' => $pubPostVal,
			);
			foreach ($dayPlans as $idx => $p) {
				$payload = array(
					'hour'         => $p['hour'],
					'min'          => $p['min'],
					'title'        => $p['title'],
					'capacity'     => $p['capacity'],
					'remainder'    => $p['capacity'],
					'stop'         => $p['stop'] ? 'true' : 'false',
					'deadlineTime' => $p['deadlineTime'],
					'delete'       => 'false',
				);
				$postOverrides['schedule' . $idx] = wp_slash((string) wp_json_encode($payload));
				$plannedInsertUnix[intval($p['unixTime'])] = true;
				if ($calType === 'hotel' && $p['cost'] !== null) {
					$costOverrides[$p['unixTime']] = intval($p['cost']);
				}
			}
			$this->withScheduleContext($postOverrides, $tzName, function () use ($schedule) {
				$schedule->addAccountSchedule();
			});
		}

		foreach ($toUpdateGroups as $dayPlans) {
			$first = $dayPlans[0];
			$pubPostVal = !empty($first['hasPublishingDate'])
				? (string) $first['publishingDatePost']
				: null;
			$postOverrides = array(
				'accountKey'     => $calendarKey,
				'year'           => $first['year'],
				'month'          => $first['month'],
				'day'            => $first['day'],
				'timeCount'      => count($dayPlans),
				'publishingDate' => $pubPostVal,
			);
			foreach ($dayPlans as $idx => $p) {
				$isDel = !empty($p['delete']);
				$payload = array(
					'key'          => $p['scheduleKey'],
					'hour'         => $p['hour'],
					'min'          => $p['min'],
					'title'        => $p['title'],
					'capacity'     => $p['capacity'],
					'remainder'    => $p['capacity'],
					'stop'         => $p['stop'] ? 'true' : 'false',
					'deadlineTime' => $p['deadlineTime'],
					'delete'       => $isDel ? 'true' : 'false',
				);
				$postOverrides['schedule' . $idx] = wp_slash((string) wp_json_encode($payload));
				if (!$isDel && $calType === 'hotel' && $p['cost'] !== null) {
					$costOverrides[$p['unixTime']] = intval($p['cost']);
				}
				if ($isDel) {
					$plannedDeleteUnix[intval($p['unixTime'])] = true;
				} else {
					$plannedUpdateUnix[intval($p['unixTime'])] = true;
				}
			}
			$this->withScheduleContext($postOverrides, $tzName, function () use ($schedule) {
				$schedule->updateAccountSchedule();
			});
		}

		$resultingSlots = array();
		foreach ($plans as $p) {
			$pUnix = intval($p['unixTime']);
			$savedRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT `key`, `accountKey`, `unixTime`, `year`, `month`, `day`, `hour`, `min`, `title`, `capacity`, `remainder`, `stop`, `deadlineTime`, `cost`, `publishingDate`, `status` FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `unixTime` = %d AND `status` = 'open';",
					array($calendarKey, $pUnix)
				),
				ARRAY_A
			);
			if (!is_array($savedRow)) {
				if (isset($plannedDeleteUnix[$pUnix])) {
					$deletedCount++;
				}
				continue;
			}
			if ($calType === 'hotel' && isset($costOverrides[$pUnix])) {
				$newCost = intval($costOverrides[$pUnix]);
				$costUpdated = $wpdb->update($schedulesTable, array('cost' => $newCost), array('key' => intval($savedRow['key'])), array('%d'), array('%d'));
				if ($costUpdated === false) {
					return $this->makeError(
						'COST_UPDATE_FAILED',
						sprintf('Failed to update nightlyRate for schedule slot %s.', $p['date']),
						500,
						'nightlyRate'
					);
				}
				$savedRow['cost'] = $newCost;
			}
			if (isset($plannedInsertUnix[$pUnix])) {
				$createdCount++;
			} elseif (isset($plannedUpdateUnix[$pUnix])) {
				$updatedCount++;
			}
			$pubTs = isset($savedRow['publishingDate']) ? intval($savedRow['publishingDate']) : 0;
			$isPaused = (isset($savedRow['stop']) && (string) $savedRow['stop'] === 'true');
			$publishAt = $this->formatPublishingDate($pubTs, $tz);
			$dateIso = sprintf('%04d-%02d-%02d', intval($savedRow['year']), intval($savedRow['month']), intval($savedRow['day']));
			$savedTime = sprintf('%02d:%02d', intval($savedRow['hour']), intval($savedRow['min']));
			if ($calType === 'hotel') {
				$resultingSlots[] = array(
					'scheduleKey' => intval($savedRow['key']),
					'date'        => $dateIso,
					'time'        => $savedTime,
					'rooms'       => intval($savedRow['capacity']),
					'remainder'   => intval($savedRow['remainder']),
					'nightlyRate' => intval($savedRow['cost']),
					'paused'      => $isPaused,
					'publishAt'   => $publishAt,
				);
			} else {
				$resultingSlots[] = array(
					'scheduleKey'            => intval($savedRow['key']),
					'date'                   => $dateIso,
					'hour'                   => intval($savedRow['hour']),
					'min'                    => intval($savedRow['min']),
					'time'                   => $savedTime,
					'title'                  => isset($savedRow['title']) ? (string) $savedRow['title'] : '',
					'capacity'               => intval($savedRow['capacity']),
					'remainder'              => intval($savedRow['remainder']),
					'paused'                 => $isPaused,
					'bookingDeadlineMinutes' => intval($savedRow['deadlineTime']),
					'publishAt'              => $publishAt,
				);
			}
		}

		$templateSummary = array(
			'created' => 0,
			'updated' => 0,
			'deleted' => 0,
			'skipped' => 0,
		);
		if ($hasWeeklyTemplates && !empty($tplPlans)) {
			$tplRes = $this->applyWeeklyTemplatePlans($calendarKey, $tplPlans, $overwriteExisting);
			if (is_wp_error($tplRes)) {
				return $tplRes;
			}
			$templateSummary = $tplRes;
			$createdCount += intval($tplRes['created']);
			$updatedCount += intval($tplRes['updated']);
			$deletedCount += intval($tplRes['deleted']);
			$skippedExistingCount += intval($tplRes['skipped']);
		}

		$latestTemplates = ($calType === 'day') ? $this->loadWeeklyTemplates($calendarKey) : array();

		return array(
			'schemaVersion'        => '1.0',
			'status'               => 'completed',
			'calendarKey'          => $calendarKey,
			'createdCount'         => $createdCount,
			'updatedCount'         => $updatedCount,
			'deletedCount'         => $deletedCount,
			'skippedBookedCount'   => count($skippedBookedSlots),
			'skippedExistingCount' => $skippedExistingCount,
			'totalProcessed'       => $createdCount + $updatedCount + $deletedCount,
			'skippedBookedSlots'   => $skippedBookedSlots,
			'schedules'            => $resultingSlots,
			'templateSummary'      => $templateSummary,
			'weeklyTemplates'      => $latestTemplates,
		);
	}

	// Serialize bulk edits per calendar. A rejected item rolls back the whole batch.
	private function editCalendar($input, $edit, $channel = 'admin_dashboard') {
		global $wpdb;
		$access = $channel === 'abilities' ? $this->aiAgent->checkAdminScheduleWritePermission() : $this->checkAdminAccess(true);
		if (is_wp_error($access)) {
			return $access;
		}
		if (($input['humanConfirmed'] ?? false) !== true) {
			return $this->makeError('HUMAN_CONFIRMATION_REQUIRED', __('Review and confirm the changes first.', 'booking-package'));
		}
		$key = intval($input['calendarKey'] ?? 0);
		$account = $this->createSchedule()->getCalendarAccount($key);
		if (!$account || $key <= 0) {
			return $this->makeError('CALENDAR_NOT_FOUND', __('Calendar not found.', 'booking-package'), 404);
		}
		$failure = $this->makeError('SAVE_FAILED', __('Could not save calendar changes.', 'booking-package'), 500);
		if ($wpdb->query('START TRANSACTION') === false) {
			return $failure;
		}
		$committed = false;
		try {
			if (!$wpdb->get_var($wpdb->prepare("SELECT `key` FROM {$wpdb->prefix}booking_package_calendar_accounts WHERE `key`=%d FOR UPDATE", $key))) {
				return $failure;
			}
			$result = $edit($key, $account);
			if (is_wp_error($result)) {
				return $result;
			}
			if ($result === false || $wpdb->query('COMMIT') === false) {
				return $failure;
			}
			$committed = true;
			return array('status'=>'completed', 'totalProcessed'=>$result);
		} finally {
			if (!$committed) {
				$wpdb->query('ROLLBACK');
			}
		}
	}

	private function validList($items) {
		return is_array($items) && count($items) > 0 && array_values($items) === $items;
	}

	public function manageRegularHolidays($input, $channel = 'admin_dashboard') {
		return $this->editCalendar($input, function ($key, $account) use ($input) {
			global $wpdb;
			$invalid = $this->makeError('INVALID_HOLIDAYS', __('Check the action, dates and weekdays. Use a range of up to 366 days.', 'booking-package'));
			$hasDates = array_key_exists('dates', $input);
			if ($hasDates && (array_key_exists('startDate', $input) || array_key_exists('endDate', $input) || array_key_exists('weekdays', $input))) {
				return $invalid;
			}
			if (intval($account['schedulesSharing'] ?? 0) === 1) {
				return $this->makeError('SHARED_SCHEDULE_READONLY', __('Edit holidays on the source calendar.', 'booking-package'));
			}
			$action = array_key_exists('action', $input) ? $input['action'] : 'add';
			$tz = $this->createDateTimeZone($account['timezone'] ?? 'UTC');
			$dates = $input['dates'] ?? array();
			if (!$hasDates) {
				$start = $this->parseStrictDate($input['startDate'] ?? '', $tz);
				$end = $this->parseStrictDate($input['endDate'] ?? '', $tz);
				$days = $input['weekdays'] ?? null;
				if (!$start || !$end || $start > $end || $start->diff($end)->days > 365 || !$this->validList($days)) {
					return $invalid;
				}
				foreach ($days as $day) {
					if (!is_int($day) || $day < 0 || $day > 6) {
						return $invalid;
					}
				}
				for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
					if (in_array(intval($d->format('w')), $days, true)) {
						$dates[] = $d->format('Y-m-d');
					}
				}
			}
			if (!$this->validList($dates) || !in_array($action, array('add','remove'), true)) {
				return $invalid;
			}
			$table = $wpdb->prefix . 'booking_package_regular_holidays';
			$status = intval($action === 'add');
			$seen = array();
			foreach ($dates as $date) {
				$d = $this->parseStrictDate($date, $tz);
				if (!$d) {
					return $invalid;
				}
				$iso = $d->format('Y-m-d');
				if (isset($seen[$iso])) {
					continue;
				}
				$seen[$iso] = true;
				list($year,$month,$day) = array_map('intval', explode('-', $iso));
				$where = array('accountKey'=>(string)$key, 'year'=>$year, 'month'=>$month, 'day'=>$day);
				$old = $wpdb->get_var($wpdb->prepare("SELECT status FROM $table WHERE accountKey=%s AND year=%d AND month=%d AND day=%d FOR UPDATE", array_values($where)));
				if ($wpdb->last_error) {
					return false;
				}
				if ($old === null && $status) {
					$ok = $wpdb->insert($table, $where + array('status'=>1,'unixTime'=>$d->getTimestamp(),'update'=>time()));
				} elseif ($old !== null && intval($old) !== $status) {
					$ok = $wpdb->update($table, array('status'=>$status), $where);
				} else {
					continue;
				}
				if ($ok === false) {
					return false;
				}
			}
			return count($seen);
		}, $channel);
	}

	private static function parseBoolFlagString($val) {
		if (is_bool($val)) {
			return $val ? 'true' : 'false';
		}
		if ($val === 'true' || $val === 'false') {
			return $val;
		}
		return false;
	}

	public function bulkAddFormFields($input, $channel = 'admin_dashboard') {
		return $this->editCalendar($input, function ($key) use ($input) {
			global $wpdb;
			$table = $wpdb->prefix . 'booking_package_form';
			$mode = $input['mode'] ?? 'append';
			$invalid = $this->makeError('INVALID_FIELD', __('Check field IDs, types, flags and choices.', 'booking-package'));
			if (!in_array($mode, array('append','replace_custom'), true) || !$this->validList($input['fields'] ?? null)) {
				return $invalid;
			}
			$groupOfInputFieldEnabled = $this->isGroupOfInputFieldEnabled();
			$raw = $wpdb->get_var($wpdb->prepare("SELECT data FROM $table WHERE accountKey=%d FOR UPDATE", $key));
			$defaults = $this->setting->defaultFrom();
			$existing = $raw === null ? $defaults : json_decode($raw, true);
			if ($wpdb->last_error || !is_array($existing) || array_values($existing) !== $existing) {
				return false;
			}
			$system = array_merge(array_column($defaults, 'id'), array('firstname','lastname'));
			$form = array();
			$ids = array();
			foreach ($existing as $field) {
				$id = strtolower($field['id'] ?? '');
				$protected = in_array($id, $system, true) || $id === '';
				foreach (array('isName','isEmail','isTerms','isAddress','isSMS') as $flag) {
					$protected = $protected || $this->toBool($field[$flag] ?? false);
				}
				if ($mode === 'append' || $protected) {
					$form[] = $field;
					$ids[$id] = true;
				}
			}
			foreach ($input['fields'] as $field) {
				if (!is_array($field)) {
					return $invalid;
				}
				if (!$groupOfInputFieldEnabled && array_key_exists('groupId', $field)) {
					return $this->makeError('FEATURE_DISABLED', __('Form field groups are not enabled.', 'booking-package'), 403, 'groupId');
				}
				$id = $field['id'] ?? '';
				$type = $field['type'] ?? '';
				$name = sanitize_text_field($field['name'] ?? '');
				$options = $field['options'] ?? array();
				$requiredStr = self::parseFormRequired(array_key_exists('required', $field) ? $field['required'] : false);
				$activeStr = self::parseBoolFlagString(array_key_exists('active', $field) ? $field['active'] : true);
				if (!is_string($id) || in_array(strtolower($id), array('constructor','prototype'), true) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $id) || $name === '' ||
					!in_array($type, array('TEXT','SELECT','CHECK','RADIO','TEXTAREA'), true) ||
					$requiredStr === false || $activeStr === false ||
					!is_array($options) || ((!empty($options) || !in_array($type,array('TEXT','TEXTAREA'),true)) && !$this->validList($options))) {
					return $invalid;
				}
				if (isset($ids[strtolower($id)]) || in_array(strtolower($id), $system, true)) {
					return $this->makeError('DUPLICATE_FIELD_ID', __('Use a unique, non-system field ID.', 'booking-package'));
				}
				$ids[strtolower($id)] = true;
				foreach ($options as $i=>$option) {
					if (!is_string($option) || sanitize_text_field($option) === '') {
						return $invalid;
					}
					$options[$i] = sanitize_text_field($option);
				}
				list($hasUrl, $rawUrl) = self::pickKey($field, array('url', 'uri'));
				if ($hasUrl && !is_string($rawUrl)) {
					return $invalid;
				}
				if (array_key_exists('placeholder', $field) && !is_string($field['placeholder'])) {
					return $invalid;
				}
				if (array_key_exists('description', $field) && !is_string($field['description'])) {
					return $invalid;
				}
				$isNameStr = self::parseBoolFlagString(array_key_exists('isName', $field) ? $field['isName'] : false);
				$isEmailStr = self::parseBoolFlagString(array_key_exists('isEmail', $field) ? $field['isEmail'] : false);
				$isTermsStr = self::parseBoolFlagString(array_key_exists('isTerms', $field) ? $field['isTerms'] : false);
				list($hasSms, $rawSms) = self::pickKey($field, array('isSms', 'isSMS'));
				$isSmsStr = self::parseBoolFlagString($hasSms ? $rawSms : false);
				list($hasLoc, $rawLoc) = self::pickKey($field, array('isLocation', 'isAddress'));
				$isLocStr = self::parseBoolFlagString($hasLoc ? $rawLoc : false);
				list($hasSave, $rawSave) = self::pickKey($field, array('saveUserInput', 'isAutocomplete'));
				$isSaveStr = self::parseBoolFlagString($hasSave ? $rawSave : true);
				list($hasTarget, $rawTarget) = self::pickKey($field, array('target', 'targetCustomers'));
				$targetDb = $hasTarget ? self::parseFormTarget($rawTarget) : 'customersAndUsers';
				if ($isNameStr === false || $isEmailStr === false || $isTermsStr === false || $isSmsStr === false || $isLocStr === false || $isSaveStr === false || $targetDb === false) {
					return $invalid;
				}
				$newField = compact('id','type','name','options') + array(
					'required'        => $requiredStr,
					'active'          => $activeStr,
					'value'           => '',
					'placeholder'     => array_key_exists('placeholder', $field) ? sanitize_text_field((string) $field['placeholder']) : '',
					'description'     => array_key_exists('description', $field) ? sanitize_textarea_field((string) $field['description']) : '',
					'uri'             => $hasUrl ? sanitize_textarea_field((string) $rawUrl) : '',
					'targetCustomers' => $targetDb,
					'isEmail'         => $isEmailStr,
					'isTerms'         => $isTermsStr,
					'isSMS'           => $isSmsStr,
					'isName'          => $isNameStr,
					'isAddress'       => $isLocStr,
					'isAutocomplete'  => $isSaveStr,
				);
				if ($groupOfInputFieldEnabled && array_key_exists('groupId', $field)) {
					if (!is_string($field['groupId']) && !is_numeric($field['groupId'])) {
						return $invalid;
					}
					$newField['groupId'] = sanitize_text_field((string) $field['groupId']);
				}
				$form[] = $newField;
			}
			$data = array('data'=>wp_json_encode($form));
			$where = array('accountKey'=>$key);
			$result = $raw === null ? $wpdb->insert($table,$where+$data) : $wpdb->update($table,$data,$where);
			return $result === false ? false : count($input['fields']);
		}, $channel);
	}

	/**
	 * Build wpdb column format list matching the keys and order of $data.
	 *
	 * @param array<string, mixed>  $data      Row data keyed by column name.
	 * @param array<string, string> $formatMap Map of column name to wpdb printf format.
	 * @return array<int, string>
	 */
	private function resolveTableFormats($data, $formatMap) {
		$formats = array();
		foreach (array_keys($data) as $col) {
			$formats[] = isset($formatMap[$col]) ? $formatMap[$col] : '%s';
		}
		return $formats;
	}

	private function serviceValues($item, $option = false, $isUpdate = false) {
		if (!is_array($item)) {
			return false;
		}
		$row = array();
		if (!$isUpdate || array_key_exists('name', $item)) {
			$name = sanitize_text_field((string) ($item['name'] ?? ''));
			if ($name === '') {
				return false;
			}
			$row['name'] = $name;
		}
		$durationKeys = $option ? array('additionalMinutes', 'durationMinutes', 'time') : array('durationMinutes', 'time');
		list($hasDuration, $rawDuration) = self::pickKey($item, $durationKeys);
		if (!$isUpdate || $hasDuration) {
			$minutes = $hasDuration ? $rawDuration : ($option ? 0 : null);
			if (!is_int($minutes) || $minutes < ($option ? 0 : 1)) {
				return false;
			}
			$row['time'] = $minutes;
		}
		list($hasBasePrice, $rawBasePrice) = self::pickKey($item, array('basePrice', 'cost', 'cost_1'));
		if (!$isUpdate || $hasBasePrice) {
			$cost = $hasBasePrice ? $rawBasePrice : 0;
			if (!is_int($cost) || $cost < 0) {
				return false;
			}
			$row['cost_1'] = $cost;
		}
		for ($ci = 2; $ci <= 6; $ci++) {
			list($hasTierCost, $tierCost) = self::pickKey($item, array('price' . $ci, 'cost_' . $ci));
			if ($hasTierCost) {
				if (!is_int($tierCost) || $tierCost < 0) {
					return false;
				}
				$row['cost_' . $ci] = $tierCost;
			}
		}
		if (isset($item['description']) && !$option) {
			$row['description'] = sanitize_textarea_field((string) $item['description']);
		}
		if (array_key_exists('active', $item) && !$option) {
			if (!is_bool($item['active'])) {
				return false;
			}
			$row['active'] = $item['active'] ? 'true' : 'false';
		}
		return $row;
	}

	public function bulkUpsertServices($input, $channel = 'admin_dashboard') {
		return $this->editCalendar($input, function ($key,$account) use ($input) {
			global $wpdb;
			$calType = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
			if ($calType !== 'day') {
				return $this->makeError('INVALID_CALENDAR_TYPE', __('Services are only supported on Day calendars.', 'booking-package'), 400, 'calendarKey');
			}
			$paid = intval($account['isExtensionsValid'] ?? 0) === 1;
			$stopServiceEnabled = $this->isStopServiceEnabled();
			$premium = $this->makeError('PAID_PLAN_REQUIRED', __('Service options and multiple service selection require a paid plan.', 'booking-package'), 403);
			$invalid = $this->makeError('INVALID_SERVICE', __('Check the service key, name, duration, price and overwrite setting.', 'booking-package'));
			$overwrite = $input['overwriteExisting'] ?? false;
			$stopServiceKeys = array_flip(array(
				'availabilityRule', 'allowSameStartTimeException', 'bookingLimitScope', 'bookingLimitCount',
				'stopServiceUnderFollowingConditions', 'doNotStopServiceAsException', 'stopServiceForDayOfTimes', 'stopServiceForSpecifiedNumberOfTimes',
			));
			if (!$stopServiceEnabled && (array_intersect_key($input, $stopServiceKeys) || array_intersect_key((array) ($input['settings'] ?? array()), $stopServiceKeys))) {
				return $this->makeError('FEATURE_DISABLED', __('Service availability rules are not enabled.', 'booking-package'), 403);
			}
			$features = array_flip(array(
				'options', 'allowMultipleOptions', 'selectOptions', 'hasMultipleServices', 'multipleServices',
				'allowMultipleServices', 'multipleService', 'servicesFunction', 'availableHoursByDay', 'timeToProvide',
				'availabilityRule', 'allowSameStartTimeException', 'bookingLimitScope', 'bookingLimitCount',
				'stopServiceUnderFollowingConditions', 'doNotStopServiceAsException', 'stopServiceForDayOfTimes', 'stopServiceForSpecifiedNumberOfTimes',
				'price2', 'price3', 'price4', 'price5', 'price6',
				'cost_2', 'cost_3', 'cost_4', 'cost_5', 'cost_6',
			));
			if (!$paid && (array_intersect_key($input,$features) || array_intersect_key((array)($input['settings'] ?? array()),$features))) {
				return $premium;
			}
			if (!is_bool($overwrite) || !$this->validList($input['services'] ?? null)) {
				return $invalid;
			}
			$table = $wpdb->prefix . 'booking_package_services';
			$rank = intval($wpdb->get_var($wpdb->prepare("SELECT MAX(ranking) FROM $table WHERE accountKey=%d", $key)));
			$defaults = array('active'=>'true','description'=>'','options'=>'[]','timeToProvide'=>'[]','target'=>'visitors_users',
				'selectOptions'=>0,'expirationDateStatus'=>0,'expirationDateFrom'=>0,'expirationDateTo'=>0,
				'stopServiceUnderFollowingConditions'=>'doNotStop','doNotStopServiceAsException'=>'hasNotException',
				'stopServiceForDayOfTimes'=>'timeSlot','stopServiceForSpecifiedNumberOfTimes'=>0);
			for ($i=2; $i<=6; $i++) {
				$defaults['cost_'.$i] = 0;
			}
			$formatMap = array(
				'accountKey'                           => '%d',
				'name'                                 => '%s',
				'time'                                 => '%d',
				'cost_1'                               => '%d',
				'active'                               => '%s',
				'ranking'                              => '%d',
				'options'                              => '%s',
				'timeToProvide'                        => '%s',
				'target'                               => '%s',
				'description'                          => '%s',
				'selectOptions'                        => '%d',
				'expirationDateStatus'                 => '%d',
				'expirationDateFrom'                   => '%d',
				'expirationDateTo'                     => '%d',
				'cost_2'                               => '%d',
				'cost_3'                               => '%d',
				'cost_4'                               => '%d',
				'cost_5'                               => '%d',
				'cost_6'                               => '%d',
				'stopServiceUnderFollowingConditions'  => '%s',
				'doNotStopServiceAsException'          => '%s',
				'stopServiceForDayOfTimes'             => '%s',
				'stopServiceForSpecifiedNumberOfTimes' => '%d',
			);
			foreach ($input['services'] as $item) {
				if (!is_array($item)) {
					return $invalid;
				}
				if (!$stopServiceEnabled && array_intersect_key($item, $stopServiceKeys)) {
					return $this->makeError('FEATURE_DISABLED', __('Service availability rules are not enabled.', 'booking-package'), 403);
				}
				if (!$paid && array_intersect_key($item,$features)) {
					return $premium;
				}
				$isUpdate = array_key_exists('serviceKey', $item);
				$id = 0;
				$existing = null;
				if ($isUpdate) {
					$id = $item['serviceKey'];
					if (!$overwrite || !is_int($id) || $id < 1) {
						return $invalid;
					}
					$existing = $wpdb->get_row(
						$wpdb->prepare("SELECT * FROM $table WHERE accountKey=%d AND `key`=%d FOR UPDATE", $key, $id),
						ARRAY_A
					);
					if (!is_array($existing)) {
						return $invalid;
					}
				}
				$row = $this->serviceValues($item, false, $isUpdate);
				if ($row === false) {
					return $invalid;
				}
				if (!$isUpdate || array_key_exists('target', $item)) {
					$targetDb = array_key_exists('target', $item) ? self::parseServiceTarget($item['target']) : 'visitors_users';
					if ($targetDb === false) {
						return $invalid;
					}
					$row['target'] = $targetDb;
				}
				$hasExpInput = array_key_exists('expirationDateEnabled', $item)
					|| array_key_exists('expirationDateStatus', $item)
					|| array_key_exists('expirationDateFrom', $item)
					|| array_key_exists('expirationDateTo', $item);
				if (!$isUpdate || $hasExpInput) {
					$exp = $this->parseExpirationFields($item, $paid, $this->resolveAccountTimezone($account), $existing);
					if (is_wp_error($exp)) {
						return $exp;
					}
					$row['expirationDateStatus'] = $exp['status'];
					$row['expirationDateFrom'] = $exp['from'];
					$row['expirationDateTo'] = $exp['to'];
				}
				list($hasMultiOpt, $rawMultiOpt) = self::pickKey($item, array('allowMultipleOptions', 'selectOptions'));
				if ($hasMultiOpt) {
					if (!is_bool($rawMultiOpt) && $rawMultiOpt !== 0 && $rawMultiOpt !== 1 && $rawMultiOpt !== '0' && $rawMultiOpt !== '1') {
						return $invalid;
					}
					$row['selectOptions'] = $this->toBool($rawMultiOpt) ? 1 : 0;
				}
				list($hasAvailHours, $rawAvailHours) = self::pickKey($item, array('availableHoursByDay', 'timeToProvide'));
				if ($hasAvailHours) {
					$existingTtp = null;
					if ($isUpdate && is_array($existing) && isset($existing['timeToProvide'])) {
						$decodedTtp = json_decode((string) $existing['timeToProvide'], true);
						if (is_array($decodedTtp)) {
							$existingTtp = $decodedTtp;
						}
					}
					$encodedTtp = self::parseAvailableHoursByDay($rawAvailHours, $existingTtp);
					if ($encodedTtp === false) {
						return $invalid;
					}
					$row['timeToProvide'] = $encodedTtp;
				}
				if ($stopServiceEnabled && $paid) {
					list($hasAvailRule, $rawAvailRule) = self::pickKey($item, array('availabilityRule', 'stopServiceUnderFollowingConditions'));
					if ($hasAvailRule) {
						$ruleDb = self::parseServiceAvailabilityRule($rawAvailRule);
						if ($ruleDb === false) {
							return $invalid;
						}
						$row['stopServiceUnderFollowingConditions'] = $ruleDb;
					}
					list($hasSameExc, $rawSameExc) = self::pickKey($item, array('allowSameStartTimeException', 'doNotStopServiceAsException'));
					if ($hasSameExc) {
						if (is_bool($rawSameExc)) {
							$row['doNotStopServiceAsException'] = $rawSameExc ? 'sameServiceIsNotStopped' : 'hasNotException';
						} elseif ($rawSameExc === 'sameServiceIsNotStopped' || $rawSameExc === 'hasNotException') {
							$row['doNotStopServiceAsException'] = $rawSameExc;
						} else {
							return $invalid;
						}
					}
					list($hasLimitScope, $rawLimitScope) = self::pickKey($item, array('bookingLimitScope', 'stopServiceForDayOfTimes'));
					if ($hasLimitScope) {
						$scopeDb = self::parseServiceBookingLimitScope($rawLimitScope);
						if ($scopeDb === false) {
							return $invalid;
						}
						$row['stopServiceForDayOfTimes'] = $scopeDb;
					}
					list($hasLimitCount, $rawLimitCount) = self::pickKey($item, array('bookingLimitCount', 'stopServiceForSpecifiedNumberOfTimes'));
					if ($hasLimitCount) {
						if (!is_int($rawLimitCount) || $rawLimitCount < 0) {
							return $invalid;
						}
						$row['stopServiceForSpecifiedNumberOfTimes'] = $rawLimitCount;
					}
				}
				if (array_key_exists('options',$item)) {
					if ($item['options'] !== array() && !$this->validList($item['options'])) {
						return $invalid;
					}
					$prevOpts = array();
					$existingOptsByKey = array();
					$existingOptsByName = array();
					$usedExistingIdx = array();
					$maxOptKey = 0;
					if ($isUpdate && is_array($existing) && isset($existing['options'])) {
						$decodedPrev = is_string($existing['options']) ? json_decode($existing['options'], true) : $existing['options'];
						if (is_array($decodedPrev)) {
							$prevOpts = $decodedPrev;
							foreach ($prevOpts as $pIdx => $prevOpt) {
								if (!is_array($prevOpt)) {
									continue;
								}
								$pk = isset($prevOpt['key']) ? intval($prevOpt['key']) : 0;
								if ($pk > $maxOptKey) {
									$maxOptKey = $pk;
								}
								if ($pk > 0) {
									$existingOptsByKey[$pk] = $pIdx;
								}
								$pName = isset($prevOpt['name']) ? (string) $prevOpt['name'] : '';
								if ($pName !== '') {
									$existingOptsByName[$pName][] = $pIdx;
								}
							}
						}
					}
					$options = array();
					$assignedOptKeys = array();
					foreach ($item['options'] as $option) {
						if (!is_array($option)) {
							return $invalid;
						}
						$hasOptKey = array_key_exists('key', $option);
						if ($hasOptKey && (!is_int($option['key']) || $option['key'] < 1)) {
							return $invalid;
						}
						if (array_key_exists('active', $option) && !is_bool($option['active'])) {
							return $invalid;
						}
						if (array_key_exists('description', $option) && !is_string($option['description'])) {
							return $invalid;
						}
						$matchedPrev = null;
						if ($hasOptKey && isset($existingOptsByKey[$option['key']])) {
							$mIdx = $existingOptsByKey[$option['key']];
							if (!isset($usedExistingIdx[$mIdx])) {
								$usedExistingIdx[$mIdx] = true;
								$matchedPrev = $prevOpts[$mIdx];
							}
						} elseif (!$hasOptKey) {
							$optNameLookup = sanitize_text_field((string) ($option['name'] ?? ''));
							if ($optNameLookup !== '' && isset($existingOptsByName[$optNameLookup])) {
								foreach ($existingOptsByName[$optNameLookup] as $candIdx) {
									if (!isset($usedExistingIdx[$candIdx])) {
										$usedExistingIdx[$candIdx] = true;
										$matchedPrev = $prevOpts[$candIdx];
										break;
									}
								}
							}
						}
						$value = $this->serviceValues($option, true, $matchedPrev !== null);
						if ($value === false) {
							return $invalid;
						}
						if ($matchedPrev !== null) {
							if (!isset($value['name'])) {
								$prevName = isset($matchedPrev['name']) ? sanitize_text_field((string) $matchedPrev['name']) : '';
								if ($prevName === '') {
									return $invalid;
								}
								$value['name'] = $prevName;
							}
							if (!isset($value['time'])) {
								$value['time'] = isset($matchedPrev['time']) ? max(0, intval($matchedPrev['time'])) : 0;
							}
							if (!isset($value['cost_1'])) {
								$value['cost_1'] = isset($matchedPrev['cost_1']) ? max(0, intval($matchedPrev['cost_1'])) : (isset($matchedPrev['cost']) ? max(0, intval($matchedPrev['cost'])) : 0);
							}
							for ($oci = 2; $oci <= 6; $oci++) {
								if (!isset($value['cost_' . $oci])) {
									$value['cost_' . $oci] = isset($matchedPrev['cost_' . $oci]) ? max(0, intval($matchedPrev['cost_' . $oci])) : 0;
								}
							}
						}
						if ($matchedPrev !== null && isset($matchedPrev['key']) && intval($matchedPrev['key']) > 0 && !isset($assignedOptKeys[intval($matchedPrev['key'])])) {
							$optKeyVal = intval($matchedPrev['key']);
						} elseif ($hasOptKey && !isset($assignedOptKeys[$option['key']])) {
							$optKeyVal = $option['key'];
							if ($optKeyVal > $maxOptKey) {
								$maxOptKey = $optKeyVal;
							}
						} else {
							do {
								$maxOptKey++;
							} while (isset($assignedOptKeys[$maxOptKey]));
							$optKeyVal = $maxOptKey;
						}
						$assignedOptKeys[$optKeyVal] = true;
						if (array_key_exists('active', $option)) {
							$optActiveVal = $option['active'] ? 'true' : 'false';
						} elseif ($matchedPrev !== null && isset($matchedPrev['active'])) {
							$optActiveVal = ($matchedPrev['active'] === 'true' || $matchedPrev['active'] === true || $matchedPrev['active'] === 1 || $matchedPrev['active'] === '1') ? 'true' : 'false';
						} else {
							$optActiveVal = 'true';
						}
						if (array_key_exists('description', $option)) {
							$optDescVal = sanitize_textarea_field($option['description']);
						} elseif ($matchedPrev !== null && isset($matchedPrev['description'])) {
							$optDescVal = (string) $matchedPrev['description'];
						} else {
							$optDescVal = '';
						}
						$options[] = $value + array('key' => $optKeyVal, 'active' => $optActiveVal, 'description' => $optDescVal) + array_intersect_key($defaults, array_flip(array('cost_2', 'cost_3', 'cost_4', 'cost_5', 'cost_6')));
					}
					$row['options'] = wp_json_encode($options);
				}
				if ($isUpdate) {
					if (empty($row)) {
						return $invalid;
					}
					$ok = $wpdb->update($table, $row, array('accountKey' => $key, 'key' => $id), $this->resolveTableFormats($row, $formatMap), array('%d', '%d'));
				} else {
					$insertData = $row + array('accountKey' => $key, 'ranking' => ++$rank) + $defaults;
					$ok = $wpdb->insert($table, $insertData, $this->resolveTableFormats($insertData, $formatMap));
				}
				if ($ok === false) {
					return false;
				}
			}
			return count($input['services']);
		}, $channel);
	}

	/**
	 * Format an integer YYYYMMDD date into YYYY-MM-DD, or null when unset/invalid.
	 *
	 * @param int $ymdInt Stored YYYYMMDD integer (0 means unset).
	 * @return string|null
	 */
	private function formatExpirationDateYmd($ymdInt) {
		$val = intval($ymdInt);
		if ($val <= 0) {
			return null;
		}
		$str = (string) $val;
		if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $str, $m) !== 1) {
			return null;
		}
		return $m[1] . '-' . $m[2] . '-' . $m[3];
	}

	/**
	 * Parse YYYY-MM-DD or YYYYMMDD expiration date value into YYYYMMDD integer.
	 *
	 * @param mixed $rawDate Raw date value.
	 * @return int|false
	 */
	private function parseExpirationDateYmd($rawDate) {
		if (is_int($rawDate)) {
			$str = (string) $rawDate;
		} elseif (is_string($rawDate)) {
			$str = trim($rawDate);
		} else {
			return false;
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $str, $m) === 1 || preg_match('/^(\d{4})(\d{2})(\d{2})$/', $str, $m) === 1) {
			$y = intval($m[1]);
			$mo = intval($m[2]);
			$d = intval($m[3]);
			if (!checkdate($mo, $d, $y)) {
				return false;
			}
			return ($y * 10000) + ($mo * 100) + $d;
		}
		return false;
	}

	/**
	 * Parse optional expiration date settings for services, coupons, and taxes.
	 *
	 * @param array<string, mixed>      $item     Input item.
	 * @param bool                      $paid     Whether paid plan is active.
	 * @param DateTimeZone|null         $tz       Calendar timezone for defaulting expirationDateFrom to today.
	 * @param array<string, mixed>|null $existing Existing DB row on update for inheriting expiration state.
	 * @return array<string, int>|WP_Error
	 */
	private function parseExpirationFields($item, $paid, $tz = null, $existing = null) {
		list($hasExpKey, $rawExpFlag) = self::pickKey($item, array('expirationDateEnabled', 'expirationDateStatus'));
		$flagBool = false;
		if ($hasExpKey) {
			if (array_key_exists('expirationDateEnabled', $item)) {
				if (!is_bool($item['expirationDateEnabled'])) {
					return $this->makeError(
						'INVALID_EXPIRATION_DATE',
						__('expirationDateEnabled must be a boolean (true or false).', 'booking-package'),
						400,
						'expirationDateEnabled'
					);
				}
				$flagBool = $item['expirationDateEnabled'];
			} else {
				if (!is_bool($rawExpFlag) && $rawExpFlag !== 0 && $rawExpFlag !== 1 && $rawExpFlag !== '0' && $rawExpFlag !== '1') {
					return $this->makeError(
						'INVALID_EXPIRATION_DATE',
						__('expirationDateStatus must be a boolean or 0/1.', 'booking-package'),
						400,
						'expirationDateStatus'
					);
				}
				$flagBool = $this->toBool($rawExpFlag);
			}
		}
		$hasFromKey = array_key_exists('expirationDateFrom', $item);
		$hasToKey = array_key_exists('expirationDateTo', $item);
		$rawFrom = $hasFromKey ? $item['expirationDateFrom'] : null;
		$rawTo = $hasToKey ? $item['expirationDateTo'] : null;
		$isFromEmpty = ($rawFrom === null || (is_string($rawFrom) && trim($rawFrom) === '') || $rawFrom === 0 || $rawFrom === '0');
		$isToEmpty = ($rawTo === null || (is_string($rawTo) && trim($rawTo) === '') || $rawTo === 0 || $rawTo === '0');
		$hasRange = (!$isFromEmpty || !$isToEmpty);

		if (!$paid && ($flagBool || $hasRange)) {
			return $this->makeError(
				'PAID_PLAN_REQUIRED',
				__('Expiration date settings require a paid plan subscription.', 'booking-package'),
				403,
				'expirationDateEnabled',
				'Upgrade to a paid plan or omit expiration dates.'
			);
		}
		$effectiveEnabled = false;
		if ($hasExpKey) {
			if (!$flagBool) {
				if ($hasRange) {
					return $this->makeError(
						'INVALID_EXPIRATION_DATE',
						__('Cannot specify expirationDateFrom or expirationDateTo while expirationDateEnabled is false.', 'booking-package'),
						400,
						'expirationDateEnabled'
					);
				}
				return array('status' => 0, 'from' => 0, 'to' => 0);
			}
			$effectiveEnabled = true;
		} elseif ($hasRange) {
			$existingEnabled = is_array($existing) && intval($existing['expirationDateStatus'] ?? 0) === 1;
			if (!$existingEnabled) {
				return $this->makeError(
					'INVALID_EXPIRATION_DATE',
					__('Set expirationDateEnabled to true when configuring expiration dates.', 'booking-package'),
					400,
					'expirationDateEnabled'
				);
			}
			$effectiveEnabled = true;
		} else {
			if (is_array($existing) && intval($existing['expirationDateStatus'] ?? 0) === 1) {
				return array(
					'status' => 1,
					'from'   => intval($existing['expirationDateFrom'] ?? 0),
					'to'     => intval($existing['expirationDateTo'] ?? 0),
				);
			}
			return array('status' => 0, 'from' => 0, 'to' => 0);
		}

		if (!$effectiveEnabled) {
			return array('status' => 0, 'from' => 0, 'to' => 0);
		}

		$existingFromYmd = (is_array($existing) && intval($existing['expirationDateFrom'] ?? 0) > 0) ? intval($existing['expirationDateFrom']) : 0;
		$existingToYmd = (is_array($existing) && intval($existing['expirationDateTo'] ?? 0) > 0) ? intval($existing['expirationDateTo']) : 0;

		if (!$isToEmpty) {
			$toYmd = $this->parseExpirationDateYmd($rawTo);
		} elseif (!$hasToKey && $existingToYmd > 0) {
			$toYmd = $existingToYmd;
		} else {
			$toYmd = false;
		}

		if (!$isFromEmpty) {
			$fromYmd = $this->parseExpirationDateYmd($rawFrom);
		} elseif (!$hasFromKey && !$hasExpKey && $existingFromYmd > 0) {
			$fromYmd = $existingFromYmd;
		} elseif ($toYmd !== false) {
			$todayTz = ($tz instanceof DateTimeZone) ? $tz : new DateTimeZone('UTC');
			$todayDt = new DateTimeImmutable('today', $todayTz);
			$fromYmd = intval($todayDt->format('Ymd'));
		} else {
			$fromYmd = false;
		}

		if ($fromYmd === false || $toYmd === false || $fromYmd > $toYmd) {
			return $this->makeError(
				'INVALID_EXPIRATION_DATE',
				__('expirationDateFrom and expirationDateTo must be valid YYYY-MM-DD or YYYYMMDD dates with from <= to.', 'booking-package'),
				400,
				'expirationDateFrom'
			);
		}
		return array('status' => 1, 'from' => $fromYmd, 'to' => $toYmd);
	}

	/**
	 * Bulk create or update guest definitions for Day and Hotel calendars.
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function bulkUpsertGuests($input, $channel = 'admin_dashboard') {
		return $this->editCalendar($input, function ($key, $account) use ($input) {
			global $wpdb;
			$paid = intval($account['isExtensionsValid'] ?? 0) === 1;
			$calType = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
			$guestDowEnabled = $this->isGuestDayOfTheWeekRatesEnabled();
			$guestWeekdayMap = array(
				'mon' => 'priceOnMonday',
				'tue' => 'priceOnTuesday',
				'wed' => 'priceOnWednesday',
				'thu' => 'priceOnThursday',
				'fri' => 'priceOnFriday',
				'sat' => 'priceOnSaturday',
				'sun' => 'priceOnSunday',
			);
			$guestHolidayMap = array(
				'dayBeforeHoliday' => 'priceOnDayBeforeNationalHoliday',
				'holiday'          => 'priceOnNationalHoliday',
			);
			$overwrite = $input['overwriteExisting'] ?? false;
			$invalid = $this->makeError('INVALID_GUEST', __('Check guest name, options, guestType, capacity, and overwrite settings.', 'booking-package'));

			if (!is_bool($overwrite) || !$this->validList($input['guests'] ?? null)) {
				return $invalid;
			}

			$table = $wpdb->prefix . 'booking_package_guests';
			$rank = intval($wpdb->get_var($wpdb->prepare("SELECT MAX(`ranking`) FROM `{$table}` WHERE `accountKey` = %d;", $key)));
			$guestFormatMap = array(
				'accountKey'        => '%d',
				'ranking'           => '%d',
				'name'              => '%s',
				'costInServices'    => '%s',
				'target'            => '%s',
				'guestsInCapacity'  => '%s',
				'json'              => '%s',
				'required'          => '%d',
				'reflectService'    => '%d',
				'reflectAdditional' => '%d',
				'description'       => '%s',
				'active'            => '%s',
			);

			foreach ($input['guests'] as $item) {
				if (!is_array($item)) {
					return $invalid;
				}
				$isUpdate = array_key_exists('guestKey', $item);
				$id = 0;
				if ($isUpdate) {
					$id = $item['guestKey'];
					if (!$overwrite || !is_int($id) || $id < 1 || !$wpdb->get_var($wpdb->prepare("SELECT `key` FROM `{$table}` WHERE `accountKey` = %d AND `key` = %d FOR UPDATE;", $key, $id))) {
						return $invalid;
					}
				}
				if ((array_key_exists('active', $item) && !is_bool($item['active']))
					|| (array_key_exists('required', $item) && !is_bool($item['required']))) {
					return $invalid;
				}
				$row = array();
				if (!$isUpdate || array_key_exists('name', $item)) {
					$name = sanitize_text_field((string) ($item['name'] ?? ''));
					if ($name === '') {
						return $invalid;
					}
					$row['name'] = $name;
				}
				if (array_key_exists('active', $item)) {
					$row['active'] = $item['active'] ? 'true' : 'false';
				} elseif (!$isUpdate) {
					$row['active'] = 'true';
				}
				if (array_key_exists('required', $item)) {
					$row['required'] = $item['required'] ? 1 : 0;
				} elseif (!$isUpdate) {
					$row['required'] = 0;
				}
				if (!$isUpdate || array_key_exists('description', $item)) {
					$row['description'] = isset($item['description']) ? sanitize_textarea_field((string) $item['description']) : '';
				}
				if ($calType === 'hotel') {
					list($hasGuestType, $rawGuestType) = self::pickKey($item, array('guestType', 'target'));
					if (!$isUpdate || $hasGuestType) {
						if ($hasGuestType && array_key_exists('guestType', $item) && $rawGuestType !== 'adult' && $rawGuestType !== 'child') {
							return $invalid;
						}
						$target = $hasGuestType ? self::parseGuestType($rawGuestType) : 'adult';
						if ($target === false) {
							return $invalid;
						}
						$row['target'] = $target;
					}
				} elseif (!$isUpdate) {
					$row['target'] = 'adult';
				}
				if ($calType !== 'hotel') {
					list($hasCapCount, $rawCapCount) = self::pickKey($item, array('countTowardCapacity', 'guestsInCapacity'));
					if (!$isUpdate || $hasCapCount) {
						if ($hasCapCount) {
							if (is_bool($rawCapCount)) {
								$guestsInCapacity = $rawCapCount ? 'included' : 'excluded';
							} elseif (in_array($rawCapCount, array('included', 'excluded'), true)) {
								$guestsInCapacity = (string) $rawCapCount;
							} else {
								return $invalid;
							}
						} else {
							$guestsInCapacity = 'included';
						}
						$row['guestsInCapacity'] = $guestsInCapacity;
					}
				} elseif (!$isUpdate) {
					$row['guestsInCapacity'] = 'included';
				}
				if ($calType !== 'hotel') {
					list($hasPriceLevel, $rawPriceLevel) = self::pickKey($item, array('priceLevel', 'costInServices'));
					if (!$isUpdate || $hasPriceLevel) {
						$costInServices = $hasPriceLevel ? self::parseGuestPriceLevel($rawPriceLevel) : 'cost_1';
						if ($costInServices === false) {
							return $invalid;
						}
						if (!$paid && $costInServices !== 'cost_1') {
							return $this->makeError(
								'PAID_PLAN_REQUIRED',
								__('Guest price levels and quantity-based price adjustments require a paid plan subscription.', 'booking-package'),
								403
							);
						}
						$row['costInServices'] = $costInServices;
					}
					list($hasMultSvc, $rawMultSvc) = self::pickKey($item, array('multiplyServicePrice', 'reflectService'));
					if (!$isUpdate || $hasMultSvc) {
						if ($hasMultSvc && !is_bool($rawMultSvc) && $rawMultSvc !== 0 && $rawMultSvc !== 1 && $rawMultSvc !== '0' && $rawMultSvc !== '1') {
							return $invalid;
						}
						$reflectService = ($hasMultSvc && $this->toBool($rawMultSvc)) ? 1 : 0;
						if (!$paid && $reflectService === 1) {
							return $this->makeError(
								'PAID_PLAN_REQUIRED',
								__('Guest price levels and quantity-based price adjustments require a paid plan subscription.', 'booking-package'),
								403
							);
						}
						$row['reflectService'] = $reflectService;
					}
					list($hasMultExtra, $rawMultExtra) = self::pickKey($item, array('multiplyExtraCharge', 'reflectAdditional'));
					if (!$isUpdate || $hasMultExtra) {
						if ($hasMultExtra && !is_bool($rawMultExtra) && $rawMultExtra !== 0 && $rawMultExtra !== 1 && $rawMultExtra !== '0' && $rawMultExtra !== '1') {
							return $invalid;
						}
						$reflectAdditional = ($hasMultExtra && $this->toBool($rawMultExtra)) ? 1 : 0;
						if (!$paid && $reflectAdditional === 1) {
							return $this->makeError(
								'PAID_PLAN_REQUIRED',
								__('Guest price levels and quantity-based price adjustments require a paid plan subscription.', 'booking-package'),
								403
							);
						}
						$row['reflectAdditional'] = $reflectAdditional;
					}
				} elseif (!$isUpdate) {
					$row['costInServices'] = 'cost_1';
					$row['reflectService'] = 0;
					$row['reflectAdditional'] = 0;
				}

				if (!$isUpdate || array_key_exists('options', $item)) {
					$rawOptions = $item['options'] ?? null;
					if (!$this->validList($rawOptions)) {
						return $invalid;
					}
					$seenNumbers = array();
					$normalizedOptions = array();
					foreach ($rawOptions as $opt) {
						if (!is_array($opt)) {
							return $invalid;
						}
						list($hasCount, $rawCount) = self::pickKey($opt, array('count', 'number'));
						list($hasLabel, $rawLabel) = self::pickKey($opt, array('label', 'name'));
						$optName = $hasLabel ? sanitize_text_field((string) $rawLabel) : '';
						if ($optName === '' || !$hasCount || !is_int($rawCount) || $rawCount < 0) {
							return $invalid;
						}
						if (isset($seenNumbers[$rawCount])) {
							return $this->makeError('DUPLICATE_GUEST_NUMBER', __('Guest option counts must be unique within each guest item.', 'booking-package'), 400, 'options');
						}
						$seenNumbers[$rawCount] = true;

						list($hasCharge, $rawPrice) = self::pickKey($opt, array('extraCharge', 'price', 'cost'));
						$rawPrice = $hasCharge ? $rawPrice : 0;
						$parsedOptPrice = $this->parseStrictNonNegInt($rawPrice);
						if ($parsedOptPrice === false) {
							return $invalid;
						}
						$optPrice = $parsedOptPrice;

						if (!$paid && $calType === 'day' && $optPrice > 0) {
							return $this->makeError(
								'PAID_PLAN_REQUIRED',
								__('Extra guest charges on Day calendars require a paid plan subscription.', 'booking-package'),
								403,
								'extraCharge'
							);
						}

						$hasDowFields = array_key_exists('dailyRates', $opt) || array_key_exists('prices', $opt);
						if (!$hasDowFields) {
							foreach ($guestWeekdayMap as $wkLegacy) {
								if (array_key_exists($wkLegacy, $opt)) {
									$hasDowFields = true;
									break;
								}
							}
						}
						if (!$hasDowFields) {
							foreach ($guestHolidayMap as $hkLegacy) {
								if (array_key_exists($hkLegacy, $opt)) {
									$hasDowFields = true;
									break;
								}
							}
						}
						if (!$guestDowEnabled && $hasDowFields) {
							return $this->makeError('FEATURE_DISABLED', __('Day-of-the-week guest rates are not enabled.', 'booking-package'), 403, 'dailyRates');
						}

						$optRow = array(
							'number' => $rawCount,
							'name'   => $optName,
							'price'  => $optPrice,
						);
						if ($calType === 'hotel' && $guestDowEnabled) {
							$ratesSource = array();
							if (array_key_exists('dailyRates', $opt)) {
								if (!is_array($opt['dailyRates'])) {
									return $invalid;
								}
								$ratesSource = $opt['dailyRates'];
							} elseif (array_key_exists('prices', $opt)) {
								if (!is_array($opt['prices'])) {
									return $invalid;
								}
								$ratesSource = $opt['prices'];
							}
							foreach ($guestWeekdayMap as $canonKey => $legacyKey) {
								$foundVal = null;
								$found = false;
								if (array_key_exists($canonKey, $ratesSource)) {
									$found = true;
									$foundVal = $ratesSource[$canonKey];
								} elseif (array_key_exists($legacyKey, $ratesSource)) {
									$found = true;
									$foundVal = $ratesSource[$legacyKey];
								} elseif (array_key_exists($legacyKey, $opt)) {
									$found = true;
									$foundVal = $opt[$legacyKey];
								}
								if ($found) {
									$parsedWk = $this->parseStrictNonNegInt($foundVal);
									if ($parsedWk === false) {
										return $invalid;
									}
									$optRow[$legacyKey] = $parsedWk;
								}
							}
							foreach ($guestHolidayMap as $canonKey => $legacyKey) {
								$foundVal = null;
								$found = false;
								if (array_key_exists($canonKey, $ratesSource)) {
									$found = true;
									$foundVal = $ratesSource[$canonKey];
								} elseif (array_key_exists($legacyKey, $ratesSource)) {
									$found = true;
									$foundVal = $ratesSource[$legacyKey];
								} elseif (array_key_exists($legacyKey, $opt)) {
									$found = true;
									$foundVal = $opt[$legacyKey];
								}
								if ($found) {
									$parsedHk = $this->parseStrictNonNegInt($foundVal);
									if ($parsedHk === false) {
										return $invalid;
									}
									$hkVal = $parsedHk;
									if (!$paid && $hkVal > 0) {
										return $this->makeError(
											'PAID_PLAN_REQUIRED',
											__('Holiday guest rate surcharges require a paid plan subscription.', 'booking-package'),
											403,
											$canonKey
										);
									}
									$optRow[$legacyKey] = $hkVal;
								}
							}
						}
						$normalizedOptions[] = $optRow;
					}
					$row['json'] = wp_json_encode($normalizedOptions);
				}

				if ($isUpdate) {
					if (empty($row)) {
						return $invalid;
					}
					$ok = $wpdb->update($table, $row, array('accountKey' => $key, 'key' => $id), $this->resolveTableFormats($row, $guestFormatMap), array('%d', '%d'));
				} else {
					$insertData = array('accountKey' => $key, 'ranking' => ++$rank) + $row;
					$ok = $wpdb->insert($table, $insertData, $this->resolveTableFormats($insertData, $guestFormatMap));
				}
				if ($ok === false) {
					return false;
				}
			}
			return count($input['guests']);
		}, $channel);
	}

	/**
	 * Bulk create or update coupons for Day calendars.
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function bulkUpsertCoupons($input, $channel = 'admin_dashboard') {
		return $this->editCalendar($input, function ($key, $account) use ($input) {
			global $wpdb;
			$calType = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
			if ($calType !== 'day') {
				return $this->makeError('INVALID_CALENDAR_TYPE', __('Coupons are only supported on Day calendars.', 'booking-package'), 400, 'calendarKey');
			}
			$paid = intval($account['isExtensionsValid'] ?? 0) === 1;
			$overwrite = $input['overwriteExisting'] ?? false;
			$invalid = $this->makeError('INVALID_COUPON', __('Check coupon name, code, method, value, target, usage limit, and overwrite settings.', 'booking-package'));
			if (!is_bool($overwrite) || !$this->validList($input['coupons'] ?? null)) {
				return $invalid;
			}

			$table = $wpdb->prefix . 'booking_package_coupons';
			$couponFormatMap = array(
				'accountKey'           => '%d',
				'id'                   => '%s',
				'name'                 => '%s',
				'target'               => '%s',
				'limited'              => '%s',
				'method'               => '%s',
				'value'                => '%f',
				'expirationDateStatus' => '%d',
				'expirationDateFrom'   => '%d',
				'expirationDateTo'     => '%d',
				'description'          => '%s',
				'active'               => '%d',
				'status'               => '%s',
			);
			foreach ($input['coupons'] as $item) {
				if (!is_array($item)) {
					return $invalid;
				}
				$isUpdate = array_key_exists('couponKey', $item);
				$id = 0;
				$existing = null;
				if ($isUpdate) {
					$id = $item['couponKey'];
					if (!$overwrite || !is_int($id) || $id < 1) {
						return $invalid;
					}
					$existing = $wpdb->get_row(
						$wpdb->prepare("SELECT `key`, `id`, `method`, `value`, `expirationDateStatus`, `expirationDateFrom`, `expirationDateTo` FROM `{$table}` WHERE `accountKey` = %d AND `key` = %d AND `status` = 'active' FOR UPDATE;", $key, $id),
						ARRAY_A
					);
					if (!is_array($existing)) {
						return $invalid;
					}
				}
				if (array_key_exists('active', $item) && !is_bool($item['active'])) {
					return $invalid;
				}
				$row = array();
				if (!$isUpdate || array_key_exists('name', $item)) {
					$name = sanitize_text_field((string) ($item['name'] ?? ''));
					if ($name === '') {
						return $invalid;
					}
					$row['name'] = $name;
				}
				list($hasMethod, $rawMethod) = self::pickKey($item, array('discountType', 'method'));
				if (!$isUpdate || $hasMethod) {
					$method = $hasMethod ? self::parseCouponDiscountType($rawMethod) : 'subtraction';
					if ($method === false) {
						return $invalid;
					}
					$row['method'] = $method;
				}
				list($hasVal, $rawVal) = self::pickKey($item, array('discountValue', 'value'));
				if (!$isUpdate || $hasVal) {
					if (!$hasVal || $rawVal === null || !is_numeric($rawVal) || floatval($rawVal) < 0) {
						return $invalid;
					}
					$row['value'] = floatval($rawVal);
				}
				$effectiveMethod = $row['method'] ?? ($existing ? (string) $existing['method'] : 'subtraction');
				$effectiveVal = $row['value'] ?? ($existing ? floatval($existing['value']) : 0.0);
				if ($effectiveMethod === 'multiplication' && $effectiveVal > 100) {
					return $invalid;
				}
				if (!$isUpdate || array_key_exists('target', $item)) {
					$target = array_key_exists('target', $item) ? self::parseCouponTarget($item['target']) : 'visitors';
					if ($target === false) {
						return $invalid;
					}
					$row['target'] = $target;
				}
				list($hasLimit, $rawLimit) = self::pickKey($item, array('usageLimit', 'limited'));
				if (!$isUpdate || $hasLimit) {
					$limited = $hasLimit ? self::parseCouponUsageLimit($rawLimit) : 'unlimited';
					if ($limited === false) {
						return $invalid;
					}
					$row['limited'] = $limited;
				}
				if (!$isUpdate || array_key_exists('expirationDateEnabled', $item) || array_key_exists('expirationDateStatus', $item) || array_key_exists('expirationDateFrom', $item) || array_key_exists('expirationDateTo', $item)) {
					$exp = $this->parseExpirationFields($item, $paid, $this->resolveAccountTimezone($account), $existing);
					if (is_wp_error($exp)) {
						return $exp;
					}
					$row['expirationDateStatus'] = $exp['status'];
					$row['expirationDateFrom'] = $exp['from'];
					$row['expirationDateTo'] = $exp['to'];
				}
				if (array_key_exists('active', $item)) {
					$row['active'] = $item['active'] ? 1 : 0;
				} elseif (!$isUpdate) {
					$row['active'] = 1;
				}
				if (!$isUpdate || array_key_exists('description', $item)) {
					$row['description'] = isset($item['description']) ? sanitize_textarea_field((string) $item['description']) : '';
				}

				list($hasCodeParam, $rawCode) = self::pickKey($item, array('code', 'id'));
				if (!$isUpdate || $hasCodeParam) {
					if ($rawCode !== null && $rawCode !== '') {
						if (!is_string($rawCode) || preg_match('/^[A-Za-z0-9_-]{1,64}$/', trim($rawCode)) !== 1) {
							return $invalid;
						}
						$code = sanitize_text_field(trim($rawCode));
					} elseif ($isUpdate) {
						$code = (string) $existing['id'];
					} else {
						$code = strtoupper(uniqid('COUPON_'));
					}

					if ($isUpdate) {
						if ($code !== (string) $existing['id']) {
							$dup = $wpdb->get_var(
								$wpdb->prepare("SELECT `key` FROM `{$table}` WHERE `accountKey` = %d AND `id` = %s AND `status` = 'active' AND `key` != %d FOR UPDATE;", $key, $code, $id)
							);
							if ($dup) {
								return $this->makeError('DUPLICATE_COUPON_CODE', __('Coupon code already exists for this calendar.', 'booking-package'), 400, 'code');
							}
							$row['id'] = $code;
						}
					} else {
						$dup = $wpdb->get_var(
							$wpdb->prepare("SELECT `key` FROM `{$table}` WHERE `accountKey` = %d AND `id` = %s AND `status` = 'active' FOR UPDATE;", $key, $code)
						);
						if ($dup) {
							return $this->makeError('DUPLICATE_COUPON_CODE', __('Coupon code already exists for this calendar.', 'booking-package'), 400, 'code');
						}
						$row['id'] = $code;
					}
				}

				if ($isUpdate) {
					if (empty($row)) {
						return $invalid;
					}
					$ok = $wpdb->update(
						$table,
						$row,
						array('accountKey' => $key, 'key' => $id),
						$this->resolveTableFormats($row, $couponFormatMap),
						array('%d', '%d')
					);
				} else {
					$insertData = array('accountKey' => $key) + $row + array('status' => 'active');
					$ok = $wpdb->insert(
						$table,
						$insertData,
						$this->resolveTableFormats($insertData, $couponFormatMap)
					);
				}
				if ($ok === false) {
					return false;
				}
			}
			return count($input['coupons']);
		}, $channel);
	}

	/**
	 * Bulk create or update Hotel Options (Paid plan required).
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function bulkUpsertHotelOptions($input, $channel = 'admin_dashboard') {
		return $this->editCalendar($input, function ($key, $account) use ($input) {
			global $wpdb;
			$calType = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
			if ($calType !== 'hotel') {
				return $this->makeError('INVALID_CALENDAR_TYPE', __('Hotel options are only supported on Hotel calendars.', 'booking-package'), 400, 'calendarKey');
			}
			$paid = intval($account['isExtensionsValid'] ?? 0) === 1;
			if (!$paid) {
				return $this->makeError(
					'PAID_PLAN_REQUIRED',
					__('Hotel options require a paid plan subscription.', 'booking-package'),
					403
				);
			}
			$overwrite = $input['overwriteExisting'] ?? false;
			$invalid = $this->makeError('INVALID_HOTEL_OPTION', __('Check hotel option name, target, range, choices, and overwrite settings.', 'booking-package'));
			if (!is_bool($overwrite) || !$this->validList($input['hotelOptions'] ?? null)) {
				return $invalid;
			}

			$table = $wpdb->prefix . 'booking_package_hotel_options';
			$rank = intval($wpdb->get_var($wpdb->prepare("SELECT MAX(`ranking`) FROM `{$table}` WHERE `accountKey` = %d;", $key)));
			$hotelOptFormatMap = array(
				'accountKey'        => '%s',
				'name'              => '%s',
				'ranking'           => '%d',
				'active'            => '%s',
				'required'          => '%d',
				'target'            => '%s',
				'range'             => '%s',
				'chargeForAdults'   => '%f',
				'chargeForChildren' => '%f',
				'chargeForRoom'     => '%f',
				'description'       => '%s',
				'json'              => '%s',
			);

			foreach ($input['hotelOptions'] as $item) {
				if (!is_array($item)) {
					return $invalid;
				}
				$isUpdate = array_key_exists('optionKey', $item);
				$id = 0;
				if ($isUpdate) {
					$id = $item['optionKey'];
					if (!$overwrite || !is_int($id) || $id < 1 || !$wpdb->get_var($wpdb->prepare("SELECT `key` FROM `{$table}` WHERE `accountKey` = %d AND `key` = %d FOR UPDATE;", $key, $id))) {
						return $invalid;
					}
				}
				if ((array_key_exists('active', $item) && !is_bool($item['active']))
					|| (array_key_exists('required', $item) && !is_bool($item['required']))) {
					return $invalid;
				}
				$row = array();
				if (!$isUpdate || array_key_exists('name', $item)) {
					$name = sanitize_text_field((string) ($item['name'] ?? ''));
					if ($name === '') {
						return $invalid;
					}
					$row['name'] = $name;
				}
				if (array_key_exists('active', $item)) {
					$row['active'] = $item['active'] ? 'true' : 'false';
				} elseif (!$isUpdate) {
					$row['active'] = 'true';
				}
				if (array_key_exists('required', $item)) {
					$row['required'] = $item['required'] ? 1 : 0;
				} elseif (!$isUpdate) {
					$row['required'] = 0;
				}
				if (!$isUpdate || array_key_exists('description', $item)) {
					$row['description'] = isset($item['description']) ? sanitize_textarea_field((string) $item['description']) : '';
				}
				list($hasCalcBasis, $rawCalcBasis) = self::pickKey($item, array('calculationBasis', 'target'));
				if (!$isUpdate || $hasCalcBasis) {
					$target = $hasCalcBasis ? self::parseHotelOptionCalculationBasis($rawCalcBasis) : 'guests';
					if ($target === false) {
						return $invalid;
					}
					$row['target'] = $target;
				}
				list($hasPricBasis, $rawPricBasis) = self::pickKey($item, array('pricingBasis', 'range'));
				if (!$isUpdate || $hasPricBasis) {
					$range = $hasPricBasis ? self::parseHotelOptionPricingBasis($rawPricBasis) : 'allDays';
					if ($range === false) {
						return $invalid;
					}
					$row['range'] = $range;
				}
				if (!$isUpdate || array_key_exists('options', $item)) {
					$choicesIn = $item['options'] ?? null;
					if (!$this->validList($choicesIn)) {
						return $invalid;
					}
					$choices = array();
					foreach ($choicesIn as $ch) {
						if (!is_array($ch)) {
							return $invalid;
						}
						list($hasChLabel, $rawChLabel) = self::pickKey($ch, array('label', 'name'));
						$chName = $hasChLabel ? sanitize_text_field((string) $rawChLabel) : '';
						if ($chName === '') {
							return $invalid;
						}
						list($hasAd, $rawAd) = self::pickKey($ch, array('adultPrice', 'adult'));
						list($hasCh, $rawCh) = self::pickKey($ch, array('childPrice', 'child'));
						list($hasRm, $rawRm) = self::pickKey($ch, array('roomPrice', 'room'));
						$adult = $hasAd ? $this->parseStrictNonNegInt($rawAd) : 0;
						$child = $hasCh ? $this->parseStrictNonNegInt($rawCh) : 0;
						$room = $hasRm ? $this->parseStrictNonNegInt($rawRm) : 0;
						if ($adult === false || $child === false || $room === false) {
							return $invalid;
						}
						$choices[] = array(
							'name'  => $chName,
							'adult' => (string) $adult,
							'child' => (string) $child,
							'room'  => (string) $room,
						);
					}
					$row['chargeForAdults'] = 0.0;
					$row['chargeForChildren'] = 0.0;
					$row['chargeForRoom'] = 0.0;
					$row['json'] = wp_json_encode($choices);
				}

				if ($isUpdate) {
					if (empty($row)) {
						return $invalid;
					}
					$ok = $wpdb->update(
						$table,
						$row,
						array('accountKey' => $key, 'key' => $id),
						$this->resolveTableFormats($row, $hotelOptFormatMap),
						array('%d', '%d')
					);
				} else {
					$insertData = array('accountKey' => (string) $key, 'ranking' => ++$rank) + $row;
					$ok = $wpdb->insert(
						$table,
						$insertData,
						$this->resolveTableFormats($insertData, $hotelOptFormatMap)
					);
				}
				if ($ok === false) {
					return false;
				}
			}
			return count($input['hotelOptions']);
		}, $channel);
	}

	/**
	 * Bulk create or update Extra Charges and Taxes (Paid plan required).
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function bulkUpsertTaxes($input, $channel = 'admin_dashboard') {
		return $this->editCalendar($input, function ($key, $account) use ($input) {
			global $wpdb;
			$calType = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
			$paid = intval($account['isExtensionsValid'] ?? 0) === 1;
			$taxExpirationEnabled = $this->isTaxExpirationDateEnabled();
			if (!$paid) {
				return $this->makeError(
					'PAID_PLAN_REQUIRED',
					__('Extra charges and taxes require a paid plan subscription.', 'booking-package'),
					403
				);
			}
			$overwrite = $input['overwriteExisting'] ?? false;
			$invalid = $this->makeError('INVALID_TAX', __('Check tax/surcharge name, type, taxMode, calculationMethod, calculationBasis, pricingBasis, value, and overwrite settings.', 'booking-package'));
			if (!is_bool($overwrite) || !$this->validList($input['taxes'] ?? null)) {
				return $invalid;
			}

			$table = $wpdb->prefix . 'booking_package_taxes';
			$rank = intval($wpdb->get_var($wpdb->prepare("SELECT MAX(`ranking`) FROM `{$table}` WHERE `accountKey` = %d;", $key)));
			$taxFormatMap = array(
				'accountKey'           => '%s',
				'name'                 => '%s',
				'ranking'              => '%d',
				'active'               => '%s',
				'type'                 => '%s',
				'tax'                  => '%s',
				'method'               => '%s',
				'target'               => '%s',
				'scope'                => '%s',
				'value'                => '%f',
				'expirationDateStatus' => '%d',
				'expirationDateFrom'   => '%d',
				'expirationDateTo'     => '%d',
				'generation'           => '%d',
			);

			foreach ($input['taxes'] as $item) {
				if (!is_array($item)) {
					return $invalid;
				}
				$isUpdate = array_key_exists('taxKey', $item);
				$id = 0;
				$existing = null;
				if ($isUpdate) {
					$id = $item['taxKey'];
					if (!$overwrite || !is_int($id) || $id < 1) {
						return $invalid;
					}
					$existing = $wpdb->get_row(
						$wpdb->prepare("SELECT `key`, `generation`, `type`, `tax`, `method`, `target`, `scope`, `value`, `expirationDateStatus`, `expirationDateFrom`, `expirationDateTo` FROM `{$table}` WHERE `accountKey` = %d AND `key` = %d FOR UPDATE;", $key, $id),
						ARRAY_A
					);
					if (!is_array($existing)) {
						return $invalid;
					}
				}
				if (array_key_exists('active', $item) && !is_bool($item['active'])) {
					return $invalid;
				}
				$row = array();
				if (!$isUpdate || array_key_exists('name', $item)) {
					$name = sanitize_text_field((string) ($item['name'] ?? ''));
					if ($name === '') {
						return $invalid;
					}
					$row['name'] = $name;
				}
				if (array_key_exists('active', $item)) {
					$row['active'] = $item['active'] ? 'true' : 'false';
				} elseif (!$isUpdate) {
					$row['active'] = 'true';
				}
				if (!$isUpdate || array_key_exists('type', $item)) {
					$type = isset($item['type']) ? (string) $item['type'] : 'tax';
					if (!in_array($type, array('tax', 'surcharge'), true)) {
						return $invalid;
					}
					$row['type'] = $type;
				}
				$effectiveType = $row['type'] ?? ($existing ? (string) $existing['type'] : 'tax');
				list($hasTaxMode, $rawTaxMode) = self::pickKey($item, array('taxMode', 'tax'));
				if (!$isUpdate || $hasTaxMode || ($effectiveType === 'surcharge' && array_key_exists('type', $item))) {
					if ($effectiveType === 'surcharge') {
						if ($hasTaxMode) {
							$parsedMode = self::parseTaxMode($rawTaxMode);
							if ($parsedMode === false) {
								return $invalid;
							}
							if ($isUpdate && intval($existing['generation'] ?? 1) === 2 && $parsedMode !== 'tax_inclusive') {
								return $this->makeError('INVALID_TAX', __('Generation 2 surcharges only support taxMode="inclusive".', 'booking-package'), 400, 'taxMode');
							}
						}
						$taxMode = 'tax_inclusive';
					} elseif ($hasTaxMode) {
						$taxMode = self::parseTaxMode($rawTaxMode);
						if ($taxMode === false) {
							return $invalid;
						}
					} else {
						$taxMode = 'tax_exclusive';
					}
					$row['tax'] = $taxMode;
				}
				list($hasCalcMethod, $rawCalcMethod) = self::pickKey($item, array('calculationMethod', 'method'));
				$parsedCalcMethod = null;
				if (!$isUpdate || $hasCalcMethod) {
					$method = $hasCalcMethod ? self::parseTaxCalculationMethod($rawCalcMethod) : 'addition';
					if ($method === false) {
						return $invalid;
					}
					$parsedCalcMethod = $method;
					$row['method'] = $method;
				}
				list($hasCalcBasis, $rawCalcBasis) = self::pickKey($item, array('calculationBasis', 'target'));
				list($hasPricBasis, $rawPricBasis) = self::pickKey($item, array('pricingBasis', 'scope'));
				$parsedScope = null;
				if ($calType !== 'hotel') {
					if ($hasCalcBasis || $hasPricBasis) {
						return $this->makeError(
							'UNSUPPORTED_FIELD',
							__('calculationBasis and pricingBasis are only supported on Hotel calendars.', 'booking-package'),
							400,
							$hasCalcBasis ? 'calculationBasis' : 'pricingBasis'
						);
					}
					if (!$isUpdate) {
						$row['target'] = 'room';
						$row['scope'] = 'booking';
					}
				} else {
					if (!$isUpdate || $hasCalcBasis) {
						$target = $hasCalcBasis ? self::parseTaxCalculationBasis($rawCalcBasis) : 'room';
						if ($target === false) {
							return $invalid;
						}
						$row['target'] = $target;
					}
					if (!$isUpdate || $hasPricBasis) {
						$scope = $hasPricBasis ? self::parseTaxPricingBasis($rawPricBasis) : 'booking';
						if ($scope === false) {
							return $invalid;
						}
						$parsedScope = $scope;
						$row['scope'] = $scope;
					}
				}
				if (!$isUpdate || array_key_exists('value', $item)) {
					if (!isset($item['value']) || !is_numeric($item['value']) || floatval($item['value']) < 0) {
						return $invalid;
					}
					$row['value'] = floatval($item['value']);
				}
				$effectiveMethod = $row['method'] ?? ($existing ? (string) $existing['method'] : 'addition');
				$effectiveVal = $row['value'] ?? ($existing ? floatval($existing['value']) : 0.0);
				if ($effectiveMethod === 'multiplication' && $effectiveVal > 100) {
					return $invalid;
				}
				$hasExpInput = array_key_exists('expirationDateEnabled', $item)
					|| array_key_exists('expirationDateStatus', $item)
					|| array_key_exists('expirationDateFrom', $item)
					|| array_key_exists('expirationDateTo', $item);
				if (!$taxExpirationEnabled && $hasExpInput) {
					return $this->makeError('FEATURE_DISABLED', __('Expiration date settings for taxes are not enabled.', 'booking-package'), 403, 'expirationDateEnabled');
				}
				if (!$isUpdate || $hasExpInput) {
					$exp = $this->parseExpirationFields($item, $paid, $this->resolveAccountTimezone($account), $existing);
					if (is_wp_error($exp)) {
						return $exp;
					}
					$row['expirationDateStatus'] = $exp['status'];
					$row['expirationDateFrom'] = $exp['from'];
					$row['expirationDateTo'] = $exp['to'];
				}

				if ($isUpdate) {
					if (intval($existing['generation'] ?? 1) === 2) {
						if ($effectiveType === 'tax') {
							if ($hasPricBasis && $parsedScope !== 'day') {
								return $this->makeError('INVALID_TAX', __('Generation 2 taxes only support pricingBasis="per_day".', 'booking-package'), 400, 'pricingBasis');
							}
							if (array_key_exists('type', $row) && !array_key_exists('scope', $row)) {
								$row['scope'] = 'day';
							}
						} else {
							if ($hasCalcMethod && $parsedCalcMethod !== 'addition') {
								return $this->makeError('INVALID_TAX', __('Generation 2 surcharges only support calculationMethod="fixed".', 'booking-package'), 400, 'calculationMethod');
							}
							if (array_key_exists('type', $row) && !array_key_exists('method', $row) && ($existing['method'] ?? 'addition') !== 'addition') {
								return $this->makeError('INVALID_TAX', __('Generation 2 surcharges only support calculationMethod="fixed".', 'booking-package'), 400, 'calculationMethod');
							}
							if (array_key_exists('type', $row) || array_key_exists('tax', $row)) {
								$row['tax'] = 'tax_inclusive';
							}
						}
					}
					if (empty($row)) {
						return $invalid;
					}
					$ok = $wpdb->update(
						$table,
						$row,
						array('accountKey' => $key, 'key' => $id),
						$this->resolveTableFormats($row, $taxFormatMap),
						array('%d', '%d')
					);
				} else {
					$insertData = array('accountKey' => (string) $key, 'ranking' => ++$rank) + $row + array('generation' => 1);
					$ok = $wpdb->insert(
						$table,
						$insertData,
						$this->resolveTableFormats($insertData, $taxFormatMap)
					);
				}
				if ($ok === false) {
					return false;
				}
			}
			return count($input['taxes']);
		}, $channel);
	}

	/**
	 * Bulk update email/SMS notification templates for a calendar.
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function bulkUpdateNotifications($input, $channel = 'admin_dashboard') {
		return $this->editCalendar($input, function ($key, $account) use ($input) {
			global $wpdb;
			$paid = intval($account['isExtensionsValid'] ?? 0) === 1;
			$messagingAppEnabled = $this->isMessagingAppEnabled();
			$invalid = $this->makeError('INVALID_NOTIFICATION', __('Check notification mailId, format, flags, and message fields.', 'booking-package'));
			if (!$this->validList($input['notifications'] ?? null)) {
				return $invalid;
			}

			$validMailIds = booking_package_AiAgentSchemas::calendarMailIds(true);

			// Ensure all 7 notification rows exist before locking/updating.
			$this->setting->getEmailMessageList($key, isset($account['name']) ? (string) $account['name'] : null);
			$table = $wpdb->prefix . 'booking_package_email_settings';

			foreach ($input['notifications'] as $item) {
				if (!is_array($item)) {
					return $invalid;
				}
				$mailId = isset($item['mailId']) && is_string($item['mailId']) ? trim($item['mailId']) : '';
				if (!in_array($mailId, $validMailIds, true)) {
					return $invalid;
				}
				if (!$paid && $mailId === 'booking_reminder_notification') {
					return $this->makeError(
						'PAID_PLAN_REQUIRED',
						__('Booking reminder notifications require a paid plan subscription.', 'booking-package'),
						403,
						'mailId'
					);
				}
				if (array_key_exists('enableSMS', $item) || array_key_exists('enableSms', $item)) {
					if (!$messagingAppEnabled) {
						return $this->makeError(
							'FEATURE_DISABLED',
							__('SMS notifications are not enabled.', 'booking-package'),
							403,
							'enableSMS'
						);
					}
				}
				$smsRequested = (array_key_exists('enableSMS', $item) && $this->toBool($item['enableSMS']))
					|| (array_key_exists('enableSms', $item) && $this->toBool($item['enableSms']));
				if (!$paid && $smsRequested) {
					return $this->makeError(
						'PAID_PLAN_REQUIRED',
						__('SMS notifications require a paid plan subscription.', 'booking-package'),
						403,
						'enableSMS'
					);
				}

				$existing = $wpdb->get_row(
					$wpdb->prepare("SELECT * FROM `{$table}` WHERE `accountKey` = %d AND `mail_id` = %s FOR UPDATE;", $key, $mailId),
					ARRAY_A
				);
				if (!is_array($existing)) {
					return false;
				}

				$common = $this->normalizeCommonNotificationFields($item, $existing, $invalid, false);
				if (is_wp_error($common)) {
					return $common;
				}

				if (array_key_exists('enableSMS', $item)) {
					$enableSms = $this->toBool($item['enableSMS']) ? 1 : 0;
				} elseif (array_key_exists('enableSms', $item)) {
					$enableSms = $this->toBool($item['enableSms']) ? 1 : 0;
				} else {
					$enableSms = intval($existing['enableSMS'] ?? 0);
				}
				$attachIcal = array_key_exists('attachICalendar', $item)
					? ($this->toBool($item['attachICalendar']) ? 1 : 0)
					: intval($existing['attachICalendar'] ?? 0);
				if (in_array($mailId, array('booking_cancellation_notification', 'booking_deleted_notification'), true)) {
					$attachIcal = 0;
				}

				$subjectForIcal = array_key_exists('subjectForIcalendar', $item)
					? sanitize_text_field((string) $item['subjectForIcalendar'])
					: (string) ($existing['subjectForIcalendar'] ?? '');
				$locationForIcal = array_key_exists('locationForIcalendar', $item)
					? sanitize_text_field((string) $item['locationForIcalendar'])
					: (string) ($existing['locationForIcalendar'] ?? '');
				$contentForIcal = array_key_exists('contentForIcalendar', $item)
					? self::sanitizeNotificationBody((string) $item['contentForIcalendar'])
					: (string) ($existing['contentForIcalendar'] ?? '');

				$ok = $wpdb->update(
					$table,
					array(
						'subject'              => $common['subject'],
						'content'              => $common['content'],
						'subjectForAdmin'      => $common['subjectForAdmin'],
						'contentForAdmin'      => $common['contentForAdmin'],
						'enable'               => $common['enable'],
						'enableSMS'            => $enableSms,
						'format'               => $common['format'],
						'subjectForIcalendar'  => $subjectForIcal,
						'locationForIcalendar' => $locationForIcal,
						'contentForIcalendar'  => $contentForIcal,
						'attachICalendar'      => $attachIcal,
						'notifyAdministrator'  => $common['notifyAdministrator'],
					),
					array('accountKey' => $key, 'mail_id' => $mailId),
					array('%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d'),
					array('%d', '%s')
				);
				
				if ($ok === false) {
					return false;
				}
			}
			return count($input['notifications']);
		}, $channel);
	}

	/**
	 * Sanitize and validate a prompt string without stripping newlines needed for structured schemas.
	 *
	 * @param mixed  $raw       Raw input value.
	 * @param int    $maxBytes  Maximum allowed byte length.
	 * @param string $fieldName Parameter field name for errors.
	 * @param bool   $required  Whether non-empty content is required.
	 * @return string|WP_Error
	 */
	private function sanitizePromptInput($raw, $maxBytes, $fieldName, $required) {
		if (!is_string($raw)) {
			return $this->makeError('INVALID_PROMPT', $fieldName . ' must be a string.', 400, $fieldName);
		}
		$clean = wp_check_invalid_utf8($raw);
		if (!is_string($clean)) {
			$clean = '';
		}
		$clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $clean);
		$clean = is_string($clean) ? trim($clean) : '';
		if ($required && $clean === '') {
			return $this->makeError('USER_PROMPT_REQUIRED', $fieldName . ' must not be empty.', 400, $fieldName);
		}
		if (strlen($clean) > $maxBytes) {
			return $this->makeError('PROMPT_TOO_LARGE', $fieldName . ' exceeds the maximum allowed size.', 400, $fieldName);
		}
		return $clean;
	}

	/**
	 * Redact API keys and secret-looking tokens before returning upstream error text.
	 *
	 * @param string $text   Error text.
	 * @param string $apiKey Active provider API key.
	 * @return string
	 */
	private function redactSecretTokens($text, $apiKey) {
		$safe = (string) $text;
		if ($apiKey !== '') {
			$safe = str_replace($apiKey, '[REDACTED]', $safe);
		}
		$safe = (string) preg_replace('/\b(?:AIza[A-Za-z0-9_-]{8,}|sk-(?:ant-)?[A-Za-z0-9_-]{8,})\b/', '[REDACTED]', $safe);
		$safe = trim(wp_strip_all_tags($safe));
		if (strlen($safe) > 200) {
			$safe = substr($safe, 0, 200) . '...';
		}
		return $safe;
	}

	/**
	 * Determine whether a Gemini model identifier supports thinkingConfig.thinkingLevel.
	 *
	 * Applies to Gemini 3.x / 4.x+ models while excluding flash-lite variants that may reject thinkingConfig.
	 *
	 * @param string $model Gemini model name.
	 * @return bool
	 */
	private function geminiSupportsThinkingLevel($model) {
		$trimmed = trim((string) $model);
		if ($trimmed === '' || stripos($trimmed, 'flash-lite') !== false) {
			return false;
		}
		return preg_match('/^gemini-(?:[3-9]|[1-9]\d+)(?:[.-]|$)/i', $trimmed) === 1;
	}

	/**
	 * Build provider-specific HTTP request parameters for Cloud AI generation.
	 *
	 * @param string $provider     Provider slug ('gemini'|'openai'|'claude').
	 * @param string $model        Model identifier.
	 * @param string $apiKey       API key.
	 * @param string $systemPrompt Sanitized system prompt.
	 * @param string $userPrompt   Sanitized user prompt.
	 * @return array<string, mixed>|null
	 */
	private function buildCloudAiRequest($provider, $model, $apiKey, $systemPrompt, $userPrompt) {
		if ($provider === 'gemini') {
			$generationConfig = array(
				'responseMimeType' => 'application/json',
			);
			if ($this->geminiSupportsThinkingLevel($model)) {
				$generationConfig['thinkingConfig'] = array(
					'thinkingLevel' => 'LOW',
				);
			}
			$body = array(
				'contents'         => array(
					array(
						'role'  => 'user',
						'parts' => array(
							array('text' => $userPrompt),
						),
					),
				),
				'generationConfig' => $generationConfig,
			);
			if ($systemPrompt !== '') {
				$body['systemInstruction'] = array(
					'parts' => array(
						array('text' => $systemPrompt),
					),
				);
			}
			return array(
				'url'     => 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent',
				'headers' => array(
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $apiKey,
				),
				'body'    => $body,
			);
		}

		if ($provider === 'openai') {
			$messages = array();
			if ($systemPrompt !== '') {
				$messages[] = array(
					'role'    => 'system',
					'content' => $systemPrompt,
				);
			}
			$messages[] = array(
				'role'    => 'user',
				'content' => $userPrompt,
			);
			return array(
				'url'     => 'https://api.openai.com/v1/chat/completions',
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $apiKey,
				),
				'body'    => array(
					'model'           => $model,
					'messages'        => $messages,
					'response_format' => array('type' => 'json_object'),
				),
			);
		}

		if ($provider === 'claude') {
			$body = array(
				'model'      => $model,
				'max_tokens' => 4096,
				'messages'   => array(
					array(
						'role'    => 'user',
						'content' => $userPrompt,
					),
				),
			);
			if ($systemPrompt !== '') {
				$body['system'] = $systemPrompt;
			}
			return array(
				'url'     => 'https://api.anthropic.com/v1/messages',
				'headers' => array(
					'Content-Type'      => 'application/json',
					'x-api-key'         => $apiKey,
					'anthropic-version' => '2023-06-01',
				),
				'body'    => $body,
			);
		}

		return null;
	}

	/**
	 * Extract generated text content from decoded Cloud AI provider JSON.
	 *
	 * @param string               $provider Provider slug.
	 * @param array<string, mixed> $decoded  Decoded response body.
	 * @return string
	 */
	private function extractCloudAiResponseText($provider, $decoded) {
		if (!is_array($decoded)) {
			return '';
		}
		if ($provider === 'gemini') {
			$parts = $decoded['candidates'][0]['content']['parts'] ?? null;
			if (!is_array($parts)) {
				return '';
			}
			$out = '';
			foreach ($parts as $part) {
				if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
					$out .= $part['text'];
				}
			}
			return trim($out);
		}
		if ($provider === 'openai') {
			$content = $decoded['choices'][0]['message']['content'] ?? '';
			return is_string($content) ? trim($content) : '';
		}
		if ($provider === 'claude') {
			$blocks = $decoded['content'] ?? null;
			if (!is_array($blocks)) {
				return '';
			}
			$out = '';
			foreach ($blocks as $block) {
				if (is_array($block) && ($block['type'] ?? '') === 'text' && isset($block['text']) && is_string($block['text'])) {
					$out .= $block['text'];
				}
			}
			return trim($out);
		}
		return '';
	}

	/**
	 * Server-side Cloud AI proxy endpoint for Dashboard Admin AI generation.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 * @return array<string, mixed>|WP_Error
	 */
	public function generateWithCloudAi($params) {
		$access = $this->checkAdminAccess(true);
		if (is_wp_error($access)) {
			return $access;
		}
		$input = is_array($params) ? $params : array();
		$calKey = intval($input['calendarKey'] ?? 0);
		if ($calKey <= 0) {
			return $this->makeError('INVALID_CALENDAR_KEY', 'calendarKey must be a positive integer.', 400, 'calendarKey');
		}
		global $wpdb;
		$prefix = $wpdb->prefix . 'booking_package_';
		$exists = $wpdb->get_var(
			$wpdb->prepare("SELECT `key` FROM `{$prefix}calendar_accounts` WHERE `key` = %d", $calKey)
		);
		if (!$exists) {
			return $this->makeError('CALENDAR_NOT_FOUND', 'The requested calendar was not found.', 404, 'calendarKey');
		}

		$provider = isset($input['provider']) && is_string($input['provider']) ? trim($input['provider']) : '';
		if (!in_array($provider, array('gemini', 'openai', 'claude'), true)) {
			return $this->makeError('INVALID_PROVIDER', 'provider must be gemini, openai, or claude.', 400, 'provider');
		}

		$feature = isset($input['feature']) && is_string($input['feature']) ? trim($input['feature']) : '';
		$allowedFeatures = booking_package_AiAgentSchemas::featureKeys(false);
		if (!in_array($feature, $allowedFeatures, true)) {
			return $this->makeError('INVALID_FEATURE', 'Unsupported feature target.', 400, 'feature');
		}

		$rawSystem = array_key_exists('systemPrompt', $input) ? $input['systemPrompt'] : '';
		$rawUser = array_key_exists('userPrompt', $input) ? $input['userPrompt'] : '';
		return $this->executeCloudAiPrompt($provider, $rawSystem, $rawUser);
	}

	/**
	 * Generate a configuration draft for Users admin tabs using a configured Cloud AI provider.
	 *
	 * @param array<string, mixed> $params Request parameters (provider, feature, systemPrompt, userPrompt).
	 * @return array<string, mixed>|WP_Error
	 */
	public function generateUserWithCloudAi($params) {
		$access = $this->checkAdminAccess(true);
		if (is_wp_error($access)) {
			return $access;
		}
		$input = is_array($params) ? $params : array();
		$provider = isset($input['provider']) && is_string($input['provider']) ? trim($input['provider']) : '';
		if (!in_array($provider, array('gemini', 'openai', 'claude'), true)) {
			return $this->makeError('INVALID_PROVIDER', 'provider must be gemini, openai, or claude.', 400, 'provider');
		}
		$feature = isset($input['feature']) && is_string($input['feature']) ? trim($input['feature']) : '';
		if (!in_array($feature, booking_package_AiAgentSchemas::featureKeys(true), true)) {
			return $this->makeError('INVALID_FEATURE', 'Unsupported user feature target.', 400, 'feature');
		}
		$rawSystem = array_key_exists('systemPrompt', $input) ? $input['systemPrompt'] : '';
		$rawUser = array_key_exists('userPrompt', $input) ? $input['userPrompt'] : '';
		return $this->executeCloudAiPrompt($provider, $rawSystem, $rawUser);
	}

	/**
	 * Execute a sanitized Cloud AI prompt against the configured provider.
	 *
	 * @param string $provider  Provider slug ('gemini'|'openai'|'claude').
	 * @param mixed  $rawSystem Raw system prompt.
	 * @param mixed  $rawUser   Raw user prompt.
	 * @return array<string, mixed>|WP_Error
	 */
	private function executeCloudAiPrompt($provider, $rawSystem, $rawUser) {
		$systemPrompt = $this->sanitizePromptInput($rawSystem, self::MAX_SYSTEM_PROMPT_BYTES, 'systemPrompt', false);
		if (is_wp_error($systemPrompt)) {
			return $systemPrompt;
		}
		$userPrompt = $this->sanitizePromptInput($rawUser, self::MAX_USER_PROMPT_BYTES, 'userPrompt', true);
		if (is_wp_error($userPrompt)) {
			return $userPrompt;
		}

		$providerConfig = $this->aiAgent->getAdminCloudProviderConfig($provider);
		if (!is_array($providerConfig) || trim((string) ($providerConfig['apiKey'] ?? '')) === '') {
			return $this->makeError(
				'PROVIDER_NOT_CONFIGURED',
				'The selected cloud AI provider is not configured. Add an API key in General Settings > AI Agent.',
				400,
				'provider'
			);
		}
		$apiKey = (string) $providerConfig['apiKey'];
		$model = trim((string) ($providerConfig['model'] ?? ''));
		if ($model === '' || preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $model) !== 1) {
			return $this->makeError('INVALID_MODEL', 'Configured cloud AI model name is invalid.', 400, 'model');
		}

		$req = $this->buildCloudAiRequest($provider, $model, $apiKey, $systemPrompt, $userPrompt);
		if (!is_array($req)) {
			return $this->makeError('INVALID_PROVIDER', 'Unsupported cloud AI provider.', 400, 'provider');
		}

		$encodedBody = wp_json_encode($req['body']);
		if (!is_string($encodedBody) || $encodedBody === '') {
			return $this->makeError('REQUEST_ENCODE_FAILED', 'Failed to prepare cloud AI request payload.', 500);
		}

		$response = wp_remote_post(
			$req['url'],
			array(
				'timeout' => 60,
				'headers' => $req['headers'],
				'body'    => $encodedBody,
			)
		);

		if (is_wp_error($response)) {
			$rawErr = $response->get_error_message();
			$isTimeout = (stripos($rawErr, 'timed out') !== false || stripos($rawErr, 'timeout') !== false);
			if ($isTimeout) {
				return $this->makeError(
					'CLOUD_AI_TIMEOUT',
					'The cloud AI request timed out. Try again or use another AI method.',
					504
				);
			}
			return $this->makeError(
				'CLOUD_AI_REQUEST_FAILED',
				'Failed to connect to the cloud AI provider: ' . $this->redactSecretTokens($rawErr, $apiKey),
				502
			);
		}

		$httpStatus = intval(wp_remote_retrieve_response_code($response));
		$respBody = (string) wp_remote_retrieve_body($response);
		$decoded = json_decode($respBody, true);

		if ($httpStatus < 200 || $httpStatus >= 300) {
			$upstreamMsg = '';
			if (is_array($decoded) && isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
				$upstreamMsg = $this->redactSecretTokens($decoded['error']['message'], $apiKey);
			} elseif (is_array($decoded) && isset($decoded['message']) && is_string($decoded['message'])) {
				$upstreamMsg = $this->redactSecretTokens($decoded['message'], $apiKey);
			}
			$msg = 'Cloud AI provider returned HTTP ' . $httpStatus . ($upstreamMsg !== '' ? ': ' . $upstreamMsg : '.');
			return $this->makeError('CLOUD_AI_HTTP_ERROR', $msg, 502);
		}

		$rawText = $this->extractCloudAiResponseText($provider, $decoded);
		if ($rawText === '') {
			return $this->makeError(
				'CLOUD_AI_EMPTY_RESPONSE',
				'Cloud AI provider returned an empty or unreadable response.',
				502
			);
		}

		return array(
			'rawText'  => $rawText,
			'provider' => $provider,
			'model'    => $model,
		);
	}


	/**
	 * Parse a strict boolean (or boolean-string/0-1 alias when explicitly allowed).
	 *
	 * @param mixed $val         Raw value.
	 * @param bool  $allowString Whether 'true'/'false' strings are accepted.
	 * @param bool  $allowInt    Whether 0/1/'0'/'1' are accepted.
	 * @return bool|null Null when invalid.
	 */
	private static function parseStrictBoolValue($val, $allowString = false, $allowInt = false) {
		if (is_bool($val)) {
			return $val;
		}
		if ($allowString && is_string($val)) {
			$lower = strtolower(trim($val));
			if ($lower === 'true') {
				return true;
			}
			if ($lower === 'false') {
				return false;
			}
		}
		if ($allowInt) {
			if ($val === 1 || $val === '1') {
				return true;
			}
			if ($val === 0 || $val === '0') {
				return false;
			}
		}
		return null;
	}

	/**
	 * Format user form fields for AI state without exposing internal value/isName properties.
	 *
	 * @param bool $managementUsersV2 Whether v2 custom fields are enabled.
	 * @return array<int, array<string, mixed>>
	 */
	private function formatUserFormFieldsForState($managementUsersV2) {
		$rawFields = $this->setting->getUserInputFields();
		$systemSpecs = booking_package_AiAgentSchemas::getUserSystemFieldSpecs();
		$out = array();
		foreach ((array) $rawFields as $field) {
			if (!is_array($field) || empty($field['id'])) {
				continue;
			}
			$id = (string) $field['id'];
			$idLower = strtolower($id);
			$isSystem = array_key_exists($idLower, $systemSpecs);
			if (!$managementUsersV2 && !$isSystem) {
				continue;
			}
			$rawOpts = isset($field['options']) && is_array($field['options']) ? $field['options'] : array();
			$cleanOpts = array();
			foreach ($rawOpts as $opt) {
				if (is_string($opt) && $opt !== '') {
					$cleanOpts[] = $opt;
				}
			}
			$out[] = array(
				'id'          => $id,
				'name'        => $isSystem ? $systemSpecs[$idLower]['name'] : (isset($field['name']) ? (string) $field['name'] : ''),
				'type'        => $isSystem ? $systemSpecs[$idLower]['type'] : (isset($field['type']) ? (string) $field['type'] : 'TEXT'),
				'options'     => $cleanOpts,
				'active'      => $isSystem ? true : $this->toBool($field['active'] ?? false),
				'required'    => $isSystem ? true : $this->toBool($field['required'] ?? false),
				'url'         => isset($field['uri']) ? (string) $field['uri'] : '',
				'placeholder' => isset($field['placeholder']) ? (string) $field['placeholder'] : '',
				'description' => isset($field['description']) ? (string) $field['description'] : '',
				'isSystem'    => $isSystem,
			);
		}
		return $out;
	}

	/**
	 * Format user notification templates for AI state without exposing internal title/enableSMS.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function formatUserNotificationsForState() {
		$emailData = $this->setting->getEmailForUser();
		$list = (is_array($emailData) && isset($emailData['emailMessageList']) && is_array($emailData['emailMessageList']))
			? $emailData['emailMessageList']
			: array();
		$mailIds = booking_package_AiAgentSchemas::USER_MAIL_IDS;
		$out = array();
		foreach ($mailIds as $mailId) {
			$optKey = '_' . $this->prefix . $mailId;
			$row = isset($list[$optKey]) && is_array($list[$optKey]) ? $list[$optKey] : array();
			$out[] = array(
				'mailId'              => $mailId,
				'enable'              => (isset($row['enable']) && intval($row['enable']) === 1),
				'notifyAdministrator' => (isset($row['notifyAdministrator']) && intval($row['notifyAdministrator']) === 1),
				'format'              => (isset($row['format']) && in_array($row['format'], array('text', 'html'), true)) ? (string) $row['format'] : 'text',
				'subject'             => isset($row['subject']) ? stripslashes((string) $row['subject']) : '',
				'content'             => isset($row['content']) ? stripslashes((string) $row['content']) : '',
				'subjectForAdmin'     => isset($row['subjectForAdmin']) ? stripslashes((string) $row['subjectForAdmin']) : '',
				'contentForAdmin'     => isset($row['contentForAdmin']) ? stripslashes((string) $row['contentForAdmin']) : '',
			);
		}
		return $out;
	}

	/**
	 * Format Users > Settings values as canonical boolean flags.
	 *
	 * @param bool $paid Whether paid plan is active.
	 * @return array<string, bool>
	 */
	private function formatUserSettingsForState($paid) {
		$memberSetting = $this->setting->getMemberSetting($paid);
		$out = array();
		foreach (booking_package_AiAgentSchemas::getUserSettingOptionMap() as $aiKey => $legacyKey) {
			$out[$aiKey] = ($paid && isset($memberSetting[$legacyKey]['value']) && intval($memberSetting[$legacyKey]['value']) === 1);
		}
		return $out;
	}

	/**
	 * Read-only: Get Users management state (form fields, notifications, settings, plan/flags).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function getUserState($channel = 'admin_dashboard') {
		$access = $channel === 'abilities' ? $this->aiAgent->checkCalendarReadPermission() : $this->checkAdminAccess(true);
		if (is_wp_error($access)) {
			return $access;
		}
		$paid = (bool) $this->setting->getSiteStatus(false);
		$managementUsersV2 = $this->isManagementUsersV2Enabled();
		$notificationsForUser = $this->isNotificationsForUserEnabled();
		$tzName = get_option($this->prefix . 'timezone', get_option('timezone_string', 'UTC'));
		if (!is_string($tzName) || $tzName === '' || $tzName === 'none') {
			$tzName = 'UTC';
		}
		$tz = $this->createDateTimeZone($tzName);
		$todayDt = new DateTimeImmutable('today', $tz);

		return array(
			'schemaVersion'        => '1.0',
			'pageContext'          => 'users',
			'isExtensionsValid'    => $paid,
			'managementUsersV2'    => $managementUsersV2,
			'notificationsForUser' => $notificationsForUser,
			'timezone'             => $tzName,
			'today'                => $todayDt->format('Y-m-d'),
			'weekday'              => $todayDt->format('l'),
			'formFields'           => $this->formatUserFormFieldsForState($managementUsersV2),
			'notifications'        => $notificationsForUser ? $this->formatUserNotificationsForState() : array(),
			'settings'             => $this->formatUserSettingsForState($paid),
		);
	}

	/**
	 * Guard and execute a Users-management write operation requiring human confirmation.
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @param callable             $edit  Callback receiving ($paid) returning int count or WP_Error|false.
	 * @return array<string, mixed>|WP_Error
	 */
	private function editUserSettings($input, $edit, $channel = 'admin_dashboard') {
		$access = $channel === 'abilities' ? $this->aiAgent->checkAdminScheduleWritePermission() : $this->checkAdminAccess(true);
		if (is_wp_error($access)) {
			return $access;
		}
		if (($input['humanConfirmed'] ?? false) !== true) {
			return $this->makeError('HUMAN_CONFIRMATION_REQUIRED', __('Review and confirm the changes first.', 'booking-package'));
		}
		$paid = (bool) $this->setting->getSiteStatus(false);
		$result = $edit($paid);
		if (is_wp_error($result)) {
			return $result;
		}
		if ($result === false) {
			return $this->makeError('SAVE_FAILED', __('Could not save user settings.', 'booking-package'), 500);
		}
		return array('status' => 'completed', 'totalProcessed' => intval($result));
	}

	/**
	 * Bulk append, replace custom fields, or update Users > Form Fields.
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function bulkUpdateUserFormFields($input, $channel = 'admin_dashboard') {
		return $this->editUserSettings($input, function () use ($input) {
			$managementUsersV2 = $this->isManagementUsersV2Enabled();
			$mode = $input['mode'] ?? 'append';
			$invalid = $this->makeError('INVALID_FIELD', __('Check user field IDs, types, flags, and options.', 'booking-package'));
			if (!in_array($mode, array('append', 'replace_custom', 'update'), true) || !$this->validList($input['fields'] ?? null)) {
				return $invalid;
			}
			if (!$managementUsersV2 && $mode !== 'update') {
				return $this->makeError('FEATURE_DISABLED', __('Custom user form fields are disabled.', 'booking-package'), 403, 'mode');
			}

			$systemSpecs = booking_package_AiAgentSchemas::getUserSystemFieldSpecs();
			$existingList = $this->setting->getUserInputFields();
			$existingById = array();
			foreach ((array) $existingList as $ef) {
				if (is_array($ef) && !empty($ef['id'])) {
					$existingById[strtolower((string) $ef['id'])] = $ef;
				}
			}

			$seenIncoming = array();
			$parsedItems = array();
			foreach ($input['fields'] as $field) {
				if (!is_array($field)) {
					return $invalid;
				}
				$id = $field['id'] ?? '';
				if (!is_string($id) || in_array(strtolower($id), array('constructor', 'prototype'), true) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $id)) {
					return $invalid;
				}
				$idLower = strtolower($id);
				if (isset($seenIncoming[$idLower])) {
					return $this->makeError('DUPLICATE_FIELD_ID', __('Duplicate field ID in request.', 'booking-package'), 400, 'fields');
				}
				$seenIncoming[$idLower] = true;

				$isSystem = array_key_exists($idLower, $systemSpecs);
				if (!$managementUsersV2 && !$isSystem) {
					return $this->makeError('FEATURE_DISABLED', __('Custom user form fields are disabled.', 'booking-package'), 403, 'fields');
				}
				if ($isSystem) {
					$sysSpec = $systemSpecs[$idLower];
					if (array_key_exists('active', $field)) {
						$actBool = self::parseStrictBoolValue($field['active'], true, false);
						if ($actBool !== true) {
							return $this->makeError('PROTECTED_SYSTEM_FIELD', __('System fields user_login, user_email, and user_pass cannot be disabled.', 'booking-package'), 400, 'active');
						}
					}
					if (array_key_exists('required', $field)) {
						$reqBool = self::parseStrictBoolValue($field['required'], true, false);
						if ($reqBool !== true) {
							return $this->makeError('PROTECTED_SYSTEM_FIELD', __('System fields user_login, user_email, and user_pass cannot be made optional.', 'booking-package'), 400, 'required');
						}
					}
					if (array_key_exists('type', $field) && $field['type'] !== $sysSpec['type']) {
						return $this->makeError('PROTECTED_SYSTEM_FIELD', __('System fields user_login, user_email, and user_pass cannot change type.', 'booking-package'), 400, 'type');
					}
					if (array_key_exists('name', $field)) {
						if (!is_string($field['name']) || sanitize_text_field($field['name']) !== $sysSpec['name']) {
							return $this->makeError('PROTECTED_SYSTEM_FIELD', __('System fields user_login, user_email, and user_pass cannot be renamed.', 'booking-package'), 400, 'name');
						}
					}
					if ($mode === 'append') {
						return $this->makeError('DUPLICATE_FIELD_ID', __('System fields already exist. Use mode "update" to modify url, placeholder, or description.', 'booking-package'), 400, 'id');
					}
					$cur = isset($existingById[$idLower]) ? $existingById[$idLower] : array();
					list($hasUrl, $rawUrl) = self::pickKey($field, array('url', 'uri'));
					if ($hasUrl && !is_string($rawUrl)) {
						return $invalid;
					}
					if (array_key_exists('placeholder', $field) && !is_string($field['placeholder'])) {
						return $invalid;
					}
					if (array_key_exists('description', $field) && !is_string($field['description'])) {
						return $invalid;
					}
					if (array_key_exists('options', $field) && (!is_array($field['options']) || count($field['options']) > 0)) {
						return $invalid;
					}
					$parsedItems[$idLower] = array(
						'id'          => $idLower,
						'active'      => 'true',
						'name'        => $sysSpec['name'],
						'value'       => '',
						'isName'      => 'true',
						'options'     => array(),
						'description' => array_key_exists('description', $field) ? sanitize_textarea_field($field['description']) : (string) ($cur['description'] ?? ''),
						'placeholder' => array_key_exists('placeholder', $field) ? sanitize_text_field($field['placeholder']) : (string) ($cur['placeholder'] ?? ''),
						'uri'         => $hasUrl ? self::sanitizeFieldUrl($rawUrl) : (string) ($cur['uri'] ?? ''),
						'required'    => 'true',
						'type'        => $sysSpec['type'],
					);
					continue;
				}

				$cur = isset($existingById[$idLower]) ? $existingById[$idLower] : null;
				if ($mode === 'append' && $cur !== null) {
					return $this->makeError('DUPLICATE_FIELD_ID', __('Use a unique field ID when appending.', 'booking-package'), 400, 'id');
				}
				if ($mode === 'update' && $cur === null) {
					return $this->makeError('FIELD_NOT_FOUND', __('Field ID was not found for update.', 'booking-package'), 404, 'id');
				}
				$isUpdateItem = ($mode === 'update' && $cur !== null);

				if (!$isUpdateItem || array_key_exists('name', $field)) {
					if (!is_string($field['name'] ?? null) || sanitize_text_field((string) $field['name']) === '') {
						return $invalid;
					}
					$name = sanitize_text_field((string) $field['name']);
				} else {
					$name = (string) ($cur['name'] ?? '');
				}

				if (!$isUpdateItem || array_key_exists('type', $field)) {
					$type = $field['type'] ?? '';
					if (!is_string($type) || !in_array($type, array('TEXT', 'SELECT', 'CHECK', 'RADIO', 'TEXTAREA'), true)) {
						return $invalid;
					}
				} else {
					$type = (string) ($cur['type'] ?? 'TEXT');
				}

				if (array_key_exists('active', $field)) {
					$actBool = self::parseStrictBoolValue($field['active'], true, false);
					if ($actBool === null) {
						return $invalid;
					}
					$activeStr = $actBool ? 'true' : 'false';
				} else {
					$activeStr = $isUpdateItem ? ($this->toBool($cur['active'] ?? false) ? 'true' : 'false') : 'true';
				}

				if (array_key_exists('required', $field)) {
					$reqBool = self::parseStrictBoolValue($field['required'], true, false);
					if ($reqBool === null) {
						return $invalid;
					}
					$requiredStr = $reqBool ? 'true' : 'false';
				} else {
					$requiredStr = $isUpdateItem ? ($this->toBool($cur['required'] ?? false) ? 'true' : 'false') : 'false';
				}

				if (array_key_exists('options', $field)) {
					$rawOpts = $field['options'];
					if (!is_array($rawOpts) || array_values($rawOpts) !== $rawOpts) {
						return $invalid;
					}
					$options = array();
					foreach ($rawOpts as $opt) {
						if (!is_string($opt) || sanitize_text_field($opt) === '') {
							return $invalid;
						}
						$options[] = sanitize_text_field($opt);
					}
				} else {
					$options = ($isUpdateItem && isset($cur['options']) && is_array($cur['options'])) ? $cur['options'] : array();
				}
				if (in_array($type, array('SELECT', 'CHECK', 'RADIO'), true) && count($options) === 0) {
					return $invalid;
				}

				list($hasUrl, $rawUrl) = self::pickKey($field, array('url', 'uri'));
				if ($hasUrl && !is_string($rawUrl)) {
					return $invalid;
				}
				if (array_key_exists('placeholder', $field) && !is_string($field['placeholder'])) {
					return $invalid;
				}
				if (array_key_exists('description', $field) && !is_string($field['description'])) {
					return $invalid;
				}

				$parsedItems[$idLower] = array(
					'id'          => $isUpdateItem ? (string) $cur['id'] : $id,
					'active'      => $activeStr,
					'name'        => $name,
					'value'       => ($isUpdateItem && isset($cur['value'])) ? (string) $cur['value'] : '',
					'isName'      => ($isUpdateItem && isset($cur['isName'])) ? (string) $cur['isName'] : 'false',
					'options'     => $options,
					'description' => array_key_exists('description', $field) ? sanitize_textarea_field($field['description']) : ($isUpdateItem ? (string) ($cur['description'] ?? '') : ''),
					'placeholder' => array_key_exists('placeholder', $field) ? sanitize_text_field($field['placeholder']) : ($isUpdateItem ? (string) ($cur['placeholder'] ?? '') : ''),
					'uri'         => $hasUrl ? self::sanitizeFieldUrl($rawUrl) : ($isUpdateItem ? (string) ($cur['uri'] ?? '') : ''),
					'required'    => $requiredStr,
					'type'        => $type,
				);
			}

			$finalMap = array();
			if ($mode === 'append') {
				foreach ((array) $existingList as $ef) {
					if (is_array($ef) && !empty($ef['id'])) {
						$finalMap[(string) $ef['id']] = $ef;
					}
				}
				foreach ($parsedItems as $newItem) {
					$finalMap[(string) $newItem['id']] = $newItem;
				}
			} elseif ($mode === 'update') {
				foreach ((array) $existingList as $ef) {
					if (!is_array($ef) || empty($ef['id'])) {
						continue;
					}
					$efIdLower = strtolower((string) $ef['id']);
					if (isset($parsedItems[$efIdLower])) {
						$finalMap[(string) $ef['id']] = $parsedItems[$efIdLower];
					} else {
						$finalMap[(string) $ef['id']] = $ef;
					}
				}
			} else {
				// replace_custom: keep protected system fields first, then new custom fields.
				foreach (array('user_login', 'user_email', 'user_pass') as $sysId) {
					if (isset($parsedItems[$sysId])) {
						$finalMap[$sysId] = $parsedItems[$sysId];
					} elseif (isset($existingById[$sysId])) {
						$finalMap[$sysId] = $existingById[$sysId];
					}
				}
				foreach ($parsedItems as $idLower => $newItem) {
					if (!array_key_exists($idLower, $systemSpecs)) {
						$finalMap[(string) $newItem['id']] = $newItem;
					}
				}
			}

			update_option('_' . $this->prefix . 'getUserInputFields', wp_json_encode($finalMap));
			return count($parsedItems);
		}, $channel);
	}

	/**
	 * Bulk update Users > Notifications email templates.
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function bulkUpdateUserNotifications($input, $channel = 'admin_dashboard') {
		return $this->editUserSettings($input, function () use ($input) {
			if (!$this->isNotificationsForUserEnabled()) {
				return $this->makeError('FEATURE_DISABLED', __('User notifications are disabled.', 'booking-package'), 403);
			}
			$invalid = $this->makeError('INVALID_NOTIFICATION', __('Check user notification mailId, format, flags, and message fields.', 'booking-package'));
			if (!$this->validList($input['notifications'] ?? null)) {
				return $invalid;
			}
			$emailData = $this->setting->getEmailForUser();
			$existingMap = (is_array($emailData) && isset($emailData['emailMessageList']) && is_array($emailData['emailMessageList']))
				? $emailData['emailMessageList']
				: array();
			$validMailIds = booking_package_AiAgentSchemas::USER_MAIL_IDS;
			$optionPrefix = '_' . $this->prefix;

			$updates = array();
			foreach ($input['notifications'] as $item) {
				if (!is_array($item)) {
					return $invalid;
				}
				if (array_key_exists('enableSMS', $item) || array_key_exists('enableSms', $item)) {
					return $this->makeError('UNSUPPORTED_FIELD', __('SMS is not supported for user notifications.', 'booking-package'), 400, 'enableSMS');
				}
				$rawId = isset($item['mailId']) && is_string($item['mailId']) ? trim($item['mailId']) : '';
				if (strpos($rawId, $optionPrefix) === 0) {
					$rawId = substr($rawId, strlen($optionPrefix));
				}
				if (!in_array($rawId, $validMailIds, true)) {
					return $invalid;
				}
				$optKey = $optionPrefix . $rawId;
				if (isset($updates[$optKey])) {
					$existing = $updates[$optKey];
				} else {
					$rawOption = get_option($optKey, null);
					$decodedOption = is_string($rawOption) ? json_decode($rawOption, true) : null;
					if (is_array($decodedOption)) {
						$existing = $decodedOption;
					} else {
						$existing = isset($existingMap[$optKey]) && is_array($existingMap[$optKey]) ? $existingMap[$optKey] : array();
						if (isset($existing['content']) && is_string($existing['content'])) {
							$existing['content'] = self::sanitizeNotificationBody($existing['content']);
						}
						if (isset($existing['contentForAdmin']) && is_string($existing['contentForAdmin'])) {
							$existing['contentForAdmin'] = self::sanitizeNotificationBody($existing['contentForAdmin']);
						}
					}
				}

				$common = $this->normalizeCommonNotificationFields($item, $existing, $invalid, true);
				if (is_wp_error($common)) {
					return $common;
				}

				$updated = $existing;
				$updated['enable'] = $common['enable'];
				$updated['enableSMS'] = 0;
				$updated['notifyAdministrator'] = $common['notifyAdministrator'];
				$updated['format'] = $common['format'];
				$updated['subject'] = $common['subject'];
				$updated['content'] = $common['content'];
				$updated['subjectForAdmin'] = $common['subjectForAdmin'];
				$updated['contentForAdmin'] = $common['contentForAdmin'];
				$updates[$optKey] = $updated;
				
			}

			foreach ($updates as $optKey => $updatedObj) {
				update_option($optKey, wp_json_encode($updatedObj));
			}
			return count($input['notifications']);
		}, $channel);
	}

	/**
	 * Update Users > Settings boolean flags (Paid plan only).
	 *
	 * @param array<string, mixed> $input Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function updateUserSettingsAi($input, $channel = 'admin_dashboard') {
		if ($this->setting->verifyPermissionRules('updateMemberSetting') !== true) {
			return $this->makeError('INSUFFICIENT_PERMISSION', 'User account settings permission is required.', 403);
		}
		return $this->editUserSettings($input, function ($paid) use ($input) {
			if (!$paid) {
				return $this->makeError('PAID_PLAN_REQUIRED', __('User settings require a paid plan subscription.', 'booking-package'), 403);
			}
			$invalid = $this->makeError('INVALID_USER_SETTINGS', __('Provide valid boolean flags for user settings.', 'booking-package'));
			$canonicalMap = booking_package_AiAgentSchemas::getUserSettingOptionMap();
			$aliasToCanonical = booking_package_AiAgentSchemas::userSettingAliases();

			$source = $input;
			if (isset($input['settings']) && is_array($input['settings'])) {
				$source = $input['settings'];
			}
			$ignoreKeys = array('humanConfirmed', 'calendarKey', 'settings');
			$parsedUpdates = array();
			foreach ($source as $rawKey => $rawVal) {
				if (in_array($rawKey, $ignoreKeys, true)) {
					continue;
				}
				if (!isset($aliasToCanonical[$rawKey])) {
					return $this->makeError('UNSUPPORTED_FIELD', 'Unsupported user setting key: ' . sanitize_text_field((string) $rawKey), 400, (string) $rawKey);
				}
				$canonKey = $aliasToCanonical[$rawKey];
				$boolVal = self::parseStrictBoolValue($rawVal, false, ($rawKey !== $canonKey));
				if ($boolVal === null) {
					return $invalid;
				}
				$parsedUpdates[$canonKey] = $boolVal;
			}
			if (empty($parsedUpdates)) {
				return $invalid;
			}

			$this->setting->getMemberSetting(true);
			$oldToolbar = intval(get_option($this->prefix . 'user_toolbar', 0));
			foreach ($parsedUpdates as $canonKey => $boolVal) {
				$legacyKey = $canonicalMap[$canonKey];
				update_option($this->prefix . $legacyKey, $boolVal ? '1' : '0');
			}
			if (array_key_exists('showUserToolbar', $parsedUpdates)) {
				$newToolbar = $parsedUpdates['showUserToolbar'] ? 1 : 0;
				if ($newToolbar !== $oldToolbar) {
					global $wpdb;
					$boolMeta = ($newToolbar === 1) ? 'true' : 'false';
					$tableName = $wpdb->prefix . 'booking_package_users';
					$rows = $wpdb->get_results("SELECT `key` FROM `{$tableName}`;", ARRAY_A);
					foreach ((array) $rows as $row) {
						if (is_array($row) && isset($row['key'])) {
							update_user_meta(intval($row['key']), 'show_admin_bar_front', $boolMeta);
						}
					}
				}
			}

			return count($parsedUpdates);
		}, $channel);
	}
}
