<?php
if (!defined('ABSPATH')) {
	exit;
}

class booking_package_setup_wizard {

	private $plugin = null;

	private $setting = null;

	private $prefix = 'booking_package_';

	private $plugin_name = 'booking-package';

	private $action_control = 'package_app_action';

	private $currencies = array();

	private $userRoleName = 'booking_package_member';

	private $testMode = 0;

	private $page_slug = 'booking-package_setup_wizard';

	private $countriesDataCache = null;

	private $wizard_modes = array(
		'setupWizardGetInitialData',
		'setupWizardSaveStep1',
		'setupWizardSaveStep2',
		'setupWizardSaveStep3',
		'setupWizardSaveStep4',
		'setupWizardSaveStep5Services',
		'setupWizardSaveStep6Guests',
		'setupWizardCreatePage',
		'setupWizardComplete',
		'setupWizardSkip',
		'setupWizardSelfCheck',
	);

	public function __construct($plugin, $setting, $prefix, $plugin_name, $action_control, $currencies, $userRoleName, $testMode = 0) {

		$this->plugin = $plugin;
		$this->setting = $setting;
		$this->prefix = $prefix;
		$this->plugin_name = $plugin_name;
		$this->action_control = $action_control;
		$this->currencies = $currencies;
		$this->userRoleName = $userRoleName;
		$this->testMode = intval($testMode);

	}

	public function registerHooks() {

		add_action('admin_menu', array($this, 'registerMenu'), 20);
		add_action('admin_head', array($this, 'hideMenuIfNeeded'));
		add_action('admin_init', array($this, 'maybeAutoRedirect'));

	}

	public function getPageSlug() {

		return $this->page_slug;

	}

	public function isWizardMode($mode) {

		return in_array($mode, $this->wizard_modes, true);

	}

	public function currentUserCanManage() {

		if (current_user_can('manage_options')) {

			return true;

		}

		$manager = $this->prefix . 'manager';
		if (!is_null(get_role($manager)) && current_user_can($manager)) {

			return true;

		}

		return false;

	}

	public function getManagerCapability() {

		if (current_user_can('manage_options')) {

			return 'manage_options';

		}

		$manager = $this->prefix . 'manager';
		if (!is_null(get_role($manager)) && current_user_can($manager)) {

			return $manager;

		}

		return 'manage_options';

	}

	public function registerMenu() {

		$hideMenu = ($this->testMode !== 1 && $this->getCalendarAccountCount() > 0);
		$currentPage = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
		if ($hideMenu && $currentPage !== $this->page_slug) {

			return;

		}

		$cap = $this->getManagerCapability();
		add_submenu_page(
			$this->plugin_name . '/index.php',
			__('Setup Wizard', 'booking-package'),
			__('Setup Wizard', 'booking-package'),
			$cap,
			$this->page_slug,
			array($this, 'renderPage')
		);

	}

	public function hideMenuIfNeeded() {

		if ($this->testMode !== 1 && $this->getCalendarAccountCount() > 0) {

			remove_submenu_page($this->plugin_name . '/index.php', $this->page_slug);

		}

	}

	public function getCalendarAccountCount() {

		global $wpdb;
		$table_name = $wpdb->prefix . 'booking_package_calendar_accounts';
		$exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
		if ($exists !== $table_name) {

			return 0;

		}

		$count = $wpdb->get_var("SELECT COUNT(`key`) FROM `{$table_name}`");
		return intval($count);

	}

	public function shouldAutoLaunch() {

		if (!$this->currentUserCanManage()) {

			return false;

		}

		$completed = get_option($this->prefix . 'setup_wizard_completed', '0');
		$skipped = get_option($this->prefix . 'setup_wizard_skipped', '0');

		if ($this->testMode === 1) {

			return ($completed !== '1' && $skipped !== '1');

		}

		if ($this->getCalendarAccountCount() > 0) {

			return false;

		}

		if ($completed === '1' || $skipped === '1') {

			return false;

		}

		return true;

	}

	public function maybeAutoRedirect() {

		if (wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {

			return;

		}

		if (!is_admin()) {

			return;

		}

		$currentPage = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
		if ($currentPage === '' || $currentPage === $this->page_slug) {

			return;

		}

		$bookingPages = array(
			$this->plugin_name . '/index.php',
			$this->plugin_name . '_schedule_page',
			$this->plugin_name . '_setting_page',
			$this->plugin_name . '_members_page',
		);

		if (!in_array($currentPage, $bookingPages, true)) {

			return;

		}

		if ($this->shouldAutoLaunch()) {

			$url = admin_url('admin.php?page=' . $this->page_slug);
			wp_safe_redirect($url);
			exit;

		}

	}

	public function renderRelaunchBanner() {

		if (!$this->currentUserCanManage()) {

			return;

		}
		
		if ($this->testMode !== 1 && $this->getCalendarAccountCount() > 0) {

			return;

		}

		$wizardUrl = admin_url('admin.php?page=' . $this->page_slug . '&relaunch=1');
		?>
		<div class="notice notice-info bp-wizard-relaunch-banner" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 14px;margin:12px 0;">
			<div>
				<strong><?php echo esc_html__('Initial Setup Wizard', 'booking-package'); ?></strong>
				<span style="margin-left:8px;"><?php echo esc_html__('Create a new booking calendar, schedule, and booking page step by step.', 'booking-package'); ?></span>
			</div>
			<a href="<?php echo esc_url($wizardUrl); ?>" class="button button-secondary"><?php echo esc_html__('Launch Setup Wizard', 'booking-package'); ?></a>
		</div>
		<?php

	}

	public function detectDefaultCurrencyAndCountry() {

		$locale = get_locale();
		$currency = get_option($this->prefix . 'currency', false);
		$country = get_option($this->prefix . 'country', false);

		$localeMap = array(
			'ja'    => array('currency' => 'jpy', 'country' => 'JP'),
			'ja_JP' => array('currency' => 'jpy', 'country' => 'JP'),
			'en_US' => array('currency' => 'usd', 'country' => 'US'),
			'en'    => array('currency' => 'usd', 'country' => 'US'),
			'en_GB' => array('currency' => 'gbp', 'country' => 'GB'),
			'en_AU' => array('currency' => 'aud', 'country' => 'AU'),
			'en_CA' => array('currency' => 'cad', 'country' => 'CA'),
			'fr_CA' => array('currency' => 'cad', 'country' => 'CA'),
			'en_NZ' => array('currency' => 'nzd', 'country' => 'NZ'),
			'de_DE' => array('currency' => 'eur', 'country' => 'DE'),
			'fr_FR' => array('currency' => 'eur', 'country' => 'FR'),
			'es_ES' => array('currency' => 'eur', 'country' => 'ES'),
			'it_IT' => array('currency' => 'eur', 'country' => 'IT'),
			'nl_NL' => array('currency' => 'eur', 'country' => 'NL'),
			'pt_PT' => array('currency' => 'eur', 'country' => 'PT'),
			'pt_BR' => array('currency' => 'brl', 'country' => 'BR'),
			'ko_KR' => array('currency' => 'krw', 'country' => 'KR'),
			'zh_CN' => array('currency' => 'cny', 'country' => 'CN'),
			'zh_TW' => array('currency' => 'twd', 'country' => 'TW'),
			'th'    => array('currency' => 'thb', 'country' => 'TH'),
			'sv_SE' => array('currency' => 'sek', 'country' => 'SE'),
			'da_DK' => array('currency' => 'dkk', 'country' => 'DK'),
			'de_CH' => array('currency' => 'chf', 'country' => 'CH'),
			'cs_CZ' => array('currency' => 'czk', 'country' => 'CZ'),
			'ru_RU' => array('currency' => 'rub', 'country' => 'RU'),
			'tr_TR' => array('currency' => 'try', 'country' => 'TR'),
			'hi_IN' => array('currency' => 'inr', 'country' => 'IN'),
			'id_ID' => array('currency' => 'idr', 'country' => 'ID'),
		);

		$detectedCurrency = 'usd';
		$detectedCountry = 'US';
		if (isset($localeMap[$locale])) {

			$detectedCurrency = $localeMap[$locale]['currency'];
			$detectedCountry = $localeMap[$locale]['country'];

		} elseif (strlen($locale) >= 5 && strpos($locale, '_') !== false) {

			$parts = explode('_', $locale);
			$cc = strtoupper(end($parts));
			$detectedCountry = $cc;
			if (in_array($cc, array('DE', 'FR', 'ES', 'IT', 'NL', 'BE', 'AT', 'IE', 'FI', 'PT', 'GR'), true)) {

				$detectedCurrency = 'eur';

			} elseif ($cc === 'JP') {

				$detectedCurrency = 'jpy';

			} elseif ($cc === 'GB') {

				$detectedCurrency = 'gbp';

			}

		}

		return array(
			'currency' => ($currency !== false && $currency !== '') ? strtolower((string) $currency) : $detectedCurrency,
			'country'  => ($country !== false && $country !== '') ? strtoupper((string) $country) : $detectedCountry,
		);

	}

	private function detectDefaultDateTimeSettings($dateFormatOptions = array()) {

		$locale = get_locale();
		$defaultDateFormat = '0';
		if (strpos($locale, 'ja') === 0) {

			$defaultDateFormat = '15';

		} elseif ($locale === 'en_US' || $locale === 'en') {

			$defaultDateFormat = '0';

		} elseif (in_array($locale, array('zh_CN', 'zh_TW', 'ko_KR'), true)) {

			$defaultDateFormat = '6';

		} elseif (in_array($locale, array(
			'en_GB', 'en_AU', 'en_NZ', 'en_IE',
			'de_DE', 'de_AT', 'de_CH', 'fr_FR', 'fr_BE', 'fr_CH',
			'es_ES', 'it_IT', 'nl_NL', 'nl_BE', 'pt_PT', 'pt_BR',
			'sv_SE', 'da_DK', 'cs_CZ', 'ru_RU', 'tr_TR', 'pl_PL',
			'fi', 'el', 'ro_RO', 'hi_IN', 'id_ID', 'th',
		), true)) {

			$defaultDateFormat = '3';

		} elseif (strlen($locale) >= 5 && strpos($locale, '_') !== false) {

			$parts = explode('_', $locale);
			$cc = strtoupper(end($parts));
			if (in_array($cc, array(
				'GB', 'AU', 'NZ', 'DE', 'FR', 'ES', 'IT', 'NL', 'BE', 'AT',
				'IE', 'FI', 'PT', 'GR', 'CH', 'SE', 'DK', 'NO', 'PL', 'CZ',
				'RU', 'TR', 'BR', 'IN', 'ID', 'TH',
			), true)) {

				$defaultDateFormat = '3';

			}

		}

		if (is_array($dateFormatOptions) && count($dateFormatOptions) > 0) {

			$allowedDateFormats = array_map('strval', array_keys($dateFormatOptions));
			if (!in_array($defaultDateFormat, $allowedDateFormats, true)) {

				$defaultDateFormat = $allowedDateFormats[0];

			}

		}

		$defaultPositionTimeDate = ($locale === 'en_US' || $locale === 'en_GB') ? 'timeDate' : 'dateTime';
		$defaultPositionOfWeek = (strpos($locale, 'ja') === 0) ? 'after' : 'before';

		return array(
			'dateFormat'       => $defaultDateFormat,
			'positionTimeDate' => $defaultPositionTimeDate,
			'positionOfWeek'   => $defaultPositionOfWeek,
		);

	}

	private function resolveCountryForCurrency($currency, $detectedCountry) {

		$currencyKey = strtolower(trim((string) $currency));
		$countryCode = strtoupper(trim((string) $detectedCountry));

		$euroCountries = array(
			'AT', 'BE', 'CY', 'DE', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR',
			'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PT', 'SI', 'SK',
		);
		if ($currencyKey === 'eur') {

			return in_array($countryCode, $euroCountries, true) ? $countryCode : 'DE';

		}

		$currencyCountryMap = array(
			'jpy' => 'JP',
			'usd' => 'US',
			'gbp' => 'GB',
			'aud' => 'AU',
			'cad' => 'CA',
			'nzd' => 'NZ',
			'krw' => 'KR',
			'cny' => 'CN',
			'twd' => 'TW',
			'thb' => 'TH',
			'brl' => 'BR',
			'chf' => 'CH',
			'sek' => 'SE',
			'dkk' => 'DK',
			'czk' => 'CZ',
			'rub' => 'RU',
			'try' => 'TR',
			'inr' => 'IN',
			'idr' => 'ID',
			'sgd' => 'SG',
			'hkd' => 'HK',
			'mxn' => 'MX',
			'ars' => 'AR',
			'zar' => 'ZA',
			'ron' => 'RO',
			'pln' => 'PL',
			'nok' => 'NO',
			'huf' => 'HU',
			'php' => 'PH',
			'myr' => 'MY',
			'vnd' => 'VN',
			'aed' => 'AE',
			'gtq' => 'GT',
		);

		if (isset($currencyCountryMap[$currencyKey])) {

			return $currencyCountryMap[$currencyKey];

		}

		return ($countryCode !== '') ? $countryCode : 'US';

	}

	private function getCountriesData() {

		if (is_array($this->countriesDataCache)) {

			return $this->countriesDataCache;

		}

		$path = dirname(__FILE__) . '/Countries_with_Regional_Codes.json';
		if (!file_exists($path)) {

			$this->countriesDataCache = array();
			return $this->countriesDataCache;

		}

		$raw = file_get_contents($path);
		if ($raw === false || $raw === '') {

			$this->countriesDataCache = array();
			return $this->countriesDataCache;

		}

		$decoded = json_decode($raw, true);
		$this->countriesDataCache = is_array($decoded) ? $decoded : array();
		return $this->countriesDataCache;

	}

	private function getCountriesByAlpha2($countriesData = null) {

		if (!is_array($countriesData)) {

			$countriesData = $this->getCountriesData();

		}

		$byAlpha2 = array();
		foreach ($countriesData as $countryKey => $entry) {

			if (!is_array($entry) || empty($entry['alpha-2'])) {

				continue;

			}

			$alpha2 = strtoupper(trim((string) $entry['alpha-2']));
			if (strlen($alpha2) !== 2) {

				continue;

			}

			$entry['key'] = (string) $countryKey;
			$entry['alpha-2'] = $alpha2;
			$byAlpha2[$alpha2] = $entry;

		}

		return $byAlpha2;

	}

	public function getAvailableCurrencyOptions($generalList = null) {

		if (!is_array($generalList)) {

			$generalList = $this->setting->getList();

		}

		$currencyOptions = array();
		if (isset($generalList['General'][$this->prefix . 'currency']['valueList']) && is_array($generalList['General'][$this->prefix . 'currency']['valueList'])) {

			foreach ($generalList['General'][$this->prefix . 'currency']['valueList'] as $code => $label) {

				$currencyKey = strtolower(trim((string) $code));
				if ($currencyKey !== '') {

					$currencyOptions[$currencyKey] = (string) $label;

				}

			}

		}

		if (count($currencyOptions) === 0) {

			$currencyOptions['usd'] = 'USD - United States of America';

		}

		ksort($currencyOptions);
		return $currencyOptions;

	}

	private function getEffectiveNotificationSettings($ignoreSaved = false) {

		$wpSiteName = (string) get_bloginfo('name');
		$wpAdminEmail = (string) get_bloginfo('admin_email');

		if ($ignoreSaved === true) {

			return array(
				'siteName'           => $wpSiteName,
				'emailFrom'          => $wpAdminEmail,
				'emailTo'            => $wpAdminEmail,
				'emailTitleFrom'     => $wpSiteName,
				'hasSavedSiteName'   => false,
				'hasSavedEmailFrom'  => false,
				'hasSavedEmailTo'    => false,
				'hasSavedEmailTitle' => false,
				'wpSiteName'         => $wpSiteName,
				'wpAdminEmail'       => $wpAdminEmail,
			);

		}

		$savedSiteName = get_option($this->prefix . 'site_name', false);
		$savedEmailFrom = get_option($this->prefix . 'email_from', false);
		$savedEmailTo = get_option($this->prefix . 'email_to', false);
		$savedEmailTitleFrom = get_option($this->prefix . 'email_title_from', false);

		$hasSavedSiteName = ($savedSiteName !== false && trim((string) $savedSiteName) !== '');
		$hasSavedEmailFrom = ($savedEmailFrom !== false && trim((string) $savedEmailFrom) !== '');
		$hasSavedEmailTo = ($savedEmailTo !== false && trim((string) $savedEmailTo) !== '');
		$hasSavedEmailTitle = ($savedEmailTitleFrom !== false && trim((string) $savedEmailTitleFrom) !== '');

		return array(
			'siteName'           => $hasSavedSiteName ? (string) $savedSiteName : $wpSiteName,
			'emailFrom'          => $hasSavedEmailFrom ? (string) $savedEmailFrom : $wpAdminEmail,
			'emailTo'            => $hasSavedEmailTo ? (string) $savedEmailTo : $wpAdminEmail,
			'emailTitleFrom'     => $hasSavedEmailTitle ? (string) $savedEmailTitleFrom : $wpSiteName,
			'hasSavedSiteName'   => $hasSavedSiteName,
			'hasSavedEmailFrom'  => $hasSavedEmailFrom,
			'hasSavedEmailTo'    => $hasSavedEmailTo,
			'hasSavedEmailTitle' => $hasSavedEmailTitle,
			'wpSiteName'         => $wpSiteName,
			'wpAdminEmail'       => $wpAdminEmail,
		);

	}

	private function extractCountryFromLocale($locale, $countriesByAlpha2) {

		$localeStr = trim((string) $locale);
		if ($localeStr === '') {

			return '';

		}

		$directMap = array(
			'ja' => 'JP',
			'en' => 'US',
			'th' => 'TH',
			'fi' => 'FI',
			'el' => 'GR',
			'vi' => 'VN',
			'ar' => 'SA',
			'he' => 'IL',
			'uk' => 'UA',
			'tr' => 'TR',
			'id' => 'ID',
			'ko' => 'KR',
			'zh' => 'CN',
			'de' => 'DE',
			'fr' => 'FR',
			'es' => 'ES',
			'it' => 'IT',
			'nl' => 'NL',
			'pt' => 'PT',
			'ru' => 'RU',
			'pl' => 'PL',
			'sv' => 'SE',
			'da' => 'DK',
			'nb' => 'NO',
			'nn' => 'NO',
			'cs' => 'CZ',
			'hu' => 'HU',
			'ro' => 'RO',
			'hi' => 'IN',
		);

		$parts = preg_split('/[_-]/', $localeStr);
		if (is_array($parts) && count($parts) >= 2) {

			$region = strtoupper(trim((string) $parts[1]));
			if (strlen($region) === 2 && isset($countriesByAlpha2[$region])) {

				return $region;

			}

		}

		$lang = strtolower(is_array($parts) && isset($parts[0]) ? (string) $parts[0] : $localeStr);
		if (isset($directMap[$lang]) && isset($countriesByAlpha2[$directMap[$lang]])) {

			return $directMap[$lang];

		}

		return '';

	}

	private function formatUtcOffset($offsetSeconds) {

		$sign = ($offsetSeconds < 0) ? '-' : '+';
		$abs = abs(intval($offsetSeconds));
		$hours = intval(floor($abs / 3600));
		$minutes = intval(floor(($abs % 3600) / 60));
		return sprintf('%s%02d:%02d', $sign, $hours, $minutes);

	}

	private function formatUtcLabel($offsetSeconds) {

		$sign = ($offsetSeconds < 0) ? '-' : '+';
		$abs = abs(intval($offsetSeconds));
		$hours = intval(floor($abs / 3600));
		$minutes = intval(floor(($abs % 3600) / 60));
		if ($minutes === 0) {

			return 'UTC' . $sign . $hours;

		}

		return sprintf('UTC%s%d:%02d', $sign, $hours, $minutes);

	}

	private function prioritizeCountryTimezones($timezones, $alpha2) {

		if (!is_array($timezones) || count($timezones) <= 1) {

			return is_array($timezones) ? array_values($timezones) : array();

		}

		$preferredByCountry = array(
			'US' => array('America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles', 'America/Anchorage', 'Pacific/Honolulu'),
			'CA' => array('America/Toronto', 'America/Vancouver', 'America/Edmonton', 'America/Winnipeg', 'America/Halifax', 'America/St_Johns'),
			'AU' => array('Australia/Sydney', 'Australia/Melbourne', 'Australia/Brisbane', 'Australia/Adelaide', 'Australia/Perth'),
			'BR' => array('America/Sao_Paulo', 'America/Manaus', 'America/Recife'),
			'CN' => array('Asia/Shanghai', 'Asia/Urumqi'),
			'RU' => array('Europe/Moscow', 'Asia/Yekaterinburg', 'Asia/Novosibirsk', 'Asia/Vladivostok'),
			'ID' => array('Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'),
			'MX' => array('America/Mexico_City', 'America/Cancun', 'America/Tijuana'),
			'ES' => array('Europe/Madrid', 'Atlantic/Canary'),
			'PT' => array('Europe/Lisbon', 'Atlantic/Azores'),
			'NZ' => array('Pacific/Auckland', 'Pacific/Chatham'),
			'KZ' => array('Asia/Almaty'),
		);

		$ordered = array();
		if (isset($preferredByCountry[$alpha2])) {

			foreach ($preferredByCountry[$alpha2] as $prefTz) {

				if (in_array($prefTz, $timezones, true) && !in_array($prefTz, $ordered, true)) {

					$ordered[] = $prefTz;

				}

			}

		}

		foreach ($timezones as $tz) {

			if (!in_array($tz, $ordered, true)) {

				$ordered[] = $tz;

			}

		}

		return $ordered;

	}

	private function getRecommendedCurrenciesForCountry($alpha2, $countriesByAlpha2, $currencyOptions) {

		$candidates = array();
		$cc = strtoupper(trim((string) $alpha2));

		if ($cc !== '' && isset($countriesByAlpha2[$cc])) {

			$entry = $countriesByAlpha2[$cc];
			if (!empty($entry['currency'])) {

				$code = strtolower(trim((string) $entry['currency']));
				if ($code !== '' && !in_array($code, $candidates, true)) {

					$candidates[] = $code;

				}

			}
			if (isset($entry['currencies']) && is_array($entry['currencies'])) {

				foreach ($entry['currencies'] as $cur) {

					$code = strtolower(trim((string) $cur));
					if ($code !== '' && !in_array($code, $candidates, true)) {

						$candidates[] = $code;

					}

				}

			}

		}

		$filtered = array();
		foreach ($candidates as $code) {

			if (isset($currencyOptions[$code])) {

				$filtered[] = $code;

			}

		}

		if (count($filtered) === 0) {

			if (isset($currencyOptions['usd'])) {

				$filtered[] = 'usd';

			} else {

				$allKeys = array_keys($currencyOptions);
				if (count($allKeys) > 0) {

					$filtered[] = (string) $allKeys[0];

				}

			}

		}

		return $filtered;

	}

	private function detectCountryAndTimezoneRecommendations($countriesByAlpha2, $allTimezones, $calendarCount, $ignoreSaved = false) {

		$locale = get_locale();
		$localeCountry = $this->extractCountryFromLocale($locale, $countriesByAlpha2);
		$wpTimezoneString = trim((string) get_option('timezone_string', ''));
		$wpGmtOffsetRaw = get_option('gmt_offset', 0);
		$wpGmtOffset = is_numeric($wpGmtOffsetRaw) ? floatval($wpGmtOffsetRaw) : 0.0;

		$genericUtcIdentifiers = array(
			'UTC',
			'ETC/UTC',
			'ETC/GMT',
			'ETC/GMT+0',
			'ETC/GMT-0',
			'ETC/GMT0',
			'GMT',
			'GMT+0',
			'GMT-0',
			'GMT0',
		);
		$isGenericUtc = ($wpTimezoneString !== '' && in_array(strtoupper($wpTimezoneString), $genericUtcIdentifiers, true));

		$countryGroupMode = 'recommended';
		$countryGroupLabel = __('Recommended', 'booking-package');
		$recommendedCountries = array();
		$offsetTimezones = array();
		$localeCountryTzs = array();
		$isUtcOnly = false;
		$inferredCountry = ($localeCountry !== '') ? $localeCountry : 'US';
		$inferredTimezone = 'UTC';

		if ($wpTimezoneString !== '' && !$isGenericUtc && in_array($wpTimezoneString, $allTimezones, true)) {

			$inferredTimezone = $wpTimezoneString;
			$tzCountry = '';
			try {

				$tzObj = new DateTimeZone($wpTimezoneString);
				$loc = $tzObj->getLocation();
				if (is_array($loc) && isset($loc['country_code'])) {

					$cc = strtoupper(trim((string) $loc['country_code']));
					if (strlen($cc) === 2 && $cc !== '??' && isset($countriesByAlpha2[$cc])) {

						$tzCountry = $cc;

					}

				}

			} catch (Exception $e) {

				$tzCountry = '';

			}

			if ($tzCountry !== '') {

				$inferredCountry = $tzCountry;
				$recommendedCountries[] = $tzCountry;
				if ($localeCountry !== '' && $localeCountry !== $tzCountry && isset($countriesByAlpha2[$localeCountry])) {

					$recommendedCountries[] = $localeCountry;

				}

			} elseif ($localeCountry !== '' && isset($countriesByAlpha2[$localeCountry])) {

				$inferredCountry = $localeCountry;
				$recommendedCountries[] = $localeCountry;

			} else {

				$inferredCountry = isset($countriesByAlpha2['US']) ? 'US' : (string) key($countriesByAlpha2);
				$recommendedCountries[] = $inferredCountry;

			}

		} else {

			$offsetSeconds = $isGenericUtc ? 0 : intval(round($wpGmtOffset * 3600));
			$isUtcOnly = ($isGenericUtc || ($wpTimezoneString === '' && $offsetSeconds === 0));
			$offsetFormatted = $this->formatUtcOffset($offsetSeconds);
			$utcLabel = $this->formatUtcLabel($offsetSeconds);

			$countryGroupMode = 'utc_offset';
			if ($isUtcOnly && $localeCountry !== '' && isset($countriesByAlpha2[$localeCountry])) {

				$countryGroupLabel = __('Suggested (Site Language & UTC+0)', 'booking-package');

			} else {

				$countryGroupLabel = sprintf(__('Suggested for %s', 'booking-package'), $utcLabel);

			}

			$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
			foreach ($allTimezones as $tzId) {

				try {

					$tzObj = new DateTimeZone($tzId);
					if ($tzObj->getOffset($now) === $offsetSeconds) {

						$offsetTimezones[] = $tzId;

					}

				} catch (Exception $e) {

					continue;

				}

			}

			$matchedCountries = array();
			foreach ($countriesByAlpha2 as $cc => $entry) {

				if (isset($entry['utcOffsets']) && is_array($entry['utcOffsets']) && in_array($offsetFormatted, $entry['utcOffsets'], true)) {

					$matchedCountries[] = $cc;

				}

			}

			if (count($matchedCountries) === 0 && count($offsetTimezones) > 0) {

				foreach ($offsetTimezones as $tzId) {

					try {

						$tzObj = new DateTimeZone($tzId);
						$loc = $tzObj->getLocation();
						if (is_array($loc) && isset($loc['country_code'])) {

							$cc = strtoupper(trim((string) $loc['country_code']));
							if (strlen($cc) === 2 && $cc !== '??' && isset($countriesByAlpha2[$cc]) && !in_array($cc, $matchedCountries, true)) {

								$matchedCountries[] = $cc;

							}

						}

					} catch (Exception $e) {

						continue;

					}

				}

			}

			$priorityCountries = array(
				'US', 'JP', 'GB', 'DE', 'FR', 'CA', 'AU', 'IN', 'CN', 'KR',
				'BR', 'ES', 'IT', 'NL', 'CH', 'SE', 'SG', 'NZ', 'MX', 'ZA',
				'AE', 'TH', 'ID', 'PH', 'VN', 'TW', 'HK', 'IE', 'PT', 'PL',
				'TR', 'RU',
			);

			$orderedMatches = array();
			if ($localeCountry !== '' && isset($countriesByAlpha2[$localeCountry])) {

				if ($isUtcOnly || in_array($localeCountry, $matchedCountries, true)) {

					$orderedMatches[] = $localeCountry;

				}

			}
			foreach ($priorityCountries as $prioCc) {

				if (in_array($prioCc, $matchedCountries, true) && !in_array($prioCc, $orderedMatches, true)) {

					$orderedMatches[] = $prioCc;

				}

			}
			foreach ($matchedCountries as $cc) {

				if (!in_array($cc, $orderedMatches, true)) {

					$orderedMatches[] = $cc;

				}

			}

			if (count($orderedMatches) > 0) {

				$recommendedCountries = $orderedMatches;
				$inferredCountry = $orderedMatches[0];

			} else {

				$fallbackCc = ($localeCountry !== '' && isset($countriesByAlpha2[$localeCountry])) ? $localeCountry : 'US';
				$recommendedCountries = array($fallbackCc);
				$inferredCountry = $fallbackCc;

			}

			if ($isUtcOnly && $localeCountry !== '' && isset($countriesByAlpha2[$localeCountry])) {

				$localeCountryTzs = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $localeCountry);
				$localeCountryTzs = $this->prioritizeCountryTimezones($localeCountryTzs, $localeCountry);

			}

			$countryTzs = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $inferredCountry);
			$countryTzs = $this->prioritizeCountryTimezones($countryTzs, $inferredCountry);

			$inferredTimezone = '';
			foreach ($countryTzs as $cTz) {

				if (in_array($cTz, $offsetTimezones, true)) {

					$inferredTimezone = $cTz;
					break;

				}

			}

			if ($inferredTimezone === '' && $isUtcOnly && count($localeCountryTzs) > 0) {

				foreach ($localeCountryTzs as $lTz) {

					if (in_array($lTz, $allTimezones, true)) {

						$inferredTimezone = $lTz;
						break;

					}

				}

			}

			if ($inferredTimezone === '' && count($countryTzs) > 0) {

				foreach ($countryTzs as $cTz) {

					try {

						$tzObj = new DateTimeZone($cTz);
						$transitions = $tzObj->getTransitions(strtotime('2026-01-01 00:00:00 UTC'), strtotime('2027-01-01 00:00:00 UTC'));
						if (is_array($transitions) && count($transitions) > 0) {

							$minOff = null;
							foreach ($transitions as $tr) {

								$trOff = intval($tr['offset']);
								if ($minOff === null || $trOff < $minOff) {

									$minOff = $trOff;

								}

							}
							if ($minOff === $offsetSeconds) {

								$inferredTimezone = $cTz;
								break;

							}

						}

					} catch (Exception $e) {

						continue;

					}

				}

			}

			if ($inferredTimezone === '' && count($offsetTimezones) > 0) {

				$inferredTimezone = ($offsetSeconds === 0 && in_array('UTC', $offsetTimezones, true)) ? 'UTC' : $offsetTimezones[0];

			}

			if ($inferredTimezone === '' && count($countryTzs) > 0) {

				$inferredTimezone = $countryTzs[0];

			}

			if ($inferredTimezone === '' || !in_array($inferredTimezone, $allTimezones, true)) {

				$inferredTimezone = 'UTC';

			}

		}

		if ($ignoreSaved === true) {

			$selectedCountry = $inferredCountry;
			$selectedTimezone = $inferredTimezone;

		} else {

			$savedCountryRaw = get_option($this->prefix . 'country', false);
			$savedCountry = ($savedCountryRaw !== false) ? strtoupper(trim((string) $savedCountryRaw)) : '';
			$selectedCountry = ($savedCountry !== '' && isset($countriesByAlpha2[$savedCountry])) ? $savedCountry : $inferredCountry;

			$savedTimezoneRaw = get_option($this->prefix . 'timezone', false);
			$savedTimezone = ($savedTimezoneRaw !== false) ? trim((string) $savedTimezoneRaw) : '';
			$isAutoFallbackUtc = (
				$savedTimezone === 'UTC'
				&& $calendarCount === 0
				&& $wpTimezoneString === ''
				&& abs($wpGmtOffset) > 0.0001
				&& get_option($this->prefix . 'setup_wizard_completed', '0') !== '1'
			);

			if ($savedTimezone !== '' && in_array($savedTimezone, $allTimezones, true) && !$isAutoFallbackUtc) {

				$selectedTimezone = $savedTimezone;

			} else {

				$selectedTimezone = $inferredTimezone;

			}

		}

		$recommendedTimezones = array();
		if ($selectedTimezone !== '' && in_array($selectedTimezone, $allTimezones, true)) {

			$recommendedTimezones[] = $selectedTimezone;

		}

		$selectedCountryTzs = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $selectedCountry);
		$selectedCountryTzs = $this->prioritizeCountryTimezones($selectedCountryTzs, $selectedCountry);

		if ($countryGroupMode === 'utc_offset') {

			if ($isUtcOnly) {

				foreach ($localeCountryTzs as $lTz) {

					if (in_array($lTz, $allTimezones, true) && !in_array($lTz, $recommendedTimezones, true)) {

						$recommendedTimezones[] = $lTz;

					}

				}

				if (in_array('UTC', $allTimezones, true) && !in_array('UTC', $recommendedTimezones, true)) {

					$recommendedTimezones[] = 'UTC';

				}

			}

			foreach ($selectedCountryTzs as $cTz) {

				if (in_array($cTz, $offsetTimezones, true) && !in_array($cTz, $recommendedTimezones, true)) {

					$recommendedTimezones[] = $cTz;

				}

			}

			foreach ($offsetTimezones as $oTz) {

				if (!in_array($oTz, $recommendedTimezones, true)) {

					$recommendedTimezones[] = $oTz;

				}

			}

		} else {

			foreach ($selectedCountryTzs as $cTz) {

				if (in_array($cTz, $allTimezones, true) && !in_array($cTz, $recommendedTimezones, true)) {

					$recommendedTimezones[] = $cTz;

				}

			}

		}

		if (count($recommendedTimezones) === 0) {

			$recommendedTimezones[] = 'UTC';

		}

		return array(
			'country'              => $selectedCountry,
			'inferredCountry'      => $inferredCountry,
			'recommendedCountries' => $recommendedCountries,
			'countryGroupMode'     => $countryGroupMode,
			'countryGroupLabel'    => $countryGroupLabel,
			'timezone'             => $selectedTimezone,
			'inferredTimezone'     => $inferredTimezone,
			'recommendedTimezones' => $recommendedTimezones,
		);

	}

	private function detectDateFormatFromWordPress($wpDateFormat, $dateFormatOptions, $localeFallback) {

		$allowedDateFormats = array_map('strval', array_keys((array) $dateFormatOptions));
		$raw = trim((string) $wpDateFormat);
		$candidate = '';

		if ($raw !== '') {

			// UTF-8 byte escapes for CJK year/month markers to avoid literal Japanese in PHP source
			if (strpos($raw, "\xe5\xb9\xb4") !== false && strpos($raw, "\xe6\x9c\x88") !== false) {

				$candidate = '15';

			} else {

				$cleaned = (string) preg_replace('/\\\\./', '', $raw);
				$posY = false;
				$posM = false;
				$posD = false;
				$isMonthName = false;
				$len = strlen($cleaned);

				for ($i = 0; $i < $len; $i++) {

					$ch = $cleaned[$i];
					if ($posY === false && ($ch === 'Y' || $ch === 'y' || $ch === 'o')) {

						$posY = $i;

					} elseif ($posM === false && ($ch === 'm' || $ch === 'n' || $ch === 'F' || $ch === 'M')) {

						$posM = $i;
						$isMonthName = ($ch === 'F' || $ch === 'M');

					} elseif ($posD === false && ($ch === 'd' || $ch === 'j')) {

						$posD = $i;

					}

				}

				if ($posY !== false && $posM !== false && $posD !== false) {

					$positions = array(
						'Y' => $posY,
						'M' => $posM,
						'D' => $posD,
					);
					asort($positions, SORT_NUMERIC);
					$order = implode('', array_keys($positions));

					if ($order === 'YMD') {

						if (strpos($cleaned, '-') !== false) {

							$candidate = '7';

						} else {

							$candidate = '6';

						}

					} elseif ($order === 'MDY') {

						if ($isMonthName) {

							$candidate = (strpos($cleaned, ',') !== false) ? '2' : '11';

						} else {

							$candidate = (strpos($cleaned, '-') !== false) ? '1' : '0';

						}

					} elseif ($order === 'DMY') {

						if ($isMonthName) {

							if (strpos($cleaned, ',') !== false) {

								$candidate = '5';

							} else {

								$betweenDM = substr($cleaned, $posD + 1, $posM - $posD - 1);
								$betweenMY = substr($cleaned, $posM + 1, $posY - $posM - 1);
								if (trim($betweenDM) === '.' && trim($betweenMY) === '.') {

									$candidate = '10';

								} else {

									$candidate = '12';

								}

							}

						} else {

							if (strpos($cleaned, '.') !== false) {

								$candidate = '8';

							} elseif (strpos($cleaned, '-') !== false) {

								$candidate = '4';

							} else {

								$candidate = '3';

							}

						}

					}

				}

			}

		}

		if ($candidate !== '' && in_array($candidate, $allowedDateFormats, true)) {

			return $candidate;

		}

		if (in_array((string) $localeFallback, $allowedDateFormats, true)) {

			return (string) $localeFallback;

		}

		return (count($allowedDateFormats) > 0) ? $allowedDateFormats[0] : '0';

	}

	private function detectClockFromWordPress($wpTimeFormat, $clockOptions) {

		$raw = trim((string) $wpTimeFormat);
		$candidate = '24hours';

		if ($raw !== '') {

			$cleaned = (string) preg_replace('/\\\\./', '', $raw);
			if (preg_match('/[HG]/', $cleaned)) {

				$candidate = '24hours';

			} elseif (preg_match('/[gh]/', $cleaned)) {

				if (strpos($cleaned, 'A') !== false) {

					$candidate = '12AMPM';

				} elseif (stripos($raw, 'a.m.') !== false || stripos($raw, 'p.m.') !== false) {

					$candidate = '12a.m.p.m';

				} else {

					$candidate = '12ampm';

				}

			}

		}

		if (isset($clockOptions[$candidate])) {

			return $candidate;

		}

		return isset($clockOptions['24hours']) ? '24hours' : (string) key($clockOptions);

	}

	private function getValidDraft() {

		$optionName = $this->prefix . 'setup_wizard_draft';
		$raw = get_option($optionName, false);
		if ($raw === false) {

			return null;

		}

		if (!is_array($raw)) {

			delete_option($optionName);
			return null;

		}

		$accountKey = isset($raw['accountKey']) ? intval($raw['accountKey']) : 0;
		if ($accountKey <= 0) {

			delete_option($optionName);
			return null;

		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'booking_package_calendar_accounts';
		$tableExists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
		if ($tableExists !== $table_name) {

			delete_option($optionName);
			return null;

		}

		$account = $wpdb->get_row(
			$wpdb->prepare("SELECT `key`, `name`, `type` FROM `{$table_name}` WHERE `key` = %d", $accountKey),
			ARRAY_A
		);
		if (!is_array($account)) {

			delete_option($optionName);
			return null;

		}

		$calendarType = (isset($account['type']) && ($account['type'] === 'day' || $account['type'] === 'hotel'))
			? $account['type']
			: ((isset($raw['calendarType']) && $raw['calendarType'] === 'hotel') ? 'hotel' : 'day');
		$calendarName = isset($account['name'])
			? (string) $account['name']
			: (isset($raw['calendarName']) ? (string) $raw['calendarName'] : '');

		$currentStep = isset($raw['currentStep']) ? intval($raw['currentStep']) : 3;
		if ($currentStep < 2 || $currentStep > 7) {

			$currentStep = 3;

		}
		if ($calendarType === 'hotel' && $currentStep === 5) {

			$currentStep = 6;

		} elseif ($calendarType === 'day' && $currentStep === 6) {

			$currentStep = 5;

		}

		$createdPageId = isset($raw['createdPageId']) ? intval($raw['createdPageId']) : 0;
		$previewUrl = '';
		$editUrl = '';
		$pageStatus = '';
		$pageTitle = '';

		if ($createdPageId > 0) {

			$postStatus = get_post_status($createdPageId);
			$postType = get_post_type($createdPageId);
			if ($postStatus !== false && $postStatus !== 'trash' && $postStatus !== 'auto-draft' && $postType === 'page') {

				$pageStatus = ($postStatus === 'publish') ? 'publish' : 'draft';
				$previewUrl = ($postStatus === 'publish') ? (string) get_permalink($createdPageId) : (string) get_preview_post_link($createdPageId);
				$editUrl = (string) get_edit_post_link($createdPageId, 'raw');
				$pageTitle = (string) get_the_title($createdPageId);

			} else {

				$createdPageId = 0;

			}

		}

		$activeCurrency = get_option($this->prefix . 'currency', 'usd');
		$draftServices = array();
		$draftGuests = array();

		if ($calendarType === 'day') {

			$draftServices = $this->getDraftServicesForAccount($accountKey, $activeCurrency);

		} elseif ($calendarType === 'hotel') {

			$hasExplicitGuestsSaved = array_key_exists('guestsSaved', $raw);
			$guestsSaved = $hasExplicitGuestsSaved ? !empty($raw['guestsSaved']) : null;

			if ($guestsSaved === true) {

				$draftGuests = $this->getDraftGuestsForAccount($accountKey, $activeCurrency);

			} elseif ($guestsSaved === null) {

				$rawGuests = $this->setting->getGuestsList($accountKey, false);
				if (!$this->isDefaultHotelGuests($rawGuests)) {

					$draftGuests = $this->formatDraftGuests($rawGuests, $activeCurrency);

				}

			}

		}

		$draft = array(
			'accountKey'    => $accountKey,
			'calendarType'  => $calendarType,
			'calendarName'  => $calendarName,
			'currentStep'   => $currentStep,
			'createdPageId' => $createdPageId,
			'services'      => $draftServices,
			'guests'        => $draftGuests,
		);

		if ($createdPageId > 0) {

			$draft['previewUrl'] = $previewUrl;
			$draft['editUrl'] = $editUrl;
			$draft['pageStatus'] = $pageStatus;
			$draft['pageTitle'] = $pageTitle;

		}

		return $draft;

	}

	private function getDraftServicesForAccount($accountKey, $currency = null) {

		$rows = $this->setting->getCourseList($accountKey);
		$services = array();
		foreach ((array) $rows as $row) {

			if (!is_array($row)) {

				continue;

			}

			$name = isset($row['name']) ? (string) $row['name'] : '';
			if ($name === '') {

				continue;

			}

			$minorCost = isset($row['cost_1']) ? intval($row['cost_1']) : 0;
			$duration = isset($row['time']) ? max(0, intval($row['time'])) : 0;

			$services[] = array(
				'name'  => $name,
				'price' => $this->convertMinorAmountToMajorString($minorCost, $currency),
				'time'  => (string) $duration,
			);

		}

		return $services;

	}

	private function getDraftGuestsForAccount($accountKey, $currency = null) {

		$rows = $this->setting->getGuestsList($accountKey, false);
		return $this->formatDraftGuests($rows, $currency);

	}

	private function formatDraftGuests($rows, $currency = null) {

		$guests = array();
		foreach ((array) $rows as $row) {

			if (!is_array($row)) {

				continue;

			}

			$name = isset($row['name']) ? (string) $row['name'] : '';
			if ($name === '') {

				continue;

			}

			$rawTarget = isset($row['target']) ? strtolower((string) $row['target']) : 'adult';
			$target = ($rawTarget === 'child' || $rawTarget === 'children') ? 'children' : 'adult';
			$required = (isset($row['required']) && intval($row['required']) === 1) ? 1 : 0;

			$options = array();
			if (isset($row['json']) && is_string($row['json'])) {

				$decoded = json_decode($row['json'], true);
				if (is_array($decoded)) {

					$options = $decoded;

				}

			}

			$maxGuests = 0;
			$unitMinorPrice = null;
			$fallbackUnitMinorPrice = null;
			foreach ($options as $opt) {

				if (!is_array($opt)) {

					continue;

				}

				$num = isset($opt['number']) ? intval($opt['number']) : 0;
				if ($num > $maxGuests) {

					$maxGuests = $num;

				}

				$optPrice = isset($opt['price']) ? max(0, intval($opt['price'])) : 0;
				if ($num === 1 && $unitMinorPrice === null) {

					$unitMinorPrice = $optPrice;

				} elseif ($num > 0 && $fallbackUnitMinorPrice === null) {

					$fallbackUnitMinorPrice = intval(round($optPrice / $num));

				}

			}

			if ($maxGuests < 1) {

				$maxGuests = max(1, count($options));

			}
			if ($maxGuests > 20) {

				$maxGuests = 20;

			}

			if ($unitMinorPrice === null) {

				$unitMinorPrice = ($fallbackUnitMinorPrice !== null) ? $fallbackUnitMinorPrice : 0;

			}

			$guests[] = array(
				'name'      => $name,
				'target'    => $target,
				'maxGuests' => (string) $maxGuests,
				'price'     => $this->convertMinorAmountToMajorString($unitMinorPrice, $currency),
				'required'  => $required,
			);

		}

		return $guests;

	}

	private function isDefaultHotelGuests($rows) {

		if (!is_array($rows) || count($rows) !== 2) {

			return false;

		}

		$first = is_array($rows[0]) ? $rows[0] : array();
		$second = is_array($rows[1]) ? $rows[1] : array();

		$firstName = isset($first['name']) ? (string) $first['name'] : '';
		$secondName = isset($second['name']) ? (string) $second['name'] : '';
		$firstTarget = isset($first['target']) ? strtolower((string) $first['target']) : '';
		$secondTarget = isset($second['target']) ? strtolower((string) $second['target']) : '';
		$firstReq = isset($first['required']) ? intval($first['required']) : 0;
		$secondReq = isset($second['required']) ? intval($second['required']) : 0;

		if ($firstName !== 'Number of adults' || $firstTarget !== 'adult' || $firstReq !== 1) {

			return false;

		}

		if ($secondName !== 'Number of children' || $secondTarget !== 'children' || $secondReq !== 0) {

			return false;

		}

		foreach ($rows as $row) {

			// The wizard explicitly excludes manually saved hotel guests from slot capacity.
			if (isset($row['guestsInCapacity']) && $row['guestsInCapacity'] === 'excluded') {

				return false;

			}

			$decoded = (isset($row['json']) && is_string($row['json'])) ? json_decode($row['json'], true) : array();
			if (is_array($decoded)) {

				foreach ($decoded as $opt) {

					if (is_array($opt) && isset($opt['price']) && intval($opt['price']) !== 0) {

						return false;

					}

				}

			}

		}

		return true;

	}

	private function saveDraft($accountKey, $calendarType, $calendarName, $currentStep, $createdPageId = null, $guestsSaved = null) {

		$accountKey = intval($accountKey);
		if ($accountKey <= 0) {

			return;

		}

		$calendarType = ($calendarType === 'hotel') ? 'hotel' : 'day';
		$calendarName = sanitize_text_field((string) $calendarName);
		$currentStep = intval($currentStep);
		if ($currentStep < 2 || $currentStep > 7) {

			$currentStep = 3;

		}

		$optionName = $this->prefix . 'setup_wizard_draft';
		$existing = get_option($optionName, false);
		$sameAccount = (is_array($existing) && isset($existing['accountKey']) && intval($existing['accountKey']) === $accountKey);

		if ($createdPageId === null) {

			if ($sameAccount && isset($existing['createdPageId'])) {

				$createdPageId = max(0, intval($existing['createdPageId']));

			} else {

				$createdPageId = 0;

			}

		} else {

			$createdPageId = max(0, intval($createdPageId));

		}

		if ($guestsSaved === null) {

			if ($sameAccount && isset($existing['guestsSaved'])) {

				$guestsSaved = !empty($existing['guestsSaved']);

			} elseif ($sameAccount && $calendarType === 'hotel') {

				// Preserve the inferred guest state when advancing a legacy draft.
				$rows = $this->setting->getGuestsList($accountKey, false);
				$guestsSaved = !empty($rows) && !$this->isDefaultHotelGuests($rows);

			} else {

				$guestsSaved = false;

			}

		} else {

			$guestsSaved = (bool) $guestsSaved;

		}

		update_option($optionName, array(
			'accountKey'    => $accountKey,
			'calendarType'  => $calendarType,
			'calendarName'  => $calendarName,
			'currentStep'   => $currentStep,
			'createdPageId' => $createdPageId,
			'guestsSaved'   => $guestsSaved,
		));

	}

	public function getInitialWizardData() {

		$generalList = $this->setting->getList();
		$currencyOptions = $this->getAvailableCurrencyOptions($generalList);

		$clockOptions = array(
			'24hours'   => '17:00 (24-hour)',
			'12AMPM'    => '03:00 PM',
			'12ampm'    => '09:00 am',
			'12a.m.p.m' => '09:00 a.m.',
		);
		if (isset($generalList['General'][$this->prefix . 'clock']['valueList']) && is_array($generalList['General'][$this->prefix . 'clock']['valueList'])) {

			$clockOptions = $generalList['General'][$this->prefix . 'clock']['valueList'];

		}

		$dateFormatOptions = array(
			'0' => date('m/d/Y / m/Y'),
		);
		if (isset($generalList['General'][$this->prefix . 'dateFormat']['valueList']) && is_array($generalList['General'][$this->prefix . 'dateFormat']['valueList']) && count($generalList['General'][$this->prefix . 'dateFormat']['valueList']) > 0) {

			$dateFormatOptions = $generalList['General'][$this->prefix . 'dateFormat']['valueList'];

		}

		$positionTimeDateOptions = array(
			'timeDate' => __('Time', 'booking-package') . ' - ' . __('Date', 'booking-package'),
			'dateTime' => __('Date', 'booking-package') . ' - ' . __('Time', 'booking-package'),
		);
		if (isset($generalList['General'][$this->prefix . 'positionTimeDate']['valueList']) && is_array($generalList['General'][$this->prefix . 'positionTimeDate']['valueList']) && count($generalList['General'][$this->prefix . 'positionTimeDate']['valueList']) > 0) {

			$positionTimeDateOptions = $generalList['General'][$this->prefix . 'positionTimeDate']['valueList'];

		}

		$positionOfWeekOptions = array(
			'before' => __('Before the date', 'booking-package'),
			'after'  => __('After the date', 'booking-package'),
		);
		if (isset($generalList['General'][$this->prefix . 'positionOfWeek']['valueList']) && is_array($generalList['General'][$this->prefix . 'positionOfWeek']['valueList']) && count($generalList['General'][$this->prefix . 'positionOfWeek']['valueList']) > 0) {

			$positionOfWeekOptions = $generalList['General'][$this->prefix . 'positionOfWeek']['valueList'];

		}

		$isTestMode = ($this->testMode === 1);
		$isJapaneseSiteLocale = (strpos((string) get_locale(), 'ja') === 0);
		$localeDateTimeDefaults = $this->detectDefaultDateTimeSettings($dateFormatOptions);
		$wpDateFormat = (string) get_option('date_format', '');
		$recommendedDateFormat = $this->detectDateFormatFromWordPress($wpDateFormat, $dateFormatOptions, $localeDateTimeDefaults['dateFormat']);

		$allowedDateFormatKeys = array_map('strval', array_keys($dateFormatOptions));
		if ($isJapaneseSiteLocale && in_array('15', $allowedDateFormatKeys, true)) {

			$recommendedDateFormat = '15';

		}

		$savedDateFormat = $isTestMode ? false : get_option($this->prefix . 'dateFormat', false);
		if (!$isTestMode && $savedDateFormat !== false && $savedDateFormat !== '' && in_array((string) $savedDateFormat, $allowedDateFormatKeys, true)) {

			$selectedDateFormat = (string) $savedDateFormat;

		} else {

			$selectedDateFormat = $recommendedDateFormat;

		}

		$wpTimeFormat = (string) get_option('time_format', '');
		$recommendedClock = $this->detectClockFromWordPress($wpTimeFormat, $clockOptions);
		if ($isJapaneseSiteLocale && isset($clockOptions['24hours'])) {

			$recommendedClock = '24hours';

		}

		$savedClockRaw = $isTestMode ? false : get_option($this->prefix . 'clock', false);
		$savedClock = false;
		if (!$isTestMode && $savedClockRaw !== false && $savedClockRaw !== '') {

			$clockVal = trim((string) $savedClockRaw);
			if ($clockVal === '12') {

				$clockVal = '12a.m.p.m';

			} elseif ($clockVal === '24') {

				$clockVal = '24hours';

			}
			if (isset($clockOptions[$clockVal])) {

				$savedClock = $clockVal;

			}

		}
		$selectedClock = ($savedClock !== false) ? $savedClock : $recommendedClock;

		$savedPositionTimeDate = $isTestMode ? false : get_option($this->prefix . 'positionTimeDate', false);
		$allowedPositionTimeDateKeys = array_map('strval', array_keys($positionTimeDateOptions));
		if (!$isTestMode && $savedPositionTimeDate !== false && $savedPositionTimeDate !== '' && in_array((string) $savedPositionTimeDate, $allowedPositionTimeDateKeys, true)) {

			$selectedPositionTimeDate = (string) $savedPositionTimeDate;

		} elseif ($isJapaneseSiteLocale && in_array('dateTime', $allowedPositionTimeDateKeys, true)) {

			$selectedPositionTimeDate = 'dateTime';

		} else {

			$selectedPositionTimeDate = $localeDateTimeDefaults['positionTimeDate'];

		}

		$savedPositionOfWeek = $isTestMode ? false : get_option($this->prefix . 'positionOfWeek', false);
		$allowedPositionOfWeekKeys = array_map('strval', array_keys($positionOfWeekOptions));
		if (!$isTestMode && $savedPositionOfWeek !== false && $savedPositionOfWeek !== '' && in_array((string) $savedPositionOfWeek, $allowedPositionOfWeekKeys, true)) {

			$selectedPositionOfWeek = (string) $savedPositionOfWeek;

		} elseif ($isJapaneseSiteLocale && in_array('after', $allowedPositionOfWeekKeys, true)) {

			$selectedPositionOfWeek = 'after';

		} else {

			$selectedPositionOfWeek = $localeDateTimeDefaults['positionOfWeek'];

		}

		$calendarCount = $isTestMode ? 0 : $this->getCalendarAccountCount();
		$allTimezones = timezone_identifiers_list();
		$countriesData = $this->getCountriesData();
		$countriesByAlpha2 = $this->getCountriesByAlpha2($countriesData);

		$geoRec = $this->detectCountryAndTimezoneRecommendations($countriesByAlpha2, $allTimezones, $calendarCount, $isTestMode);
		$selectedCountry = $geoRec['country'];
		$currentTimezone = $geoRec['timezone'];
		$recommendedCountries = $geoRec['recommendedCountries'];
		$recommendedTimezones = $geoRec['recommendedTimezones'];

		if ($isJapaneseSiteLocale) {

			$savedCountryCheck = $isTestMode ? false : get_option($this->prefix . 'country', false);
			$hasSavedCountry = (!$isTestMode && $savedCountryCheck !== false && isset($countriesByAlpha2[strtoupper(trim((string) $savedCountryCheck))]));
			if (!$hasSavedCountry && isset($countriesByAlpha2['JP'])) {

				$selectedCountry = 'JP';
				$recommendedCountries = array_values(array_unique(array_merge(array('JP'), $recommendedCountries)));

			}

			$savedTimezoneCheck = $isTestMode ? false : get_option($this->prefix . 'timezone', false);
			$hasSavedTimezone = (!$isTestMode && $savedTimezoneCheck !== false && in_array(trim((string) $savedTimezoneCheck), $allTimezones, true));
			if (!$hasSavedTimezone && in_array('Asia/Tokyo', $allTimezones, true)) {

				$currentTimezone = 'Asia/Tokyo';
				$recommendedTimezones = array_values(array_unique(array_merge(array('Asia/Tokyo'), $recommendedTimezones)));

			}

		}

		$recommendedCurrencies = $this->getRecommendedCurrenciesForCountry($selectedCountry, $countriesByAlpha2, $currencyOptions);

		$savedCurrencyRaw = $isTestMode ? false : get_option($this->prefix . 'currency', false);
		$savedCurrency = (!$isTestMode && $savedCurrencyRaw !== false) ? strtolower(trim((string) $savedCurrencyRaw)) : '';
		if (!$isTestMode && $savedCurrency !== '' && isset($currencyOptions[$savedCurrency])) {

			$selectedCurrency = $savedCurrency;

		} elseif ($isJapaneseSiteLocale && isset($currencyOptions['jpy'])) {

			$selectedCurrency = 'jpy';
			$recommendedCurrencies = array_values(array_unique(array_merge(array('jpy'), $recommendedCurrencies)));

		} else {

			$selectedCurrency = $recommendedCurrencies[0];

		}

		$countriesList = array();
		$countryMeta = array();
		foreach ($countriesData as $countryEntry) {

			if (!is_array($countryEntry) || empty($countryEntry['alpha-2']) || empty($countryEntry['name'])) {

				continue;

			}

			$cc = strtoupper(trim((string) $countryEntry['alpha-2']));
			if (strlen($cc) !== 2) {

				continue;

			}

			$countriesList[] = array(
				'code' => $cc,
				'name' => (string) $countryEntry['name'],
			);

			$cTzs = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $cc);
			$cTzs = $this->prioritizeCountryTimezones($cTzs, $cc);
			$countryMeta[$cc] = array(
				'currencies' => $this->getRecommendedCurrenciesForCountry($cc, $countriesByAlpha2, $currencyOptions),
				'timezones'  => $cTzs,
			);

		}

		if ($isJapaneseSiteLocale) {

			$savedWizardStartOfWeek = $isTestMode ? false : get_option($this->prefix . 'setup_wizard_start_of_week', false);
			if (!$isTestMode && $savedWizardStartOfWeek !== false && $savedWizardStartOfWeek !== '' && is_numeric($savedWizardStartOfWeek)) {

				$startOfWeek = intval($savedWizardStartOfWeek);
				if ($startOfWeek < 0 || $startOfWeek > 6) {

					$startOfWeek = 0;

				}

			} else {

				$startOfWeek = 0;

			}

		} else {

			$startOfWeek = intval(get_option('start_of_week', 0));

		}
		$automaticApprove = $isTestMode ? 0 : intval(get_option($this->prefix . 'automaticApprove', 0));
		$notif = $this->getEffectiveNotificationSettings($isTestMode);

		$currencyDigits = $this->getCurrencyDigits($selectedCurrency);
		$defaultHotelPrice = ($currencyDigits === 0) ? 10000 : 100;

		if ($isTestMode) {

			delete_option($this->prefix . 'setup_wizard_draft');
			$draft = null;

		} else {

			$draft = $this->getValidDraft();

		}

		return array(
			'timezone'                   => $currentTimezone,
			'timezones'                  => $allTimezones,
			'recommendedTimezones'       => $recommendedTimezones,
			'currency'                   => $selectedCurrency,
			'savedCurrency'              => $isTestMode ? '' : (($savedCurrency !== '' && isset($currencyOptions[$savedCurrency])) ? $savedCurrency : $selectedCurrency),
			'recommendedCurrencies'      => $recommendedCurrencies,
			'country'                    => $selectedCountry,
			'countries'                  => $countriesList,
			'recommendedCountries'       => $recommendedCountries,
			'countryGroupMode'           => $geoRec['countryGroupMode'],
			'countryGroupLabel'          => $geoRec['countryGroupLabel'],
			'countryMeta'                => $countryMeta,
			'currencies'                 => $currencyOptions,
			'dateFormat'                 => $selectedDateFormat,
			'recommendedDateFormat'      => $recommendedDateFormat,
			'dateFormatOptions'          => $dateFormatOptions,
			'clock'                      => $selectedClock,
			'recommendedClock'           => $recommendedClock,
			'clockOptions'               => $clockOptions,
			'positionTimeDate'           => $selectedPositionTimeDate,
			'positionTimeDateOptions'    => $positionTimeDateOptions,
			'positionOfWeek'             => $selectedPositionOfWeek,
			'positionOfWeekOptions'      => $positionOfWeekOptions,
			'startOfWeek'                => $startOfWeek,
			'automaticApprove'           => $automaticApprove,
			'siteName'                   => $notif['siteName'],
			'adminEmail'                 => $notif['emailFrom'],
			'notificationEmailFrom'      => $notif['emailFrom'],
			'notificationEmailTo'        => $notif['emailTo'],
			'notificationEmailTitleFrom' => $notif['emailTitleFrom'],
			'defaultHotelPrice'          => $defaultHotelPrice,
			'testMode'                   => $this->testMode,
			'calendarCount'              => $calendarCount,
			'draft'                      => $draft,
			'urls'                       => array(
				'dashboard' => admin_url('admin.php?page=' . $this->plugin_name . '/index.php'),
				'calendars' => admin_url('admin.php?page=' . $this->plugin_name . '_schedule_page'),
				'settings'  => admin_url('admin.php?page=' . $this->plugin_name . '_setting_page'),
				'restPing'  => rest_url('booking-package/v1/request'),
				'ajaxUrl'   => admin_url('admin-ajax.php'),
			),
		);

	}

	public function renderPage() {

		if (!$this->currentUserCanManage()) {

			wp_die(esc_html__('You do not have permission to access this page.', 'booking-package'));

		}
		
		if ($this->testMode === 1) {
			
			delete_option($this->prefix . 'setup_wizard_completed');
			delete_option($this->prefix . 'setup_wizard_skipped');
			delete_option($this->prefix . 'setup_wizard_draft');
			
		}

		$pluginDirUrl = plugin_dir_url(dirname(__FILE__));
		$cssPath = dirname(__FILE__) . '/../css/Setup_wizard.css';
		$jsPath = dirname(__FILE__) . '/../js/Setup_wizard.js';
		$cssVer = file_exists($cssPath) ? (string) filemtime($cssPath) : $this->plugin->plugin_version;
		$jsVer = file_exists($jsPath) ? (string) filemtime($jsPath) : $this->plugin->plugin_version;

		wp_enqueue_style('booking_package_setup_wizard_css', $pluginDirUrl . 'css/Setup_wizard.css', array(), $cssVer);
		wp_enqueue_script('booking_package_setup_wizard_js', $pluginDirUrl . 'js/Setup_wizard.js', array(), $jsVer, true);

		$initialData = $this->getInitialWizardData();
		$config = array(
			'ajaxUrl'     => admin_url('admin-ajax.php'),
			'action'      => $this->action_control,
			'nonce'       => wp_create_nonce($this->action_control . '_ajax'),
			'initialData' => $initialData,
			'i18n'        => array(
				'saving'             => __('Saving...', 'booking-package'),
				'generating'         => __('Generating schedules...', 'booking-package'),
				'creatingPage'       => __('Creating booking page...', 'booking-package'),
				'checking'           => __('Checking environment...', 'booking-package'),
				'copied'             => __('Copied!', 'booking-package'),
				'copyShortcode'      => __('Copy Shortcode', 'booking-package'),
				'errorGeneric'       => __('An error occurred. Please try again.', 'booking-package'),
				'errorCalendarName'  => __('Please enter a calendar name.', 'booking-package'),
				'errorBusinessDays'  => __('Please select at least one business day.', 'booking-package'),
				'errorBusinessHours' => __('End time must be later than start time.', 'booking-package'),
				'pageCreatedDraft'   => __('Draft booking page created.', 'booking-package'),
				'pageCreatedPublish' => __('Booking page published.', 'booking-package'),
				'previewPage'        => __('Preview Page', 'booking-package'),
				'viewPage'           => __('View Page', 'booking-package'),
				'editPage'           => __('Edit Page', 'booking-package'),
				'checkOk'            => __('OK', 'booking-package'),
				'checkWarning'       => __('Warning', 'booking-package'),
				'checkFail'          => __('Issue Detected', 'booking-package'),
				'noCacheDetected'    => __('No conflicting page cache plugins detected.', 'booking-package'),
				'cacheDetected'      => __('Active cache plugin(s) detected:', 'booking-package'),
				'cacheAdvice'        => __('Exclude your booking page from page caching so availability updates in real time.', 'booking-package'),
				'ajaxOk'             => __('WordPress admin-ajax.php connection succeeded.', 'booking-package'),
				'ajaxFail'           => __('WordPress admin-ajax.php connection failed.', 'booking-package'),
				'restOk'             => __('WordPress REST API endpoint is reachable.', 'booking-package'),
				'restWarn'           => __('WordPress REST API check returned an unexpected status. If visitors experience issues, go to General Settings and switch Ajax URL to admin-ajax.php.', 'booking-package'),
				'serviceNameLabel'     => __('Service Name', 'booking-package'),
				'serviceNamePh'        => __('e.g. Standard Course', 'booking-package'),
				'priceLabel'           => __('Price', 'booking-package'),
				'durationLabel'        => __('Duration (min)', 'booking-package'),
				'removeLabel'          => __('Remove', 'booking-package'),
				'guestNameLabel'       => __('Guest Name', 'booking-package'),
				'guestNamePh'          => __('e.g. Adult, Child', 'booking-package'),
				'guestTypeLabel'       => __('Type', 'booking-package'),
				'guestTargetAdult'     => __('Adult', 'booking-package'),
				'guestTargetChild'     => __('Child', 'booking-package'),
				'maxGuestsLabel'       => __('Max Guests', 'booking-package'),
				'extraChargeLabel'     => __('Extra Charge / Guest', 'booking-package'),
				'requiredLabel'        => __('Required', 'booking-package'),
				'errorInvalidPrice'    => __('Price must be a valid non-negative number.', 'booking-package'),
				'errorInvalidDuration' => __('Duration must be a non-negative integer.', 'booking-package'),
				'errorInvalidMaxGuests' => __('Max Guests must be between 1 and 20.', 'booking-package'),
				'currencyChangeWarn'   => __('Currency is a site-wide setting. Changing it will affect how prices are displayed on existing calendars without converting stored amounts.', 'booking-package'),
				'recommended'          => __('Recommended', 'booking-package'),
				'recommendedForRegion' => __('Recommended for your region', 'booking-package'),
				'allCurrencies'        => __('All Currencies', 'booking-package'),
				'allTimezones'         => __('All Timezones', 'booking-package'),
			),
		);

		wp_localize_script('booking_package_setup_wizard_js', 'bookingPackageSetupWizardConfig', $config);

		$weekdays = array(
			0 => __('Sunday', 'booking-package'),
			1 => __('Monday', 'booking-package'),
			2 => __('Tuesday', 'booking-package'),
			3 => __('Wednesday', 'booking-package'),
			4 => __('Thursday', 'booking-package'),
			5 => __('Friday', 'booking-package'),
			6 => __('Saturday', 'booking-package'),
		);

		$shortWeekdays = array(
			1 => __('Mon', 'booking-package'),
			2 => __('Tue', 'booking-package'),
			3 => __('Wed', 'booking-package'),
			4 => __('Thu', 'booking-package'),
			5 => __('Fri', 'booking-package'),
			6 => __('Sat', 'booking-package'),
			0 => __('Sun', 'booking-package'),
		);
		?>
		<div class="wrap bp-wizard-wrap" id="bp-setup-wizard">
			<div class="bp-wizard-header">
				<div class="bp-wizard-title-row">
					<h1><?php echo esc_html__('Booking Package Setup Wizard', 'booking-package'); ?></h1>
					<?php if ($this->testMode === 1) : ?>
						<span class="bp-wizard-badge bp-wizard-badge-test"><?php echo esc_html__('Test Mode', 'booking-package'); ?></span>
					<?php endif; ?>
				</div>
				<button type="button" id="bp-wizard-skip-btn" class="button button-link bp-wizard-skip"><?php echo esc_html__('Skip Setup & Go to Dashboard', 'booking-package'); ?></button>
			</div>

			<ol class="bp-wizard-steps" aria-label="<?php echo esc_attr__('Setup steps', 'booking-package'); ?>">
				<li class="bp-step-item is-active" data-step="1"><span class="bp-step-num">1</span><span class="bp-step-label"><?php echo esc_html__('Basic Settings', 'booking-package'); ?></span></li>
				<li class="bp-step-item" data-step="2"><span class="bp-step-num">2</span><span class="bp-step-label"><?php echo esc_html__('Calendar Type', 'booking-package'); ?></span></li>
				<li class="bp-step-item" data-step="3"><span class="bp-step-num">3</span><span class="bp-step-label"><?php echo esc_html__('Schedule', 'booking-package'); ?></span></li>
				<li class="bp-step-item" data-step="4"><span class="bp-step-num">4</span><span class="bp-step-label"><?php echo esc_html__('Rules & Form', 'booking-package'); ?></span></li>
				<li class="bp-step-item" data-step="5"><span class="bp-step-num">5</span><span class="bp-step-label"><?php echo esc_html__('Services', 'booking-package'); ?></span></li>
				<li class="bp-step-item" data-step="6" style="display:none;"><span class="bp-step-num">5</span><span class="bp-step-label"><?php echo esc_html__('Guests', 'booking-package'); ?></span></li>
				<li class="bp-step-item" data-step="7"><span class="bp-step-num">6</span><span class="bp-step-label"><?php echo esc_html__('Publish', 'booking-package'); ?></span></li>
			</ol>

			<div id="bp-wizard-error" class="bp-wizard-alert bp-wizard-alert-error" style="display:none;" role="alert"></div>

			<div class="bp-wizard-card">
				<!-- Step 1 -->
				<section class="bp-wizard-panel is-active" data-panel="1">
					<h2><?php echo esc_html__('Step 1: Basic Settings', 'booking-package'); ?></h2>
					<p class="bp-wizard-desc"><?php echo esc_html__('Configure your country/region, timezone, currency, and date/time display. Existing notification email settings are preserved; unset fields use your WordPress site settings.', 'booking-package'); ?></p>

					<?php
					$countryNameMap = array();
					foreach ($initialData['countries'] as $cItem) {
						$countryNameMap[$cItem['code']] = $cItem['name'];
					}
					$selectedCountryInRec = in_array($initialData['country'], $initialData['recommendedCountries'], true);
					$selectedTzInRec = in_array($initialData['timezone'], $initialData['recommendedTimezones'], true);
					$selectedCurInRec = in_array($initialData['currency'], $initialData['recommendedCurrencies'], true);
					$selectedDateFmtIsRec = ((string) $initialData['dateFormat'] === (string) $initialData['recommendedDateFormat']);
					?>

					<div class="bp-form-grid">
						<div class="bp-form-row">
							<label for="bp-wiz-country"><?php echo esc_html__('Country / Region', 'booking-package'); ?></label>
							<select id="bp-wiz-country">
								<?php if (count($initialData['recommendedCountries']) > 0) : ?>
									<optgroup label="<?php echo esc_attr($initialData['countryGroupLabel']); ?>">
										<?php foreach ($initialData['recommendedCountries'] as $recCc) : ?>
											<?php if (isset($countryNameMap[$recCc])) : ?>
												<option value="<?php echo esc_attr($recCc); ?>" <?php selected($selectedCountryInRec && $initialData['country'] === $recCc); ?>><?php echo esc_html($countryNameMap[$recCc]); ?></option>
											<?php endif; ?>
										<?php endforeach; ?>
									</optgroup>
								<?php endif; ?>
								<optgroup label="<?php echo esc_attr__('All Countries / Regions', 'booking-package'); ?>">
									<?php foreach ($initialData['countries'] as $cItem) : ?>
										<option value="<?php echo esc_attr($cItem['code']); ?>" <?php selected(!$selectedCountryInRec && $initialData['country'] === $cItem['code']); ?>><?php echo esc_html($cItem['name']); ?></option>
									<?php endforeach; ?>
								</optgroup>
							</select>
						</div>

						<div class="bp-form-row">
							<label for="bp-wiz-timezone"><?php echo esc_html__('Timezone', 'booking-package'); ?></label>
							<select id="bp-wiz-timezone">
								<?php if (count($initialData['recommendedTimezones']) > 0) : ?>
									<optgroup label="<?php echo esc_attr__('Recommended', 'booking-package'); ?>">
										<?php foreach ($initialData['recommendedTimezones'] as $recTz) : ?>
											<option value="<?php echo esc_attr($recTz); ?>" <?php selected($selectedTzInRec && $initialData['timezone'] === $recTz); ?>><?php echo esc_html($recTz); ?></option>
										<?php endforeach; ?>
									</optgroup>
								<?php endif; ?>
								<optgroup label="<?php echo esc_attr__('All Timezones', 'booking-package'); ?>">
									<?php foreach ($initialData['timezones'] as $tz) : ?>
										<option value="<?php echo esc_attr($tz); ?>" <?php selected(!$selectedTzInRec && $initialData['timezone'] === $tz); ?>><?php echo esc_html($tz); ?></option>
									<?php endforeach; ?>
								</optgroup>
							</select>
						</div>

						<div class="bp-form-row">
							<label for="bp-wiz-currency"><?php echo esc_html__('Currency', 'booking-package'); ?></label>
							<select id="bp-wiz-currency">
								<?php if (count($initialData['recommendedCurrencies']) > 0) : ?>
									<optgroup label="<?php echo esc_attr__('Recommended for your region', 'booking-package'); ?>">
										<?php foreach ($initialData['recommendedCurrencies'] as $recCur) : ?>
											<?php if (isset($initialData['currencies'][$recCur])) : ?>
												<option value="<?php echo esc_attr($recCur); ?>" <?php selected($selectedCurInRec && $initialData['currency'] === $recCur); ?>><?php echo esc_html($initialData['currencies'][$recCur]); ?></option>
											<?php endif; ?>
										<?php endforeach; ?>
									</optgroup>
								<?php endif; ?>
								<optgroup label="<?php echo esc_attr__('All Currencies', 'booking-package'); ?>">
									<?php foreach ($initialData['currencies'] as $code => $label) : ?>
										<option value="<?php echo esc_attr($code); ?>" <?php selected(!$selectedCurInRec && $initialData['currency'] === $code); ?>><?php echo esc_html($label); ?></option>
									<?php endforeach; ?>
								</optgroup>
							</select>
							<div id="bp-wiz-currency-warning" class="bp-inline-warning" style="display:none;" role="status"></div>
						</div>

						<div class="bp-form-row">
							<label for="bp-wiz-date-format"><?php echo esc_html__('Date Format', 'booking-package'); ?></label>
							<select id="bp-wiz-date-format">
								<?php if (isset($initialData['dateFormatOptions'][$initialData['recommendedDateFormat']])) : ?>
									<optgroup label="<?php echo esc_attr__('Recommended (from WordPress settings)', 'booking-package'); ?>">
										<option value="<?php echo esc_attr((string) $initialData['recommendedDateFormat']); ?>" <?php selected($selectedDateFmtIsRec); ?>><?php echo esc_html($initialData['dateFormatOptions'][$initialData['recommendedDateFormat']]); ?></option>
									</optgroup>
								<?php endif; ?>
								<optgroup label="<?php echo esc_attr__('All Formats', 'booking-package'); ?>">
									<?php foreach ($initialData['dateFormatOptions'] as $dateFormatKey => $dateFormatLabel) : ?>
										<option value="<?php echo esc_attr((string) $dateFormatKey); ?>" <?php selected(!$selectedDateFmtIsRec && (string) $initialData['dateFormat'] === (string) $dateFormatKey); ?>><?php echo esc_html($dateFormatLabel); ?></option>
									<?php endforeach; ?>
								</optgroup>
							</select>
						</div>

						<div class="bp-form-row">
							<label for="bp-wiz-clock"><?php echo esc_html__('Time Format', 'booking-package'); ?></label>
							<select id="bp-wiz-clock">
								<?php foreach ($initialData['clockOptions'] as $clockKey => $clockLabel) : ?>
									<option value="<?php echo esc_attr($clockKey); ?>" <?php selected($initialData['clock'], $clockKey); ?>><?php echo esc_html($clockLabel); ?></option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="bp-form-row">
							<label for="bp-wiz-position-time-date"><?php echo esc_html__('Position of Date and Time', 'booking-package'); ?></label>
							<select id="bp-wiz-position-time-date">
								<?php foreach ($initialData['positionTimeDateOptions'] as $posTimeKey => $posTimeLabel) : ?>
									<option value="<?php echo esc_attr((string) $posTimeKey); ?>" <?php selected((string) $initialData['positionTimeDate'], (string) $posTimeKey); ?>><?php echo esc_html($posTimeLabel); ?></option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="bp-form-row">
							<label for="bp-wiz-position-of-week"><?php echo esc_html__('Position of the Day of the Week', 'booking-package'); ?></label>
							<select id="bp-wiz-position-of-week">
								<?php foreach ($initialData['positionOfWeekOptions'] as $posWeekKey => $posWeekLabel) : ?>
									<option value="<?php echo esc_attr((string) $posWeekKey); ?>" <?php selected((string) $initialData['positionOfWeek'], (string) $posWeekKey); ?>><?php echo esc_html($posWeekLabel); ?></option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="bp-form-row">
							<label for="bp-wiz-start-week"><?php echo esc_html__('Week Starts On', 'booking-package'); ?></label>
							<select id="bp-wiz-start-week">
								<?php foreach ($weekdays as $dayIndex => $dayLabel) : ?>
									<option value="<?php echo esc_attr((string) $dayIndex); ?>" <?php selected($initialData['startOfWeek'], $dayIndex); ?>><?php echo esc_html($dayLabel); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>

					<div class="bp-wizard-info-box">
						<strong><?php echo esc_html__('Automatic Notification Emails', 'booking-package'); ?>:</strong>
						<?php if ($initialData['notificationEmailFrom'] === $initialData['notificationEmailTo']) : ?>
							<span><?php echo esc_html($initialData['notificationEmailTitleFrom']); ?> &lt;<?php echo esc_html($initialData['notificationEmailFrom']); ?>&gt;</span>
						<?php else : ?>
							<span><?php echo esc_html__('From', 'booking-package'); ?>: <?php echo esc_html($initialData['notificationEmailTitleFrom']); ?> &lt;<?php echo esc_html($initialData['notificationEmailFrom']); ?>&gt; / <?php echo esc_html__('To', 'booking-package'); ?>: &lt;<?php echo esc_html($initialData['notificationEmailTo']); ?>&gt;</span>
						<?php endif; ?>
					</div>

					<div class="bp-wizard-actions">
						<span></span>
						<button type="button" class="button button-primary button-hero" id="bp-wiz-next-1"><?php echo esc_html__('Save & Continue', 'booking-package'); ?></button>
					</div>
				</section>

				<!-- Step 2 -->
				<section class="bp-wizard-panel" data-panel="2">
					<h2><?php echo esc_html__('Step 2: Booking Type & Calendar', 'booking-package'); ?></h2>
					<p class="bp-wizard-desc"><?php echo esc_html__('Choose how customers book with you. One calendar and its default notification email templates will be created.', 'booking-package'); ?></p>

					<div class="bp-type-cards" role="radiogroup" aria-label="<?php echo esc_attr__('Booking Type', 'booking-package'); ?>">
						<label class="bp-type-card is-selected" data-type="day">
							<input type="radio" name="bp_wiz_type" value="day" checked="checked">
							<span class="bp-type-card-title"><?php echo esc_html__('Date & Time Booking', 'booking-package'); ?></span>
							<span class="bp-type-card-desc"><?php echo esc_html__('Ideal for salons, clinics, consultations, lessons, and time-slot appointments.', 'booking-package'); ?></span>
						</label>
						<label class="bp-type-card" data-type="hotel">
							<input type="radio" name="bp_wiz_type" value="hotel">
							<span class="bp-type-card-title"><?php echo esc_html__('Accommodation Booking', 'booking-package'); ?></span>
							<span class="bp-type-card-desc"><?php echo esc_html__('Ideal for hotels, guesthouses, villas, and nightly room stays.', 'booking-package'); ?></span>
						</label>
					</div>

					<div class="bp-form-grid">
						<div class="bp-form-row bp-form-row-full">
							<label for="bp-wiz-calendar-name"><?php echo esc_html__('Calendar Name', 'booking-package'); ?></label>
							<input type="text" id="bp-wiz-calendar-name" value="<?php echo esc_attr($initialData['siteName'] !== '' ? $initialData['siteName'] : __('Main Booking Calendar', 'booking-package')); ?>" placeholder="<?php echo esc_attr__('e.g. Main Booking Calendar', 'booking-package'); ?>">
						</div>
					</div>

					<div class="bp-wizard-actions">
						<button type="button" class="button button-secondary" data-prev="1"><?php echo esc_html__('Back', 'booking-package'); ?></button>
						<button type="button" class="button button-primary button-hero" id="bp-wiz-next-2"><?php echo esc_html__('Create Calendar & Continue', 'booking-package'); ?></button>
					</div>
				</section>

				<!-- Step 3 -->
				<section class="bp-wizard-panel" data-panel="3">
					<h2><?php echo esc_html__('Step 3: Basic Schedule', 'booking-package'); ?></h2>
					<p class="bp-wizard-desc"><?php echo esc_html__('Generate your initial availability for your chosen horizon so your booking calendar works right away.', 'booking-package'); ?></p>

					<!-- Day type schedule settings -->
					<div id="bp-wiz-schedule-day">
						<div class="bp-form-row bp-form-row-full">
							<label><?php echo esc_html__('Business Days', 'booking-package'); ?></label>
							<div class="bp-weekday-group">
								<?php foreach ($shortWeekdays as $wKey => $wLabel) : ?>
									<label class="bp-weekday-pill">
										<input type="checkbox" name="bp_wiz_days[]" value="<?php echo esc_attr((string) $wKey); ?>" <?php checked(in_array($wKey, array(1, 2, 3, 4, 5), true)); ?>>
										<span><?php echo esc_html($wLabel); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>

						<div class="bp-form-grid">
							<div class="bp-form-row">
								<label for="bp-wiz-start-time"><?php echo esc_html__('Opening Time', 'booking-package'); ?></label>
								<input type="time" id="bp-wiz-start-time" value="10:00">
							</div>
							<div class="bp-form-row">
								<label for="bp-wiz-end-time"><?php echo esc_html__('Closing Time', 'booking-package'); ?></label>
								<input type="time" id="bp-wiz-end-time" value="18:00">
							</div>
							<div class="bp-form-row">
								<label for="bp-wiz-interval"><?php echo esc_html__('Slot Interval', 'booking-package'); ?></label>
								<select id="bp-wiz-interval">
									<option value="30"><?php echo esc_html__('30 minutes', 'booking-package'); ?></option>
									<option value="45"><?php echo esc_html__('45 minutes', 'booking-package'); ?></option>
									<option value="60" selected="selected"><?php echo esc_html__('60 minutes', 'booking-package'); ?></option>
									<option value="90"><?php echo esc_html__('90 minutes', 'booking-package'); ?></option>
									<option value="120"><?php echo esc_html__('120 minutes', 'booking-package'); ?></option>
								</select>
							</div>
							<div class="bp-form-row">
								<label for="bp-wiz-capacity"><?php echo esc_html__('Capacity per Slot', 'booking-package'); ?></label>
								<input type="number" id="bp-wiz-capacity" min="1" max="999" value="1">
							</div>
						</div>
					</div>

					<!-- Hotel type schedule settings -->
					<div id="bp-wiz-schedule-hotel" style="display:none;">
						<div class="bp-form-grid">
							<div class="bp-form-row">
								<label for="bp-wiz-rooms"><?php echo esc_html__('Rooms Available per Day', 'booking-package'); ?></label>
								<input type="number" id="bp-wiz-rooms" min="1" max="999" value="1">
							</div>
							<div class="bp-form-row">
								<label for="bp-wiz-hotel-price"><?php echo esc_html__('Base Rate per Night', 'booking-package'); ?></label>
								<input type="number" id="bp-wiz-hotel-price" min="0" step="any" value="<?php echo esc_attr((string) $initialData['defaultHotelPrice']); ?>">
							</div>
							<div class="bp-form-row">
								<label for="bp-wiz-max-adults"><?php echo esc_html__('Max Adults per Room', 'booking-package'); ?></label>
								<input type="number" id="bp-wiz-max-adults" min="1" max="20" value="2">
							</div>
							<div class="bp-form-row">
								<label for="bp-wiz-max-children"><?php echo esc_html__('Max Children per Room', 'booking-package'); ?></label>
								<input type="number" id="bp-wiz-max-children" min="0" max="20" value="2">
							</div>
						</div>
					</div>

					<div class="bp-form-grid" style="margin-top:12px;">
						<div class="bp-form-row">
							<label for="bp-wiz-schedule-days"><?php echo esc_html__('Auto-Generation Horizon', 'booking-package'); ?></label>
							<select id="bp-wiz-schedule-days">
								<option value="7"><?php echo esc_html__('7 days', 'booking-package'); ?></option>
								<option value="30"><?php echo esc_html__('1 month (30 days)', 'booking-package'); ?></option>
								<option value="60"><?php echo esc_html__('2 months (60 days)', 'booking-package'); ?></option>
								<option value="90" selected="selected"><?php echo esc_html__('3 months (90 days)', 'booking-package'); ?></option>
							</select>
						</div>
					</div>

					<div class="bp-wizard-actions">
						<button type="button" class="button button-secondary" data-prev="2"><?php echo esc_html__('Back', 'booking-package'); ?></button>
						<button type="button" class="button button-primary button-hero" id="bp-wiz-next-3"><?php echo esc_html__('Generate Schedule & Continue', 'booking-package'); ?></button>
					</div>
				</section>

				<!-- Step 4 -->
				<section class="bp-wizard-panel" data-panel="4">
					<h2><?php echo esc_html__('Step 4: Booking Rules & Form', 'booking-package'); ?></h2>
					<p class="bp-wizard-desc"><?php echo esc_html__('Choose how bookings are approved and which fields customers fill out.', 'booking-package'); ?></p>

					<div class="bp-form-row bp-form-row-full">
						<label><?php echo esc_html__('Approval Flow', 'booking-package'); ?></label>
						<div class="bp-radio-stack">
							<label class="bp-radio-option">
								<input type="radio" name="bp_wiz_approve" value="1" <?php checked($initialData['automaticApprove'], 1); ?>>
								<span><strong><?php echo esc_html__('Automatic Approval', 'booking-package'); ?></strong> - <?php echo esc_html__('Bookings are confirmed immediately upon submission.', 'booking-package'); ?></span>
							</label>
							<label class="bp-radio-option">
								<input type="radio" name="bp_wiz_approve" value="0" <?php checked($initialData['automaticApprove'], 0); ?>>
								<span><strong><?php echo esc_html__('Manual Approval', 'booking-package'); ?></strong> - <?php echo esc_html__('New bookings start as Pending until you approve them.', 'booking-package'); ?></span>
							</label>
						</div>
					</div>

					<div class="bp-form-row bp-form-row-full" style="margin-top:16px;">
						<label><?php echo esc_html__('Booking Form Fields', 'booking-package'); ?></label>
						<div class="bp-checkbox-list">
							<label class="bp-checkbox-item is-locked">
								<input type="checkbox" checked="checked" disabled="disabled">
								<span><?php echo esc_html__('Name (First & Last Name) - Required', 'booking-package'); ?></span>
							</label>
							<label class="bp-checkbox-item is-locked">
								<input type="checkbox" checked="checked" disabled="disabled">
								<span><?php echo esc_html__('Email Address - Required', 'booking-package'); ?></span>
							</label>
							<label class="bp-checkbox-item">
								<input type="checkbox" id="bp-wiz-field-phone" checked="checked">
								<span><?php echo esc_html__('Phone Number', 'booking-package'); ?></span>
							</label>
							<label class="bp-checkbox-item">
								<input type="checkbox" id="bp-wiz-field-address">
								<span><?php echo esc_html__('Address', 'booking-package'); ?></span>
							</label>
							<label class="bp-checkbox-item">
								<input type="checkbox" id="bp-wiz-field-notes" checked="checked">
								<span><?php echo esc_html__('Notes / Special Requests', 'booking-package'); ?></span>
							</label>
							<label class="bp-checkbox-item">
								<input type="checkbox" id="bp-wiz-field-terms">
								<span><?php echo esc_html__('Terms of Service Checkbox', 'booking-package'); ?></span>
							</label>
						</div>
					</div>

					<div class="bp-wizard-info-box" style="margin-top:16px;">
						<strong><?php echo esc_html__('Payment Method: Local Payment (Locally)', 'booking-package'); ?></strong>
						<p style="margin:4px 0 0;"><?php echo esc_html__('Local payment is enabled by default so you can start accepting bookings immediately. Online payments (Stripe, PayPal, etc.) can be configured anytime after setup in Calendar Accounts and General Settings.', 'booking-package'); ?></p>
					</div>

					<div class="bp-wizard-actions">
						<button type="button" class="button button-secondary" data-prev="3"><?php echo esc_html__('Back', 'booking-package'); ?></button>
						<button type="button" class="button button-primary button-hero" id="bp-wiz-next-4"><?php echo esc_html__('Save & Continue', 'booking-package'); ?></button>
					</div>
				</section>

				<!-- Step 5: Services (Optional - day type only) -->
				<section class="bp-wizard-panel" data-panel="5">
					<h2><?php echo esc_html__('Step 5: Services (Optional)', 'booking-package'); ?></h2>
					<p class="bp-wizard-desc"><?php echo esc_html__('Optionally add bookable services or plans with pricing. You can skip this step and configure services anytime later.', 'booking-package'); ?></p>

					<div id="bp-wiz-services-list" class="bp-dynamic-list"></div>

					<div style="margin-top:12px;">
						<button type="button" class="button button-secondary" id="bp-wiz-add-service-btn">+ <?php echo esc_html__('Add Service', 'booking-package'); ?></button>
					</div>

					<div class="bp-wizard-actions">
						<button type="button" class="button button-secondary" data-prev="4"><?php echo esc_html__('Back', 'booking-package'); ?></button>
						<div class="bp-wizard-actions-right">
							<button type="button" class="button button-secondary" id="bp-wiz-skip-5"><?php echo esc_html__('Skip', 'booking-package'); ?></button>
							<button type="button" class="button button-primary button-hero" id="bp-wiz-next-5"><?php echo esc_html__('Save & Continue', 'booking-package'); ?></button>
						</div>
					</div>
				</section>

				<!-- Step 5: Guests (Optional - hotel type only) -->
				<section class="bp-wizard-panel" data-panel="6">
					<h2><?php echo esc_html__('Step 5: Guests (Optional)', 'booking-package'); ?></h2>
					<p class="bp-wizard-desc"><?php echo esc_html__('Optionally configure guest categories (such as Adult or Child), maximum guest counts, and per-guest extra charges.', 'booking-package'); ?></p>

					<div id="bp-wiz-guests-hotel-note" class="bp-wizard-info-box" style="display:none;margin-top:0;margin-bottom:16px;">
						<span><?php echo esc_html__('Your Adult and Child guest limits from Step 3 are already configured. Click Skip to keep them as-is, or add custom rows below to adjust them.', 'booking-package'); ?></span>
					</div>

					<div id="bp-wiz-guests-list" class="bp-dynamic-list"></div>

					<div style="margin-top:12px;">
						<button type="button" class="button button-secondary" id="bp-wiz-add-guest-btn">+ <?php echo esc_html__('Add Guest Type', 'booking-package'); ?></button>
					</div>

					<div class="bp-wizard-actions">
						<button type="button" class="button button-secondary" data-prev="4"><?php echo esc_html__('Back', 'booking-package'); ?></button>
						<div class="bp-wizard-actions-right">
							<button type="button" class="button button-secondary" id="bp-wiz-skip-6"><?php echo esc_html__('Skip', 'booking-package'); ?></button>
							<button type="button" class="button button-primary button-hero" id="bp-wiz-next-6"><?php echo esc_html__('Save & Continue', 'booking-package'); ?></button>
						</div>
					</div>
				</section>

				<!-- Step 7: Publish -->
				<section class="bp-wizard-panel" data-panel="7">
					<h2><?php echo esc_html__('Setup Complete & Publish Booking Page', 'booking-package'); ?></h2>
					<p class="bp-wizard-desc"><?php echo esc_html__('Your booking calendar is ready! Create a booking page automatically or copy the shortcode into an existing page.', 'booking-package'); ?></p>

					<div class="bp-publish-box">
						<h3><?php echo esc_html__('Auto-Create Booking Page', 'booking-package'); ?></h3>
						<div class="bp-form-grid">
							<div class="bp-form-row">
								<label for="bp-wiz-page-title"><?php echo esc_html__('Page Title', 'booking-package'); ?></label>
								<input type="text" id="bp-wiz-page-title" value="<?php echo esc_attr__('Book Now', 'booking-package'); ?>">
							</div>
							<div class="bp-form-row">
								<label for="bp-wiz-page-status"><?php echo esc_html__('Page Status', 'booking-package'); ?></label>
								<select id="bp-wiz-page-status">
									<option value="draft" selected="selected"><?php echo esc_html__('Draft (Preview first)', 'booking-package'); ?></option>
									<option value="publish"><?php echo esc_html__('Published (Live immediately)', 'booking-package'); ?></option>
								</select>
							</div>
						</div>
						<div style="margin-top:12px;">
							<button type="button" class="button button-primary" id="bp-wiz-create-page-btn"><?php echo esc_html__('Create Booking Page Automatically', 'booking-package'); ?></button>
						</div>
						<div id="bp-wiz-page-result" class="bp-page-result" style="display:none;"></div>
					</div>

					<div class="bp-shortcode-box">
						<h3><?php echo esc_html__('Shortcode', 'booking-package'); ?></h3>
						<p><?php echo esc_html__('Paste this shortcode into any WordPress page or post:', 'booking-package'); ?></p>
						<div class="bp-shortcode-row">
							<input type="text" id="bp-wiz-shortcode-input" readonly="readonly" value="[booking_package id=1]">
							<button type="button" class="button button-secondary" id="bp-wiz-copy-shortcode"><?php echo esc_html__('Copy Shortcode', 'booking-package'); ?></button>
						</div>
					</div>

					<div class="bp-selfcheck-box">
						<h3><?php echo esc_html__('Environment Self-Check', 'booking-package'); ?></h3>
						<ul id="bp-wiz-selfcheck-list" class="bp-selfcheck-list">
							<li><?php echo esc_html__('Running environment checks...', 'booking-package'); ?></li>
						</ul>
					</div>

					<div class="bp-nextsteps-box">
						<h3><?php echo esc_html__('Next Steps', 'booking-package'); ?></h3>
						<div class="bp-nextsteps-grid">
							<a href="<?php echo esc_url($initialData['urls']['calendars']); ?>" class="bp-nextstep-card">
								<strong><?php echo esc_html__('Customize Services & Emails', 'booking-package'); ?></strong>
								<span><?php echo esc_html__('Add services, options, custom pricing, and edit notification templates.', 'booking-package'); ?></span>
							</a>
							<a href="<?php echo esc_url($initialData['urls']['settings']); ?>" class="bp-nextstep-card">
								<strong><?php echo esc_html__('Online Payments & Add-on Features', 'booking-package'); ?></strong>
								<span><?php echo esc_html__('Configure Stripe, PayPal, member accounts, and automated reminders.', 'booking-package'); ?></span>
							</a>
							<a href="<?php echo esc_url($initialData['urls']['dashboard']); ?>" class="bp-nextstep-card">
								<strong><?php echo esc_html__('Manage Bookings', 'booking-package'); ?></strong>
								<span><?php echo esc_html__('View and manage incoming customer reservations.', 'booking-package'); ?></span>
							</a>
						</div>
					</div>

					<div class="bp-wizard-actions">
						<button type="button" class="button button-secondary" id="bp-wiz-back-publish" data-prev="5"><?php echo esc_html__('Back', 'booking-package'); ?></button>
						<a href="<?php echo esc_url($initialData['urls']['dashboard']); ?>" class="button button-primary button-hero" id="bp-wiz-finish-btn"><?php echo esc_html__('Go to Booking Package Dashboard', 'booking-package'); ?></a>
					</div>
				</section>
			</div>
		</div>
		<?php

	}

	public function handleAjax($mode, $schedule) {

		if (!$this->currentUserCanManage()) {

			return array(
				'status'  => 'error',
				'message' => __('You do not have permission to access this page.', 'booking-package'),
			);

		}

		switch ($mode) {

			case 'setupWizardGetInitialData':
				return array(
					'status' => 'success',
					'data'   => $this->getInitialWizardData(),
				);

			case 'setupWizardSaveStep1':
				return $this->handleStep1();

			case 'setupWizardSaveStep2':
				return $this->handleStep2($schedule);

			case 'setupWizardSaveStep3':
				return $this->handleStep3($schedule);

			case 'setupWizardSaveStep4':
				return $this->handleStep4($schedule);

			case 'setupWizardSaveStep5Services':
				return $this->handleStep5Services($schedule);

			case 'setupWizardSaveStep6Guests':
				return $this->handleStep6Guests($schedule);

			case 'setupWizardCreatePage':
				return $this->handleCreatePage();

			case 'setupWizardComplete':
				update_option($this->prefix . 'setup_wizard_completed', '1');
				delete_option($this->prefix . 'setup_wizard_skipped');
				delete_option($this->prefix . 'setup_wizard_draft');
				return array('status' => 'success');

			case 'setupWizardSkip':
				update_option($this->prefix . 'setup_wizard_skipped', '1');
				delete_option($this->prefix . 'setup_wizard_draft');
				return array(
					'status'   => 'success',
					'redirect' => admin_url('admin.php?page=' . $this->plugin_name . '/index.php'),
				);

			case 'setupWizardSelfCheck':
				return $this->handleSelfCheck();

		}

		return array(
			'status'  => 'error',
			'message' => __('Invalid wizard action.', 'booking-package'),
		);

	}

	private function handleStep1() {

		$generalList = $this->setting->getList();
		$currencyOptions = $this->getAvailableCurrencyOptions($generalList);

		$timezone = isset($_POST['timezone']) ? sanitize_text_field(wp_unslash($_POST['timezone'])) : 'UTC';
		$validTimezones = timezone_identifiers_list();
		if (!in_array($timezone, $validTimezones, true)) {

			$timezone = 'UTC';

		}

		$currency = isset($_POST['currency']) ? strtolower(sanitize_text_field(wp_unslash($_POST['currency']))) : 'usd';
		if (!isset($currencyOptions[$currency])) {

			$currency = isset($currencyOptions['usd']) ? 'usd' : (string) key($currencyOptions);

		}

		$clock = isset($_POST['clock']) ? sanitize_text_field(wp_unslash($_POST['clock'])) : '24hours';
		$allowedClocks = array('24hours', '12AMPM', '12ampm', '12a.m.p.m');
		if (!in_array($clock, $allowedClocks, true)) {

			$clock = '24hours';

		}

		$startOfWeek = isset($_POST['startOfWeek']) ? intval($_POST['startOfWeek']) : 0;
		if ($startOfWeek < 0 || $startOfWeek > 6) {

			$startOfWeek = 0;

		}

		$dateFormatOptions = (isset($generalList['General'][$this->prefix . 'dateFormat']['valueList']) && is_array($generalList['General'][$this->prefix . 'dateFormat']['valueList']) && count($generalList['General'][$this->prefix . 'dateFormat']['valueList']) > 0)
			? $generalList['General'][$this->prefix . 'dateFormat']['valueList']
			: array('0' => date('m/d/Y / m/Y'));
		$positionTimeDateOptions = (isset($generalList['General'][$this->prefix . 'positionTimeDate']['valueList']) && is_array($generalList['General'][$this->prefix . 'positionTimeDate']['valueList']) && count($generalList['General'][$this->prefix . 'positionTimeDate']['valueList']) > 0)
			? $generalList['General'][$this->prefix . 'positionTimeDate']['valueList']
			: array('timeDate' => 'timeDate', 'dateTime' => 'dateTime');
		$positionOfWeekOptions = (isset($generalList['General'][$this->prefix . 'positionOfWeek']['valueList']) && is_array($generalList['General'][$this->prefix . 'positionOfWeek']['valueList']) && count($generalList['General'][$this->prefix . 'positionOfWeek']['valueList']) > 0)
			? $generalList['General'][$this->prefix . 'positionOfWeek']['valueList']
			: array('before' => 'before', 'after' => 'after');

		$localeDateTimeDefaults = $this->detectDefaultDateTimeSettings($dateFormatOptions);

		$allowedDateFormats = array_map('strval', array_keys($dateFormatOptions));
		$dateFormat = isset($_POST['dateFormat']) ? sanitize_text_field(wp_unslash($_POST['dateFormat'])) : '';
		if (!in_array($dateFormat, $allowedDateFormats, true)) {

			$dateFormat = $localeDateTimeDefaults['dateFormat'];

		}

		$allowedPositionTimeDate = array_map('strval', array_keys($positionTimeDateOptions));
		$positionTimeDate = isset($_POST['positionTimeDate']) ? sanitize_text_field(wp_unslash($_POST['positionTimeDate'])) : '';
		if (!in_array($positionTimeDate, $allowedPositionTimeDate, true)) {

			$positionTimeDate = $localeDateTimeDefaults['positionTimeDate'];

		}

		$allowedPositionOfWeek = array_map('strval', array_keys($positionOfWeekOptions));
		$positionOfWeek = isset($_POST['positionOfWeek']) ? sanitize_text_field(wp_unslash($_POST['positionOfWeek'])) : '';
		if (!in_array($positionOfWeek, $allowedPositionOfWeek, true)) {

			$positionOfWeek = $localeDateTimeDefaults['positionOfWeek'];

		}

		$countriesByAlpha2 = $this->getCountriesByAlpha2();
		$postedCountry = isset($_POST['country']) ? strtoupper(trim(sanitize_text_field(wp_unslash($_POST['country'])))) : '';
		if ($postedCountry !== '' && isset($countriesByAlpha2[$postedCountry])) {

			$country = $postedCountry;

		} else {

			$detected = $this->detectDefaultCurrencyAndCountry();
			$fallbackCountry = $this->resolveCountryForCurrency($currency, $detected['country']);
			$country = isset($countriesByAlpha2[$fallbackCountry]) ? $fallbackCountry : 'US';

		}

		$notif = $this->getEffectiveNotificationSettings();

		$postData = array(
			$this->prefix . 'timezone'         => $timezone,
			$this->prefix . 'currency'         => $currency,
			$this->prefix . 'country'          => $country,
			$this->prefix . 'dateFormat'       => $dateFormat,
			$this->prefix . 'clock'            => $clock,
			$this->prefix . 'positionOfWeek'   => $positionOfWeek,
			$this->prefix . 'positionTimeDate' => $positionTimeDate,
		);

		if (!$notif['hasSavedSiteName']) {

			$postData[$this->prefix . 'site_name'] = $notif['wpSiteName'];

		}

		if (!$notif['hasSavedEmailFrom']) {

			$postData[$this->prefix . 'email_from'] = $notif['wpAdminEmail'];

		}

		if (!$notif['hasSavedEmailTo']) {

			$postData[$this->prefix . 'email_to'] = $notif['wpAdminEmail'];

		}

		if (!$notif['hasSavedEmailTitle']) {

			$postData[$this->prefix . 'email_title_from'] = $notif['wpSiteName'];

		}

		$this->setting->update($postData);
		update_option($this->prefix . 'setup_wizard_start_of_week', $startOfWeek);

		return array(
			'status'           => 'success',
			'timezone'         => $timezone,
			'currency'         => $currency,
			'country'          => $country,
			'dateFormat'       => $dateFormat,
			'clock'            => $clock,
			'positionTimeDate' => $positionTimeDate,
			'positionOfWeek'   => $positionOfWeek,
			'startOfWeek'      => $startOfWeek,
		);

	}

	private function handleStep2($schedule) {

		$type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : 'day';
		if ($type !== 'day' && $type !== 'hotel') {

			$type = 'day';

		}

		$name = isset($_POST['calendarName']) ? sanitize_text_field(wp_unslash($_POST['calendarName'])) : '';
		if ($name === '') {

			return array(
				'status'  => 'error',
				'message' => __('Please enter a calendar name.', 'booking-package'),
			);

		}

		$existingAccountKey = isset($_POST['accountKey']) ? intval($_POST['accountKey']) : 0;
		if ($existingAccountKey <= 0) {

			$existingDraft = $this->getValidDraft();
			if (is_array($existingDraft) && isset($existingDraft['accountKey']) && intval($existingDraft['accountKey']) > 0) {

				$existingAccountKey = intval($existingDraft['accountKey']);

			}

		}
		$timezone = get_option($this->prefix . 'timezone', $this->plugin->getTimeZone());
		$startOfWeek = intval(get_option($this->prefix . 'setup_wizard_start_of_week', get_option('start_of_week', 0)));
		$notif = $this->getEffectiveNotificationSettings();
		$emailFrom = $notif['emailFrom'];
		$emailTo = $notif['emailTo'];
		$emailTitleFrom = ($notif['emailTitleFrom'] !== '') ? $notif['emailTitleFrom'] : $name;

		if ($existingAccountKey > 0) {

			$existingAccount = $schedule->getCalendarAccount($existingAccountKey);
			if (is_array($existingAccount)) {

				global $wpdb;
				$table_name = $wpdb->prefix . 'booking_package_calendar_accounts';
				$typeChanged = (!isset($existingAccount['type']) || $existingAccount['type'] !== $type);

				if ($typeChanged) {

					$wpdb->update(
						$table_name,
						array(
							'name'                                  => $name,
							'type'                                  => $type,
							'courseBool'                            => 0,
							'guestsBool'                            => ($type === 'hotel') ? 1 : 0,
							'cost'                                  => 0,
							'hotelChargeOnSunday'                   => 0,
							'hotelChargeOnMonday'                   => 0,
							'hotelChargeOnTuesday'                  => 0,
							'hotelChargeOnWednesday'                => 0,
							'hotelChargeOnThursday'                 => 0,
							'hotelChargeOnFriday'                   => 0,
							'hotelChargeOnSaturday'                 => 0,
							'hotelChargeOnDayBeforeNationalHoliday' => 0,
							'hotelChargeOnNationalHoliday'          => 0,
							'numberOfRoomsAvailable'                => 1,
							'numberOfPeopleInRoom'                  => 2,
							'includeChildrenInRoom'                 => ($type === 'hotel') ? 1 : 0,
							'maxAccountScheduleDay'                 => 90,
							'timezone'                              => sanitize_text_field($timezone),
							'startOfWeek'                           => $startOfWeek,
							'email_from'                            => sanitize_text_field($emailFrom),
							'email_to'                              => sanitize_text_field($emailTo),
							'email_from_title'                      => sanitize_text_field($emailTitleFrom),
							'uploadDate'                            => date('U'),
						),
						array('key' => $existingAccountKey),
						array(
							'%s', '%s',
							'%d', '%d', '%d',
							'%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d',
							'%d', '%d', '%d', '%d',
							'%s', '%d', '%s', '%s', '%s', '%s',
						),
						array('%d')
					);

					$wpdb->delete($wpdb->prefix . 'booking_package_schedules', array('accountKey' => $existingAccountKey), array('%d'));
					$wpdb->delete($wpdb->prefix . 'booking_package_template_schedules', array('accountKey' => $existingAccountKey), array('%d'));
					$wpdb->delete($wpdb->prefix . 'booking_package_services', array('accountKey' => $existingAccountKey), array('%d'));
					$wpdb->delete($wpdb->prefix . 'booking_package_guests', array('accountKey' => $existingAccountKey), array('%d'));

					$schedule->addGuests($existingAccountKey, $type);
					$this->ensureQualityDefaultEmail($existingAccountKey, $name, $type);

				} else {

					$wpdb->update(
						$table_name,
						array(
							'name'             => $name,
							'timezone'         => sanitize_text_field($timezone),
							'startOfWeek'      => $startOfWeek,
							'email_from'       => sanitize_text_field($emailFrom),
							'email_to'         => sanitize_text_field($emailTo),
							'email_from_title' => sanitize_text_field($emailTitleFrom),
							'uploadDate'       => date('U'),
						),
						array('key' => $existingAccountKey),
						array('%s', '%s', '%d', '%s', '%s', '%s', '%s'),
						array('%d')
					);

				}

				$this->saveDraft($existingAccountKey, $type, $name, 3, null, $typeChanged ? false : null);

				return array(
					'status'     => 'success',
					'accountKey' => $existingAccountKey,
					'type'       => $type,
					'name'       => $name,
				);

			}

		}

		$origPost = $_POST;
		$_POST = array(
			'name'                                         => wp_slash($name),
			'type'                                         => $type,
			'status'                                       => 'open',
			'courseBool'                                   => 0,
			'cost'                                         => 0,
			'numberOfRoomsAvailable'                       => 1,
			'numberOfPeopleInRoom'                         => 2,
			'includeChildrenInRoom'                        => ($type === 'hotel') ? 1 : 0,
			'expressionsCheck'                             => 0,
			'monthForFixCalendar'                          => 0,
			'yearForFixCalendar'                           => 0,
			'enableFixCalendar'                            => 0,
			'displayRemainingCapacity'                     => 0,
			'maxAccountScheduleDay'                        => 90,
			'unavailableDaysFromToday'                     => 0,
			'displayRemainingCapacityInCalendar'           => 0,
			'displayThresholdOfRemainingCapacity'          => 50,
			'displayRemainingCapacityHasMoreThenThreshold' => '{"symbol":"panorama_fish_eye","color":"#969696"}',
			'displayRemainingCapacityHasLessThenThreshold' => '{"symbol":"change_history","color":"#f4e800"}',
			'displayRemainingCapacityHas0'                 => '{"symbol":"close","color":"#e24b00"}',
			'displayRemainingCapacityInCalendarAsNumber'   => 0,
			'startOfWeek'                                  => $startOfWeek,
			'cancellationOfBooking'                        => 1,
			'allowCancellationVisitor'                     => 1,
			'allowCancellationUser'                        => 1,
			'refuseCancellationOfBooking'                  => 'not_refuse',
			'preparationTime'                              => 0,
			'positionPreparationTime'                      => 'before_after',
			'displayDetailsOfCanceled'                     => 0,
			'timezone'                                     => $timezone,
			'hasMultipleServices'                          => 0,
			'flowOfBooking'                                => 'calendar',
			'paymentMethod'                                => 'locally',
			'email_from'                                   => $emailFrom,
			'email_to'                                     => $emailTo,
			'email_from_title'                             => wp_slash($emailTitleFrom),
			'servicesPage'                                 => 0,
			'calenarPage'                                  => 0,
			'schedulesPage'                                => 0,
			'visitorDetailsPage'                           => 0,
			'confirmDetailsPage'                           => 0,
			'thanksPage'                                   => 0,
			'redirectPage'                                 => 0,
			'maximumNights'                                => 0,
			'minimumNights'                                => 1,
			'schedulesSharing'                             => 0,
			'targetSchedules'                              => 0,
			'multipleRooms'                                => 0,
			'redirectURL'                                  => '',
			'redirectMode'                                 => 'page',
			'blockSameTimeBookingByUser'                   => 0,
			'bookingVerificationCode'                      => 'false',
			'bookingVerificationCodeToUser'                => 'false',
			'bookingReminder'                              => 60,
			'insertConfirmedPage'                          => 0,
			'formatNightDay'                               => 0,
			'autoPublish'                                  => 0,
		);

		$added = $schedule->addCalendarAccount();
		$_POST = $origPost;

		$accountKey = isset($added['accountKey']) ? intval($added['accountKey']) : 0;
		if ($accountKey <= 0) {

			return array(
				'status'  => 'error',
				'message' => __('Failed to create calendar account.', 'booking-package'),
			);

		}

		$this->setting->getEmailMessageList($accountKey, $name);
		$this->ensureQualityDefaultEmail($accountKey, $name, $type);
		$this->saveDraft($accountKey, $type, $name, 3, 0, false);

		return array(
			'status'     => 'success',
			'accountKey' => $accountKey,
			'type'       => $type,
			'name'       => $name,
		);

	}

	private function ensureQualityDefaultEmail($accountKey, $calendarName, $type) {

		global $wpdb;
		$table_name = $wpdb->prefix . 'booking_package_email_settings';
		$subject = sprintf('[%s] %s', $calendarName, __('Booking Confirmation', 'booking-package'));
		$subjectForAdmin = sprintf('[%s] %s', $calendarName, __('New Booking Received', 'booking-package'));

		$editHint = sprintf(__('You can edit this message anytime in the "Notifications" tab on the %s.', 'booking-package'), $calendarName);

		if ($type === 'hotel') {

			$body = "Hello [first_name] [last_name],\n\n"
				. "Thank you for your reservation with " . $calendarName . ".\n\n"
				. "Booking ID: [id]\n"
				. "Check-in: [checkIn]\n"
				. "Check-out: [checkOut]\n"
				. "[bookingDetails]\n"
				. "Email: [email]\n"
				. "Phone: [phone]\n\n"
				. $editHint . "\n";

		} else {

			$body = "Hello [first_name] [last_name],\n\n"
				. "Thank you for your reservation with " . $calendarName . ".\n\n"
				. "Booking ID: [id]\n"
				. "Date & Time: [bookingDateAndTime]\n"
				. "Email: [email]\n"
				. "Phone: [phone]\n\n"
				. $editHint . "\n";

		}

		$wpdb->update(
			$table_name,
			array(
				'enable'          => 1,
				'subject'         => sanitize_text_field($subject),
				'content'         => htmlspecialchars($body, ENT_QUOTES | ENT_HTML5),
				'subjectForAdmin' => sanitize_text_field($subjectForAdmin),
				'contentForAdmin' => htmlspecialchars($body, ENT_QUOTES | ENT_HTML5),
			),
			array(
				'accountKey' => intval($accountKey),
				'mail_id'    => 'new_booking_notification',
			),
			array('%d', '%s', '%s', '%s', '%s'),
			array('%d', '%s')
		);

	}

	private function handleStep3($schedule) {

		$accountKey = isset($_POST['accountKey']) ? intval($_POST['accountKey']) : 0;
		if ($accountKey <= 0) {

			return array(
				'status'  => 'error',
				'message' => __('Calendar account not found.', 'booking-package'),
			);

		}

		$calendarAccount = $schedule->getCalendarAccount($accountKey);
		if ($calendarAccount === false) {

			return array(
				'status'  => 'error',
				'message' => __('Calendar account not found.', 'booking-package'),
			);

		}

		$scheduleDays = isset($_POST['scheduleDays']) ? intval($_POST['scheduleDays']) : 90;
		if ($scheduleDays < 7 || $scheduleDays > 180) {

			$scheduleDays = 90;

		}

		global $wpdb;
		$accountsTable = $wpdb->prefix . 'booking_package_calendar_accounts';
		$schedulesTable = $wpdb->prefix . 'booking_package_schedules';
		$templatesTable = $wpdb->prefix . 'booking_package_template_schedules';

		if ($calendarAccount['type'] === 'day') {

			$daysRaw = isset($_POST['businessDays']) ? sanitize_text_field(wp_unslash($_POST['businessDays'])) : '';
			$businessDays = array();
			if ($daysRaw !== '') {

				foreach (explode(',', $daysRaw) as $d) {

					$dayNum = intval(trim($d));
					if ($dayNum >= 0 && $dayNum <= 6 && !in_array($dayNum, $businessDays, true)) {

						$businessDays[] = $dayNum;

					}

				}

			}

			if (count($businessDays) === 0) {

				return array(
					'status'  => 'error',
					'message' => __('Please select at least one business day.', 'booking-package'),
				);

			}

			$startTime = isset($_POST['startTime']) ? sanitize_text_field(wp_unslash($_POST['startTime'])) : '10:00';
			$endTime = isset($_POST['endTime']) ? sanitize_text_field(wp_unslash($_POST['endTime'])) : '18:00';
			$interval = isset($_POST['interval']) ? intval($_POST['interval']) : 60;
			$capacity = isset($_POST['capacity']) ? intval($_POST['capacity']) : 1;

			if ($interval < 15 || $interval > 360) {

				$interval = 60;

			}

			if ($capacity < 1) {

				$capacity = 1;

			}

			$startParts = explode(':', $startTime);
			$endParts = explode(':', $endTime);
			if (count($startParts) < 2 || count($endParts) < 2) {

				return array(
					'status'  => 'error',
					'message' => __('Invalid business hours format.', 'booking-package'),
				);

			}

			$startMinutes = intval($startParts[0]) * 60 + intval($startParts[1]);
			$endMinutes = intval($endParts[0]) * 60 + intval($endParts[1]);
			if ($endMinutes <= $startMinutes) {

				return array(
					'status'  => 'error',
					'message' => __('End time must be later than start time.', 'booking-package'),
				);

			}

			$slots = array();
			for ($m = $startMinutes; $m < $endMinutes; $m += $interval) {

				$slots[] = array(
					'hour'         => intval(floor($m / 60)),
					'min'          => intval($m % 60),
					'title'        => '',
					'cost'         => 0,
					'capacity'     => $capacity,
					'stop'         => 'false',
					'delete'       => 'false',
					'deadlineTime' => 0,
				);

			}

			if (count($slots) === 0) {

				return array(
					'status'  => 'error',
					'message' => __('No time slots could be generated with the given hours and interval.', 'booking-package'),
				);

			}

			$wpdb->update(
				$accountsTable,
				array(
					'maxAccountScheduleDay' => $scheduleDays,
					'uploadDate'            => date('U'),
				),
				array('key' => $accountKey),
				array('%d', '%s'),
				array('%d')
			);

			$wpdb->delete($templatesTable, array('accountKey' => $accountKey), array('%d'));
			$wpdb->delete($schedulesTable, array('accountKey' => $accountKey), array('%d'));

			$origPost = $_POST;
			foreach ($businessDays as $weekKey) {

				$_POST = array(
					'accountKey' => $accountKey,
					'weekKey'    => $weekKey,
					'timeCount'  => count($slots),
				);
				foreach ($slots as $idx => $slot) {

					$_POST['schedule' . $idx] = wp_slash(json_encode($slot));

				}
				$schedule->updateAccountTemplateSchedule();

			}
			$_POST = $origPost;

			$wpdb->delete($schedulesTable, array('accountKey' => $accountKey), array('%d'));
			$schedule->insertAccountSchedule(date('n'), date('j'), date('Y'), $accountKey);
			$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 4);

			return array(
				'status'         => 'success',
				'accountKey'     => $accountKey,
				'slotsPerDay'    => count($slots),
				'businessDays'   => $businessDays,
				'scheduleDays'   => $scheduleDays,
			);

		}

		// Hotel type
		$rooms = isset($_POST['rooms']) ? intval($_POST['rooms']) : 1;
		$rawBasePrice = isset($_POST['basePrice']) ? sanitize_text_field(wp_unslash($_POST['basePrice'])) : '0';
		$activeCurrency = get_option($this->prefix . 'currency', 'usd');
		$basePrice = $this->convertMajorAmountToMinor($rawBasePrice, $activeCurrency);
		$maxAdults = isset($_POST['maxAdults']) ? intval($_POST['maxAdults']) : 2;
		$maxChildren = isset($_POST['maxChildren']) ? intval($_POST['maxChildren']) : 0;

		if ($rooms < 1) {

			$rooms = 1;

		}

		if ($basePrice < 0) {

			$basePrice = 0;

		}

		if ($maxAdults < 1) {

			$maxAdults = 1;

		}

		if ($maxChildren < 0) {

			$maxChildren = 0;

		}

		$wpdb->update(
			$accountsTable,
			array(
				'numberOfRoomsAvailable'                => $rooms,
				'cost'                                  => $basePrice,
				'hotelChargeOnSunday'                   => $basePrice,
				'hotelChargeOnMonday'                   => $basePrice,
				'hotelChargeOnTuesday'                  => $basePrice,
				'hotelChargeOnWednesday'                => $basePrice,
				'hotelChargeOnThursday'                 => $basePrice,
				'hotelChargeOnFriday'                   => $basePrice,
				'hotelChargeOnSaturday'                 => $basePrice,
				'hotelChargeOnDayBeforeNationalHoliday' => $basePrice,
				'hotelChargeOnNationalHoliday'          => $basePrice,
				'numberOfPeopleInRoom'                  => $maxAdults + $maxChildren,
				'includeChildrenInRoom'                 => ($maxChildren > 0) ? 1 : 0,
				'maxAccountScheduleDay'                 => $scheduleDays,
				'uploadDate'                            => date('U'),
			),
			array('key' => $accountKey),
			array('%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s'),
			array('%d')
		);

		$guestsList = $this->setting->getGuestsList($accountKey, false);
		$origPost = $_POST;
		foreach ((array) $guestsList as $guest) {

			$target = isset($guest['target']) ? $guest['target'] : 'adult';
			$options = array();
			if ($target === 'adult') {

				for ($n = 1; $n <= $maxAdults; $n++) {

					$options[] = array(
						'number' => $n,
						'name'   => sprintf('%d', $n),
						'price'  => 0,
					);

				}
				$active = 'true';

			} else {

				for ($n = 1; $n <= max(1, $maxChildren); $n++) {

					$options[] = array(
						'number' => $n,
						'name'   => sprintf('%d', $n),
						'price'  => 0,
					);

				}
				$active = ($maxChildren > 0) ? 'true' : 'false';

			}

			$_POST = array(
				'key'               => intval($guest['key']),
				'name'              => wp_slash($guest['name']),
				'costInServices'    => isset($guest['costInServices']) ? $guest['costInServices'] : 'cost_1',
				'target'            => $target,
				'guestsInCapacity'  => isset($guest['guestsInCapacity']) ? $guest['guestsInCapacity'] : 'excluded',
				'json'              => wp_slash(json_encode($options)),
				'required'          => ($target === 'adult') ? 1 : 0,
				'reflectService'    => isset($guest['reflectService']) ? intval($guest['reflectService']) : 0,
				'reflectAdditional' => isset($guest['reflectAdditional']) ? intval($guest['reflectAdditional']) : 0,
				'description'       => isset($guest['description']) ? wp_slash($guest['description']) : '',
				'active'            => $active,
			);
			$this->setting->updateGuests($accountKey);

		}
		$_POST = $origPost;

		$wpdb->delete($schedulesTable, array('accountKey' => $accountKey), array('%d'));
		$schedule->insertAccountSchedule(date('n'), date('j'), date('Y'), $accountKey);
		$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 4);

		return array(
			'status'       => 'success',
			'accountKey'   => $accountKey,
			'rooms'        => $rooms,
			'basePrice'    => $basePrice,
			'scheduleDays' => $scheduleDays,
		);

	}

	private function handleStep4($schedule) {

		$accountKey = isset($_POST['accountKey']) ? intval($_POST['accountKey']) : 0;
		if ($accountKey <= 0) {

			return array(
				'status'  => 'error',
				'message' => __('Calendar account not found.', 'booking-package'),
			);

		}

		$calendarAccount = $schedule->getCalendarAccount($accountKey);
		if ($calendarAccount === false) {

			return array(
				'status'  => 'error',
				'message' => __('Calendar account not found.', 'booking-package'),
			);

		}

		$automaticApprove = (isset($_POST['automaticApprove']) && intval($_POST['automaticApprove']) === 1) ? '1' : '0';
		$enablePhone = (isset($_POST['enablePhone']) && intval($_POST['enablePhone']) === 1);
		$enableAddress = (isset($_POST['enableAddress']) && intval($_POST['enableAddress']) === 1);
		$enableNotes = (isset($_POST['enableNotes']) && intval($_POST['enableNotes']) === 1);
		$enableTerms = (isset($_POST['enableTerms']) && intval($_POST['enableTerms']) === 1);

		$this->setting->update(array(
			$this->prefix . 'automaticApprove' => $automaticApprove,
		));

		$formFields = $this->setting->getForm($accountKey, true);
		$fieldStates = array(
			'first_name' => array('active' => 'true', 'required' => 'true'),
			'last_name'  => array('active' => 'true', 'required' => 'true'),
			'email'      => array('active' => 'true', 'required' => 'true'),
			'phone'      => array('active' => $enablePhone ? 'true' : '', 'required' => $enablePhone ? 'true' : 'false'),
			'address'    => array('active' => $enableAddress ? 'true' : '', 'required' => 'false'),
			'terms'      => array('active' => $enableTerms ? 'true' : '', 'required' => $enableTerms ? 'true' : 'false'),
		);

		$hasNotesField = false;
		$origPost = $_POST;

		foreach ((array) $formFields as $index => $field) {

			$fieldId = isset($field['id']) ? $field['id'] : '';
			if ($fieldId === 'notes') {

				$hasNotesField = true;
				$fieldStates['notes'] = array('active' => $enableNotes ? 'true' : '', 'required' => 'false');

			}

			if (!isset($fieldStates[$fieldId])) {

				continue;

			}

			$options = isset($field['options']) ? $field['options'] : array();
			if (is_string($options)) {

				$options = ($options === '') ? array() : explode(',', $options);

			}

			$_POST = array(
				'accountKey'      => $accountKey,
				'key'             => intval($index),
				'id'              => $fieldId,
				'name'            => wp_slash(isset($field['name']) ? $field['name'] : ''),
				'description'     => wp_slash(isset($field['description']) ? $field['description'] : ''),
				'uri'             => wp_slash(isset($field['uri']) ? $field['uri'] : ''),
				'active'          => $fieldStates[$fieldId]['active'],
				'type'            => isset($field['type']) ? $field['type'] : 'TEXT',
				'options'         => wp_slash(json_encode(array_values((array) $options))),
				'required'        => $fieldStates[$fieldId]['required'],
				'isName'          => isset($field['isName']) ? $field['isName'] : 'false',
				'isAddress'       => isset($field['isAddress']) ? $field['isAddress'] : 'false',
				'isEmail'         => isset($field['isEmail']) ? $field['isEmail'] : 'false',
				'isSMS'           => isset($field['isSMS']) ? $field['isSMS'] : 'false',
				'isTerms'         => isset($field['isTerms']) ? $field['isTerms'] : 'false',
				'isAutocomplete'  => isset($field['isAutocomplete']) ? $field['isAutocomplete'] : 'true',
				'placeholder'     => wp_slash(isset($field['placeholder']) ? $field['placeholder'] : ''),
				'targetCustomers' => isset($field['targetCustomers']) ? $field['targetCustomers'] : 'customersAndUsers',
			);
			$this->setting->updateForm();

		}

		if ($enableNotes && !$hasNotesField) {

			$_POST = array(
				'accountKey'      => $accountKey,
				'id'              => 'notes',
				'name'            => wp_slash(__('Notes', 'booking-package')),
				'description'     => '',
				'uri'             => '',
				'type'            => 'TEXTAREA',
				'active'          => 'true',
				'options'         => wp_slash('[]'),
				'required'        => 'false',
				'isName'          => 'false',
				'isEmail'         => 'false',
				'isSMS'           => 'false',
				'isAddress'       => 'false',
				'isTerms'         => 'false',
				'isAutocomplete'  => 'false',
				'placeholder'     => '',
				'targetCustomers' => 'customersAndUsers',
			);
			$this->setting->addForm();

		}

		$_POST = $origPost;

		$guestsEnabled = ($calendarAccount['type'] === 'hotel') ? 1 : 0;
		$schedule->updateAccountFunction($accountKey, 'guestsBool', $guestsEnabled);

		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'booking_package_calendar_accounts',
			array(
				'paymentMethod' => 'locally',
				'uploadDate'    => date('U'),
			),
			array('key' => $accountKey),
			array('%s', '%s'),
			array('%d')
		);

		$nextStep = ($calendarAccount['type'] === 'hotel') ? 6 : 5;
		$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], $nextStep);

		return array(
			'status'     => 'success',
			'accountKey' => $accountKey,
			'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
		);

	}

	private function handleStep5Services($schedule) {

		$accountKey = isset($_POST['accountKey']) ? intval($_POST['accountKey']) : 0;
		if ($accountKey <= 0) {

			return array(
				'status'  => 'error',
				'message' => __('Calendar account not found.', 'booking-package'),
			);

		}

		$calendarAccount = $schedule->getCalendarAccount($accountKey);
		if ($calendarAccount === false) {

			return array(
				'status'  => 'error',
				'message' => __('Calendar account not found.', 'booking-package'),
			);

		}

		$isDay = ($calendarAccount['type'] === 'day');
		if (!$isDay) {

			$schedule->updateAccountFunction($accountKey, 'courseBool', 0);
			$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 6);

			return array(
				'status'     => 'success',
				'accountKey' => $accountKey,
				'courseBool' => 0,
				'guestsBool' => 1,
				'count'      => 0,
				'skipped'    => true,
				'nextStep'   => 6,
				'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
			);

		}

		$skip = (isset($_POST['skip']) && intval($_POST['skip']) === 1);
		if ($skip) {

			$schedule->updateAccountFunction($accountKey, 'courseBool', 0);
			$schedule->updateAccountFunction($accountKey, 'guestsBool', 0);
			update_option($this->prefix . 'setup_wizard_completed', '1');
			delete_option($this->prefix . 'setup_wizard_skipped');
			$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 7);

			return array(
				'status'     => 'success',
				'accountKey' => $accountKey,
				'courseBool' => 0,
				'guestsBool' => 0,
				'count'      => 0,
				'nextStep'   => 7,
				'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
			);

		}

		$rawJson = isset($_POST['services']) ? wp_unslash($_POST['services']) : '[]';
		$decoded = json_decode((string) $rawJson, true);
		if (!is_array($decoded)) {

			$decoded = array();

		}

		$validServices = array();
		$activeCurrency = get_option($this->prefix . 'currency', 'usd');

		foreach ($decoded as $item) {

			if (!is_array($item)) {

				continue;

			}

			$serviceName = isset($item['name']) ? sanitize_text_field((string) $item['name']) : '';
			if ($serviceName === '') {

				continue;

			}

			$rawPrice = isset($item['price']) ? trim(sanitize_text_field((string) $item['price'])) : '';
			if ($rawPrice === '') {

				$rawPrice = '0';

			} elseif (!is_numeric($rawPrice) || floatval($rawPrice) < 0) {

				return array(
					'status'  => 'error',
					'message' => __('Price must be a valid non-negative number.', 'booking-package'),
				);

			}
			$minorPrice = $this->convertMajorAmountToMinor($rawPrice, $activeCurrency);

			$duration = 0;
			$rawTime = isset($item['time']) ? trim(sanitize_text_field((string) $item['time'])) : '';
			if ($rawTime === '') {

				$duration = 0;

			} elseif (!is_numeric($rawTime) || intval($rawTime) < 0) {

				return array(
					'status'  => 'error',
					'message' => __('Duration must be a non-negative integer.', 'booking-package'),
				);

			} else {

				$duration = intval($rawTime);

			}

			$validServices[] = array(
				'name'   => $serviceName,
				'cost_1' => $minorPrice,
				'time'   => $duration,
			);

		}

		global $wpdb;
		$servicesTable = $wpdb->prefix . 'booking_package_services';

		if (count($validServices) === 0) {

			$confirmEmpty = (isset($_POST['confirmEmpty']) && intval($_POST['confirmEmpty']) === 1);
			$existingServiceCount = intval($wpdb->get_var(
				$wpdb->prepare("SELECT COUNT(`key`) FROM `{$servicesTable}` WHERE `accountKey` = %d", $accountKey)
			));

			if ($existingServiceCount > 0 && !$confirmEmpty) {

				$courseBool = (isset($calendarAccount['courseBool']) && intval($calendarAccount['courseBool']) === 1) ? 1 : 0;
				update_option($this->prefix . 'setup_wizard_completed', '1');
				delete_option($this->prefix . 'setup_wizard_skipped');
				$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 7, null, false);

				return array(
					'status'     => 'success',
					'accountKey' => $accountKey,
					'courseBool' => $courseBool,
					'guestsBool' => 0,
					'count'      => $existingServiceCount,
					'preserved'  => true,
					'nextStep'   => 7,
					'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
				);

			}

			$wpdb->delete($servicesTable, array('accountKey' => $accountKey), array('%d'));
			$schedule->updateAccountFunction($accountKey, 'courseBool', 0);
			$schedule->updateAccountFunction($accountKey, 'guestsBool', 0);
			update_option($this->prefix . 'setup_wizard_completed', '1');
			delete_option($this->prefix . 'setup_wizard_skipped');
			$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 7, null, false);

			return array(
				'status'     => 'success',
				'accountKey' => $accountKey,
				'courseBool' => 0,
				'guestsBool' => 0,
				'count'      => 0,
				'nextStep'   => 7,
				'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
			);

		}

		$wpdb->delete($servicesTable, array('accountKey' => $accountKey), array('%d'));

		$origPost = $_POST;
		foreach ($validServices as $index => $svc) {

			$_POST = array(
				'accountKey'                            => $accountKey,
				'name'                                  => wp_slash($svc['name']),
				'description'                           => '',
				'cost_1'                                => intval($svc['cost_1']),
				'cost_2'                                => 0,
				'cost_3'                                => 0,
				'cost_4'                                => 0,
				'cost_5'                                => 0,
				'cost_6'                                => 0,
				'time'                                  => intval($svc['time']),
				'rank'                                  => intval($index + 1),
				'active'                                => 'true',
				'target'                                => 'visitors_users',
				'selectOptions'                         => 0,
				'options'                               => wp_slash('[]'),
				'timeToProvide'                         => wp_slash('[]'),
				'expirationDateStatus'                  => 0,
				'expirationDateFrom'                    => 0,
				'expirationDateTo'                      => 0,
				'stopServiceUnderFollowingConditions'   => 'doNotStop',
				'doNotStopServiceAsException'           => 'hasNotException',
				'stopServiceForDayOfTimes'              => 'timeSlot',
				'stopServiceForSpecifiedNumberOfTimes'  => 0,
			);
			$this->setting->addCourse();

		}
		$_POST = $origPost;

		$schedule->updateAccountFunction($accountKey, 'courseBool', 1);
		$schedule->updateAccountFunction($accountKey, 'guestsBool', 0);
		update_option($this->prefix . 'setup_wizard_completed', '1');
		delete_option($this->prefix . 'setup_wizard_skipped');
		$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 7);

		return array(
			'status'     => 'success',
			'accountKey' => $accountKey,
			'courseBool' => 1,
			'guestsBool' => 0,
			'count'      => count($validServices),
			'nextStep'   => 7,
			'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
		);

	}

	private function handleStep6Guests($schedule) {

		$accountKey = isset($_POST['accountKey']) ? intval($_POST['accountKey']) : 0;
		if ($accountKey <= 0) {

			return array(
				'status'  => 'error',
				'message' => __('Calendar account not found.', 'booking-package'),
			);

		}

		$calendarAccount = $schedule->getCalendarAccount($accountKey);
		if ($calendarAccount === false) {

			return array(
				'status'  => 'error',
				'message' => __('Calendar account not found.', 'booking-package'),
			);

		}

		$isHotel = ($calendarAccount['type'] === 'hotel');
		if (!$isHotel) {

			$schedule->updateAccountFunction($accountKey, 'guestsBool', 0);
			update_option($this->prefix . 'setup_wizard_completed', '1');
			delete_option($this->prefix . 'setup_wizard_skipped');
			$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 7);

			return array(
				'status'     => 'success',
				'accountKey' => $accountKey,
				'guestsBool' => 0,
				'count'      => 0,
				'skipped'    => true,
				'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
			);

		}

		$skip = (isset($_POST['skip']) && intval($_POST['skip']) === 1);

		if ($skip) {

			$schedule->updateAccountFunction($accountKey, 'guestsBool', 1);
			update_option($this->prefix . 'setup_wizard_completed', '1');
			delete_option($this->prefix . 'setup_wizard_skipped');
			$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 7);

			return array(
				'status'     => 'success',
				'accountKey' => $accountKey,
				'guestsBool' => 1,
				'count'      => count($this->setting->getGuestsList($accountKey, false)),
				'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
			);

		}

		$rawJson = isset($_POST['guests']) ? wp_unslash($_POST['guests']) : '[]';
		$decoded = json_decode((string) $rawJson, true);
		if (!is_array($decoded)) {

			$decoded = array();

		}

		$validGuests = array();
		$totalMaxAdults = 0;
		$totalMaxChildren = 0;
		$activeCurrency = get_option($this->prefix . 'currency', 'usd');

		foreach ($decoded as $item) {

			if (!is_array($item)) {

				continue;

			}

			$guestName = isset($item['name']) ? sanitize_text_field((string) $item['name']) : '';
			if ($guestName === '') {

				continue;

			}

			$rawTarget = isset($item['target']) ? strtolower(sanitize_text_field((string) $item['target'])) : 'adult';
			$target = ($rawTarget === 'child' || $rawTarget === 'children') ? 'children' : 'adult';

			$maxGuests = isset($item['maxGuests']) ? intval($item['maxGuests']) : 2;
			if ($maxGuests < 1) {

				$maxGuests = 1;

			} elseif ($maxGuests > 20) {

				$maxGuests = 20;

			}

			$rawPrice = isset($item['price']) ? trim(sanitize_text_field((string) $item['price'])) : '';
			if ($rawPrice === '') {

				$rawPrice = '0';

			} elseif (!is_numeric($rawPrice) || floatval($rawPrice) < 0) {

				return array(
					'status'  => 'error',
					'message' => __('Price must be a valid non-negative number.', 'booking-package'),
				);

			}
			$minorPerGuest = $this->convertMajorAmountToMinor($rawPrice, $activeCurrency);

			$required = (isset($item['required']) && intval($item['required']) === 1) ? 1 : 0;

			$guestsInCapacity = 'excluded';

			$options = array();
			for ($n = 1; $n <= $maxGuests; $n++) {

				$options[] = array(
					'number' => $n,
					'name'   => sprintf('%d', $n),
					'price'  => intval($minorPerGuest * $n),
				);

			}

			if ($target === 'children') {

				$totalMaxChildren += $maxGuests;

			} else {

				$totalMaxAdults += $maxGuests;

			}

			$validGuests[] = array(
				'name'             => $guestName,
				'target'           => $target,
				'guestsInCapacity' => $guestsInCapacity,
				'required'         => $required,
				'options'          => $options,
			);

		}

		if (count($validGuests) === 0) {

			$guestsBool = $isHotel ? 1 : 0;
			$schedule->updateAccountFunction($accountKey, 'guestsBool', $guestsBool);
			update_option($this->prefix . 'setup_wizard_completed', '1');
			delete_option($this->prefix . 'setup_wizard_skipped');
			$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 7);

			return array(
				'status'     => 'success',
				'accountKey' => $accountKey,
				'guestsBool' => $guestsBool,
				'count'      => count($this->setting->getGuestsList($accountKey, false)),
				'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
			);

		}

		$existingGuests = $this->setting->getGuestsList($accountKey, false);
		$origPost = $_POST;

		foreach ($validGuests as $idx => $g) {

			$payload = array(
				'name'              => wp_slash($g['name']),
				'costInServices'    => 'cost_1',
				'target'            => $g['target'],
				'guestsInCapacity'  => $g['guestsInCapacity'],
				'json'              => wp_slash(json_encode($g['options'])),
				'required'          => intval($g['required']),
				'reflectService'    => 0,
				'reflectAdditional' => 0,
				'description'       => '',
				'active'            => 'true',
			);

			if (isset($existingGuests[$idx]['key'])) {

				$payload['key'] = intval($existingGuests[$idx]['key']);
				$_POST = $payload;
				$this->setting->updateGuests($accountKey);

			} else {

				$_POST = $payload;
				$this->setting->addGuests($accountKey);

			}

		}

		if (count($existingGuests) > count($validGuests)) {

			global $wpdb;
			$guestsTable = $wpdb->prefix . 'booking_package_guests';
			for ($j = count($validGuests); $j < count($existingGuests); $j++) {

				if (isset($existingGuests[$j]['key'])) {

					$wpdb->delete($guestsTable, array('key' => intval($existingGuests[$j]['key'])), array('%d'));

				}

			}

		}

		$_POST = $origPost;

		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'booking_package_calendar_accounts',
			array(
				'numberOfPeopleInRoom'  => max(1, $totalMaxAdults + $totalMaxChildren),
				'includeChildrenInRoom' => ($totalMaxChildren > 0) ? 1 : 0,
				'uploadDate'            => date('U'),
			),
			array('key' => $accountKey),
			array('%d', '%d', '%s'),
			array('%d')
		);

		$schedule->updateAccountFunction($accountKey, 'guestsBool', 1);
		update_option($this->prefix . 'setup_wizard_completed', '1');
		delete_option($this->prefix . 'setup_wizard_skipped');
		$this->saveDraft($accountKey, $calendarAccount['type'], $calendarAccount['name'], 7, null, true);

		return array(
			'status'     => 'success',
			'accountKey' => $accountKey,
			'guestsBool' => 1,
			'count'      => count($validGuests),
			'shortcode'  => sprintf('[booking_package id=%d]', $accountKey),
		);

	}

	private function handleCreatePage() {

		if (!current_user_can('publish_pages') && !current_user_can('edit_pages')) {

			return array(
				'status'  => 'error',
				'message' => __('You do not have permission to create pages.', 'booking-package'),
			);

		}

		$draft = $this->getValidDraft();
		$accountKey = isset($_POST['accountKey']) ? intval($_POST['accountKey']) : 0;
		if ($accountKey <= 0 && is_array($draft) && isset($draft['accountKey']) && intval($draft['accountKey']) > 0) {

			$accountKey = intval($draft['accountKey']);

		}
		if ($accountKey <= 0) {

			return array(
				'status'  => 'error',
				'message' => __('Calendar account not found.', 'booking-package'),
			);

		}

		$title = isset($_POST['pageTitle']) ? sanitize_text_field(wp_unslash($_POST['pageTitle'])) : '';
		if ($title === '') {

			$title = __('Book Now', 'booking-package');

		}

		$status = isset($_POST['pageStatus']) ? sanitize_text_field(wp_unslash($_POST['pageStatus'])) : 'draft';
		if ($status !== 'publish' && $status !== 'draft') {

			$status = 'draft';

		}

		if ($status === 'publish' && !current_user_can('publish_pages')) {

			$status = 'draft';

		}

		$shortcode = sprintf('[booking_package id=%d]', $accountKey);
		$existingPageId = 0;
		if (is_array($draft) && isset($draft['accountKey']) && intval($draft['accountKey']) === $accountKey && isset($draft['createdPageId'])) {

			$candidatePageId = intval($draft['createdPageId']);
			if ($candidatePageId > 0) {

				$candidateStatus = get_post_status($candidatePageId);
				if ($candidateStatus !== false && $candidateStatus !== 'trash' && $candidateStatus !== 'auto-draft' && get_post_type($candidatePageId) === 'page') {

					$existingPageId = $candidatePageId;

				}

			}

		}

		if ($existingPageId > 0) {

			$postId = wp_update_post(array(
				'ID'           => $existingPageId,
				'post_title'   => $title,
				'post_content' => $shortcode,
				'post_status'  => $status,
			), true);

		} else {

			$postId = wp_insert_post(array(
				'post_title'   => $title,
				'post_content' => $shortcode,
				'post_status'  => $status,
				'post_type'    => 'page',
			), true);

		}

		if (is_wp_error($postId)) {

			return array(
				'status'  => 'error',
				'message' => $postId->get_error_message(),
			);

		}

		update_option($this->prefix . 'setup_wizard_completed', '1');
		delete_option($this->prefix . 'setup_wizard_skipped');

		$draftType = 'day';
		$draftName = '';
		if (is_array($draft) && isset($draft['accountKey']) && intval($draft['accountKey']) === $accountKey) {

			$draftType = isset($draft['calendarType']) ? $draft['calendarType'] : 'day';
			$draftName = isset($draft['calendarName']) ? $draft['calendarName'] : '';

		} else {

			global $wpdb;
			$accountsTable = $wpdb->prefix . 'booking_package_calendar_accounts';
			$accountRow = $wpdb->get_row(
				$wpdb->prepare("SELECT `name`, `type` FROM `{$accountsTable}` WHERE `key` = %d", $accountKey),
				ARRAY_A
			);
			if (is_array($accountRow)) {

				$draftType = isset($accountRow['type']) ? $accountRow['type'] : 'day';
				$draftName = isset($accountRow['name']) ? $accountRow['name'] : '';

			}

		}
		$this->saveDraft($accountKey, $draftType, $draftName, 7, intval($postId));

		$previewUrl = ($status === 'publish') ? get_permalink($postId) : get_preview_post_link($postId);
		$editUrl = get_edit_post_link($postId, 'raw');

		return array(
			'status'     => 'success',
			'postId'     => intval($postId),
			'pageStatus' => $status,
			'previewUrl' => $previewUrl,
			'editUrl'    => $editUrl,
			'shortcode'  => $shortcode,
		);

	}

	private function handleSelfCheck() {

		$knownCachePlugins = array(
			'wp-rocket/wp-rocket.php'                  => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php'        => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'              => 'WP Super Cache',
			'litespeed-cache/litespeed-cache.php'      => 'LiteSpeed Cache',
			'wp-fastest-cache/wpFastestCache.php'      => 'WP Fastest Cache',
			'autoptimize/autoptimize.php'              => 'Autoptimize',
			'sg-cachepress/sg-cachepress.php'          => 'Speed Optimizer (SiteGround)',
			'breeze/breeze.php'                        => 'Breeze',
			'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird',
			'comet-cache/comet-cache.php'              => 'Comet Cache',
		);

		$activePlugins = (array) get_option('active_plugins', array());
		if (is_multisite()) {

			$networkPlugins = (array) get_site_option('active_sitewide_plugins', array());
			$activePlugins = array_merge($activePlugins, array_keys($networkPlugins));

		}

		$detectedCaches = array();
		foreach ($knownCachePlugins as $pluginFile => $label) {

			if (in_array($pluginFile, $activePlugins, true)) {

				$detectedCaches[] = $label;

			}

		}

		$ajaxUrlSetting = get_option($this->prefix . 'ajax_url', 'top');

		return array(
			'status'         => 'success',
			'cachePlugins'   => $detectedCaches,
			'ajaxUrlSetting' => $ajaxUrlSetting,
			'restUrl'        => rest_url('booking-package/v1/request'),
			'settingsUrl'    => admin_url('admin.php?page=' . $this->plugin_name . '_setting_page'),
		);

	}

	private function getCurrencyDigits($currency = null) {

		if ($currency === null || $currency === '') {

			$currency = get_option($this->prefix . 'currency', 'usd');

		}

		$currencyKey = strtolower(trim((string) $currency));
		$currencies = (is_array($this->currencies) && count($this->currencies) > 0) ? $this->currencies : $this->setting->getCurrencies();
		if (isset($currencies[$currencyKey]['ISOdigits'])) {

			return max(0, intval($currencies[$currencyKey]['ISOdigits']));

		}

		return 2;

	}

	private function convertMajorAmountToMinor($amount, $currency = null) {

		$raw = is_scalar($amount) ? trim((string) $amount) : '0';
		if ($raw === '' || !is_numeric($raw)) {

			return 0;

		}

		$floatVal = floatval($raw);
		if ($floatVal <= 0) {

			return 0;

		}

		$digits = $this->getCurrencyDigits($currency);
		$multiplier = pow(10, $digits);
		return intval(round($floatVal * $multiplier));

	}

	private function convertMinorAmountToMajorString($minorAmount, $currency = null) {

		$minor = max(0, intval($minorAmount));
		$digits = $this->getCurrencyDigits($currency);
		if ($digits <= 0) {

			return (string) $minor;

		}

		$divisor = intval(pow(10, $digits));
		$majorPart = intdiv($minor, $divisor);
		$minorPart = $minor % $divisor;
		return sprintf('%d.%0' . $digits . 'd', $majorPart, $minorPart);

	}

}
