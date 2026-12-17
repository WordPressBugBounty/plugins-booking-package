<?php

if (!defined('ABSPATH')) {
	exit;
}

require_once __DIR__ . '/AiAgentSchemas.php';

/**
 * AI Agent integration layer (Phase 1 & Phase 2A).
 *
 * Provides pure PHP helpers (discovery, availability, two-stage prepare/finalize booking),
 * idempotency control, audit logging with retention cleanup, WordPress Abilities API / MCP tools,
 * and public Agent REST API endpoints with strict kill-switch and opt-in checks.
 */
class booking_package_AiAgent {

	/** @var int */
	const QUOTE_TTL_SECONDS = 900;

	/** @var int */
	const IDEMPOTENCY_IN_PROGRESS_TTL = 60;

	/** @var int */
	const IDEMPOTENCY_COMPLETED_TTL = 86400;

	/** @var int */
	const CONFIRMATION_TTL_SECONDS = 900;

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

	/** @var booking_package_AiAgentAdmin|null */
	private $adminAssistant = null;

	/** @var array<int, int> */
	private $enqueuedFrontendCalendarKeys = array();

	/** @var bool */
	private $enqueuedFrontendGuestCancellation = false;

	/** @var array<int, string> */
	private static $allowedAiAgentModes = array('disabled', 'read_only', 'booking_enabled');

	/** @var array<int, string> */
	private static $allowedBookingContexts = array('public', 'member', 'admin');

	/** @var array<int, int> */
	private static $allowedRetentionDays = array(7, 14, 30, 60, 90, 180, 365);

	/** @var array<int, string> */
	private static $allowedPaymentTokenTypes = array(
		'stripe_payment_intent',
		'paypal_order',
		'stripe_spt',
		'agent_network_token',
	);

	/** @var array<int, string> */
	private static $agentPaymentTokenTypes = array(
		'stripe_spt',
		'agent_network_token',
	);

	/** @var array<int, string> */
	private static $allowedAdminEngines = array(
		'auto',
		'cloud_gemini',
		'cloud_openai',
		'cloud_claude',
		'local',
	);

	/** @var array<string, array<string, string>> */
	private static $adminCloudProviders = array(
		'gemini' => array(
			'label'        => 'Google AI Studio (Gemini API)',
			'consoleUrl'   => 'https://aistudio.google.com/',
			'consoleLabel' => 'Google AI Studio',
			'apiLabel'     => 'Gemini API',
			'defaultModel' => 'gemini-3.5-flash-lite',
		),
		'openai' => array(
			'label'        => 'OpenAI Platform (OpenAI API)',
			'consoleUrl'   => 'https://platform.openai.com/',
			'consoleLabel' => 'OpenAI Platform',
			'apiLabel'     => 'OpenAI API',
			'defaultModel' => 'gpt-4o-mini',
		),
		'claude' => array(
			'label'        => 'Claude Platform (Anthropic API)',
			'consoleUrl'   => 'https://platform.claude.com/',
			'consoleLabel' => 'Claude Platform',
			'apiLabel'     => 'Anthropic API',
			'defaultModel' => 'claude-haiku-4-5',
		),
	);

	/**
	 * Constructor.
	 *
	 * @param string                       $prefix       Plugin option/table prefix.
	 * @param string                       $pluginName   Plugin slug.
	 * @param array                        $currencies   Currency definitions map.
	 * @param string                       $userRoleName Member role name.
	 * @param booking_package_setting|null $setting      Optional setting instance.
	 */
	public function __construct($prefix, $pluginName, $currencies, $userRoleName = 'booking_package_user', $setting = null) {
		$this->prefix = (string) $prefix;
		$this->pluginName = (string) $pluginName;
		$this->currencies = is_array($currencies) ? $currencies : array();
		$this->userRoleName = (string) $userRoleName;
		if ($setting instanceof booking_package_setting) {
			$this->setting = $setting;
		} else {
			$this->setting = new booking_package_setting($this->prefix, $this->pluginName, $this->userRoleName);
		}
	}

	/**
	 * Check whether the top-level compile/runtime kill switch for public/external AI Agent is enabled.
	 *
	 * @return bool
	 */
	public static function isKillSwitchEnabled() {
		return defined('BOOKING_PACKAGE_ENABLE_AI_AGENT') && BOOKING_PACKAGE_ENABLE_AI_AGENT === true;
	}

	/**
	 * Check whether the independent compile/runtime kill switch for Dashboard Admin AI is enabled.
	 *
	 * @return bool
	 */
	public static function isAdminKillSwitchEnabled() {
		return defined('BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT') && BOOKING_PACKAGE_ENABLE_ADMIN_AI_AGENT === true;
	}

	/**
	 * Ensure booking_package_AiAgentAdmin is loaded before static calls or instantiation.
	 *
	 * @return void
	 */
	private function ensureAdminAssistantClassLoaded() {
		if (!class_exists('booking_package_AiAgentAdmin')) {
			require_once(plugin_dir_path(__FILE__) . 'AiAgentAdmin.php');
		}
	}

	/**
	 * Lazy-load the Dashboard Admin AI handler.
	 *
	 * @return booking_package_AiAgentAdmin
	 */
	public function getAdminAssistant() {
		if (!($this->adminAssistant instanceof booking_package_AiAgentAdmin)) {
			$this->ensureAdminAssistantClassLoaded();
			$this->adminAssistant = new booking_package_AiAgentAdmin(
				$this->prefix,
				$this->pluginName,
				$this->currencies,
				$this->userRoleName,
				$this->setting,
				$this
			);
		}
		return $this->adminAssistant;
	}

	/**
	 * Register WordPress hooks for Abilities API, Agent/Admin REST API, and audit log cleanup cron.
	 *
	 * @return void
	 */
	public function registerHooks() {
		$publicEnabled = self::isKillSwitchEnabled();
		$adminEnabled = self::isAdminKillSwitchEnabled();
		if (!$publicEnabled && !$adminEnabled) {
			return;
		}

		if ($publicEnabled) {
			add_action('wp_abilities_api_categories_init', array($this, 'registerAbilityCategories'));
			add_action('wp_abilities_api_init', array($this, 'registerAbilities'));
			add_filter('wp_ability_normalize_input', array($this, 'normalizeBookingGuests'), 10, 2);
			add_action('init', array($this, 'ensureAuditLogCleanupCron'));
			add_action('booking_package_ai_logs_cleanup', array($this, 'runAuditLogCleanupCron'));
			add_action('wp_head', array($this, 'outputDiscoveryLinkTag'));
			add_action('wp_head', array($this, 'outputWebMcpOriginTrialMetaTag'), 1);
		}

		if ($adminEnabled) {
			add_action('admin_head', array($this, 'outputWebMcpOriginTrialMetaTag'), 1);
		}

		add_action('rest_api_init', array($this, 'registerRestRoutes'));
		add_filter('rest_post_dispatch', array($this, 'addNoCacheHeadersToRestResponse'), 10, 3);
	}

	/**
	 * Enqueue the front-end WebMCP integration script on booking pages when strictly enabled.
	 *
	 * @param array<int, int|string> $calendarKeys Calendar keys embedded on the current page.
	 * @return bool True when enqueued, false when gated off.
	 */
	public function enqueueWebMcpFrontend($calendarKeys = array()) {
		if (!self::isKillSwitchEnabled() || is_admin()) {
			return false;
		}
		$settings = $this->getSettings();
		if (
			$settings['ai_agent_enabled'] !== 1
			|| $settings['ai_agent_webmcp_enabled'] !== 1
			|| $settings['ai_agent_public_read'] !== 1
		) {
			return false;
		}

		$normalizedKeys = array();
		foreach ((array) $calendarKeys as $ck) {
			$ckInt = intval($ck);
			if ($ckInt > 0 && !in_array($ckInt, $normalizedKeys, true)) {
				$normalizedKeys[] = $ckInt;
			}
		}

		$guestCancellationEnabled = $this->hasGuestCancellation($normalizedKeys);

		$mergedKeys = $this->enqueuedFrontendCalendarKeys;
		$mergedGuestCancellation = ($this->enqueuedFrontendGuestCancellation || $guestCancellationEnabled);
		$handle = 'booking-package-ai-agent-webmcp';
		$wpScripts = function_exists('wp_scripts') ? wp_scripts() : null;
		$hasExistingBefore = false;
		if ($wpScripts instanceof WP_Scripts) {
			$existingBefore = $wpScripts->get_data($handle, 'before');
			if (is_array($existingBefore) && !empty($existingBefore)) {
				$hasExistingBefore = true;
				foreach ($existingBefore as $inlineEntry) {
					if (!is_string($inlineEntry)) {
						continue;
					}
					if (preg_match('/window\.bookingPackageAiWebMcpConfig\s*=\s*(\{.*\})\s*;?\s*$/s', trim($inlineEntry), $matches) === 1) {
						$decodedPrev = json_decode($matches[1], true);
						if (is_array($decodedPrev)) {
							if (!empty($decodedPrev['guestCancellationEnabled'])) {
								$mergedGuestCancellation = true;
							}
							if (isset($decodedPrev['calendarKeys']) && is_array($decodedPrev['calendarKeys'])) {
								foreach ($decodedPrev['calendarKeys'] as $prevCk) {
									$prevCkInt = intval($prevCk);
									if ($prevCkInt > 0 && !in_array($prevCkInt, $mergedKeys, true)) {
										$mergedKeys[] = $prevCkInt;
									}
								}
							}
						}
					}
				}
			}
		}
		foreach ($normalizedKeys as $ckInt) {
			if (!in_array($ckInt, $mergedKeys, true)) {
				$mergedKeys[] = $ckInt;
			}
		}
		$this->enqueuedFrontendCalendarKeys = $mergedKeys;
		$this->enqueuedFrontendGuestCancellation = $mergedGuestCancellation;

		$scriptRelPath = 'js/AiAgentWebMcp.js';
		$scriptAbsPath = dirname(__DIR__) . '/' . $scriptRelPath;
		$scriptUrl = plugin_dir_url(dirname(__FILE__)) . $scriptRelPath;
		$headers = get_file_data(dirname(__DIR__) . '/index.php', array('version' => 'Version'));
		$version = $headers['version'] . '-' . (file_exists($scriptAbsPath) ? filemtime($scriptAbsPath) : 0);
		$schemaVersion = $headers['version'] . '-' . booking_package_AiAgentSchemas::getVersionHash();

		$webMcpConfig = array(
			'schemaUrl'                => add_query_arg('ver', $schemaVersion, rest_url('booking-package/v1/agent/webmcp-schemas')),
			'tools'                    => booking_package_AiAgentSchemas::getWebMcpSchemas(
				$settings['ai_agent_public_booking'] === 1,
				$mergedGuestCancellation
			),
			'restBaseUrl'              => untrailingslashit(rest_url('booking-package/v1/agent')),
			'publicBookingEnabled'     => ($settings['ai_agent_public_booking'] === 1),
			'guestCancellationEnabled' => $mergedGuestCancellation,
			'calendarKeys'             => $mergedKeys,
		);

		$inlineScript = 'window.bookingPackageAiWebMcpConfig = ' . wp_json_encode($webMcpConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';';
		wp_enqueue_script($handle, $scriptUrl, array(), $version, true);
		if ($hasExistingBefore && $wpScripts instanceof WP_Scripts) {
			$wpScripts->add_data($handle, 'before', array($inlineScript));
		} else {
			wp_add_inline_script($handle, $inlineScript, 'before');
		}

		return true;
	}

	/**
	 * Enqueue the Dashboard Admin AI Assistant & WebMCP script on Calendar Accounts and Users admin screens.
	 *
	 * @param bool|int $isExtensionsValid Whether a paid plan is active.
	 * @param string   $pageContext       Screen context ('calendars' or 'users').
	 * @return bool True when enqueued, false when gated off.
	 */
	public function enqueueWebMcpAdmin($isExtensionsValid = false, $pageContext = 'calendars') {
		if (!self::isAdminKillSwitchEnabled() || !is_admin() || !is_user_logged_in()) {
			return false;
		}
		if ($this->setting->verifyPermissionRules('calendarSettings') !== true) {
			return false;
		}

		$settings = $this->getSettings();
		$isEnabled = (intval($settings['ai_agent_admin_assistant_enabled']) === 1);
		$userId = get_current_user_id();
		$onboardingDismissed = (intval(get_user_meta($userId, $this->prefix . 'ai_admin_onboarding_dismissed', true)) === 1);

		$scriptRelPath = 'js/AiAgentAdminWebMcp.js';
		$scriptAbsPath = dirname(__DIR__) . '/' . $scriptRelPath;
		$scriptUrl = plugin_dir_url(dirname(__FILE__)) . $scriptRelPath;
		$headers = get_file_data(dirname(__DIR__) . '/index.php', array('version' => 'Version'));
		$version = $headers['version'] . '-' . (file_exists($scriptAbsPath) ? filemtime($scriptAbsPath) : 0);
		$schemaVersion = $headers['version'] . '-' . booking_package_AiAgentSchemas::versionHash();

		$currency = $this->getSiteCurrencyUpper();
		$cloudJsConfig = $this->getAdminCloudJsConfig();
		$adminAssistant = $this->getAdminAssistant();
		$messagingAppEnabled = $adminAssistant->isMessagingAppEnabled();
		$resolvedContext = ($pageContext === 'users') ? 'users' : 'calendars';
		$adminConfig = array(
			'schemaUrl'                 => add_query_arg('ver', $schemaVersion, rest_url('booking-package/v1/admin-ai/schemas')),
			'schemas'                   => booking_package_AiAgentSchemas::getSchemas(),
			'enabled'                   => $isEnabled,
			'pageContext'               => $resolvedContext,
			'restBaseUrl'               => untrailingslashit(rest_url('booking-package/v1/admin-ai')),
			'restNonce'                 => wp_create_nonce('wp_rest'),
			'aiSettingsUrl'             => admin_url('admin.php?page=' . $this->pluginName . '_setting_page&tab=aiAgentLink'),
			'onboardingDismissed'       => $onboardingDismissed,
			'userId'                    => $userId,
			'isExtensionsValid'         => ($isExtensionsValid === true || intval($isExtensionsValid) === 1),
			'managementUsersV2'         => $adminAssistant->isManagementUsersV2Enabled(),
			'notificationsForUser'      => $adminAssistant->isNotificationsForUserEnabled(),
			'expirationDateForTax'      => $adminAssistant->isTaxExpirationDateEnabled(),
			'guestForDayOfTheWeekRates' => $adminAssistant->isGuestDayOfTheWeekRatesEnabled(),
			'groupOfInputField'         => $adminAssistant->isGroupOfInputFieldEnabled(),
			'stopService'               => $adminAssistant->isStopServiceEnabled(),
			'messagingApp'              => $messagingAppEnabled,
			'currency'                  => $currency,
			'currencyDigits'            => $this->getIsoDigits($currency),
			'locale'                    => get_user_locale(),
			'defaultEngine'             => $cloudJsConfig['defaultEngine'],
			'cloudProviders'            => $cloudJsConfig['cloudProviders'],
			'i18n'                => array(
				'schedules' => __('Schedules', 'booking-package'),
				'holidays' => __('Regular Holidays', 'booking-package'),
				'formFields' => __('Form Fields', 'booking-package'),
				'services' => __('Services', 'booking-package'),
				'guests' => __('Guests', 'booking-package'),
				'coupons' => __('Coupons', 'booking-package'),
				'hotelOptions' => __('Options', 'booking-package'),
				'taxes' => __('Extra Charges | Taxes', 'booking-package'),
				'notifications' => __('Notifications', 'booking-package'),
				'appendFields' => __('Append fields', 'booking-package'),
				'addHoliday' => __('Add holiday', 'booking-package'),
				'removeHoliday' => __('Remove holiday', 'booking-package'),
				'saveError' => __('Could not save changes.', 'booking-package'),
				'instructions' => __('What would you like to set up?', 'booking-package'),
				'generate' => __('Send', 'booking-package'),
				'preparing' => __('Loading model into memory…', 'booking-package'),
				'downloading' => __('Downloading the model…', 'booking-package'),
				'generating' => __('Generating response…', 'booking-package'),
				'instructionRequired' => __('Enter instructions before generating a preview.', 'booking-package'),
				'chatUser' => __('You', 'booking-package'),
				'chatAssistant' => __('AI Assistant', 'booking-package'),
				'chatAssistantCloud' => __('Cloud AI', 'booking-package'),
				'chatAssistantLocal' => __('Local Browser AI', 'booking-package'),
				'historyLabel' => __('Conversation with AI assistant', 'booking-package'),
				'engineLabel' => __('AI Engine', 'booking-package'),
				'engineCloudGemini' => __('Cloud AI: Google Gemini API', 'booking-package'),
				'engineCloudOpenai' => __('Cloud AI: OpenAI API', 'booking-package'),
				'engineCloudClaude' => __('Cloud AI: Anthropic Claude API', 'booking-package'),
				'engineLocal' => __('Local Browser AI', 'booking-package'),
				'stopGeneration' => __('Stop', 'booking-package'),
				'stopped' => __('Generation stopped.', 'booking-package'),
				'modelReady' => __('Browser AI is ready.', 'booking-package'),
				'elapsed' => __('%ds', 'booking-package'),
				'reviewDraft' => __('Review the preview below. Nothing has been saved.', 'booking-package'),
				'prepareFailed' => __('The browser could not start the model. Try again or paste JSON below.', 'booking-package'),
				'generationFailed' => __('Generation failed. Try again or paste JSON below.', 'booking-package'),
				'invalidDraft' => __('The response did not contain usable JSON for this tab. Edit or paste JSON below.', 'booking-package'),
				'generationTimeout' => __('Browser AI timed out. Try again or paste JSON below.', 'booking-package'),
				'manualMode' => __('Review JSON or use an external AI assistant', 'booking-package'),
				'schedulesExample' => __('Create hourly slots next Monday 09:00-17:00 (capacity 2), pause a date with paused, set capacity to 0, delete unbooked slots, or schedule a publish date.', 'booking-package'),
				'schedulesHotelExample' => __('Set room availability to 5 rooms at 12000 nightlyRate next week, pause rooms on Friday, delete unbooked dates, or schedule a publish date.', 'booking-package'),
				'holidaysExample' => __('Mark every Sunday next month as a regular holiday.', 'booking-package'),
				'formFieldsExample' => __('Add an optional text field for dietary preferences, or replace custom fields.', 'booking-package'),
				'servicesExample' => __('Add a free 30-minute consultation.', 'booking-package'),
				'guestsExample' => __('Add an Adults guest selector for 1 to 4 guests.', 'booking-package'),
				'couponsExample' => __('Create a 10% discount coupon SUMMER10 for all customers.', 'booking-package'),
				'hotelOptionsExample' => __('Add an optional Breakfast option priced at 1500 per adult.', 'booking-package'),
				'taxesExample' => __('Add a 10% exclusive consumption tax applied per booking.', 'booking-package'),
				'taxesDayExample' => __('Add a 10% exclusive consumption tax.', 'booking-package'),
				'notificationsExample' => __('Enable booking approved email with a confirmation subject and body.', 'booking-package'),
				'schedulesHintDay' => __('Supports: creating/updating time slots, weekly schedule templates (weekdays 0-6, times/startTime, title, capacity, deadlineTime, paused), pausing/resuming (paused), setting capacity to 0, deleting unbooked slots, and scheduling publish dates (publishAt). nightlyRate is not used on Day calendars.', 'booking-package'),
				'schedulesHintHotel' => __('Supports: creating/updating daily rooms and nightlyRate, pausing/resuming (paused), setting rooms to 0, deleting unbooked dates, and scheduling publish dates (publishAt).', 'booking-package'),
				'holidaysHint' => __('Supports: adding or removing regular holidays by specific dates or date range and weekdays.', 'booking-package'),
				'formFieldsHint' => __('Supports: appending new custom fields (mode: append) or replacing all custom fields while keeping system fields (mode: replace_custom).', 'booking-package'),
				'servicesHint' => __('Supports: creating new services or updating existing services by serviceKey.', 'booking-package'),
				'servicesHintOptions' => __('Supports: creating new services (with options) or updating existing services by serviceKey.', 'booking-package'),
				'guestsHint' => __('Supports: creating new guest selectors (guestType: adult or child, countTowardCapacity: true or false) or updating existing guests by guestKey.', 'booking-package'),
				'guestsHintDay' => __('Supports: creating new guest selectors (countTowardCapacity: true or false) or updating existing guests by guestKey.', 'booking-package'),
				'guestsHintHotel' => __('Supports: creating new guest selectors (guestType: adult or child) or updating existing guests by guestKey.', 'booking-package'),
				'couponsHint' => __('Supports: creating fixed or percentage coupons or updating existing coupons by couponKey.', 'booking-package'),
				'hotelOptionsHint' => __('Supports: creating or updating hotel options with adultPrice, childPrice, and roomPrice.', 'booking-package'),
				'taxesHintDay' => __('Supports: creating or updating extra charges or taxes (taxMode: exclusive/inclusive, calculationMethod: fixed/percentage).', 'booking-package'),
				'taxesHintHotel' => __('Supports: creating or updating extra charges or taxes with calculationBasis (per_room/per_guest) and pricingBasis (per_day/per_booking/per_booking_per_guest).', 'booking-package'),
				'notificationsHint' => $messagingAppEnabled
					? __('Supports: enabling, disabling, or editing email and SMS notification templates by mailId.', 'booking-package')
					: __('Supports: enabling, disabling, or editing email notification templates by mailId.', 'booking-package'),
				'slotDraftOne' => __('The draft includes one slot on {dates} with capacity {capacity}.', 'booking-package'),
				'slotDraftMany' => __('The draft includes {count} slots ({dates}) with capacity {capacity}.', 'booking-package'),
				'slotStart' => __('The start time is {times}.', 'booking-package'),
				'slotWindow' => __('The scheduling window runs from {start} to {end}.', 'booking-package'),
				'slotStarts' => __('Slot start times are {times}.', 'booking-package'),
				'holidayAddOne' => __('The draft adds a holiday on {dates}.', 'booking-package'),
				'holidayAddMany' => __('The draft adds {count} holidays on {dates}.', 'booking-package'),
				'holidayRemoveOne' => __('The draft removes the holiday on {dates}.', 'booking-package'),
				'holidayRemoveMany' => __('The draft removes {count} holidays on {dates}.', 'booking-package'),
				'fieldAddOne' => __('The draft adds the field “{names}”.', 'booking-package'),
				'fieldAddMany' => __('The draft adds {count} fields ({names}).', 'booking-package'),
				'fieldReplaceOne' => __('The draft replaces the custom fields with “{names}”.', 'booking-package'),
				'fieldReplaceMany' => __('The draft replaces the custom fields with {count} fields ({names}).', 'booking-package'),
				'serviceDraftOne' => __('The draft includes one service, {services}.', 'booking-package'),
				'serviceDraftMany' => __('The draft includes {count} services. {services}.', 'booking-package'),
				'guestDraftOne' => __('The draft includes one guest setting, {items}.', 'booking-package'),
				'guestDraftMany' => __('The draft includes {count} guest settings ({items}).', 'booking-package'),
				'couponDraftOne' => __('The draft includes one coupon, {items}.', 'booking-package'),
				'couponDraftMany' => __('The draft includes {count} coupons ({items}).', 'booking-package'),
				'hotelOptionDraftOne' => __('The draft includes one hotel option, {items}.', 'booking-package'),
				'hotelOptionDraftMany' => __('The draft includes {count} hotel options ({items}).', 'booking-package'),
				'taxDraftOne' => __('The draft includes one charge or tax, {items}.', 'booking-package'),
				'taxDraftMany' => __('The draft includes {count} charges or taxes ({items}).', 'booking-package'),
				'notificationDraftOne' => __('The draft updates one notification template ({items}).', 'booking-package'),
				'notificationDraftMany' => __('The draft updates {count} notification templates ({items}).', 'booking-package'),
				'servicePriced' => __('{name} ({minutes} min, {price})', 'booking-package'),
				'serviceUnpriced' => __('{name} ({minutes} min, price unchanged)', 'booking-package'),
				'summaryMore' => __('{items} and {count} more', 'booking-package'),
				'unsupportedTitle' => __('AI Assistant unavailable', 'booking-package'),
				'unsupportedMessage' => __('Configure a Cloud AI API key (Gemini, OpenAI, or Claude) in General Settings > AI Agent, or use a browser that supports built-in AI or WebMCP.', 'booking-package'),
				'serviceWarning' => __('Service options, expiration dates, and multiple service selection require a paid plan.', 'booking-package'),
				'serviceExpirationPaidError' => __('Service expiration date settings require a paid plan subscription.', 'booking-package'),
				'servicesDayOnlyError' => __('Services are only supported on Day calendars.', 'booking-package'),
				'couponsDayOnlyError' => __('Coupons are only supported on Day calendars.', 'booking-package'),
				'hotelOptionsHotelOnlyError' => __('Hotel options are only supported on Hotel calendars.', 'booking-package'),
				'invalidHolidayAction' => __('Invalid action: must be "add" or "remove" (omit action to default to "add").', 'booking-package'),
				'freePlanSingleDayError' => __('Free plan allows single-day schedule generation only. Limit dates to one day or upgrade to a paid plan.', 'booking-package'),
				'guestsDayFreeWarn' => __('Free Plan Notice: Paid extra guest charges, price levels (price2-price6), and quantity-based price adjustments require a paid plan.', 'booking-package'),
				'guestsHotelHolidayFreeWarn' => __('Free Plan Notice: Holiday guest rate surcharges require a paid plan.', 'booking-package'),
				'guestsPaidError' => __('Selected guest pricing options require a paid plan subscription.', 'booking-package'),
				'couponsFreeWarn' => __('Free Plan Notice: Coupon expiration date settings require a paid plan subscription.', 'booking-package'),
				'couponsPaidError' => __('Coupon expiration date settings require a paid plan subscription.', 'booking-package'),
				'hotelOptionsPaidWarn' => __('Paid Plan Required: Adding or updating Hotel options requires a paid plan subscription.', 'booking-package'),
				'taxesPaidWarn' => __('Paid Plan Required: Adding or updating Extra Charges and Taxes requires a paid plan subscription.', 'booking-package'),
				'notificationsFreeWarn' => $messagingAppEnabled
					? __('Free Plan Notice: Booking reminder (booking_reminder_notification) and SMS notifications require a paid plan subscription.', 'booking-package')
					: __('Free Plan Notice: Booking reminder (booking_reminder_notification) requires a paid plan subscription.', 'booking-package'),
				'notificationsFreeWarnNoSms' => __('Free Plan Notice: Booking reminder (booking_reminder_notification) requires a paid plan subscription.', 'booking-package'),
				'notificationsPaidError' => $messagingAppEnabled
					? __('Booking reminder and SMS notifications require a paid plan subscription.', 'booking-package')
					: __('Booking reminder notifications require a paid plan subscription.', 'booking-package'),
				'colKey' => __('Key', 'booking-package'),
				'colTarget' => __('Target', 'booking-package'),
				'colMethod' => __('Method', 'booking-package'),
				'colValue' => __('Value', 'booking-package'),
				'colRange' => __('Range', 'booking-package'),
				'colScope' => __('Scope', 'booking-package'),
				'colCode' => __('Code', 'booking-package'),
				'colLimited' => __('Usage', 'booking-package'),
				'colTaxMode' => __('Tax Mode', 'booking-package'),
				'colMailId' => __('Template', 'booking-package'),
				'colSubject' => __('Subject', 'booking-package'),
				'colEnableEmail' => __('Email', 'booking-package'),
				'colEnableSms' => __('SMS', 'booking-package'),
				'colFormat' => __('Format', 'booking-package'),
				'colExpiration' => __('Expiration', 'booking-package'),
				'colSaveUserInput' => __('Save Input', 'booking-package'),
				'colAvailableHours' => __('Hours', 'booking-package'),
				'colCountCapacity' => __('Capacity', 'booking-package'),
				'colPriceLevel' => __('Price Level', 'booking-package'),
				'colMultiplyPrices' => __('Qty Adjust', 'booking-package'),
				'colNotifyAdmin' => __('Admin', 'booking-package'),
				'colAttachIcal' => __('iCal', 'booking-package'),
				'colContent' => __('Content', 'booking-package'),
				'metaCalendarLabel' => __('Calendar', 'booking-package'),
				'metaTabLabel' => __('Tab', 'booking-package'),
				'metaTypeLabel' => __('Type', 'booking-package'),
				'metaPlanLabel' => __('Plan', 'booking-package'),
				'metaPlanPaid' => __('Paid', 'booking-package'),
				'metaPlanFree' => __('Free', 'booking-package'),
				'invalidPreview' => __('Check the JSON for the selected tab.', 'booking-package'),
				'invalidFormMode' => __('Invalid mode: must be "append" or "replace_custom".', 'booking-package'),
				'fieldId' => __('ID', 'booking-package'),
				'itemName' => __('Name', 'booking-package'),
				'itemType' => __('Type', 'booking-package'),
				'required' => __('Required', 'booking-package'),
				'active' => __('Active', 'booking-package'),
				'choices' => __('Options', 'booking-package'),
				'replaceWarning' => __('This will replace all custom fields. System fields are preserved.', 'booking-package'),
				'serviceKey' => __('Service ID', 'booking-package'),
				'minutes' => __('Minutes', 'booking-package'),
				'description' => __('Description', 'booking-package'),
				'saved' => __('Saved changes. Items processed', 'booking-package'),
				'buttonLabel'           => __('AI Assistant', 'booking-package'),
				'offBadge'              => __('OFF', 'booking-package'),
				'helpButtonTitle'       => __('Show AI Assistant guide', 'booking-package'),
				'disabledTitle'         => __('Dashboard AI Assistant is Disabled', 'booking-package'),
				'disabledMessage'       => __('Enable Dashboard AI Assistant in General Settings > AI Agent to use AI-assisted configuration.', 'booking-package'),
				'openSettingsLink'      => __('Open General Settings > AI Agent', 'booking-package'),
				'close'                 => __('Close', 'booking-package'),
				'onboardingTitle'       => __('AI Calendar Assistant', 'booking-package'),
				'onboardingBody'        => __('Set up schedules, holidays, form fields, services, guests, coupons, options, taxes and notifications using Cloud AI (Gemini, OpenAI, Claude) or browser AI.', 'booking-package'),
				'tryItNow'              => __('Try It Now', 'booking-package'),
				'modalTitle'            => __('AI Bulk Assistant', 'booking-package'),
				'modalHelpTitle'        => __('How the AI Assistant Works', 'booking-package'),
				'modalHelpBody'         => __('Review the active calendar and tab shown above. Use Cloud AI or browser AI when available, or copy the prompt and paste the JSON response. Review the preview, check the confirmation box and select Confirm & Apply to save.', 'booking-package'),
				'userFormFields'        => __('Form Fields', 'booking-package'),
				'userNotifications'     => __('Notifications', 'booking-package'),
				'userSettings'          => __('Settings', 'booking-package'),
				'userTargetLabel'       => __('Users Management', 'booking-package'),
				'usersOnboardingTitle'  => __('AI Users Assistant', 'booking-package'),
				'usersOnboardingBody'   => __('Set up user registration form fields and user notification emails using Cloud AI (Gemini, OpenAI, Claude) or browser AI.', 'booking-package'),
				'userModalHelpBody'     => __('Review the active Users tab shown above. Use Cloud AI or browser AI when available, or copy the prompt and paste the JSON response. Review the preview, check the confirmation box and select Confirm & Apply to save.', 'booking-package'),
				'userFormFieldsExample' => __('Add an optional company text field or update placeholder text for existing user fields.', 'booking-package'),
				'userNotificationsExample' => __('Enable the user registration notification email and customize its subject and body.', 'booking-package'),
				'userSettingsExample'   => __('Allow user accounts, enable customer registration, and require email verification.', 'booking-package'),
				'userFormFieldsHint'    => __('Supports: appending custom fields (mode: append), updating existing fields (mode: update), or replacing custom fields while keeping user_login/user_email/user_pass (mode: replace_custom).', 'booking-package'),
				'userNotificationsHint' => __('Supports: enabling, disabling, or editing user registration, update, and deletion email templates by mailId.', 'booking-package'),
				'userSettingsHint'      => __('Supports: enabling or disabling user account management flags (paid plan required). Omit unchanged settings to preserve current values.', 'booking-package'),
				'userSettingsPaidWarn'  => __('Paid Plan Required: Updating Users > Settings requires a paid plan subscription.', 'booking-package'),
				'userFormFieldsDisabledWarn' => __('Custom user form fields are disabled in this configuration (only system fields user_login, user_email, and user_pass are permitted).', 'booking-package'),
				'userFormFieldsUpdate'  => __('Update fields', 'booking-package'),
				'colSettingKey'         => __('Setting', 'booking-package'),
				'colNewValue'           => __('New Value', 'booking-package'),
				'colCurrentValue'       => __('Current Value', 'booking-package'),
				'loadingUsersState'     => __('Loading user settings...', 'booking-package'),
				'loadingState'          => __('Loading calendar state...', 'booking-package'),
				'sharedCalendarWarn'    => __('This calendar shares schedules from another calendar and cannot be edited directly.', 'booking-package'),
				'freePlanWarn'          => __('Free Plan Notice: Multi-day bulk schedule generation requires a paid plan subscription. Single-day updates remain available.', 'booking-package'),
				'envCloudBadge'         => __('Cloud AI: {provider}', 'booking-package'),
				'envCloudDesc'          => __('Generates structured JSON drafts via your configured Cloud AI API key on the server. Review the preview before saving.', 'booking-package'),
				'envWebMcpBadge'        => __('WebMCP Tools Registered (Experimental)', 'booking-package'),
				'envWebMcpDesc'         => __('Supported external browser extensions can invoke registered tools, while standard browser sidebars may not trigger them automatically.', 'booking-package'),
				'envBuiltInBadge'       => __('Local Browser AI', 'booking-package'),
				'envBuiltInDesc'        => __('Browser AI runs locally on your computer and may fail on complex or nested JSON settings, or take a while depending on your device and workload. If generation fails, use Cloud AI or the external AI assistant section below.', 'booking-package'),				
				'envStandardBadge'      => __('Copy & Paste AI Workflow', 'booking-package'),
				'envStandardDesc'       => __('Step 1: Copy the prompt -> Step 2: Send it to your external AI -> Step 3: Paste the returned JSON below.', 'booking-package'),
				'promptSectionTitle'    => __('1. Copy Prompt for AI Assistant', 'booking-package'),
				'copyPrompt'            => __('Copy Prompt', 'booking-package'),
				'jsonSectionTitle'      => __('2. Paste AI JSON Response', 'booking-package'),
				'jsonPlaceholder'       => __('Paste the JSON response (Markdown code blocks such as ```json ... ``` and surrounding text are automatically cleaned)...', 'booking-package'),
				'overwriteLabel'        => __('Overwrite existing unbooked slots at matching dates/times', 'booking-package'),
				'previewButton'         => __('Preview Changes', 'booking-package'),
				'previewSummary'        => __('Preview Summary', 'booking-package'),
				'totalLabel'            => __('Total', 'booking-package'),
				'newLabel'              => __('New', 'booking-package'),
				'updateLabel'           => __('Update', 'booking-package'),
				'deleteLabel'           => __('Delete', 'booking-package'),
				'protectedLabel'        => __('Protected (Booked)', 'booking-package'),
				'skippedLabel'          => __('Skipped', 'booking-package'),
				'colDate'               => __('Date', 'booking-package'),
				'colTime'               => __('Time', 'booking-package'),
				'colTitle'              => __('Title', 'booking-package'),
				'colCapacity'           => __('Capacity', 'booking-package'),
				'colRooms'              => __('Rooms', 'booking-package'),
				'colCost'               => __('Cost', 'booking-package'),
				'colNightlyRate'        => __('Nightly Rate', 'booking-package'),
				'colDeadline'           => __('Deadline (min)', 'booking-package'),
				'colPaused'             => __('Paused', 'booking-package'),
				'colPublishAt'          => __('Publish At', 'booking-package'),
				'colStatus'             => __('Action', 'booking-package'),
				'statusNew'             => __('Create', 'booking-package'),
				'statusUpdate'          => __('Update', 'booking-package'),
				'statusDelete'          => __('Delete', 'booking-package'),
				'statusProtected'       => __('Protected (Booked)', 'booking-package'),
				'statusSkip'            => __('Skip (Existing)', 'booking-package'),
				'conflictPolicyErrorWarn' => __('conflictPolicy is set to "error": applying will be rejected (409) because one or more target slots have active bookings.', 'booking-package'),
				'stopYes'               => __('Yes', 'booking-package'),
				'publishClear'          => __('Immediate (Clear)', 'booking-package'),
				'confirmCheckboxLabel'  => __('I have reviewed the preview above and confirm applying these changes.', 'booking-package'),
				'applyButton'           => __('Confirm & Apply', 'booking-package'),
				'applyingButton'        => __('Applying...', 'booking-package'),
				'applySuccess'          => __('Bulk update completed.', 'booking-package'),
				'parseErrorPrefix'      => __('Could not parse JSON:', 'booking-package'),
				'noCalendarSelected'    => __('Please select a calendar first.', 'booking-package'),
				'confirmRequired'       => __('Please check the confirmation box before applying.', 'booking-package'),
				'fieldRefToggle'        => __('Show configurable fields & values', 'booking-package'),
				'fieldRefCurrentLabel'  => __('Current settings', 'booking-package'),
				'fieldRefMore'          => __('+{count} more', 'booking-package'),
				'fieldRefEmpty'         => __('None configured yet', 'booking-package'),
				'fieldRefOn'            => __('ON', 'booking-package'),
				'fieldRefOff'           => __('OFF', 'booking-package'),
				'fieldRefNoteLabel'     => __('Note', 'booking-package'),
				'fieldRefDatesLabel'    => __('Target Dates', 'booking-package'),
				'fieldRefSchedulesDatesPaid' => __('Date range (YYYY-MM-DD), weekdays (Sun-Sat), skip regular holidays', 'booking-package'),
				'fieldRefSchedulesDatesFree' => __('Single date only (Free plan), skip regular holidays', 'booking-package'),
				'fieldRefTimeIntervalLabel' => __('Time & Interval', 'booking-package'),
				'fieldRefTimeIntervalVal' => __('Start time, end time, interval (min), break times', 'booking-package'),
				'fieldRefSlotSettingsLabel' => __('Slot Settings', 'booking-package'),
				'fieldRefSlotSettingsVal' => __('Title, capacity (0 = closed), booking deadline (min)', 'booking-package'),
				'fieldRefRoomsRateLabel' => __('Rooms & Rate', 'booking-package'),
				'fieldRefRoomsRateVal'  => __('Available rooms (0 = closed), nightly rate', 'booking-package'),
				'fieldRefActionsPublishLabel' => __('Actions & Publish', 'booking-package'),
				'fieldRefActionsPublishVal' => __('Create / update / pause / resume / delete unbooked slots, scheduled publish date & time', 'booking-package'),
				'fieldRefSchedulesSummary' => __('Existing slots (30d): {slots} / Regular holidays: {holidays}', 'booking-package'),
				'fieldRefSchedulesDaySummary' => __('Existing slots (30d): {slots} / Weekly templates: {templates} / Regular holidays: {holidays}', 'booking-package'),
				'fieldRefSchedulesNote' => __('Booked slots cannot be deleted.', 'booking-package'),
				'fieldRefWeeklyTemplatesLabel' => __('Weekly Templates', 'booking-package'),
				'fieldRefWeeklyTemplatesVal' => __('Weekdays (Sun-Sat), times or time window with break times, title, capacity, booking deadline (min), pause, delete', 'booking-package'),
				'fieldRefWeeklyTemplatesNote' => __('Updating weekly schedule templates does not automatically modify existing date-specific schedules.', 'booking-package'),
				'colWeekday'            => __('Weekday', 'booking-package'),
				'colDateWeekday'        => __('Date / Weekday', 'booking-package'),
				'weekdaySun'            => __('Sun', 'booking-package'),
				'weekdayMon'            => __('Mon', 'booking-package'),
				'weekdayTue'            => __('Tue', 'booking-package'),
				'weekdayWed'            => __('Wed', 'booking-package'),
				'weekdayThu'            => __('Thu', 'booking-package'),
				'weekdayFri'            => __('Fri', 'booking-package'),
				'weekdaySat'            => __('Sat', 'booking-package'),
				'weeklyTemplateDraftOne' => __('The draft includes one weekly template slot ({weekdays} {times}).', 'booking-package'),
				'weeklyTemplateDraftMany' => __('The draft includes {count} weekly template slots ({weekdays}, {times}).', 'booking-package'),
				'fieldRefHolidayActionLabel' => __('Action', 'booking-package'),
				'fieldRefHolidayActionVal' => __('Add or remove regular holidays', 'booking-package'),
				'fieldRefHolidayDatesVal' => __('Specific dates or date range (up to 366 days) with weekdays (Sun-Sat)', 'booking-package'),
				'fieldRefModeLabel'     => __('Update Mode', 'booking-package'),
				'fieldRefFormModeVal'   => __('Add new custom fields / Replace all custom fields', 'booking-package'),
				'fieldRefUserFormModeVal' => __('Add new custom fields / Update existing fields / Replace all custom fields', 'booking-package'),
				'fieldRefFieldSettingsLabel' => __('Field Settings', 'booking-package'),
				'fieldRefFieldSettingsVal' => __('Label, field type (Text / Select / Checkbox / Radio / Textarea), options list', 'booking-package'),
				'fieldRefVisibilityLabel' => __('Visibility & Rules', 'booking-package'),
				'fieldRefFormVisibilityVal' => __('Active (On / Off), required (Yes / No / Front-end only), display target (All / Customers / Users), save user input', 'booking-package'),
				'fieldRefUserFormVisibilityVal' => __('Active (On / Off), required (Yes / No), placeholder, description, link URL', 'booking-package'),
				'fieldRefExtraAttrLabel' => __('Extra Attributes', 'booking-package'),
				'fieldRefExtraAttrVal'  => __('Placeholder, description, link URL, special roles (Name / Email / SMS / Location / Terms)', 'booking-package'),
				'fieldRefFieldGroupLabel' => __('Field Group', 'booking-package'),
				'fieldRefFieldGroupVal' => __('Optional group assignment', 'booking-package'),
				'fieldRefFormNote'      => __('System fields are preserved and cannot be deleted.', 'booking-package'),
				'fieldRefUserFormNote'  => __('System fields (username, email, password) cannot be deleted or disabled.', 'booking-package'),
				'fieldRefBasicLabel'    => __('Basic Settings', 'booking-package'),
				'fieldRefServicesBasicVal' => __('Name, description, active (On / Off), display target (All / Customers / Users), base price, duration (min)', 'booking-package'),
				'fieldRefPaidOptionsLabel' => __('Paid Plan Options', 'booking-package'),
				'fieldRefServicesPaidVal' => __('Expiration period, price tiers (Price 2-6), available hours by weekday, allow multiple options, nested service options (name, extra minutes, price)', 'booking-package'),
				'fieldRefAvailabilityRuleLabel' => __('Availability Rules', 'booking-package'),
				'fieldRefAvailabilityRuleVal' => __('Always available / Stop when booked / Stop when unbooked / Booking limit (per day, time slot, or start time)', 'booking-package'),
				'fieldRefGuestsBasicVal' => __('Name, description, active (On / Off), required (Yes / No)', 'booking-package'),
				'fieldRefGuestTypeLabel' => __('Guest Type', 'booking-package'),
				'fieldRefGuestTypeVal'  => __('Adult / Child', 'booking-package'),
				'fieldRefOptionPricingLabel' => __('Choices & Pricing', 'booking-package'),
				'fieldRefGuestsHotelDowPaidVal' => __('Count, label, daily rates (Mon-Sun, day before holiday, holiday)', 'booking-package'),
				'fieldRefGuestsHotelDowFreeVal' => __('Count, label, daily rates (Mon-Sun)', 'booking-package'),
				'fieldRefGuestsHotelFlatVal' => __('Count, label, extra charge', 'booking-package'),
				'fieldRefGuestsDayCapPaidVal' => __('Count toward capacity (Yes / No), choices (count, label, extra charge)', 'booking-package'),
				'fieldRefGuestsDayCapFreeVal' => __('Count toward capacity (Yes / No), choices (count, label; extra charge is 0 on Free plan)', 'booking-package'),
				'fieldRefPriceAdjustLabel' => __('Price Adjustments', 'booking-package'),
				'fieldRefPriceAdjustVal' => __('Price tier (Base / Price 2-6), multiply service price, multiply extra charge', 'booking-package'),
				'fieldRefCouponsBasicVal' => __('Coupon code, name, description, active (On / Off)', 'booking-package'),
				'fieldRefTargetLimitLabel' => __('Target & Limit', 'booking-package'),
				'fieldRefTargetLimitVal' => __('Target (Customers / Users), usage limit (Unlimited / Once per user)', 'booking-package'),
				'fieldRefDiscountLabel' => __('Discount', 'booking-package'),
				'fieldRefDiscountVal'   => __('Discount type (Fixed amount / Percentage), discount value (0-100% for percentage)', 'booking-package'),
				'fieldRefExpirationLabel' => __('Expiration Period', 'booking-package'),
				'fieldRefExpirationVal' => __('Enable expiration (On / Off), start date, end date', 'booking-package'),
				'fieldRefHotelOptPricingLabel' => __('Pricing Rules', 'booking-package'),
				'fieldRefHotelOptPricingVal' => __('Pricing basis (Per day / Per booking), calculation basis (Per guest / Per room)', 'booking-package'),
				'fieldRefHotelOptChoicesLabel' => __('Option Choices', 'booking-package'),
				'fieldRefHotelOptChoicesVal' => __('Label, adult price, child price, room price', 'booking-package'),
				'fieldRefTaxesBasicVal' => __('Name, active (On / Off), category (Tax / Surcharge)', 'booking-package'),
				'fieldRefCalculationLabel' => __('Calculation', 'booking-package'),
				'fieldRefTaxesCalcVal'  => __('Tax mode (Exclusive / Inclusive; Surcharge is always Inclusive), calculation method (Fixed amount / Percentage), value', 'booking-package'),
				'fieldRefHotelScopeLabel' => __('Hotel Scope', 'booking-package'),
				'fieldRefHotelScopeVal' => __('Calculation basis (Per room / Per guest), pricing basis (Per day / Per booking / Per booking per guest)', 'booking-package'),
				'fieldRefTargetEmailsLabel' => __('Target Emails', 'booking-package'),
				'fieldRefNotifEmailsPaidVal' => __('New booking, approved, pending, updated, reminder, cancellation, deleted', 'booking-package'),
				'fieldRefNotifEmailsFreeVal' => __('New booking, approved, pending, updated, cancellation, deleted', 'booking-package'),
				'fieldRefUserNotifEmailsVal' => __('User registration, profile updated, account deleted', 'booking-package'),
				'fieldRefDeliveryLabel' => __('Delivery Settings', 'booking-package'),
				'fieldRefNotifDeliveryVal' => __('Enable email (On / Off), format (HTML / Plain text), notify administrator, attach iCalendar (not available for cancellation/deleted)', 'booking-package'),
				'fieldRefUserNotifDeliveryVal' => __('Enable email (On / Off), notify administrator, format (HTML / Plain text)', 'booking-package'),
				'fieldRefSmsLabel'      => __('SMS Notification', 'booking-package'),
				'fieldRefSmsVal'        => __('Enable SMS (On / Off)', 'booking-package'),
				'fieldRefMessageContentLabel' => __('Message Content', 'booking-package'),
				'fieldRefNotifContentVal' => __('User subject & body, admin subject & body, iCalendar subject, location & body', 'booking-package'),
				'fieldRefUserNotifContentVal' => __('User subject & body, admin subject & body', 'booking-package'),
				'fieldRefNotifNote'     => __('Updating an email body replaces the entire existing message. Omit body to keep current text.', 'booking-package'),
				'fieldRefUserNotifDisabledNote' => __('User notifications are disabled in this configuration.', 'booking-package'),
				'fieldRefMailNew'       => __('New Booking', 'booking-package'),
				'fieldRefMailApproved'  => __('Approved', 'booking-package'),
				'fieldRefMailPending'   => __('Pending', 'booking-package'),
				'fieldRefMailUpdated'   => __('Updated', 'booking-package'),
				'fieldRefMailReminder'  => __('Reminder', 'booking-package'),
				'fieldRefMailCancelled' => __('Cancellation', 'booking-package'),
				'fieldRefMailDeleted'   => __('Deleted', 'booking-package'),
				'fieldRefMailUserRegistered' => __('Registration', 'booking-package'),
				'fieldRefMailUserUpdated' => __('Profile Updated', 'booking-package'),
				'fieldRefMailUserDeleted' => __('Account Deleted', 'booking-package'),
			),
		);

		wp_enqueue_script('booking-package-ai-agent-admin-webmcp', $scriptUrl, array(), $version, true);
		wp_add_inline_script(
			'booking-package-ai-agent-admin-webmcp',
			'window.bookingPackageAiAdminConfig = ' . wp_json_encode($adminConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';',
			'before'
		);

		return true;
	}

	/**
	 * Output a non-intrusive machine-readable AI Agent discovery link in the document head
	 * when AI Agent integration and public read access are enabled.
	 *
	 * @return void
	 */
	public function outputDiscoveryLinkTag() {
		if (!self::isKillSwitchEnabled() || is_admin()) {
			return;
		}
		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_public_read'] !== 1) {
			return;
		}
		printf(
			'<link rel="alternate" type="application/json" title="%s" href="%s" />' . "\n",
			esc_attr('Booking Package AI Agent API'),
			esc_url(rest_url('booking-package/v1/agent/openapi.json'))
		);
	}

	/**
	 * Sanitize a Chrome Origin Trial token (supports pasting either a raw Base64 token or a full <meta> tag).
	 *
	 * @param mixed $rawValue Raw user input.
	 * @return string Sanitized Origin Trial token, or empty string if invalid.
	 */
	public static function sanitizeOriginTrialToken($rawValue) {
		if (!is_string($rawValue)) {
			return '';
		}
		$value = trim($rawValue);
		if ($value === '') {
			return '';
		}
		if (stripos($value, '<meta') !== false) {
			if (preg_match('/\bcontent\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $value, $matches) === 1) {
				$value = (isset($matches[1]) && $matches[1] !== '') ? $matches[1] : (isset($matches[2]) ? $matches[2] : '');
			} else {
				return '';
			}
		}
		$value = preg_replace('/[\r\n\t\s]+/', '', $value);
		if (!is_string($value) || $value === '') {
			return '';
		}
		if (preg_match('/^[A-Za-z0-9+\/=_-]+$/', $value) !== 1) {
			return '';
		}
		if (strlen($value) > 2048) {
			$value = substr($value, 0, 2048);
		}
		return $value;
	}

	/**
	 * Output the Chrome Origin Trial <meta http-equiv="origin-trial"> tag for WebMCP
	 * on enabled front-end pages and Booking Package admin screens.
	 *
	 * @return void
	 */
	public function outputWebMcpOriginTrialMetaTag() {
		$settings = $this->getSettings();
		$token = isset($settings['ai_agent_webmcp_origin_trial_token'])
			? self::sanitizeOriginTrialToken($settings['ai_agent_webmcp_origin_trial_token'])
			: '';
		if ($token === '') {
			return;
		}

		if (is_admin()) {
			if (!self::isAdminKillSwitchEnabled() || $settings['ai_agent_admin_assistant_enabled'] !== 1) {
				return;
			}
			$page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
			if ($page === '' || (strpos($page, 'booking-package') !== 0 && strpos($page, $this->pluginName) !== 0)) {
				return;
			}
		} else {
			if (
				!self::isKillSwitchEnabled()
				|| $settings['ai_agent_enabled'] !== 1
				|| $settings['ai_agent_webmcp_enabled'] !== 1
				|| $settings['ai_agent_public_read'] !== 1
			) {
				return;
			}
		}

		printf(
			'<meta http-equiv="origin-trial" content="%s" />' . "\n",
			esc_attr($token)
		);
	}

	/**
	 * WP-Cron action callback for daily audit log cleanup.
	 *
	 * @return void
	 */
	public function runAuditLogCleanupCron() {
		$this->cleanupOldAuditLogs();
	}

	/**
	 * Schedule daily audit log retention cleanup cron when kill switch is enabled.
	 *
	 * @return void
	 */
	public function ensureAuditLogCleanupCron() {
		if (!self::isKillSwitchEnabled()) {
			return;
		}

		if (wp_next_scheduled('booking_package_ai_logs_cleanup') === false) {
			wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'booking_package_ai_logs_cleanup');
		}
	}

	/**
	 * Delete audit log entries exceeding the configured retention period in batches of 1000.
	 *
	 * @return int Total deleted rows.
	 */
	public function cleanupOldAuditLogs() {
		if (!self::isKillSwitchEnabled()) {
			return 0;
		}

		global $wpdb;
		$settings = $this->getSettings();
		$retentionDays = intval($settings['ai_agent_log_retention_days']);
		if (!in_array($retentionDays, self::$allowedRetentionDays, true)) {
			$retentionDays = 90;
		}
		$cutoff = time() - ($retentionDays * DAY_IN_SECONDS);
		$tableName = $wpdb->prefix . 'booking_package_ai_logs';

		$tableExists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tableName));
		if ($tableExists !== $tableName) {
			return 0;
		}

		$totalDeleted = 0;
		$maxBatches = 100;
		for ($batch = 0; $batch < $maxBatches; $batch++) {
			$deleted = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM `" . $tableName . "` WHERE `created` < %d LIMIT 1000",
					array($cutoff)
				)
			);
			if ($deleted === false) {
				break;
			}
			$deletedInt = intval($deleted);
			$totalDeleted += $deletedInt;
			if ($deletedInt < 1000) {
				break;
			}
		}

		return $totalDeleted;
	}

	/**
	 * Read AI Agent global settings with safe defaults.
	 *
	 * @return array<string, int>
	 */
	public function getSettings() {
		$settingsWrite = get_option($this->prefix . 'ai_agent_admin_settings_write', null);
		if ($settingsWrite === null) {
			$settingsWrite = get_option($this->prefix . 'ai_agent_admin_schedule_write', 0);
		}
		$retention = intval(get_option($this->prefix . 'ai_agent_log_retention_days', 90));
		if (!in_array($retention, self::$allowedRetentionDays, true)) {
			$retention = 90;
		}

		return array(
			'ai_agent_enabled'                   => intval(get_option($this->prefix . 'ai_agent_enabled', 0)) === 1 ? 1 : 0,
			'ai_agent_public_read'               => intval(get_option($this->prefix . 'ai_agent_public_read', 0)) === 1 ? 1 : 0,
			'ai_agent_admin_read'                => intval(get_option($this->prefix . 'ai_agent_admin_read', 0)) === 1 ? 1 : 0,
			'ai_agent_admin_include_pii'         => intval(get_option($this->prefix . 'ai_agent_admin_include_pii', 0)) === 1 ? 1 : 0,
			'ai_agent_public_booking'              => intval(get_option($this->prefix . 'ai_agent_public_booking', 0)) === 1 ? 1 : 0,
			'ai_agent_member_self_service'         => intval(get_option($this->prefix . 'ai_agent_member_self_service', 0)) === 1 ? 1 : 0,
			'ai_agent_admin_booking_write'         => intval(get_option($this->prefix . 'ai_agent_admin_booking_write', 0)) === 1 ? 1 : 0,
			'ai_agent_admin_settings_write'        => intval($settingsWrite) === 1 ? 1 : 0,
			'ai_agent_log_retention_days'        => $retention,
			'ai_agent_anonymize_ip'              => intval(get_option($this->prefix . 'ai_agent_anonymize_ip', 1)) === 1 ? 1 : 0,
			'ai_agent_log_readonly'              => intval(get_option($this->prefix . 'ai_agent_log_readonly', 0)) === 1 ? 1 : 0,
			'ai_agent_accept_agent_payment_tokens' => intval(get_option($this->prefix . 'ai_agent_accept_agent_payment_tokens', 0)) === 1 ? 1 : 0,
			'ai_agent_webmcp_enabled'            => intval(get_option($this->prefix . 'ai_agent_webmcp_enabled', 0)) === 1 ? 1 : 0,
			'ai_agent_webmcp_origin_trial_token' => self::sanitizeOriginTrialToken((string) get_option($this->prefix . 'ai_agent_webmcp_origin_trial_token', '')),
			'ai_agent_admin_assistant_enabled'   => intval(get_option($this->prefix . 'ai_agent_admin_assistant_enabled', 1)) === 1 ? 1 : 0,
		);
	}

	/**
	 * Build a masked placeholder string without exposing raw API key characters beyond the trailing suffix.
	 *
	 * @param string $rawKey Stored API key.
	 * @return array<string, mixed>
	 */
	private function buildCloudKeyMaskMeta($rawKey) {
		$trimmed = is_string($rawKey) ? trim($rawKey) : '';
		if ($trimmed === '') {
			return array(
				'configured'  => false,
				'maskedHint'  => '',
				'placeholder' => __('Enter API key', 'booking-package'),
			);
		}
		$len = strlen($trimmed);
		$masked = ($len >= 4) ? ('••••' . substr($trimmed, -4)) : '••••';
		return array(
			'configured'  => true,
			'maskedHint'  => $masked,
			'placeholder' => sprintf(
				/* translators: %s: masked API key suffix such as ••••1234 */
				__('Configured (%s) - leave blank to keep', 'booking-package'),
				$masked
			),
		);
	}

	/**
	 * Read Dashboard AI cloud provider settings with safe masked metadata (never returns raw API keys).
	 *
	 * @return array<string, mixed>
	 */
	public function getAdminCloudSettings() {
		$defaultEngine = sanitize_text_field((string) get_option($this->prefix . 'ai_agent_admin_default_engine', 'auto'));
		if (!in_array($defaultEngine, self::$allowedAdminEngines, true)) {
			$defaultEngine = 'auto';
		}

		$providers = array();
		foreach (self::$adminCloudProviders as $providerKey => $meta) {
			$rawKey = (string) get_option($this->prefix . 'ai_agent_admin_' . $providerKey . '_api_key', '');
			$maskMeta = $this->buildCloudKeyMaskMeta($rawKey);
			$model = sanitize_text_field((string) get_option($this->prefix . 'ai_agent_admin_' . $providerKey . '_model', $meta['defaultModel']));
			if ($model === '') {
				$model = $meta['defaultModel'];
			}
			$providers[$providerKey] = array(
				'label'        => $meta['label'],
				'consoleUrl'   => $meta['consoleUrl'],
				'consoleLabel' => $meta['consoleLabel'],
				'apiLabel'     => $meta['apiLabel'],
				'configured'   => $maskMeta['configured'],
				'maskedHint'   => $maskMeta['maskedHint'],
				'placeholder'  => $maskMeta['placeholder'],
				'model'        => $model,
				'defaultModel' => $meta['defaultModel'],
			);
		}

		return array(
			'defaultEngine' => $defaultEngine,
			'providers'     => $providers,
		);
	}

	/**
	 * Return strictly non-secret Cloud AI configuration for JS localization.
	 *
	 * @return array<string, mixed>
	 */
	public function getAdminCloudJsConfig() {
		$settings = $this->getAdminCloudSettings();
		$cloudProviders = array();
		foreach ($settings['providers'] as $providerKey => $providerData) {
			$cloudProviders[$providerKey] = array(
				'configured' => !empty($providerData['configured']),
				'model'      => (string) $providerData['model'],
			);
		}
		return array(
			'defaultEngine'  => (string) $settings['defaultEngine'],
			'cloudProviders' => $cloudProviders,
		);
	}

	/**
	 * Read server-side credentials for a configured cloud AI provider (for PHP proxy use only).
	 *
	 * @param string $provider Provider identifier ('gemini'|'openai'|'claude').
	 * @return array<string, string>|null
	 */
	public function getAdminCloudProviderConfig($provider) {
		if (!is_string($provider) || !isset(self::$adminCloudProviders[$provider])) {
			return null;
		}
		$meta = self::$adminCloudProviders[$provider];
		$apiKey = trim((string) get_option($this->prefix . 'ai_agent_admin_' . $provider . '_api_key', ''));
		$model = sanitize_text_field((string) get_option($this->prefix . 'ai_agent_admin_' . $provider . '_model', $meta['defaultModel']));
		if ($model === '') {
			$model = $meta['defaultModel'];
		}
		return array(
			'apiKey' => $apiKey,
			'model'  => $model,
		);
	}

	/**
	 * Persist Dashboard AI Assistant & Cloud AI settings safely without exposing raw keys in return values.
	 *
	 * @param array<string, mixed> $rawInput Input map (e.g. $_POST).
	 * @return array<string, mixed>
	 */
	public function saveAdminAiSettings($rawInput) {
		$input = is_array($rawInput) ? $rawInput : array();
		$updatedSettings = array();

		if (array_key_exists('ai_agent_admin_assistant_enabled', $input)) {
			$adminVal = (intval($input['ai_agent_admin_assistant_enabled']) === 1) ? 1 : 0;
			update_option($this->prefix . 'ai_agent_admin_assistant_enabled', $adminVal);
			$updatedSettings['ai_agent_admin_assistant_enabled'] = $adminVal;
		}

		if (array_key_exists('ai_agent_admin_default_engine', $input)) {
			$engineRaw = is_string($input['ai_agent_admin_default_engine']) ? sanitize_text_field(wp_unslash($input['ai_agent_admin_default_engine'])) : 'auto';
			$engineVal = in_array($engineRaw, self::$allowedAdminEngines, true) ? $engineRaw : 'auto';
			update_option($this->prefix . 'ai_agent_admin_default_engine', $engineVal);
			$updatedSettings['ai_agent_admin_default_engine'] = $engineVal;
		}

		foreach (self::$adminCloudProviders as $providerKey => $meta) {
			$clearParam = 'ai_agent_admin_' . $providerKey . '_api_key_clear';
			$keyParam = 'ai_agent_admin_' . $providerKey . '_api_key';
			$modelParam = 'ai_agent_admin_' . $providerKey . '_model';

			$shouldClear = array_key_exists($clearParam, $input) && (
				intval($input[$clearParam]) === 1
				|| $input[$clearParam] === true
				|| $input[$clearParam] === 'true'
			);
			if ($shouldClear) {
				delete_option($this->prefix . $keyParam);
			} elseif (array_key_exists($keyParam, $input) && is_string($input[$keyParam])) {
				$newKey = sanitize_text_field(wp_unslash($input[$keyParam]));
				if ($newKey !== '') {
					update_option($this->prefix . $keyParam, $newKey, false);
				}
			}

			if (array_key_exists($modelParam, $input)) {
				$modelVal = is_string($input[$modelParam]) ? sanitize_text_field(wp_unslash($input[$modelParam])) : '';
				if ($modelVal === '') {
					$modelVal = $meta['defaultModel'];
				}
				update_option($this->prefix . $modelParam, $modelVal);
				$updatedSettings[$modelParam] = $modelVal;
			}
		}

		$latestCloud = $this->getAdminCloudSettings();
		$cloudStatus = array();
		foreach ($latestCloud['providers'] as $providerKey => $pData) {
			$updatedSettings['ai_agent_admin_' . $providerKey . '_api_key_configured'] = !empty($pData['configured']) ? 1 : 0;
			$cloudStatus[$providerKey] = array(
				'configured'  => !empty($pData['configured']),
				'maskedHint'  => (string) $pData['maskedHint'],
				'placeholder' => (string) $pData['placeholder'],
				'model'       => (string) $pData['model'],
				'statusLabel' => !empty($pData['configured']) ? __('Configured', 'booking-package') : __('Not configured', 'booking-package'),
			);
		}

		return array(
			'settings'    => $updatedSettings,
			'cloudStatus' => $cloudStatus,
		);
	}

	/**
	 * Collect read-only environment health diagnostics for the admin settings tab.
	 *
	 * @return array<string, mixed>
	 */
	public function getHealthCheck() {
		$mcpDetected = (
			class_exists('WP\\MCP\\Core\\McpAdapter')
			|| defined('WP_MCP_VERSION')
			|| function_exists('wp_mcp_init')
		);
		if (!$mcpDetected) {
			$activePlugins = get_option('active_plugins', array());
			if (is_array($activePlugins)) {
				foreach ($activePlugins as $pluginFile) {
					if (is_string($pluginFile) && strpos($pluginFile, 'mcp-adapter') !== false) {
						$mcpDetected = true;
						break;
					}
				}
			}
		}

		return array(
			'wordpressVersion'   => get_bloginfo('version'),
			'abilitiesApi'       => function_exists('wp_register_ability'),
			'mcpAdapterDetected' => $mcpDetected,
			'httpsEnabled'       => is_ssl(),
			'restApiBaseUrl'     => rest_url('booking-package/v1/agent'),
		);
	}

	/**
	 * Collect overview data for the redesigned AI Agent admin settings UI.
	 *
	 * @return array<string, mixed>
	 */
	public function getAdminSetupOverview() {
		global $wpdb;

		$health = $this->getHealthCheck();
		$listResult = $this->listCalendars('admin');
		$calendars = isset($listResult['calendars']) && is_array($listResult['calendars'])
			? $listResult['calendars']
			: array();

		$activeCalendars = 0;
		$bookingEnabledCalendars = 0;
		$readOnlyCalendars = 0;
		foreach ($calendars as $cal) {
			$calStatus = isset($cal['status']) ? (string) $cal['status'] : 'closed';
			$calMode = isset($cal['aiAgentMode']) ? (string) $cal['aiAgentMode'] : 'disabled';
			if ($calStatus === 'open' && $calMode !== 'disabled') {
				$activeCalendars++;
				if ($calMode === 'booking_enabled') {
					$bookingEnabledCalendars++;
				} elseif ($calMode === 'read_only') {
					$readOnlyCalendars++;
				}
			}
		}

		usort($calendars, function ($a, $b) {
			$scoreA = 2;
			if (isset($a['aiAgentMode']) && $a['aiAgentMode'] !== 'disabled') {
				$scoreA = (isset($a['status']) && $a['status'] === 'open') ? 0 : 1;
			}
			$scoreB = 2;
			if (isset($b['aiAgentMode']) && $b['aiAgentMode'] !== 'disabled') {
				$scoreB = (isset($b['status']) && $b['status'] === 'open') ? 0 : 1;
			}
			if ($scoreA !== $scoreB) {
				return $scoreA - $scoreB;
			}
			return intval(isset($a['calendarKey']) ? $a['calendarKey'] : 0) - intval(isset($b['calendarKey']) ? $b['calendarKey'] : 0);
		});

		$sampleCalendarKey = 1;
		if (!empty($calendars) && isset($calendars[0]['calendarKey'])) {
			$sampleCalendarKey = intval($calendars[0]['calendarKey']);
		}

		$siteName = trim((string) get_bloginfo('name'));
		if ($siteName === '') {
			$siteName = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
		}
		if ($siteName === '') {
			$siteName = 'This Site';
		}

		$siteUrl = home_url('/');
		$bookingPageUrl = $siteUrl;
		$bookingPageDetected = false;
		$bookingPostId = intval($wpdb->get_var(
			"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page', 'post') AND post_content LIKE '%[booking_package%' ORDER BY ID ASC LIMIT 1"
		));
		if ($bookingPostId > 0) {
			$permalink = get_permalink($bookingPostId);
			if (is_string($permalink) && $permalink !== '') {
				$bookingPageUrl = $permalink;
				$bookingPageDetected = true;
			}
		}

		$hasHealthWarning = (!$health['httpsEnabled'] || !$health['abilitiesApi']);

		return array(
			'health'                  => $health,
			'hasHealthWarning'        => $hasHealthWarning,
			'calendars'               => $calendars,
			'totalCalendars'          => count($calendars),
			'activeCalendars'         => $activeCalendars,
			'bookingEnabledCalendars' => $bookingEnabledCalendars,
			'readOnlyCalendars'       => $readOnlyCalendars,
			'sampleCalendarKey'       => $sampleCalendarKey,
			'siteName'                => $siteName,
			'siteUrl'                 => $siteUrl,
			'bookingPageUrl'          => $bookingPageUrl,
			'bookingPageDetected'     => $bookingPageDetected,
			'openapiUrl'              => untrailingslashit((string) $health['restApiBaseUrl']) . '/openapi.json',
			'mcpServerUrl'            => rest_url('mcp/mcp-adapter-default-server'),
		);
	}

	/**
	 * Create a fresh Schedule instance.
	 *
	 * @return booking_package_schedule
	 */
	private function createSchedule() {
		return new booking_package_schedule($this->prefix, $this->pluginName, $this->currencies, $this->userRoleName);
	}

	/**
	 * Create a fresh Setting instance so runtime subscription filters are never stale.
	 *
	 * @return booking_package_setting
	 */
	private function createSetting() {
		return new booking_package_setting($this->prefix, $this->pluginName, $this->userRoleName);
	}

	/**
	 * Normalize context argument ('public' or 'admin').
	 *
	 * @param string $context Context string.
	 * @return string
	 */
	private function normalizeContext($context) {
		return ($context === 'admin') ? 'admin' : 'public';
	}

	/**
	 * Normalize aiAgentMode against the allowed whitelist.
	 *
	 * @param mixed $mode Raw mode value.
	 * @return string
	 */
	private function normalizeAiAgentMode($mode) {
		$modeStr = is_string($mode) ? trim($mode) : '';
		if (in_array($modeStr, self::$allowedAiAgentModes, true)) {
			return $modeStr;
		}
		return 'disabled';
	}

	/**
	 * Build a DateTimeZone safely from a calendar timezone string.
	 *
	 * @param string $timezoneName Timezone identifier.
	 * @return DateTimeZone
	 */
	private function createDateTimeZone($timezoneName) {
		$tzName = (is_string($timezoneName) && $timezoneName !== '' && $timezoneName !== 'none') ? $timezoneName : 'UTC';
		try {
			return new DateTimeZone($tzName);
		} catch (Exception $e) {
			return new DateTimeZone('UTC');
		}
	}

	/**
	 * Get normalized site currency code (uppercase ISO 4217).
	 *
	 * @return string
	 */
	private function getSiteCurrencyUpper() {
		$currency = strtolower(trim((string) get_option($this->prefix . 'currency', 'usd')));
		if ($currency === '') {
			$currency = 'usd';
		}
		return strtoupper($currency);
	}

	/**
	 * Get ISO minor-unit decimal digits for a currency.
	 *
	 * @param string $currencyLower Lowercase ISO 4217 currency code.
	 * @return int
	 */
	private function getIsoDigits($currencyLower) {
		$key = strtolower(trim((string) $currencyLower));
		if (isset($this->currencies[$key]['ISOdigits'])) {
			return intval($this->currencies[$key]['ISOdigits']);
		}
		return 2;
	}

	/**
	 * Build a structured WP_Error for AI agent consumers.
	 *
	 * @param string      $code         Machine-readable error code.
	 * @param string      $message      English error message.
	 * @param int         $status       HTTP status code.
	 * @param string|null $field        Related field name, if any.
	 * @param string|null $recoveryHint Actionable English recovery hint.
	 * @return WP_Error
	 */
	private function makeError($code, $message, $status = 400, $field = null, $recoveryHint = null) {
		$data = array('status' => intval($status));
		if ($field !== null && $field !== '') {
			$data['field'] = $field;
		}
		if ($recoveryHint !== null && $recoveryHint !== '') {
			$data['recoveryHint'] = $recoveryHint;
		}
		return new WP_Error($code, $message, $data);
	}

	/**
	 * Resolve client IP address (anonymized when ai_agent_anonymize_ip === 1).
	 *
	 * @param array<string, int> $settings AI Agent settings.
	 * @return string|null
	 */
	private function resolveAuditClientIp($settings) {
		$rawIp = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
		if ($rawIp === '') {
			return null;
		}
		if (isset($settings['ai_agent_anonymize_ip']) && intval($settings['ai_agent_anonymize_ip']) === 1) {
			if (function_exists('wp_privacy_anonymize_ip')) {
				$anonymized = wp_privacy_anonymize_ip($rawIp);
				if (is_string($anonymized) && $anonymized !== '') {
					$rawIp = $anonymized;
				}
			}
		}
		return substr($rawIp, 0, 64);
	}

	/**
	 * Resolve current actor role name for audit logs.
	 *
	 * @return string
	 */
	private function resolveActorRole() {
		$userId = get_current_user_id();
		if ($userId <= 0) {
			return 'anonymous';
		}
		$user = wp_get_current_user();
		if ($user instanceof WP_User && is_array($user->roles) && !empty($user->roles)) {
			$role = reset($user->roles);
			if (is_string($role) && $role !== '') {
				return substr(sanitize_key($role), 0, 50);
			}
		}
		return 'authenticated';
	}

	/**
	 * Record an AI Agent audit log entry respecting read-only logging rules and PII redaction.
	 *
	 * Write operations and error/rejection outcomes are always logged.
	 * Read-only operations, including calendar and user state requests,
	 * are logged on success only when ai_agent_log_readonly === 1.
	 *
	 * @param array<string, mixed> $entry Audit metadata.
	 * @return void
	 */
	private function maybeRecordAuditLog($entry) {
		if (!self::isKillSwitchEnabled()) {
			return;
		}

		$settings = $this->getSettings();
		$ability = isset($entry['ability']) ? (string) $entry['ability'] : '';
		$resultStatus = isset($entry['result_status']) ? (string) $entry['result_status'] : 'success';
		$writeAbilities = array(
			'booking-package/finalize-booking',
			'booking-package/guest-cancel-booking',
			'booking-package/member-cancel-booking',
			'booking-package/admin-update-booking-status',
			'booking-package/admin-cancel-booking',
			'booking-package/admin-reschedule-booking',
			'booking-package/admin-upsert-schedule',
			'booking-package/admin-delete-schedule',
			'booking-package/admin-bulk-upsert-schedules',
			'booking-package/admin-manage-regular-holidays',
			'booking-package/admin-bulk-upsert-services',
			'booking-package/admin-bulk-add-form-fields',
			'booking-package/admin-bulk-upsert-guests',
			'booking-package/admin-bulk-upsert-coupons',
			'booking-package/admin-bulk-upsert-hotel-options',
			'booking-package/admin-bulk-upsert-taxes',
			'booking-package/admin-bulk-update-notifications',
			'booking-package/admin-bulk-update-user-form-fields',
			'booking-package/admin-bulk-update-user-notifications',
			'booking-package/admin-update-user-settings',
		);
		$isWriteOperation = in_array($ability, $writeAbilities, true);
		$isErrorOrRejection = ($resultStatus !== 'success' && $resultStatus !== 'replayed');

		if (!$isWriteOperation && !$isErrorOrRejection && $settings['ai_agent_log_readonly'] !== 1) {
			return;
		}

		global $wpdb;
		$tableName = $wpdb->prefix . 'booking_package_ai_logs';
		$tableExists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tableName));
		if ($tableExists !== $tableName) {
			return;
		}

		$userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
		$userAgent = ($userAgent !== '') ? substr($userAgent, 0, 255) : null;

		$summaryJson = null;
		if (isset($entry['summary']) && is_array($entry['summary']) && !empty($entry['summary'])) {
			$safeSummary = $this->sanitizeAuditSummary($entry['summary']);
			if (!empty($safeSummary)) {
				$encoded = wp_json_encode($safeSummary);
				if (is_string($encoded)) {
					$summaryJson = substr($encoded, 0, 65000);
				}
			}
		}

		$channel = isset($entry['channel']) ? substr(sanitize_key((string) $entry['channel']), 0, 20) : 'abilities';
		if ($channel === '') {
			$channel = 'abilities';
		}

		$bookingContext = isset($entry['booking_context']) ? substr(sanitize_key((string) $entry['booking_context']), 0, 20) : 'public';
		if ($bookingContext === '') {
			$bookingContext = 'public';
		}

		$errorCode = (isset($entry['error_code']) && is_string($entry['error_code']) && $entry['error_code'] !== '')
			? substr(sanitize_text_field($entry['error_code']), 0, 64)
			: null;

		$idempotencyKey = (isset($entry['idempotency_key']) && is_string($entry['idempotency_key']) && $entry['idempotency_key'] !== '')
			? substr(sanitize_text_field($entry['idempotency_key']), 0, 128)
			: null;

		$requestHash = (isset($entry['request_hash']) && is_string($entry['request_hash']) && preg_match('/^[a-f0-9]{64}$/', $entry['request_hash']) === 1)
			? $entry['request_hash']
			: null;

		$paymentMethod = (isset($entry['payment_method']) && is_string($entry['payment_method']) && $entry['payment_method'] !== '')
			? substr(sanitize_text_field($entry['payment_method']), 0, 30)
			: null;

		$paymentTokenType = (isset($entry['payment_token_type']) && is_string($entry['payment_token_type']) && $entry['payment_token_type'] !== '')
			? substr(sanitize_key($entry['payment_token_type']), 0, 30)
			: null;

		$approvalProtocol = (isset($entry['approval_protocol']) && is_string($entry['approval_protocol']) && $entry['approval_protocol'] !== '')
			? substr(preg_replace('/[^a-z0-9_.-]/', '', strtolower(trim($entry['approval_protocol']))), 0, 30)
			: null;
		if ($approvalProtocol === '') {
			$approvalProtocol = null;
		}

		$approvalMandateId = (isset($entry['approval_mandate_id']) && is_string($entry['approval_mandate_id']) && $entry['approval_mandate_id'] !== '')
			? substr(sanitize_text_field($entry['approval_mandate_id']), 0, 255)
			: null;

		$approvalVerifiedAt = (isset($entry['approval_verified_at']) && $entry['approval_verified_at'] !== null && intval($entry['approval_verified_at']) > 0)
			? intval($entry['approval_verified_at'])
			: null;

		$currency = (isset($entry['currency']) && is_string($entry['currency']) && $entry['currency'] !== '')
			? substr(strtoupper(sanitize_text_field($entry['currency'])), 0, 10)
			: null;

		$amountMinor = isset($entry['amount_minor']) && $entry['amount_minor'] !== null ? intval($entry['amount_minor']) : null;
		$clientIp = $this->resolveAuditClientIp($settings);
		$actorUserId = get_current_user_id();
		$actorRole = $this->resolveActorRole();
		$durationMs = isset($entry['duration_ms']) ? max(0, intval($entry['duration_ms'])) : 0;

		$data = array(
			'created'         => time(),
			'channel'         => $channel,
			'ability'         => substr(sanitize_text_field($ability), 0, 100),
			'booking_context' => $bookingContext,
			'actor_user_id'   => max(0, intval($actorUserId)),
			'actor_role'      => $actorRole,
			'client_ip'       => $clientIp,
			'user_agent'      => $userAgent,
			'calendar_key'    => isset($entry['calendar_key']) ? max(0, intval($entry['calendar_key'])) : 0,
			'booking_key'     => isset($entry['booking_key']) ? max(0, intval($entry['booking_key'])) : 0,
			'schedule_key'    => isset($entry['schedule_key']) ? max(0, intval($entry['schedule_key'])) : 0,
			'idempotency_key' => $idempotencyKey,
			'request_hash'    => $requestHash,
			'result_status'   => substr(sanitize_key($resultStatus), 0, 20),
			'error_code'      => $errorCode,
			'http_status'     => isset($entry['http_status']) ? intval($entry['http_status']) : 200,
			'payment_method'  => $paymentMethod,
			'amount_minor'    => $amountMinor,
			'currency'        => $currency,
			'duration_ms'     => $durationMs,
			'summary_json'    => $summaryJson,
		);

		$formats = array(
			'%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s',
			'%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d',
			'%s', '%d', '%s', '%d', '%s',
		);

		if ($paymentTokenType !== null) {
			$data['payment_token_type'] = $paymentTokenType;
			$formats[] = '%s';
		}
		if ($approvalProtocol !== null) {
			$data['approval_protocol'] = $approvalProtocol;
			$formats[] = '%s';
		}
		if ($approvalMandateId !== null) {
			$data['approval_mandate_id'] = $approvalMandateId;
			$formats[] = '%s';
		}
		if ($approvalVerifiedAt !== null) {
			$data['approval_verified_at'] = $approvalVerifiedAt;
			$formats[] = '%d';
		}

		$wpdb->insert($tableName, $data, $formats);
	}

	/**
	 * Strip any potentially sensitive keys from summary_json before storing in audit logs.
	 *
	 * @param array<string, mixed> $summary Raw summary array.
	 * @return array<string, mixed>
	 */
	private function sanitizeAuditSummary($summary) {
		$forbiddenKeys = array(
			'customerform', 'praivatedata', 'paytoken', 'paymenttoken', 'payment_token', 'cardtoken',
			'client_secret', 'clientsecret', 'secret', 'secretkey', 'secret_key', 'password',
			'email', 'emails', 'name', 'phone', 'address', 'sms', 'cancellationtoken', 'postpayload',
			'cardnumber', 'card_number', 'pan', 'cvc', 'cvv', 'cvv2', 'securitycode', 'security_code',
			'expiry', 'expmonth', 'expyear', 'exp_month', 'exp_year', 'track1', 'track2', 'signature',
			'shared_payment_granted_token',
		);
		$clean = array();
		foreach ($summary as $k => $v) {
			$lowerKey = strtolower((string) $k);
			if (in_array($lowerKey, $forbiddenKeys, true)) {
				continue;
			}
			if (is_array($v)) {
				$clean[$k] = $this->sanitizeAuditSummary($v);
			} else if (is_scalar($v) || $v === null) {
				$clean[$k] = $v;
			}
		}
		return $clean;
	}

	/**
	 * Record audit log helper for a WP_Error or array outcome.
	 *
	 * @param string               $channel        Invocation channel.
	 * @param string               $ability        Ability identifier.
	 * @param string               $bookingContext Context name.
	 * @param float                $startTime      microtime(true) start timestamp.
	 * @param mixed                $result         Result array or WP_Error.
	 * @param array<string, mixed> $meta           Extra audit fields.
	 * @return void
	 */
	private function logOutcome($channel, $ability, $bookingContext, $startTime, $result, $meta = array()) {
		$durationMs = intval(round((microtime(true) - $startTime) * 1000));
		$entry = array_merge($meta, array(
			'channel'         => $channel,
			'ability'         => $ability,
			'booking_context' => $bookingContext,
			'duration_ms'     => $durationMs,
		));

		if (is_wp_error($result)) {
			$data = $result->get_error_data();
			$httpStatus = (is_array($data) && isset($data['status'])) ? intval($data['status']) : 400;
			$entry['result_status'] = isset($meta['result_status']) ? $meta['result_status'] : (($httpStatus === 403 || $httpStatus === 429) ? 'rejected' : 'error');
			$entry['error_code'] = $result->get_error_code();
			$entry['http_status'] = $httpStatus;
		} else {
			$entry['result_status'] = isset($meta['result_status']) ? $meta['result_status'] : 'success';
			$entry['http_status'] = isset($meta['http_status']) ? intval($meta['http_status']) : 200;
		}

		$this->maybeRecordAuditLog($entry);
	}

	/**
	 * Validate access to a calendar for the given context and return account + mode.
	 *
	 * @param int|string               $calendarKey Calendar account key.
	 * @param string                   $context     'public' or 'admin'.
	 * @param booking_package_schedule $schedule    Schedule instance.
	 * @return array<string, mixed>|WP_Error
	 */
	private function resolveAuthorizedCalendar($calendarKey, $context, $schedule) {
		$context = $this->normalizeContext($context);
		$keyInt = intval($calendarKey);
		if ($keyInt <= 0) {
			return $this->makeError(
				'INVALID_CALENDAR_KEY',
				'calendarKey must be a positive integer.',
				400,
				'calendarKey',
				'Call list-calendars first and pass a valid numeric calendarKey.'
			);
		}

		$account = $schedule->getCalendarAccount($keyInt);
		if ($account === false || !is_array($account)) {
			return $this->makeError(
				'CALENDAR_NOT_FOUND',
				'The requested calendar was not found.',
				404,
				'calendarKey',
				'Call list-calendars to retrieve available calendarKey values.'
			);
		}

		$aiAgentMode = $this->normalizeAiAgentMode(isset($account['aiAgentMode']) ? $account['aiAgentMode'] : 'disabled');
		$status = isset($account['status']) ? (string) $account['status'] : 'closed';

		if ($context === 'public') {
			if ($status !== 'open' || $aiAgentMode === 'disabled') {
				return $this->makeError(
					'CALENDAR_UNAVAILABLE',
					'This calendar is not enabled for public AI agent access.',
					403,
					'calendarKey',
					'Choose a calendar whose status is open and aiAgentMode is not disabled.'
				);
			}
		}

		return array(
			'account'     => $account,
			'aiAgentMode' => $aiAgentMode,
		);
	}

	/**
	 * Build normalized calendar summary object excluding sensitive columns.
	 *
	 * @param array<string, mixed> $row      Calendar account row.
	 * @param string               $currency Uppercase ISO currency code.
	 * @return array<string, mixed>
	 */
	private function formatCalendarSummary($row, $currency) {
		$type = (isset($row['type']) && is_string($row['type']) && $row['type'] !== '') ? $row['type'] : 'day';
		$timezone = (isset($row['timezone']) && is_string($row['timezone']) && $row['timezone'] !== '' && $row['timezone'] !== 'none')
			? $row['timezone']
			: 'UTC';
		$status = isset($row['status']) ? (string) $row['status'] : 'closed';
		$aiAgentMode = $this->normalizeAiAgentMode(isset($row['aiAgentMode']) ? $row['aiAgentMode'] : 'disabled');
		$aiAgentNotes = (isset($row['aiAgentNotes']) && $row['aiAgentNotes'] !== null) ? (string) $row['aiAgentNotes'] : '';

		return array(
			'calendarKey'  => intval($row['key']),
			'name'         => isset($row['name']) ? (string) $row['name'] : '',
			'type'         => $type,
			'timezone'     => $timezone,
			'currency'     => $currency,
			'status'       => $status,
			'aiAgentMode'  => $aiAgentMode,
			'aiAgentNotes' => $aiAgentNotes,
		);
	}

	/**
	 * Pure PHP helper 1: List calendars with sensitive columns stripped.
	 *
	 * @param string $context 'public' or 'admin'.
	 * @return array<string, mixed>
	 */
	public function listCalendars($context = 'public') {
		$context = $this->normalizeContext($context);
		$schedule = $this->createSchedule();
		$rows = $schedule->getCalendarAccountListData();
		$currency = $this->getSiteCurrencyUpper();
		$calendars = array();

		foreach ((array) $rows as $row) {
			if (!is_array($row) || !isset($row['key'])) {
				continue;
			}
			$summary = $this->formatCalendarSummary($row, $currency);
			if ($context === 'public') {
				if ($summary['status'] !== 'open' || $summary['aiAgentMode'] === 'disabled') {
					continue;
				}
			}
			$calendars[] = $summary;
		}

		return array(
			'schemaVersion' => '1.0',
			'calendars'     => $calendars,
		);
	}

	/**
	 * Compute available payment methods honoring free-plan limits and currency rules.
	 *
	 * @param array<string, mixed> $account           Calendar account row.
	 * @param bool                 $isExtensionsValid Whether paid plan is active.
	 * @param string               $currencyLower     Lowercase currency code.
	 * @return array<int, array<string, string>>
	 */
	private function buildPaymentMethods($account, $isExtensionsValid, $currencyLower) {
		$labels = array(
			'locally'        => 'Local Payment',
			'stripe'         => 'Credit Card (Stripe)',
			'stripe_paypay'  => 'PayPay (Stripe)',
			'stripe_konbini' => 'Convenience Store (Stripe)',
			'paypal'         => 'PayPal',
		);

		if (!$isExtensionsValid) {
			return array(
				array(
					'id'    => 'locally',
					'type'  => 'offline',
					'label' => $labels['locally'],
				),
			);
		}

		$raw = isset($account['paymentMethod']) ? (string) $account['paymentMethod'] : 'locally';
		$rawMethods = array_filter(array_map('trim', explode(',', strtolower($raw))));

		$stripeReady = (
			is_ssl() === true
			&& intval(get_option($this->prefix . 'stripe_active', 0)) === 1
			&& !empty(get_option($this->prefix . 'stripe_public_key', ''))
			&& !empty(get_option($this->prefix . 'stripe_secret_key', ''))
		);
		$paypalReady = (
			intval(get_option($this->prefix . 'paypal_active', 0)) === 1
			&& !empty(get_option($this->prefix . 'paypal_client_id', ''))
			&& !empty(get_option($this->prefix . 'paypal_secret_key', ''))
		);

		$methods = array();
		foreach ($rawMethods as $methodId) {
			if ($methodId === 'locally') {
				$methods[] = array(
					'id'    => 'locally',
					'type'  => 'offline',
					'label' => $labels['locally'],
				);
			} else if ($methodId === 'stripe' && $stripeReady) {
				$methods[] = array(
					'id'    => 'stripe',
					'type'  => 'online',
					'label' => $labels['stripe'],
				);
			} else if (($methodId === 'stripe_paypay' || $methodId === 'stripe_konbini') && $stripeReady && $currencyLower === 'jpy') {
				$methods[] = array(
					'id'    => $methodId,
					'type'  => 'online',
					'label' => $labels[$methodId],
				);
			} else if ($methodId === 'paypal' && $paypalReady) {
				$methods[] = array(
					'id'    => 'paypal',
					'type'  => 'online',
					'label' => $labels['paypal'],
				);
			}
		}

		if (empty($methods)) {
			$methods[] = array(
				'id'    => 'locally',
				'type'  => 'offline',
				'label' => $labels['locally'],
			);
		}

		return $methods;
	}

	/**
	 * Pure PHP helper 2: Get normalized calendar context (rules, payment, services, guests, options, taxes, form).
	 *
	 * @param int|string $calendarKey Calendar account key.
	 * @param string     $context     'public' or 'admin'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function getCalendarContext($calendarKey, $context = 'public') {
		$this->ensureAdminAssistantClassLoaded();
		$schedule = $this->createSchedule();
		$resolved = $this->resolveAuthorizedCalendar($calendarKey, $context, $schedule);
		if (is_wp_error($resolved)) {
			return $resolved;
		}

		$account = $resolved['account'];
		$keyInt = intval($account['key']);
		$currencyUpper = $this->getSiteCurrencyUpper();
		$currencyLower = strtolower($currencyUpper);
		$isExtensionsValid = (isset($account['isExtensionsValid']) && intval($account['isExtensionsValid']) === 1);

		$calendarSummary = $this->formatCalendarSummary($account, $currencyUpper);
		$calendarSummary['isPaidPlanActive'] = $isExtensionsValid;

		$calType = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		$hotelBaseCostMinor = isset($account['cost']) ? intval($account['cost']) : 0;
		$hotelRules = array(
			'minimumNights'          => isset($account['minimumNights']) ? intval($account['minimumNights']) : 0,
			'maximumNights'          => isset($account['maximumNights']) ? intval($account['maximumNights']) : 0,
			'numberOfRoomsAvailable' => isset($account['numberOfRoomsAvailable']) ? intval($account['numberOfRoomsAvailable']) : 1,
			'numberOfPeopleInRoom'   => isset($account['numberOfPeopleInRoom']) ? intval($account['numberOfPeopleInRoom']) : 2,
			'includeChildrenInRoom'  => isset($account['includeChildrenInRoom']) && intval($account['includeChildrenInRoom']) === 1,
			'baseCostMinor'          => $hotelBaseCostMinor,
			'baseCostFormatted'      => $schedule->formatCost($hotelBaseCostMinor, $currencyLower),
		);
		if (booking_package_AiAgentAdmin::isPluginFeatureFlagEnabled('multipleRooms')) {
			$hotelRules['multipleRooms'] = isset($account['multipleRooms']) && intval($account['multipleRooms']) === 1;
		}
		$bookingRules = array(
			'flowOfBooking'              => isset($account['flowOfBooking']) ? (string) $account['flowOfBooking'] : 'calendar',
			'maxAccountScheduleDay'      => isset($account['maxAccountScheduleDay']) ? intval($account['maxAccountScheduleDay']) : 30,
			'unavailableDaysFromToday'   => isset($account['unavailableDaysFromToday']) ? intval($account['unavailableDaysFromToday']) : 0,
			'startOfWeek'                => isset($account['startOfWeek']) ? intval($account['startOfWeek']) : 0,
			'courseBool'                 => isset($account['courseBool']) && intval($account['courseBool']) === 1,
			'hasMultipleServices'        => isset($account['hasMultipleServices']) && intval($account['hasMultipleServices']) === 1,
			'guestsBool'                 => isset($account['guestsBool']) && intval($account['guestsBool']) === 1,
			'preparationTime'            => isset($account['preparationTime']) ? intval($account['preparationTime']) : 0,
			'blockSameTimeBookingByUser' => isset($account['blockSameTimeBookingByUser']) && intval($account['blockSameTimeBookingByUser']) === 1,
			'cancellationOfBooking'      => isset($account['cancellationOfBooking']) && intval($account['cancellationOfBooking']) === 1,
			'allowCancellationVisitor'   => isset($account['allowCancellationVisitor']) ? intval($account['allowCancellationVisitor']) : 0,
			'hotel'                      => $hotelRules,
		);
		if (booking_package_AiAgentAdmin::isPluginFeatureFlagEnabled('limitNumberOfGuests')) {
			$bookingRules['limitNumberOfGuests'] = (isset($account['limitNumberOfGuests']) && is_array($account['limitNumberOfGuests'])) ? $account['limitNumberOfGuests'] : array();
		}

		$payment = array(
			'currency' => $currencyUpper,
			'methods'  => $this->buildPaymentMethods($account, $isExtensionsValid, $currencyLower),
		);

		// Services (courses) - already passed through verifyService() by getCourseList().
		$setting = $this->createSetting();
		$rawCourses = $setting->getCourseList($keyInt);
		$services = array();
		foreach ((array) $rawCourses as $course) {
			if (!is_array($course) || !isset($course['active']) || $course['active'] !== 'true') {
				continue;
			}
			$costMinor = isset($course['cost_1']) ? intval($course['cost_1']) : intval(isset($course['cost']) ? $course['cost'] : 0);
			$options = array();
			if (isset($course['options'])) {
				$decodedOptions = is_string($course['options']) ? json_decode($course['options'], true) : $course['options'];
				if (is_array($decodedOptions)) {
					foreach ($decodedOptions as $opt) {
						if (!is_array($opt)) {
							continue;
						}
						$optCost = isset($opt['cost_1']) ? intval($opt['cost_1']) : intval(isset($opt['cost']) ? $opt['cost'] : 0);
						$options[] = array(
							'name'              => isset($opt['name']) ? (string) $opt['name'] : '',
							'additionalMinutes' => isset($opt['time']) ? intval($opt['time']) : 0,
							'costMinor'         => $optCost,
							'costFormatted'     => $schedule->formatCost($optCost, $currencyLower),
						);
					}
				}
			}
			$services[] = array(
				'serviceKey'      => intval($course['key']),
				'name'            => isset($course['name']) ? (string) $course['name'] : '',
				'description'     => isset($course['description']) && $course['description'] !== null ? (string) $course['description'] : '',
				'durationMinutes' => isset($course['time']) ? intval($course['time']) : 0,
				'costMinor'       => $costMinor,
				'costFormatted'   => $schedule->formatCost($costMinor, $currencyLower),
				'target'          => booking_package_AiAgentAdmin::formatServiceTarget($course['target'] ?? 'visitors_users'),
				'hasOptions'      => count($options) > 0,
				'options'         => $options,
			);
		}

		// Guests - already filtered active='true' and passed through verifyGuest().
		$rawGuests = $setting->getGuestsList($keyInt, true);
		$guests = array();
		foreach ((array) $rawGuests as $guest) {
			if (!is_array($guest)) {
				continue;
			}
			$choices = array();
			$guestNumbers = array();
			if (isset($guest['json'])) {
				$decodedChoices = is_string($guest['json']) ? json_decode($guest['json'], true) : $guest['json'];
				if (is_array($decodedChoices)) {
					foreach ($decodedChoices as $choice) {
						if (!is_array($choice)) {
							continue;
						}
						$choiceNumber = isset($choice['number']) ? intval($choice['number']) : 0;
						$priceMinor = isset($choice['price']) ? intval($choice['price']) : 0;
						$guestNumbers[] = $choiceNumber;
						$choices[] = array(
							'count'          => $choiceNumber,
							'label'          => isset($choice['name']) ? (string) $choice['name'] : '',
							'priceMinor'     => $priceMinor,
							'priceFormatted' => $schedule->formatCost($priceMinor, $currencyLower),
						);
					}
				}
			}
			$minCount = !empty($guestNumbers) ? min($guestNumbers) : 0;
			$maxCount = !empty($guestNumbers) ? max($guestNumbers) : 0;
			$guestOut = array(
				'guestKey'    => isset($guest['key']) ? intval($guest['key']) : 0,
				'name'        => isset($guest['name']) ? (string) $guest['name'] : '',
				'description' => isset($guest['description']) && $guest['description'] !== null ? (string) $guest['description'] : '',
				'required'    => isset($guest['required']) && intval($guest['required']) === 1,
			);
			if ($calType === 'hotel') {
				$guestOut['guestType'] = booking_package_AiAgentAdmin::formatGuestType($guest['target'] ?? 'adult');
			} else {
				$guestOut['countTowardCapacity'] = !(isset($guest['guestsInCapacity']) && $guest['guestsInCapacity'] === 'excluded');
				if ($isExtensionsValid) {
					$guestOut['priceLevel'] = booking_package_AiAgentAdmin::formatGuestPriceLevel($guest['costInServices'] ?? 'cost_1');
					$guestOut['multiplyServicePrice'] = isset($guest['reflectService']) && intval($guest['reflectService']) === 1;
					$guestOut['multiplyExtraCharge'] = isset($guest['reflectAdditional']) && intval($guest['reflectAdditional']) === 1;
				}
			}
			$guestOut['minCount'] = $minCount;
			$guestOut['maxCount'] = $maxCount;
			$guestOut['choices'] = $choices;
			$guests[] = $guestOut;
		}

		// Hotel options - getOptionsForHotel($keyInt, true, true) applies verifyOptionForHotel() and unsets disabled items.
		$rawHotelOptions = $setting->getOptionsForHotel($keyInt, true, true);
		$hotelOptions = array();
		foreach ((array) $rawHotelOptions as $opt) {
			if (!is_array($opt)) {
				continue;
			}
			$choices = array();
			if (isset($opt['json'])) {
				$decodedChoices = is_string($opt['json']) ? json_decode($opt['json'], true) : $opt['json'];
				if (is_array($decodedChoices)) {
					foreach ($decodedChoices as $choice) {
						if (!is_array($choice)) {
							continue;
						}
						$adultMinor = isset($choice['adult']) ? intval($choice['adult']) : 0;
						$childMinor = isset($choice['child']) ? intval($choice['child']) : 0;
						$roomMinor = isset($choice['room']) ? intval($choice['room']) : 0;
						$choices[] = array(
							'index'          => isset($choice['index']) ? intval($choice['index']) : 0,
							'label'          => isset($choice['name']) ? (string) $choice['name'] : '',
							'adultMinor'     => $adultMinor,
							'adultFormatted' => $schedule->formatCost($adultMinor, $currencyLower),
							'childMinor'     => $childMinor,
							'childFormatted' => $schedule->formatCost($childMinor, $currencyLower),
							'roomMinor'      => $roomMinor,
							'roomFormatted'  => $schedule->formatCost($roomMinor, $currencyLower),
						);
					}
				}
			}
			$hotelOptions[] = array(
				'optionKey'        => isset($opt['key']) ? intval($opt['key']) : 0,
				'name'             => isset($opt['name']) ? (string) $opt['name'] : '',
				'required'         => isset($opt['required']) && intval($opt['required']) === 1,
				'pricingBasis'     => booking_package_AiAgentAdmin::formatHotelOptionPricingBasis($opt['range'] ?? ($opt['charges'] ?? 'allDays')),
				'calculationBasis' => booking_package_AiAgentAdmin::formatHotelOptionCalculationBasis($opt['target'] ?? 'guests'),
				'choices'          => $choices,
			);
		}

		// Taxes & surcharges - getTaxes() applies verifyTax(), which sets active='false' on free plan.
		$rawTaxes = $setting->getTaxes($keyInt, 'yes', null);
		$taxes = array();
		foreach ((array) $rawTaxes as $tax) {
			if (!is_array($tax) || !isset($tax['active']) || $tax['active'] !== 'true') {
				continue;
			}
			$taxOut = array(
				'taxKey'            => isset($tax['key']) ? intval($tax['key']) : 0,
				'name'              => isset($tax['name']) ? (string) $tax['name'] : '',
				'type'              => isset($tax['type']) ? (string) $tax['type'] : 'tax',
				'taxMode'           => booking_package_AiAgentAdmin::formatTaxMode($tax['tax'] ?? 'tax_inclusive'),
				'calculationMethod' => booking_package_AiAgentAdmin::formatTaxCalculationMethod($tax['method'] ?? 'addition'),
				'value'             => isset($tax['value']) ? floatval($tax['value']) : 0.0,
			);
			if ($calType === 'hotel') {
				$taxOut['calculationBasis'] = booking_package_AiAgentAdmin::formatTaxCalculationBasis($tax['target'] ?? 'room');
				$taxOut['pricingBasis'] = booking_package_AiAgentAdmin::formatTaxPricingBasis($tax['scope'] ?? 'booking');
			}
			$taxes[] = $taxOut;
		}

		// Form fields - active fields only, no PII values.
		$groupFieldEnabled = booking_package_AiAgentAdmin::isPluginFeatureFlagEnabled('groupOfInputField');
		$rawForm = $setting->getForm($keyInt);
		$formFields = array();
		foreach ((array) $rawForm as $idx => $field) {
			if (!is_array($field) || !isset($field['active']) || $field['active'] !== 'true') {
				continue;
			}
			$field = $setting->getTranslateFormField($field, $keyInt, get_locale(), 'form_field');
			$fieldId = isset($field['id']) && $field['id'] !== '' ? (string) $field['id'] : ('form' . $idx);
			$requiredFlag = isset($field['required']) ? (string) $field['required'] : 'false';
			$optionsList = array();
			if (isset($field['options']) && is_array($field['options'])) {
				foreach ($field['options'] as $optVal) {
					$optStr = trim((string) $optVal);
					if ($optStr !== '') {
						$optionsList[] = $optStr;
					}
				}
			}
			$fieldOut = array(
				'id'                => $fieldId,
				'name'              => isset($field['name']) ? (string) $field['name'] : $fieldId,
				'url'               => isset($field['uri']) ? (string) $field['uri'] : '',
				'placeholder'       => isset($field['placeholder']) ? (string) $field['placeholder'] : '',
				'description'       => isset($field['description']) ? (string) $field['description'] : '',
				'required'          => booking_package_AiAgentAdmin::formatFormRequired($requiredFlag),
				'requiredForPublic' => ($requiredFlag === 'true' || $requiredFlag === 'true_frontEnd'),
				'isName'            => isset($field['isName']) && $field['isName'] === 'true',
				'isEmail'           => isset($field['isEmail']) && $field['isEmail'] === 'true',
				'isSms'             => isset($field['isSMS']) && $field['isSMS'] === 'true',
				'isLocation'        => isset($field['isAddress']) && $field['isAddress'] === 'true',
				'isTerms'           => isset($field['isTerms']) && $field['isTerms'] === 'true',
				'saveUserInput'     => isset($field['isAutocomplete']) ? ($field['isAutocomplete'] === 'true') : true,
				'target'            => booking_package_AiAgentAdmin::formatFormTarget($field['targetCustomers'] ?? 'customersAndUsers'),
				'type'              => isset($field['type']) ? strtoupper((string) $field['type']) : 'TEXT',
				'options'           => $optionsList,
			);
			if ($groupFieldEnabled) {
				$fieldOut['groupId'] = isset($field['groupId']) ? (string) $field['groupId'] : '';
			}
			$formFields[] = $fieldOut;
		}

		return array(
			'schemaVersion' => '1.0',
			'calendar'      => $calendarSummary,
			'bookingRules'  => $bookingRules,
			'payment'       => $payment,
			'services'      => $services,
			'guests'        => $guests,
			'hotelOptions'  => $hotelOptions,
			'taxes'         => $taxes,
			'formFields'    => $formFields,
		);
	}

	/**
	 * Parse and validate a YYYY-MM-DD date string strictly.
	 *
	 * @param string       $dateStr Date string.
	 * @param DateTimeZone $tz      Calendar timezone.
	 * @return DateTimeImmutable|false
	 */
	private function parseStrictDate($dateStr, $tz) {
		if (!is_string($dateStr) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr) !== 1) {
			return false;
		}
		$dt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateStr, $tz);
		if ($dt === false || $dt->format('Y-m-d') !== $dateStr) {
			return false;
		}
		return $dt;
	}

	/**
	 * Pure PHP helper 3: Get availability over a date range (max 62 days, multi-month supported).
	 *
	 * @param int|string $calendarKey   Calendar account key.
	 * @param string     $startDate     YYYY-MM-DD start date.
	 * @param string     $endDate       YYYY-MM-DD end date.
	 * @param bool       $onlyAvailable Filter to bookable days and slots when true.
	 * @param string     $context       'public' or 'admin'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function getAvailability($calendarKey, $startDate, $endDate, $onlyAvailable = true, $context = 'public') {
		$this->ensureAdminAssistantClassLoaded();
		$context = $this->normalizeContext($context);
		$onlyAvailable = (bool) $onlyAvailable;
		$schedule = $this->createSchedule();
		$resolved = $this->resolveAuthorizedCalendar($calendarKey, $context, $schedule);
		if (is_wp_error($resolved)) {
			return $resolved;
		}

		$account = $resolved['account'];
		$keyInt = intval($account['key']);
		$type = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
			? $account['timezone']
			: 'UTC';
		$tz = $this->createDateTimeZone($tzName);
		$currencyUpper = $this->getSiteCurrencyUpper();
		$currencyLower = strtolower($currencyUpper);

		$startDt = $this->parseStrictDate($startDate, $tz);
		if ($startDt === false) {
			return $this->makeError(
				'INVALID_DATE_FORMAT',
				'startDate must be a valid calendar date in YYYY-MM-DD format.',
				400,
				'startDate',
				'Provide startDate in YYYY-MM-DD format, e.g. 2026-12-15.'
			);
		}

		$endDt = $this->parseStrictDate($endDate, $tz);
		if ($endDt === false) {
			return $this->makeError(
				'INVALID_DATE_FORMAT',
				'endDate must be a valid calendar date in YYYY-MM-DD format.',
				400,
				'endDate',
				'Provide endDate in YYYY-MM-DD format, e.g. 2026-12-21.'
			);
		}

		if ($endDt < $startDt) {
			return $this->makeError(
				'INVALID_DATE_RANGE',
				'endDate must be on or after startDate.',
				400,
				'endDate',
				'Set endDate greater than or equal to startDate.'
			);
		}

		$inclusiveDays = intval($startDt->diff($endDt)->days) + 1;
		if ($inclusiveDays > 62) {
			return $this->makeError(
				'DATE_RANGE_EXCEEDED',
				'The requested date range exceeds the maximum of 62 days.',
				400,
				'endDate',
				'Limit the range between startDate and endDate to at most 62 days.'
			);
		}

		$monthsToFetch = array();
		$cursor = $startDt->modify('first day of this month');
		$lastMonthStart = $endDt->modify('first day of this month');
		while ($cursor <= $lastMonthStart) {
			$monthsToFetch[] = array(
				'year'  => intval($cursor->format('Y')),
				'month' => intval($cursor->format('n')),
			);
			$cursor = $cursor->modify('+1 month');
		}

		$mergedSchedules = array();
		$mergedRegularHolidays = array();
		$previousTimezone = date_default_timezone_get();

		try {
			foreach ($monthsToFetch as $ym) {
				$reserveData = $schedule->getReservationData(
					$ym['month'],
					1,
					$ym['year'],
					false,
					($context === 'public'),
					$keyInt
				);
				if (is_array($reserveData)) {
					if (isset($reserveData['schedule']) && is_array($reserveData['schedule'])) {
						foreach ($reserveData['schedule'] as $ymdKey => $slotRows) {
							$mergedSchedules[intval($ymdKey)] = is_array($slotRows) ? $slotRows : array();
						}
					}
					if (isset($reserveData['regularHoliday']['calendar']) && is_array($reserveData['regularHoliday']['calendar'])) {
						foreach ($reserveData['regularHoliday']['calendar'] as $ymdKey => $holidayInfo) {
							$mergedRegularHolidays[intval($ymdKey)] = $holidayInfo;
						}
					}
				}
			}
		} finally {
			if (is_string($previousTimezone) && $previousTimezone !== '') {
				date_default_timezone_set($previousTimezone);
			}
		}

		$nowUnix = time();
		$unavailableDaysFromToday = isset($account['unavailableDaysFromToday']) ? max(0, intval($account['unavailableDaysFromToday'])) : 0;
		$minHotelDateYmd = intval((new DateTimeImmutable('@' . ($nowUnix + ($unavailableDaysFromToday * 86400))))->setTimezone($tz)->format('Ymd'));

		$days = array();
		$dayCursor = $startDt;
		while ($dayCursor <= $endDt) {
			$dateIso = $dayCursor->format('Y-m-d');
			$ymdInt = intval($dayCursor->format('Ymd'));
			$isHoliday = (
				isset($mergedRegularHolidays[$ymdInt]['status'])
				&& intval($mergedRegularHolidays[$ymdInt]['status']) === 1
			);
			$rawSlots = isset($mergedSchedules[$ymdInt]) && is_array($mergedSchedules[$ymdInt]) ? $mergedSchedules[$ymdInt] : array();

			$slots = array();
			$hasBookableSlot = false;
			foreach ($rawSlots as $slot) {
				if (!is_array($slot)) {
					continue;
				}
				$startUnix = isset($slot['unixTime']) ? intval($slot['unixTime']) : 0;
				$deadlineMinutes = isset($slot['deadlineTime']) ? intval($slot['deadlineTime']) : 0;
				$deadlineUnix = isset($slot['unixTimeDeadline']) ? intval($slot['unixTimeDeadline']) : ($startUnix - ($deadlineMinutes * 60));
				$capacity = isset($slot['capacity']) ? intval($slot['capacity']) : 0;
				$remainder = isset($slot['remainder']) ? intval($slot['remainder']) : 0;
				$isStopped = (isset($slot['stop']) && (string) $slot['stop'] === 'true');
				$baseCostMinor = isset($slot['cost']) ? intval($slot['cost']) : 0;

				if ($type === 'hotel') {
					$isWithinDeadline = ($context === 'admin') || ($ymdInt >= $minHotelDateYmd);
				} else {
					$isWithinDeadline = ($context === 'admin') || ($deadlineUnix >= $nowUnix);
				}

				$slotBookable = (!$isHoliday && !$isStopped && $remainder > 0 && $isWithinDeadline);
				if ($slotBookable) {
					$hasBookableSlot = true;
				}

				if ($onlyAvailable && !$slotBookable) {
					continue;
				}

				$startIso = (new DateTimeImmutable('@' . $startUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM);
				$deadlineIso = (new DateTimeImmutable('@' . $deadlineUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM);

				$slots[] = array(
					'scheduleKey'       => isset($slot['key']) ? intval($slot['key']) : 0,
					'startIso'          => $startIso,
					'startUnix'         => $startUnix,
					'deadlineIso'       => $deadlineIso,
					'title'             => isset($slot['title']) && $slot['title'] !== null ? (string) $slot['title'] : '',
					'capacity'          => $capacity,
					'remainder'         => $remainder,
					'bookable'          => $slotBookable,
					'baseCostMinor'     => $baseCostMinor,
					'baseCostFormatted' => $schedule->formatCost($baseCostMinor, $currencyLower),
				);
			}

			$closedReason = null;
			if ($isHoliday) {
				$closedReason = 'regular_holiday';
			} else if (empty($rawSlots)) {
				$closedReason = 'no_schedule';
			} else if (!$hasBookableSlot) {
				$closedReason = 'fully_booked_or_closed';
			}

			$dayBookable = (!$isHoliday && $hasBookableSlot);
			if (!$onlyAvailable || $dayBookable) {
				$days[] = array(
					'date'         => $dateIso,
					'bookable'     => $dayBookable,
					'closedReason' => $closedReason,
					'slots'        => $slots,
				);
			}

			$dayCursor = $dayCursor->modify('+1 day');
		}

		return array(
			'schemaVersion' => '1.0',
			'calendarKey'   => $keyInt,
			'type'          => $type,
			'timezone'      => $tzName,
			'currency'      => $currencyUpper,
			'days'          => $days,
		);
	}

	/**
	 * Parse strict 24-hour HH:MM time string into minutes from midnight.
	 *
	 * @param mixed $timeStr Raw time string.
	 * @return int|false
	 */
	private function parseStrictTimeHm($timeStr) {
		if (!is_string($timeStr) || preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', trim($timeStr), $m) !== 1) {
			return false;
		}
		return (intval($m[1]) * 60) + intval($m[2]);
	}

	/**
	 * Phase 4 Step 1: Smart availability search across Day time slots or Hotel consecutive-night windows.
	 *
	 * @param array<string, mixed> $input   Search filters and calendarKey.
	 * @param string               $context 'public' or 'admin'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function findAvailableSlots($input, $context = 'public') {
		$input = is_array($input) ? $input : array();
		$context = $this->normalizeContext($context);
		$calendarKey = isset($input['calendarKey']) ? $input['calendarKey'] : 0;

		$schedule = $this->createSchedule();
		$resolved = $this->resolveAuthorizedCalendar($calendarKey, $context, $schedule);
		if (is_wp_error($resolved)) {
			return $resolved;
		}

		$account = $resolved['account'];
		$keyInt = intval($account['key']);
		$type = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
			? $account['timezone']
			: 'UTC';
		$tz = $this->createDateTimeZone($tzName);

		$applicantCount = 1;
		if (array_key_exists('applicantCount', $input) && $input['applicantCount'] !== null && $input['applicantCount'] !== '') {
			if (is_bool($input['applicantCount']) || filter_var($input['applicantCount'], FILTER_VALIDATE_INT) === false || intval($input['applicantCount']) < 1) {
				return $this->makeError(
					'INVALID_APPLICANT_COUNT',
					'applicantCount must be a positive integer.',
					400,
					'applicantCount',
					'Provide applicantCount as an integer >= 1.'
				);
			}
			$applicantCount = intval($input['applicantCount']);
		}

		$nights = ($type === 'hotel') ? 1 : null;
		if (array_key_exists('nights', $input) && $input['nights'] !== null && $input['nights'] !== '') {
			if (is_bool($input['nights']) || filter_var($input['nights'], FILTER_VALIDATE_INT) === false || intval($input['nights']) < 1) {
				return $this->makeError(
					'INVALID_STAY_LENGTH',
					'nights must be a positive integer.',
					400,
					'nights',
					'Provide nights as an integer >= 1.'
				);
			}
			$nights = intval($input['nights']);
		}

		$limit = 10;
		if (array_key_exists('limit', $input) && $input['limit'] !== null && $input['limit'] !== '') {
			if (is_bool($input['limit']) || filter_var($input['limit'], FILTER_VALIDATE_INT) === false) {
				return $this->makeError(
					'INVALID_LIMIT',
					'limit must be an integer between 1 and 50.',
					400,
					'limit',
					'Provide limit between 1 and 50.'
				);
			}
			$limitVal = intval($input['limit']);
			if ($limitVal < 1 || $limitVal > 50) {
				return $this->makeError(
					'INVALID_LIMIT',
					'limit must be an integer between 1 and 50.',
					400,
					'limit',
					'Provide limit between 1 and 50.'
				);
			}
			$limit = $limitVal;
		}

		$weekdaysFilter = null;
		if (array_key_exists('weekdays', $input) && $input['weekdays'] !== null && $input['weekdays'] !== '') {
			$rawWeekdays = $input['weekdays'];
			if (is_string($rawWeekdays)) {
				$rawWeekdays = array_values(array_filter(array_map('trim', explode(',', $rawWeekdays)), static function ($v) {
					return $v !== '';
				}));
			}
			if (!is_array($rawWeekdays)) {
				return $this->makeError(
					'INVALID_WEEKDAYS',
					'weekdays must be an array of integers from 0 (Sunday) to 6 (Saturday).',
					400,
					'weekdays',
					'Provide weekdays such as [1, 3, 5].'
				);
			}
			$weekdaysFilter = array();
			foreach ($rawWeekdays as $wd) {
				if (is_bool($wd) || filter_var($wd, FILTER_VALIDATE_INT) === false) {
					return $this->makeError(
						'INVALID_WEEKDAYS',
						'Each weekday must be an integer from 0 (Sunday) to 6 (Saturday).',
						400,
						'weekdays',
						'Provide weekdays as integers 0..6.'
					);
				}
				$wdInt = intval($wd);
				if ($wdInt < 0 || $wdInt > 6) {
					return $this->makeError(
						'INVALID_WEEKDAYS',
						'Each weekday must be an integer from 0 (Sunday) to 6 (Saturday).',
						400,
						'weekdays',
						'Use 0=Sunday through 6=Saturday.'
					);
				}
				$weekdaysFilter[$wdInt] = true;
			}
			if (empty($weekdaysFilter)) {
				$weekdaysFilter = null;
			}
		}

		$timeFromMins = null;
		if (array_key_exists('timeFrom', $input) && $input['timeFrom'] !== null && $input['timeFrom'] !== '') {
			$parsedFrom = $this->parseStrictTimeHm($input['timeFrom']);
			if ($parsedFrom === false) {
				return $this->makeError(
					'INVALID_TIME_FORMAT',
					'timeFrom must be in 24-hour HH:MM format.',
					400,
					'timeFrom',
					'Provide timeFrom in 24-hour HH:MM format, e.g. 09:00.'
				);
			}
			$timeFromMins = $parsedFrom;
		}

		$timeToMins = null;
		if (array_key_exists('timeTo', $input) && $input['timeTo'] !== null && $input['timeTo'] !== '') {
			$parsedTo = $this->parseStrictTimeHm($input['timeTo']);
			if ($parsedTo === false) {
				return $this->makeError(
					'INVALID_TIME_FORMAT',
					'timeTo must be in 24-hour HH:MM format.',
					400,
					'timeTo',
					'Provide timeTo in 24-hour HH:MM format, e.g. 17:00.'
				);
			}
			$timeToMins = $parsedTo;
		}

		if ($timeFromMins !== null && $timeToMins !== null && $timeFromMins > $timeToMins) {
			return $this->makeError(
				'INVALID_TIME_RANGE',
				'timeTo must be on or after timeFrom.',
				400,
				'timeTo',
				'Set timeTo greater than or equal to timeFrom.'
			);
		}

		if (array_key_exists('serviceKeys', $input) && $input['serviceKeys'] !== null && $input['serviceKeys'] !== '') {
			$rawServiceKeys = $input['serviceKeys'];
			if (is_string($rawServiceKeys)) {
				$rawServiceKeys = array_values(array_filter(array_map('trim', explode(',', $rawServiceKeys)), static function ($v) {
					return $v !== '';
				}));
			}
			if (!is_array($rawServiceKeys)) {
				return $this->makeError(
					'INVALID_SERVICE_SELECTION',
					'serviceKeys must be an array of positive integer serviceKey values.',
					400,
					'serviceKeys',
					'Call get-calendar-context to inspect active serviceKeys for this calendar.'
				);
			}
			if (!empty($rawServiceKeys)) {
				if ($type === 'hotel') {
					return $this->makeError(
						'INVALID_SERVICE_SELECTION',
						'serviceKeys are only supported on Day calendars.',
						400,
						'serviceKeys',
						'Omit serviceKeys when searching Hotel calendars.'
					);
				}
				$activeCourses = $this->createSetting()->getCourseList($keyInt);
				$activeServiceMap = array();
				foreach ((array) $activeCourses as $course) {
					if (is_array($course) && isset($course['active']) && $course['active'] === 'true' && isset($course['key'])) {
						$activeServiceMap[intval($course['key'])] = true;
					}
				}
				foreach ($rawServiceKeys as $sk) {
					if (is_bool($sk) || filter_var($sk, FILTER_VALIDATE_INT) === false || intval($sk) <= 0) {
						return $this->makeError(
							'INVALID_SERVICE_SELECTION',
							'Each entry in serviceKeys must be a positive integer.',
							400,
							'serviceKeys',
							'Call get-calendar-context to obtain valid serviceKeys.'
						);
					}
					$skInt = intval($sk);
					if (!isset($activeServiceMap[$skInt])) {
						return $this->makeError(
							'INVALID_SERVICE_SELECTION',
							sprintf('Service %d does not exist or is not active on this calendar.', $skInt),
							400,
							'serviceKeys',
							'Call get-calendar-context to inspect active services for this calendar.'
						);
					}
				}
			}
		}

		$startDateStr = (isset($input['startDate']) && is_string($input['startDate']) && trim($input['startDate']) !== '')
			? trim($input['startDate'])
			: (new DateTimeImmutable('now', $tz))->format('Y-m-d');
		$startDt = $this->parseStrictDate($startDateStr, $tz);
		if ($startDt === false) {
			return $this->makeError(
				'INVALID_DATE_FORMAT',
				'startDate must be a valid calendar date in YYYY-MM-DD format.',
				400,
				'startDate',
				'Provide startDate in YYYY-MM-DD format, e.g. 2026-12-15.'
			);
		}

		$endDateStr = (isset($input['endDate']) && is_string($input['endDate']) && trim($input['endDate']) !== '')
			? trim($input['endDate'])
			: '';
		if ($endDateStr === '') {
			$defaultSpan = ($type === 'hotel' && $nights !== null && $nights > 6) ? min(61, $nights) : 6;
			$endDateStr = $startDt->modify('+' . $defaultSpan . ' days')->format('Y-m-d');
		}

		$availability = $this->getAvailability($keyInt, $startDateStr, $endDateStr, true, $context);
		if (is_wp_error($availability)) {
			return $availability;
		}

		$currencyUpper = isset($availability['currency']) ? (string) $availability['currency'] : $this->getSiteCurrencyUpper();
		$currencyLower = strtolower($currencyUpper);
		$daysList = isset($availability['days']) && is_array($availability['days']) ? $availability['days'] : array();
		$matched = array();

		if ($type === 'hotel') {
			$stayNights = ($nights !== null && $nights > 0) ? $nights : 1;
			$daysByDate = array();
			foreach ($daysList as $dayItem) {
				if (is_array($dayItem) && !empty($dayItem['date'])) {
					$daysByDate[(string) $dayItem['date']] = $dayItem;
				}
			}

			foreach ($daysList as $dayItem) {
				if (!is_array($dayItem) || empty($dayItem['date']) || empty($dayItem['bookable'])) {
					continue;
				}
				$checkInDate = (string) $dayItem['date'];
				$checkInDt = $this->parseStrictDate($checkInDate, $tz);
				if ($checkInDt === false) {
					continue;
				}
				$checkInWeekday = intval($checkInDt->format('w'));
				if ($weekdaysFilter !== null && !isset($weekdaysFilter[$checkInWeekday])) {
					continue;
				}

				$allNightsAvailable = true;
				$minRemaining = null;
				$totalBaseCostMinor = 0;
				$checkInScheduleKey = 0;

				for ($n = 0; $n < $stayNights; $n++) {
					$nightDate = $checkInDt->modify('+' . $n . ' days')->format('Y-m-d');
					if (!isset($daysByDate[$nightDate]) || empty($daysByDate[$nightDate]['bookable']) || empty($daysByDate[$nightDate]['slots'][0])) {
						$allNightsAvailable = false;
						break;
					}
					$nightSlot = $daysByDate[$nightDate]['slots'][0];
					$rem = isset($nightSlot['remainder']) ? intval($nightSlot['remainder']) : 0;
					if ($rem < $applicantCount) {
						$allNightsAvailable = false;
						break;
					}
					if ($n === 0) {
						$checkInScheduleKey = isset($nightSlot['scheduleKey']) ? intval($nightSlot['scheduleKey']) : 0;
					}
					if ($minRemaining === null || $rem < $minRemaining) {
						$minRemaining = $rem;
					}
					$totalBaseCostMinor += isset($nightSlot['baseCostMinor']) ? intval($nightSlot['baseCostMinor']) : 0;
				}

				if (!$allNightsAvailable || $minRemaining === null) {
					continue;
				}

				$checkOutDate = $checkInDt->modify('+' . $stayNights . ' days')->format('Y-m-d');
				$matched[] = array(
					'scheduleKey'            => $checkInScheduleKey,
					'checkInDate'            => $checkInDate,
					'checkOutDate'           => $checkOutDate,
					'nights'                 => $stayNights,
					'checkInWeekday'         => $checkInWeekday,
					'minRemainingRooms'      => $minRemaining,
					'remainingCapacity'      => $minRemaining,
					'totalBaseCostMinor'     => $totalBaseCostMinor,
					'totalBaseCostFormatted' => html_entity_decode(strip_tags((string) $schedule->formatCost($totalBaseCostMinor, $currencyLower)), ENT_QUOTES, 'UTF-8'),
				);
			}
		} else {
			foreach ($daysList as $dayItem) {
				if (!is_array($dayItem) || empty($dayItem['date']) || empty($dayItem['bookable']) || empty($dayItem['slots'])) {
					continue;
				}
				$dateIso = (string) $dayItem['date'];
				$dayDt = $this->parseStrictDate($dateIso, $tz);
				if ($dayDt === false) {
					continue;
				}
				$weekdayInt = intval($dayDt->format('w'));
				if ($weekdaysFilter !== null && !isset($weekdaysFilter[$weekdayInt])) {
					continue;
				}

				foreach ($dayItem['slots'] as $slot) {
					if (!is_array($slot) || empty($slot['bookable'])) {
						continue;
					}
					$rem = isset($slot['remainder']) ? intval($slot['remainder']) : 0;
					if ($rem < $applicantCount) {
						continue;
					}
					$startUnix = isset($slot['startUnix']) ? intval($slot['startUnix']) : 0;
					$slotTimeHm = (new DateTimeImmutable('@' . $startUnix))->setTimezone($tz)->format('H:i');
					$slotMins = $this->parseStrictTimeHm($slotTimeHm);
					if ($slotMins === false) {
						continue;
					}
					if ($timeFromMins !== null && $slotMins < $timeFromMins) {
						continue;
					}
					if ($timeToMins !== null && $slotMins > $timeToMins) {
						continue;
					}

					$matched[] = array(
						'scheduleKey'       => isset($slot['scheduleKey']) ? intval($slot['scheduleKey']) : 0,
						'date'              => $dateIso,
						'weekday'           => $weekdayInt,
						'time'              => $slotTimeHm,
						'startIso'          => isset($slot['startIso']) ? (string) $slot['startIso'] : '',
						'startUnix'         => $startUnix,
						'deadlineIso'       => isset($slot['deadlineIso']) ? (string) $slot['deadlineIso'] : '',
						'title'             => isset($slot['title']) ? (string) $slot['title'] : '',
						'capacity'          => isset($slot['capacity']) ? intval($slot['capacity']) : 0,
						'remainder'         => $rem,
						'remainingCapacity' => $rem,
						'baseCostMinor'     => isset($slot['baseCostMinor']) ? intval($slot['baseCostMinor']) : 0,
						'baseCostFormatted' => isset($slot['baseCostFormatted']) ? (string) $slot['baseCostFormatted'] : '',
					);
				}
			}
		}

		$totalMatched = count($matched);
		$candidates = array_slice($matched, 0, $limit);
		$truncated = ($totalMatched > count($candidates));

		$result = array(
			'schemaVersion'  => '1.0',
			'calendarKey'    => $keyInt,
			'type'           => $type,
			'timezone'       => $tzName,
			'currency'       => $currencyUpper,
			'startDate'      => $startDateStr,
			'endDate'        => $endDateStr,
			'applicantCount' => $applicantCount,
			'limit'          => $limit,
			'totalMatched'   => $totalMatched,
			'truncated'      => $truncated,
			'candidates'     => $candidates,
		);
		if ($type === 'hotel') {
			$result['nights'] = ($nights !== null && $nights > 0) ? $nights : 1;
		}
		return $result;
	}

	/**
	 * List booked reservations and customer details for a calendar across a date range (Admin only).
	 *
	 * @param int|string $calendarKey Calendar account key.
	 * @param string     $startDate   YYYY-MM-DD start date.
	 * @param string     $endDate     YYYY-MM-DD end date.
	 * @param string     $status      Optional status filter ('all', 'pending', 'approved', 'canceled').
	 * @param int        $limit       Maximum number of rows to return (1-200).
	 * @return array<string, mixed>|WP_Error
	 */
	/**
	 * Sanitize booking options list for non-PII admin responses using an explicit allowlist.
	 *
	 * @param array<int|string, mixed> $options Raw decoded options array.
	 * @return array<int|string, mixed>
	 */
	private function sanitizeOptionsForNonPii($options) {
		$allowedItemKeys = array('key', 'name', 'title', 'time', 'cost', 'cost_1', 'cost_2', 'cost_3', 'cost_4', 'cost_5', 'cost_6', 'service', 'selected', 'price');
		$sanitized = array();
		foreach ((array) $options as $k => $item) {
			if (!is_array($item)) {
				continue;
			}
			$cleanItem = array();
			foreach ($allowedItemKeys as $allowedKey) {
				if (array_key_exists($allowedKey, $item)) {
					$cleanItem[$allowedKey] = $item[$allowedKey];
				}
			}
			if (isset($item['options']) && is_array($item['options'])) {
				$cleanSubOptions = array();
				foreach ($item['options'] as $subKey => $subVal) {
					if (is_scalar($subVal)) {
						$cleanSubOptions[] = (string) $subVal;
					} else if (is_array($subVal)) {
						$cleanSub = array();
						foreach (array('key', 'name', 'title', 'cost', 'price', 'selected') as $allowedSubKey) {
							if (array_key_exists($allowedSubKey, $subVal)) {
								$cleanSub[$allowedSubKey] = $subVal[$allowedSubKey];
							}
						}
						if (!empty($cleanSub)) {
							$cleanSubOptions[] = $cleanSub;
						}
					}
				}
				$cleanItem['options'] = $cleanSubOptions;
			}
			$sanitized[] = $cleanItem;
		}
		return $sanitized;
	}

	/**
	 * Sanitize guests structure for non-PII admin responses using an explicit allowlist.
	 *
	 * @param array<string, mixed>|null $guests Raw decoded guests map.
	 * @return array<string, mixed>|null
	 */
	private function sanitizeGuestsForNonPii($guests) {
		if (!is_array($guests)) {
			return null;
		}
		$this->ensureAdminAssistantClassLoaded();
		$allowedScalarKeys = array(
			'isGuests', 'applicantCount', 'requiredTotalNumberOfGuests',
			'unrequiredTotalNumberOfGuests', 'reflectService', 'reflectAdditional',
			'reflectServiceTitle', 'reflectAdditionalTitle',
		);
		if (booking_package_AiAgentAdmin::isPluginFeatureFlagEnabled('limitNumberOfGuests')) {
			$allowedScalarKeys[] = 'limitNumberOfGuests';
		}
		$clean = array();
		foreach ($allowedScalarKeys as $k) {
			if (array_key_exists($k, $guests)) {
				$clean[$k] = $guests[$k];
			}
		}
		if (isset($guests['guests']) && is_array($guests['guests'])) {
			$cleanGuests = array();
			foreach ($guests['guests'] as $gKey => $gItem) {
				if (!is_array($gItem)) {
					continue;
				}
				$cleanEntry = array();
				foreach (array('key', 'name', 'title', 'number', 'cost', 'price', 'selected', 'type', 'min', 'max', 'applicantCount') as $ak) {
					if (array_key_exists($ak, $gItem)) {
						$cleanEntry[$ak] = $gItem[$ak];
					}
				}
				$cleanGuests[$gKey] = $cleanEntry;
			}
			$clean['guests'] = $cleanGuests;
		}
		return $clean;
	}

	/**
	 * Sanitize hotel accommodationDetails for non-PII admin responses using an explicit allowlist.
	 *
	 * @param array<string, mixed>|null $accommodation Raw decoded accommodationDetails map.
	 * @return array<string, mixed>|null
	 */
	private function sanitizeAccommodationDetailsForNonPii($accommodation) {
		if (!is_array($accommodation)) {
			return null;
		}
		$allowedScalarKeys = array(
			'type', 'nights', 'applicantCount', 'adult', 'children', 'taxes', 'taxesFee',
			'checkIn', 'checkOut', 'lastUnixTime', 'accommodationFee', 'additionalFee',
			'extraChargeAmount', 'personAmount', 'optionsAmount', 'totalCost',
		);
		$clean = array();
		foreach ($allowedScalarKeys as $k) {
			if (array_key_exists($k, $accommodation)) {
				$clean[$k] = $accommodation[$k];
			}
		}
		if (isset($accommodation['optionsList']) && is_array($accommodation['optionsList'])) {
			$clean['optionsList'] = $this->sanitizeOptionsForNonPii($accommodation['optionsList']);
		}
		if (isset($accommodation['rooms']) && is_array($accommodation['rooms'])) {
			$cleanRooms = array();
			$allowedRoomScalarKeys = array(
				'booking', 'requiredGuests', 'requiredOptions', 'adult', 'children',
				'personAmount', 'optionsAmount', 'amount', 'additionalFee', 'person', 'totalNumberOfOptions',
			);
			foreach ($accommodation['rooms'] as $room) {
				if (!is_array($room)) {
					continue;
				}
				$cleanRoom = array();
				foreach ($allowedRoomScalarKeys as $rk) {
					if (array_key_exists($rk, $room)) {
						$cleanRoom[$rk] = $room[$rk];
					}
				}
				if (isset($room['guests']) && is_array($room['guests'])) {
					$cleanRoomGuests = array();
					foreach ($room['guests'] as $rgk => $rgv) {
						if (is_array($rgv)) {
							$entry = array();
							foreach (array('key', 'name', 'number', 'price', 'cost', 'selected') as $ak) {
								if (array_key_exists($ak, $rgv)) {
									$entry[$ak] = $rgv[$ak];
								}
							}
							$cleanRoomGuests[$rgk] = $entry;
						} else if (is_scalar($rgv)) {
							$cleanRoomGuests[$rgk] = $rgv;
						}
					}
					$cleanRoom['guests'] = $cleanRoomGuests;
				}
				if (isset($room['options']) && is_array($room['options'])) {
					$cleanRoom['options'] = $this->sanitizeOptionsForNonPii($room['options']);
				}
				$cleanRooms[] = $cleanRoom;
			}
			$clean['rooms'] = $cleanRooms;
		}
		return $clean;
	}

	/**
	 * List booked reservations for a calendar (Admin-only, PII strictly gated by ai_agent_admin_include_pii).
	 *
	 * @param int|string $calendarKey Calendar account key.
	 * @param string     $startDate   YYYY-MM-DD start date.
	 * @param string     $endDate     YYYY-MM-DD end date (defaults to startDate).
	 * @param string     $status      all|pending|approved|canceled.
	 * @param int        $limit       Max records (1..200).
	 * @return array<string, mixed>|WP_Error
	 */
	public function listBookings($calendarKey, $startDate, $endDate = '', $status = 'all', $limit = 100) {
		global $wpdb;

		$schedule = $this->createSchedule();
		$resolved = $this->resolveAuthorizedCalendar($calendarKey, 'admin', $schedule);
		if (is_wp_error($resolved)) {
			return $resolved;
		}

		$settings = $this->getSettings();
		$includePii = (intval($settings['ai_agent_admin_include_pii']) === 1);

		$account = $resolved['account'];
		$keyInt = intval($account['key']);
		$type = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
			? $account['timezone']
			: 'UTC';
		$tz = $this->createDateTimeZone($tzName);

		$startDt = $this->parseStrictDate((string) $startDate, $tz);
		if ($startDt === false) {
			return $this->makeError(
				'INVALID_DATE_FORMAT',
				'startDate must be a valid calendar date in YYYY-MM-DD format.',
				400,
				'startDate',
				'Provide startDate in YYYY-MM-DD format, e.g. 2026-12-15.'
			);
		}

		if ($endDate === null || $endDate === '') {
			$endDate = $startDate;
		}
		$endDt = $this->parseStrictDate((string) $endDate, $tz);
		if ($endDt === false) {
			return $this->makeError(
				'INVALID_DATE_FORMAT',
				'endDate must be a valid calendar date in YYYY-MM-DD format.',
				400,
				'endDate',
				'Provide endDate in YYYY-MM-DD format, e.g. 2026-12-21.'
			);
		}

		if ($endDt < $startDt) {
			return $this->makeError(
				'INVALID_DATE_RANGE',
				'endDate must be on or after startDate.',
				400,
				'endDate',
				'Set endDate greater than or equal to startDate.'
			);
		}

		$inclusiveDays = intval($startDt->diff($endDt)->days) + 1;
		if ($inclusiveDays > 62) {
			return $this->makeError(
				'DATE_RANGE_EXCEEDED',
				'The requested date range exceeds the maximum of 62 days.',
				400,
				'endDate',
				'Limit the range between startDate and endDate to at most 62 days.'
			);
		}

		$statusNormalized = is_string($status) ? strtolower(trim($status)) : 'all';
		if ($statusNormalized === '') {
			$statusNormalized = 'all';
		}
		$allowedStatuses = array('all', 'pending', 'approved', 'canceled');
		if (!in_array($statusNormalized, $allowedStatuses, true)) {
			return $this->makeError(
				'INVALID_STATUS',
				'status must be one of: all, pending, approved, canceled.',
				400,
				'status',
				'Pass status as all, pending, approved, or canceled.'
			);
		}

		$limitInt = max(1, min(200, intval($limit)));
		$startUnix = $startDt->setTime(0, 0, 0)->getTimestamp();
		$endUnix = $endDt->setTime(23, 59, 59)->getTimestamp();

		$customersTable = $wpdb->prefix . 'booking_package_booked_customers';
		// Explicit column allowlist: never select praivateData or emails unless ai_agent_admin_include_pii === 1.
		$baseColumns = '`key`, `reserveTime`, `status`, `type`, `accountKey`, `checkIn`, `checkOut`, `scheduleUnixTime`, `scheduleTitle`, `scheduleKey`, `applicantCount`, `courseKey`, `courseTitle`, `courseName`, `courseTime`, `options`, `guests`, `accommodationDetails`, `payMode`, `payName`, `currency`, `user_id`';
		$columns = $includePii ? ($baseColumns . ', `praivateData`, `emails`') : $baseColumns;

		$whereSql = '`accountKey` = %d';
		$params = array($keyInt);

		if ($type === 'hotel') {
			$whereSql .= ' AND ((`checkIn` >= %d AND `checkIn` <= %d) OR (`checkOut` >= %d AND `checkOut` <= %d) OR (`checkIn` < %d AND `checkOut` > %d))';
			$params[] = $startUnix;
			$params[] = $endUnix;
			$params[] = $startUnix;
			$params[] = $endUnix;
			$params[] = $startUnix;
			$params[] = $endUnix;
			$orderSql = 'ORDER BY `checkIn` ASC, `key` ASC';
		} else {
			$whereSql .= ' AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d';
			$params[] = $startUnix;
			$params[] = $endUnix;
			$orderSql = 'ORDER BY `scheduleUnixTime` ASC, `key` ASC';
		}

		if ($statusNormalized !== 'all') {
			$whereSql .= ' AND `status` = %s';
			$params[] = $statusNormalized;
		}

		$params[] = $limitInt;
		$sql = $wpdb->prepare(
			"SELECT {$columns} FROM `{$customersTable}` WHERE {$whereSql} {$orderSql} LIMIT %d;",
			$params
		);
		$rows = $wpdb->get_results($sql, ARRAY_A);

		$bookings = array();
		foreach ((array) $rows as $row) {
			if (!is_array($row)) {
				continue;
			}

			$options = json_decode((string) ($row['options'] ?? ''), true);
			if (!is_array($options)) {
				$options = array();
			}
			$guests = json_decode((string) ($row['guests'] ?? ''), true);
			if (!is_array($guests)) {
				$guests = null;
			}
			$accommodation = json_decode((string) ($row['accommodationDetails'] ?? ''), true);
			if (!is_array($accommodation)) {
				$accommodation = null;
			}

			if (!$includePii) {
				$options = $this->sanitizeOptionsForNonPii($options);
				$guests = $this->sanitizeGuestsForNonPii($guests);
				$accommodation = $this->sanitizeAccommodationDetailsForNonPii($accommodation);
			}

			$schedUnix = intval($row['scheduleUnixTime'] ?? 0);
			$checkInUnix = intval($row['checkIn'] ?? 0);
			$checkOutUnix = intval($row['checkOut'] ?? 0);
			$reserveUnix = intval($row['reserveTime'] ?? 0);

			$bookingItem = array(
				'bookingKey'           => intval($row['key']),
				'status'               => isset($row['status']) ? (string) $row['status'] : '',
				'type'                 => isset($row['type']) ? (string) $row['type'] : $type,
				'scheduleKey'          => intval($row['scheduleKey'] ?? 0),
				'scheduleTitle'        => isset($row['scheduleTitle']) ? (string) $row['scheduleTitle'] : '',
				'startIso'             => ($schedUnix > 0) ? (new DateTimeImmutable('@' . $schedUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
				'checkInIso'           => ($checkInUnix > 0) ? (new DateTimeImmutable('@' . $checkInUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
				'checkOutIso'          => ($checkOutUnix > 0) ? (new DateTimeImmutable('@' . $checkOutUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
				'applicantCount'       => max(1, intval($row['applicantCount'] ?? 1)),
				'courseKey'            => isset($row['courseKey']) ? (string) $row['courseKey'] : '',
				'courseName'           => isset($row['courseName']) ? (string) $row['courseName'] : '',
				'courseTimeMinutes'    => intval($row['courseTime'] ?? 0),
				'options'              => $options,
				'guests'               => $guests,
				'accommodationDetails' => $accommodation,
				'payMode'              => isset($row['payMode']) ? (string) $row['payMode'] : '',
				'payName'              => isset($row['payName']) ? (string) $row['payName'] : '',
				'currency'             => isset($row['currency']) ? strtoupper((string) $row['currency']) : '',
				'userId'               => isset($row['user_id']) ? intval($row['user_id']) : null,
				'bookedAtIso'          => ($reserveUnix > 0) ? (new DateTimeImmutable('@' . $reserveUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
			);

			if ($includePii) {
				$customerForm = json_decode((string) ($row['praivateData'] ?? ''), true);
				if (!is_array($customerForm)) {
					$customerForm = array();
				}
				$emails = json_decode((string) ($row['emails'] ?? ''), true);
				if (!is_array($emails)) {
					$emails = array();
				}
				$bookingItem['customerForm'] = $customerForm;
				$bookingItem['emails'] = $emails;
			}

			$bookings[] = $bookingItem;
		}

		return array(
			'schemaVersion' => '1.0',
			'calendarKey'   => $keyInt,
			'type'          => $type,
			'timezone'      => $tzName,
			'startDate'     => $startDt->format('Y-m-d'),
			'endDate'       => $endDt->format('Y-m-d'),
			'includePii'    => $includePii,
			'count'         => count($bookings),
			'bookings'      => $bookings,
		);
	}

	/**
	 * Check whether the paid User Accounts (member) feature is active for the site (and optional calendar).
	 *
	 * @param array<string, mixed>|null $account Optional calendar account row.
	 * @return array{ok: bool, code: string, message: string, hint: string}
	 */
	private function checkMemberFeatureAvailability($account = null) {
		$setting = $this->createSetting();
		$siteExtensionsValid = (bool) $setting->getSiteStatus();
		$calendarExtensionsValid = true;
		if (is_array($account) && array_key_exists('isExtensionsValid', $account)) {
			$calendarExtensionsValid = (intval($account['isExtensionsValid']) === 1);
		}
		if (!$siteExtensionsValid || !$calendarExtensionsValid) {
			return array(
				'ok'      => false,
				'code'    => 'PAID_PLAN_REQUIRED',
				'message' => 'User account (member) features require an active paid plan.',
				'hint'    => 'Upgrade to the paid plan or use public bookingContext without member account features.',
			);
		}
		$functionForMember = intval(get_option($this->prefix . 'function_for_member', 0));
		if ($functionForMember !== 1) {
			return array(
				'ok'      => false,
				'code'    => 'FEATURE_DISABLED',
				'message' => 'User account (member) features are disabled in Booking Package General Settings.',
				'hint'    => 'Enable Allow User Accounts in General Settings > Users.',
			);
		}
		return array('ok' => true, 'code' => '', 'message' => '', 'hint' => '');
	}

	/**
	 * Validate bookingContext access permissions and feature flags.
	 *
	 * @param string                   $bookingContext 'public', 'member', or 'admin'.
	 * @param booking_package_schedule $schedule       Schedule instance.
	 * @return true|WP_Error
	 */
	private function validateBookingAccess($bookingContext, $schedule) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use booking endpoints.'
			);
		}

		if (!in_array($bookingContext, self::$allowedBookingContexts, true)) {
			return $this->makeError(
				'INVALID_BOOKING_CONTEXT',
				'bookingContext must be one of public, member, or admin.',
				400,
				'bookingContext',
				'Specify bookingContext as public, member, or admin.'
			);
		}

		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration in General Settings > AI Agent.'
			);
		}

		if ($bookingContext === 'admin') {
			if ($this->setting->verifyPermissionRules('sendBooking') !== true) {
				return $this->makeError(
					'UNAUTHORIZED',
					'Booking creation permission is required for admin bookingContext.',
					403,
					'bookingContext',
					'Use an account with booking creation permission.'
				);
			}
			if ($settings['ai_agent_admin_booking_write'] !== 1) {
				return $this->makeError(
					'FEATURE_DISABLED',
					'Admin booking creation is disabled in Booking Package General Settings.',
					403,
					'bookingContext',
					'Enable Admin Booking Creation in General Settings > AI Agent.'
				);
			}
			return true;
		}

		if ($settings['ai_agent_public_booking'] !== 1) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'Public booking creation for AI Agent is disabled in Booking Package General Settings.',
				403,
				'bookingContext',
				'Enable Public Booking Creation in General Settings > AI Agent.'
			);
		}

		if ($bookingContext === 'member') {
			$memberGate = $this->checkMemberFeatureAvailability();
			if (!$memberGate['ok']) {
				return $this->makeError(
					$memberGate['code'],
					$memberGate['message'],
					403,
					'bookingContext',
					$memberGate['hint']
				);
			}
			if (!is_user_logged_in()) {
				return $this->makeError(
					'UNAUTHORIZED',
					'Authentication is required for member bookingContext.',
					403,
					'bookingContext',
					'Log in as a registered member or use bookingContext=public.'
				);
			}
			$memberInfo = $schedule->get_user();
			if (!is_array($memberInfo) || intval($memberInfo['status']) !== 1) {
				return $this->makeError(
					'UNAUTHORIZED',
					'The current WordPress user is not an active Booking Package member.',
					403,
					'bookingContext',
					'Use an active Booking Package member account or bookingContext=public.'
				);
			}
		}

		return true;
	}

	/**
	 * Build and strictly validate customerForm inputs into $_POST['formN'] fields.
	 *
	 * @param int                      $calendarKey      Calendar account key.
	 * @param mixed                    $customerForm     Associative map of field id/name/formN => value.
	 * @param bool                     $isAdmin          Whether executing in admin context.
	 * @param int|null                 $resolvedUserId   Resolved member/registered user ID or null.
	 * @param booking_package_schedule $schedule         Schedule instance.
	 * @return array<string, mixed>|WP_Error
	 */
	private function validateAndBuildCustomerForm($calendarKey, $customerForm, $isAdmin, $resolvedUserId, $schedule) {
		$setting = $this->createSetting();
		$formInput = is_array($customerForm) ? $customerForm : array();
		$rawForm = $setting->getForm($calendarKey);
		$formPost = array();
		$emails = array();
		$smsList = array();

		foreach ((array) $rawForm as $idx => $field) {
			if (!is_array($field)) {
				continue;
			}
			$active = isset($field['active']) ? (string) $field['active'] : '';
			$targetCustomers = isset($field['targetCustomers']) ? (string) $field['targetCustomers'] : 'customersAndUsers';

			if (is_int($resolvedUserId) && $targetCustomers === 'visitors') {
				$active = '';
			}
			if ($resolvedUserId === null && $targetCustomers === 'users') {
				$active = '';
			}

			if ($active !== 'true') {
				continue;
			}

			$field = $setting->getTranslateFormField($field, $calendarKey, get_locale(), 'form_field');
			$fieldId = isset($field['id']) && $field['id'] !== '' ? (string) $field['id'] : ('form' . $idx);
			$fieldName = isset($field['name']) ? (string) $field['name'] : $fieldId;
			$fieldType = isset($field['type']) ? strtoupper((string) $field['type']) : 'TEXT';
			$requiredFlag = isset($field['required']) ? (string) $field['required'] : 'false';

			$rawValue = null;
			if (array_key_exists($fieldId, $formInput)) {
				$rawValue = $formInput[$fieldId];
			} else if (array_key_exists($fieldName, $formInput)) {
				$rawValue = $formInput[$fieldName];
			} else if (array_key_exists('form' . $idx, $formInput)) {
				$rawValue = $formInput['form' . $idx];
			}

			if ($fieldType === 'CHECK') {
				if (is_array($rawValue)) {
					$sanitizedArr = array_values(array_filter(array_map('sanitize_text_field', $rawValue), function ($v) {
						return $v !== '';
					}));
					$checkString = implode(',', $sanitizedArr);
					$postVal = wp_json_encode($sanitizedArr);
				} else {
					$rawStr = is_scalar($rawValue) ? sanitize_text_field((string) $rawValue) : '';
					$decoded = json_decode($rawStr, true);
					if (is_array($decoded)) {
						$sanitizedArr = array_values(array_filter(array_map('sanitize_text_field', $decoded), function ($v) {
							return $v !== '';
						}));
						$checkString = implode(',', $sanitizedArr);
						$postVal = wp_json_encode($sanitizedArr);
					} else {
						$parts = ($rawStr !== '') ? array_values(array_filter(array_map('trim', explode(',', $rawStr)))) : array();
						$checkString = implode(',', $parts);
						$postVal = wp_json_encode($parts);
					}
				}
			} else if ($fieldType === 'TEXTAREA') {
				$postVal = is_scalar($rawValue) ? sanitize_textarea_field((string) $rawValue) : '';
				$checkString = $postVal;
			} else {
				$postVal = is_scalar($rawValue) ? sanitize_text_field((string) $rawValue) : '';
				$checkString = $postVal;
			}

			$isRequired = ($isAdmin === true)
				? ($requiredFlag === 'true')
				: ($requiredFlag === 'true' || $requiredFlag === 'true_frontEnd');

			$trimmedForRequired = preg_replace('/( |　)/u', '', (string) $checkString);
			if ($isRequired && ($trimmedForRequired === null || strlen($trimmedForRequired) === 0)) {
				return $this->makeError(
					'INVALID_FORM_FIELD',
					sprintf('Required customer form field "%s" (%s) is missing or empty.', $fieldName, $fieldId),
					400,
					'customerForm.' . $fieldId,
					sprintf('Provide a non-empty value for customerForm.%s (call get-calendar-context to inspect formFields).', $fieldId)
				);
			}

			if (($fieldType === 'SELECT' || $fieldType === 'RADIO') && $checkString !== '' && isset($field['options']) && is_array($field['options']) && !empty($field['options'])) {
				$allowedOpts = array_values(array_filter(array_map('trim', array_map('strval', $field['options']))));
				if (!empty($allowedOpts) && !in_array(trim($checkString), $allowedOpts, true)) {
					return $this->makeError(
						'INVALID_FORM_FIELD',
						sprintf('Value for field "%s" (%s) is not one of the allowed options.', $fieldName, $fieldId),
						400,
						'customerForm.' . $fieldId,
						sprintf('Choose one of: %s.', implode(', ', $allowedOpts))
					);
				}
			}

			if (isset($field['isEmail']) && $field['isEmail'] === 'true' && $checkString !== '') {
				if (is_email($checkString) === false) {
					return $this->makeError(
						'INVALID_FORM_FIELD',
						sprintf('Email address in field "%s" (%s) has an invalid format.', $fieldName, $fieldId),
						400,
						'customerForm.' . $fieldId,
						sprintf('Provide a valid email address for customerForm.%s.', $fieldId)
					);
				}
				$sanitizedEmail = sanitize_email($checkString);
				if ($sanitizedEmail !== '') {
					$emails[] = $sanitizedEmail;
					$postVal = $sanitizedEmail;
				}
			}

			if (isset($field['isSMS']) && $field['isSMS'] === 'true' && $checkString !== '') {
				$smsList[] = $checkString;
			}

			$formPost['form' . $idx] = $postVal;
		}

		if ($isAdmin === false) {
			$blockCheck = $schedule->blocksEmail($resolvedUserId, $emails);
			if (is_array($blockCheck) && isset($blockCheck['status']) && $blockCheck['status'] === 'error') {
				return $this->makeError(
					'BOOKING_BLOCKED',
					'This email address or IP address is blocked from making bookings.',
					403,
					'customerForm',
					'Use a non-blocked email address or contact the site administrator.'
				);
			}
		}

		return array(
			'formPost' => $formPost,
			'emails'   => $emails,
			'sms'      => $smsList,
		);
	}

	/**
	 * Build and validate day-calendar guests payload matching Schedule::getSelectedGuests().
	 *
	 * @param array<string, mixed>     $account     Calendar account row.
	 * @param mixed                    $guestsInput Input guests array or map.
	 * @param booking_package_schedule $schedule    Schedule instance.
	 * @return array<string, mixed>|WP_Error
	 */
	private function buildAndValidateDayGuests($account, $guestsInput, $schedule) {
		$keyInt = intval($account['key']);
		$activeGuests = $this->createSetting()->getGuestsList($keyInt, true);
		if (empty($activeGuests)) {
			return array(
				'guestsPostJson' => '[]',
				'responseGuests' => array('isGuests' => false, 'guests' => array(), 'applicantCount' => 0, 'reflectAdditional' => 1),
			);
		}

		$selectionByKey = array();
		if (is_array($guestsInput)) {
			foreach ($guestsInput as $k => $v) {
				if (is_array($v) && isset($v['guestKey'])) {
					$selectionByKey[intval($v['guestKey'])] = $v;
				} else if (is_array($v) && isset($v['key'])) {
					$selectionByKey[intval($v['key'])] = $v;
				} else if (is_numeric($k)) {
					$selectionByKey[intval($k)] = $v;
				}
			}
		}

		$payload = array();
		foreach ((array) $activeGuests as $guestRow) {
			$gKey = intval($guestRow['key']);
			$gName = isset($guestRow['name']) ? (string) $guestRow['name'] : '';
			$gRequired = isset($guestRow['required']) && intval($guestRow['required']) === 1;
			$choices = isset($guestRow['json']) ? (is_string($guestRow['json']) ? json_decode($guestRow['json'], true) : $guestRow['json']) : array();
			if (!is_array($choices) || empty($choices)) {
				$choices = array(array('number' => 0, 'price' => 0, 'name' => __('Select', 'booking-package')));
			}
			// getGuestsList(..., true) already prepends Select at index 0, matching Schedule::getSelectedGuests().

			$chosenIndex = 0;
			$chosenName = $choices[0]['name'];

			if (isset($selectionByKey[$gKey])) {
				$sel = $selectionByKey[$gKey];
				if (is_numeric($sel)) {
					$targetNum = intval($sel);
					$matched = false;
					for ($ci = 1; $ci < count($choices); $ci++) {
						if (intval($choices[$ci]['number']) === $targetNum) {
							$chosenIndex = $ci;
							$chosenName = (string) $choices[$ci]['name'];
							$matched = true;
							break;
						}
					}
					if (!$matched && $targetNum > 0) {
						return $this->makeError(
							'INVALID_GUEST_SELECTION',
							sprintf('Guest count %d is not a valid choice for "%s" (guestKey %d).', $targetNum, $gName, $gKey),
							400,
							'guests',
							'Inspect guests[].choices in get-calendar-context and select a valid number or index.'
						);
					}
				} else if (is_array($sel)) {
					if (isset($sel['index'])) {
						$idxInt = intval($sel['index']);
						if ($idxInt < 0 || !isset($choices[$idxInt])) {
							return $this->makeError(
								'INVALID_GUEST_SELECTION',
								sprintf('Guest choice index %d is out of range for "%s" (guestKey %d).', $idxInt, $gName, $gKey),
								400,
								'guests',
								'Inspect guests[].choices in get-calendar-context and pass a valid choice number or index.'
							);
						}
						$chosenIndex = $idxInt;
						$chosenName = (string) $choices[$idxInt]['name'];
					} else if (isset($sel['number'])) {
						$targetNum = intval($sel['number']);
						$matched = false;
						for ($ci = 1; $ci < count($choices); $ci++) {
							if (intval($choices[$ci]['number']) === $targetNum) {
								$chosenIndex = $ci;
								$chosenName = (string) $choices[$ci]['name'];
								$matched = true;
								break;
							}
						}
						if (!$matched && $targetNum === 0) {
							$matched = true;
						}
						if (!$matched) {
							return $this->makeError(
								'INVALID_GUEST_SELECTION',
								sprintf('Guest count %d is not a valid choice for "%s" (guestKey %d).', $targetNum, $gName, $gKey),
								400,
								'guests',
								'Inspect guests[].choices in get-calendar-context and select a valid number.'
							);
						}
					}
				}
			}

			if ($gRequired && $chosenIndex <= 0) {
				return $this->makeError(
					'REQUIRED_GUEST_MISSING',
					sprintf('Required guest selection "%s" (guestKey %d) is missing.', $gName, $gKey),
					400,
					'guests',
					sprintf('Provide a selection for required guestKey %d.', $gKey)
				);
			}

			$payload[] = array(
				'key'          => $gKey,
				'name'         => $gName,
				'selectedName' => $chosenName,
				'index'        => $chosenIndex,
			);
		}

		$responseGuests = $schedule->getSelectedGuests($account, $payload);
		if (!is_array($responseGuests) || empty($responseGuests['isGuests'])) {
			$msg = (is_array($responseGuests) && isset($responseGuests['message'])) ? (string) $responseGuests['message'] : 'Guest validation failed.';
			$code = 'REQUIRED_GUEST_MISSING';
			if (stripos($msg, 'must be') !== false || stripos($msg, 'limit') !== false) {
				$code = 'CAPACITY_EXCEEDED';
			}
			return $this->makeError(
				$code,
				$msg,
				400,
				'guests',
				'Adjust guest counts to satisfy required guest categories and minimum/maximum guest limits.'
			);
		}

		return array(
			'guestsPostJson' => wp_slash(wp_json_encode($payload, JSON_UNESCAPED_UNICODE)),
			'responseGuests' => $responseGuests,
		);
	}

	/**
	 * Build and validate day-calendar services payload matching Schedule::getSelectedServices().
	 *
	 * @param array<string, mixed>     $account       Calendar account row.
	 * @param mixed                    $servicesInput Input services list.
	 * @param array<string, mixed>     $guests        Guests list from getSelectedGuests().
	 * @param int                      $applicantCount Applicant count.
	 * @param bool                     $isAdmin       Whether admin context.
	 * @param booking_package_schedule $schedule      Schedule instance.
	 * @return array<string, mixed>|WP_Error
	 */
	private function buildAndValidateDayServices($account, $servicesInput, $guests, $applicantCount, $isAdmin, $schedule) {
		$keyInt = intval($account['key']);
		$courseBool = isset($account['courseBool']) && intval($account['courseBool']) === 1;
		if (!$courseBool) {
			return array(
				'courseList'      => array(),
				'servicesDetails' => array('status' => true, 'time' => 0, 'cost' => 0, 'object' => array()),
			);
		}

		if (!is_array($servicesInput) || empty($servicesInput)) {
			return $this->makeError(
				'REQUIRED_SERVICE_MISSING',
				'At least one service must be selected for this calendar.',
				400,
				'services',
				'Call get-calendar-context to inspect available services and pass services[].serviceKey.'
			);
		}

		if (intval($account['hasMultipleServices']) === 0 && count($servicesInput) > 1) {
			return $this->makeError(
				'MULTIPLE_SERVICES_NOT_ALLOWED',
				'This calendar allows selecting only one service.',
				400,
				'services',
				'Pass a single service entry in the services array.'
			);
		}

		global $wpdb;
		$servicesTable = $wpdb->prefix . 'booking_package_services';
		$builtCourseList = array();
		$seenKeys = array();

		foreach ($servicesInput as $item) {
			$svcKey = 0;
			$requestedOptionNames = array();
			if (is_numeric($item)) {
				$svcKey = intval($item);
			} else if (is_array($item)) {
				if (isset($item['serviceKey'])) {
					$svcKey = intval($item['serviceKey']);
				} else if (isset($item['key'])) {
					$svcKey = intval($item['key']);
				}
				$optSource = isset($item['options']) ? $item['options'] : (isset($item['optionNames']) ? $item['optionNames'] : array());
				if (is_array($optSource)) {
					foreach ($optSource as $optEntry) {
						if (is_string($optEntry)) {
							$requestedOptionNames[] = $optEntry;
						} else if (is_array($optEntry) && isset($optEntry['name']) && (!isset($optEntry['selected']) || intval($optEntry['selected']) === 1)) {
							$requestedOptionNames[] = (string) $optEntry['name'];
						}
					}
				}
			}

			if ($svcKey <= 0 || in_array($svcKey, $seenKeys, true)) {
				return $this->makeError(
					'INVALID_SERVICE',
					'Each service entry must specify a unique positive serviceKey.',
					400,
					'services',
					'Call get-calendar-context to obtain valid serviceKey values.'
				);
			}
			$seenKeys[] = $svcKey;

			$row = $wpdb->get_row(
				$wpdb->prepare("SELECT * FROM `" . $servicesTable . "` WHERE `key` = %d AND `accountKey` = %d;", array($svcKey, $keyInt)),
				ARRAY_A
			);
			if (!is_array($row) || $row['active'] !== 'true') {
				return $this->makeError(
					'INVALID_SERVICE',
					sprintf('Service %d is not active or does not exist for this calendar.', $svcKey),
					400,
					'services',
					'Call get-calendar-context to choose an active serviceKey.'
				);
			}

			$setting = $this->createSetting();
			$row['timeToProvide'] = json_decode((string) $row['timeToProvide'], true);
			$row = $setting->verifyService($row, $account['isExtensionsValid']);
			$row = $setting->getTranslateService($row, $keyInt);

			$dbOptions = json_decode((string) $row['options'], true);
			if (!is_array($dbOptions)) {
				$dbOptions = array();
			}

			$optionsPayload = array();
			$selectedOptionsList = array();
			$selectedCount = 0;

			foreach ($dbOptions as $opt) {
				if (!is_array($opt)) {
					continue;
				}
				$optName = isset($opt['name']) ? (string) $opt['name'] : '';
				$isRequiredOpt = isset($opt['required']) && intval($opt['required']) === 1;
				$isSelected = in_array($optName, $requestedOptionNames, true) ? 1 : 0;

				if ($isRequiredOpt && $isSelected !== 1) {
					return $this->makeError(
						'REQUIRED_OPTION_MISSING',
						sprintf('Required option "%s" must be selected for service "%s".', $optName, (string) $row['name']),
						400,
						'services',
						sprintf('Include "%s" in services[].options for serviceKey %d.', $optName, $svcKey)
					);
				}

				if ($isSelected === 1) {
					$selectedCount++;
				}

				$optBase = array(
					'name'   => $optName,
					'time'   => isset($opt['time']) ? intval($opt['time']) : 0,
					'cost_1' => isset($opt['cost_1']) ? intval($opt['cost_1']) : 0,
					'cost_2' => isset($opt['cost_2']) ? intval($opt['cost_2']) : 0,
					'cost_3' => isset($opt['cost_3']) ? intval($opt['cost_3']) : 0,
					'cost_4' => isset($opt['cost_4']) ? intval($opt['cost_4']) : 0,
					'cost_5' => isset($opt['cost_5']) ? intval($opt['cost_5']) : 0,
					'cost_6' => isset($opt['cost_6']) ? intval($opt['cost_6']) : 0,
				);
				$optionsPayload[] = $optBase;
				$optSelectedEntry = $optBase;
				$optSelectedEntry['selected'] = $isSelected;
				$selectedOptionsList[] = $optSelectedEntry;
			}

			if (count($dbOptions) > 0 && $selectedCount === 0) {
				return $this->makeError(
					'REQUIRED_OPTION_MISSING',
					sprintf('At least one option must be selected for service "%s".', (string) $row['name']),
					400,
					'services',
					sprintf('Specify at least one valid option name in services[].options for serviceKey %d.', $svcKey)
				);
			}

			$builtCourseList[] = array(
				'key'                 => $svcKey,
				'name'                => (string) $row['name'],
				'options'             => $optionsPayload,
				'selectedOptionsList' => $selectedOptionsList,
				'service'             => 1,
				'selected'            => 1,
			);
		}

		$servicesDetails = $schedule->getSelectedServices($account, $builtCourseList, $guests, 'selectedOptionsList', array(), $applicantCount, true, $isAdmin);
		if (!is_array($servicesDetails) || empty($servicesDetails['status'])) {
			$msg = (is_array($servicesDetails) && isset($servicesDetails['message'])) ? (string) $servicesDetails['message'] : 'Invalid service selection.';
			$code = (stripos($msg, 'option') !== false) ? 'REQUIRED_OPTION_MISSING' : 'INVALID_SERVICE';
			return $this->makeError($code, $msg, 400, 'services', 'Review services and options in get-calendar-context.');
		}

		return array(
			'courseList'      => $builtCourseList,
			'servicesDetails' => $servicesDetails,
		);
	}

	/**
	 * Build and validate hotel booking payload and run Schedule::createAccommodationDetails().
	 *
	 * @param array<string, mixed>     $account            Calendar account row.
	 * @param int                      $accountCalendarKey Target schedule calendar key.
	 * @param array<string, mixed>     $input              prepareBooking input.
	 * @param DateTimeZone             $tz                 Calendar timezone.
	 * @param bool                     $isAdmin            Whether admin context.
	 * @param booking_package_schedule $schedule           Schedule instance.
	 * @return array<string, mixed>|WP_Error
	 */
	private function buildAndValidateHotelBooking($account, $accountCalendarKey, $input, $tz, $isAdmin, $schedule) {
		global $wpdb;
		$originKey = intval($account['key']);
		$schedulesTable = $wpdb->prefix . 'booking_package_schedules';

		$checkInRow = null;
		$checkOutRow = null;
		$nights = 0;

		if (!empty($input['checkInDate']) && !empty($input['checkOutDate'])) {
			$inDt = $this->parseStrictDate((string) $input['checkInDate'], $tz);
			$outDt = $this->parseStrictDate((string) $input['checkOutDate'], $tz);
			if ($inDt === false || $outDt === false || $outDt <= $inDt) {
				return $this->makeError(
					'INVALID_DATE_RANGE',
					'checkInDate and checkOutDate must be valid YYYY-MM-DD dates with checkOutDate after checkInDate.',
					400,
					'checkOutDate',
					'Provide valid YYYY-MM-DD checkInDate and checkOutDate at least 1 night apart.'
				);
			}
			$nights = intval($inDt->diff($outDt)->days);
			$checkInRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `" . $schedulesTable . "` WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `status` = 'open' ORDER BY `unixTime` ASC LIMIT 1;",
					array($accountCalendarKey, intval($inDt->format('Y')), intval($inDt->format('n')), intval($inDt->format('j')))
				),
				ARRAY_A
			);
			$checkOutRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `" . $schedulesTable . "` WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `status` = 'open' ORDER BY `unixTime` ASC LIMIT 1;",
					array($accountCalendarKey, intval($outDt->format('Y')), intval($outDt->format('n')), intval($outDt->format('j')))
				),
				ARRAY_A
			);
		} else if (!empty($input['checkInKey']) && !empty($input['checkOutKey'])) {
			$checkInRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `" . $schedulesTable . "` WHERE `key` = %d AND `accountKey` = %d AND `status` = 'open';",
					array(intval($input['checkInKey']), $accountCalendarKey)
				),
				ARRAY_A
			);
			$checkOutRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `" . $schedulesTable . "` WHERE `key` = %d AND `accountKey` = %d AND `status` = 'open';",
					array(intval($input['checkOutKey']), $accountCalendarKey)
				),
				ARRAY_A
			);
			if (is_array($checkInRow) && is_array($checkOutRow)) {
				$inDt = new DateTimeImmutable(sprintf('%04d-%02d-%02d', intval($checkInRow['year']), intval($checkInRow['month']), intval($checkInRow['day'])), $tz);
				$outDt = new DateTimeImmutable(sprintf('%04d-%02d-%02d', intval($checkOutRow['year']), intval($checkOutRow['month']), intval($checkOutRow['day'])), $tz);
				$nights = intval($inDt->diff($outDt)->days);
				if ($outDt <= $inDt) {
					$nights = 0;
				}
			}
		} else if (!empty($input['scheduleKey'])) {
			$nights = isset($input['nights']) ? intval($input['nights']) : 1;
			if ($nights <= 0) {
				return $this->makeError('INVALID_STAY_LENGTH', 'nights must be a positive integer.', 400, 'nights', 'Specify nights >= 1.');
			}
			$checkInRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `" . $schedulesTable . "` WHERE `key` = %d AND `accountKey` = %d AND `status` = 'open';",
					array(intval($input['scheduleKey']), $accountCalendarKey)
				),
				ARRAY_A
			);
			if (is_array($checkInRow)) {
				$inDt = new DateTimeImmutable(sprintf('%04d-%02d-%02d', intval($checkInRow['year']), intval($checkInRow['month']), intval($checkInRow['day'])), $tz);
				$outDt = $inDt->modify('+' . $nights . ' days');
				$checkOutRow = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM `" . $schedulesTable . "` WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `status` = 'open' ORDER BY `unixTime` ASC LIMIT 1;",
						array($accountCalendarKey, intval($outDt->format('Y')), intval($outDt->format('n')), intval($outDt->format('j')))
					),
					ARRAY_A
				);
			}
		} else {
			return $this->makeError(
				'INVALID_DATE_RANGE',
				'Hotel calendars require checkInDate and checkOutDate (or scheduleKey with nights).',
				400,
				'checkInDate',
				'Call get-availability and pass checkInDate + checkOutDate in YYYY-MM-DD format.'
			);
		}

		if (!is_array($checkInRow) || !is_array($checkOutRow) || $nights <= 0) {
			return $this->makeError(
				'SLOT_UNAVAILABLE',
				'The requested check-in or check-out schedule is unavailable.',
				409,
				'checkInDate',
				'Call get-availability to choose open check-in and check-out dates.'
			);
		}

		if (!$isAdmin) {
			$unavailableDaysFromToday = isset($account['unavailableDaysFromToday']) ? max(0, intval($account['unavailableDaysFromToday'])) : 0;
			$minHotelDateYmd = intval((new DateTimeImmutable('@' . (time() + ($unavailableDaysFromToday * 86400))))->setTimezone($tz)->format('Ymd'));
			$checkInYmd = intval(sprintf('%04d%02d%02d', intval($checkInRow['year']), intval($checkInRow['month']), intval($checkInRow['day'])));
			if ($checkInYmd < $minHotelDateYmd) {
				return $this->makeError(
					'SLOT_UNAVAILABLE',
					'The requested check-in date is past the booking deadline.',
					409,
					'checkInDate',
					'Choose a later check-in date from get-availability.'
				);
			}
		}

		$roomsInput = isset($input['rooms']) && is_array($input['rooms']) ? array_values($input['rooms']) : array();
		$applicantCount = isset($input['applicantCount']) ? intval($input['applicantCount']) : (!empty($roomsInput) ? count($roomsInput) : 1);
		if ($applicantCount <= 0) {
			return $this->makeError('INVALID_ROOM_COUNT', 'applicantCount must be at least 1 room.', 400, 'applicantCount', 'Set applicantCount >= 1.');
		}
		if (intval($account['multipleRooms']) === 0 && $applicantCount > 1) {
			return $this->makeError(
				'INVALID_ROOM_COUNT',
				'Multiple rooms cannot be booked in a single reservation on this calendar.',
				400,
				'applicantCount',
				'Set applicantCount to 1 and supply a single room.'
			);
		}

		$setting = $this->createSetting();
		$activeGuests = $setting->getGuestsList($originKey, true);
		$activeHotelOptions = $setting->getOptionsForHotel($originKey, true, true);
		$guestsBool = isset($account['guestsBool']) && intval($account['guestsBool']) === 1 && !empty($activeGuests);

		$hasRequiredGuest = false;
		foreach ((array) $activeGuests as $g) {
			if (isset($g['required']) && intval($g['required']) === 1) {
				$hasRequiredGuest = true;
				break;
			}
		}
		$hasRequiredOption = false;
		foreach ((array) $activeHotelOptions as $o) {
			if (isset($o['required']) && intval($o['required']) === 1) {
				$hasRequiredOption = true;
				break;
			}
		}

		if (($guestsBool || $hasRequiredOption || !empty($roomsInput)) && count($roomsInput) !== $applicantCount) {
			return $this->makeError(
				'INVALID_ROOM_COUNT',
				sprintf('The number of room configurations (%d) must match applicantCount (%d).', count($roomsInput), $applicantCount),
				400,
				'rooms',
				'Provide one room object in rooms[] for each requested room.'
			);
		}

		$roomsPayload = array();
		$maxPeopleInRoom = isset($account['numberOfPeopleInRoom']) ? intval($account['numberOfPeopleInRoom']) : 2;
		$includeChildren = isset($account['includeChildrenInRoom']) && intval($account['includeChildrenInRoom']) === 1;

		foreach ($roomsInput as $roomIdx => $roomData) {
			if (!is_array($roomData)) {
				return $this->makeError('INVALID_ROOM_COUNT', 'Each entry in rooms must be an object.', 400, 'rooms', 'Pass room objects with guests and options.');
			}

			$rawRoomGuests = isset($roomData['guests']) && is_array($roomData['guests']) ? $roomData['guests'] : array();
			$guestSelByKey = array();
			foreach ($rawRoomGuests as $gk => $gv) {
				if (is_array($gv) && isset($gv['guestKey'])) {
					$guestSelByKey[intval($gv['guestKey'])] = $gv;
				} else if (is_array($gv) && isset($gv['key'])) {
					$guestSelByKey[intval($gv['key'])] = $gv;
				} else if (is_numeric($gk)) {
					$guestSelByKey[intval($gk)] = $gv;
				}
			}

			$builtRoomGuests = array();
			$adultsInRoom = 0;
			$childrenInRoom = 0;

			if ($guestsBool) {
				foreach ((array) $activeGuests as $gRow) {
					$gKey = intval($gRow['key']);
					$gName = isset($gRow['name']) ? (string) $gRow['name'] : '';
					$gTarget = isset($gRow['target']) ? (string) $gRow['target'] : 'adult';
					$gRequired = isset($gRow['required']) && intval($gRow['required']) === 1;
					$choices = isset($gRow['json']) ? (is_string($gRow['json']) ? json_decode($gRow['json'], true) : $gRow['json']) : array();
					if (!is_array($choices)) {
						$choices = array();
					}

					$chosenNumber = 0;
					$chosenChoiceName = 'SELECT';
					$choiceMatched = false;

					if (isset($guestSelByKey[$gKey])) {
						$sel = $guestSelByKey[$gKey];
						$targetNumber = is_numeric($sel) ? intval($sel) : (is_array($sel) && isset($sel['number']) ? intval($sel['number']) : null);
						if ($targetNumber !== null) {
							foreach ($choices as $ch) {
								if (isset($ch['number']) && intval($ch['number']) === $targetNumber) {
									$chosenNumber = $targetNumber;
									$chosenChoiceName = (string) $ch['name'];
									$choiceMatched = true;
									break;
								}
							}
							if (!$choiceMatched && $targetNumber > 0) {
								return $this->makeError(
									'INVALID_GUEST_SELECTION',
									sprintf('Guest count %d is not valid for "%s" (guestKey %d) in room %d.', $targetNumber, $gName, $gKey, $roomIdx + 1),
									400,
									'rooms',
									'Choose a valid guest number from get-calendar-context guests[].choices.'
								);
							}
						} else if (is_array($sel) && isset($sel['index']) && intval($sel['index']) > 0) {
							$idxChoice = intval($sel['index']);
							if (!isset($choices[$idxChoice])) {
								return $this->makeError(
									'INVALID_GUEST_SELECTION',
									sprintf('Guest choice index %d is out of range for "%s" in room %d.', $idxChoice, $gName, $roomIdx + 1),
									400,
									'rooms',
									'Choose a valid guest number from get-calendar-context guests[].choices.'
								);
							}
							$chosenNumber = intval($choices[$idxChoice]['number']);
							$chosenChoiceName = (string) $choices[$idxChoice]['name'];
							$choiceMatched = true;
						}
					}

					if ($gRequired && (!$choiceMatched || $chosenNumber < 1)) {
						return $this->makeError(
							'REQUIRED_GUEST_MISSING',
							sprintf('Required guest "%s" (guestKey %d) must be at least 1 in room %d.', $gName, $gKey, $roomIdx + 1),
							400,
							'rooms',
							sprintf('Specify at least 1 guest for guestKey %d in rooms[%d].guests.', $gKey, $roomIdx)
						);
					}

					if ($chosenNumber > 0) {
						if ($gTarget === 'adult') {
							$adultsInRoom += $chosenNumber;
						} else {
							$childrenInRoom += $chosenNumber;
						}
					}

					$builtRoomGuests[$gKey] = array(
						'number' => $chosenNumber,
						'name'   => $chosenChoiceName,
					);
				}

				$occupancy = $adultsInRoom + ($includeChildren ? $childrenInRoom : 0);
				if ($occupancy < 1) {
					return $this->makeError(
						'REQUIRED_GUEST_MISSING',
						sprintf('Room %d must contain at least 1 guest.', $roomIdx + 1),
						400,
						'rooms',
						'Assign at least 1 adult (or included guest) to each room.'
					);
				}
				if ($maxPeopleInRoom > 0 && $occupancy > $maxPeopleInRoom) {
					return $this->makeError(
						'ROOM_OCCUPANCY_EXCEEDED',
						sprintf('Room %d occupancy (%d) exceeds maximum allowed per room (%d).', $roomIdx + 1, $occupancy, $maxPeopleInRoom),
						400,
						'rooms',
						sprintf('Reduce guests in room %d to at most %d or split into multiple rooms.', $roomIdx + 1, $maxPeopleInRoom)
					);
				}
			}

			$rawRoomOptions = isset($roomData['options']) && is_array($roomData['options']) ? $roomData['options'] : array();
			$optSelByKey = array();
			foreach ($rawRoomOptions as $ok => $ov) {
				if (is_array($ov) && isset($ov['optionKey'])) {
					$optSelByKey[intval($ov['optionKey'])] = $ov;
				} else if (is_array($ov) && isset($ov['key'])) {
					$optSelByKey[intval($ov['key'])] = $ov;
				} else if (is_numeric($ok)) {
					$optSelByKey[intval($ok)] = $ov;
				}
			}

			$builtRoomOptions = array();
			foreach ((array) $activeHotelOptions as $oRow) {
				$oKey = intval($oRow['key']);
				$oName = isset($oRow['name']) ? (string) $oRow['name'] : '';
				$oRequired = isset($oRow['required']) && intval($oRow['required']) === 1;
				$choices = isset($oRow['json']) ? (is_string($oRow['json']) ? json_decode($oRow['json'], true) : $oRow['json']) : array();
				if (!is_array($choices)) {
					$choices = array();
				}

				$chosenOptIndex = 0;
				if (isset($optSelByKey[$oKey])) {
					$sel = $optSelByKey[$oKey];
					if (is_numeric($sel)) {
						$chosenOptIndex = intval($sel);
					} else if (is_array($sel) && isset($sel['index'])) {
						$chosenOptIndex = intval($sel['index']);
					} else if (is_array($sel) && isset($sel['name'])) {
						$targetOptName = (string) $sel['name'];
						foreach ($choices as $ch) {
							if (isset($ch['name']) && $ch['name'] === $targetOptName && isset($ch['index'])) {
								$chosenOptIndex = intval($ch['index']);
								break;
							}
						}
					}
					if ($chosenOptIndex < 0 || !isset($choices[$chosenOptIndex])) {
						return $this->makeError(
							'INVALID_HOTEL_OPTION',
							sprintf('Hotel option choice index %d is invalid for "%s" (optionKey %d).', $chosenOptIndex, $oName, $oKey),
							400,
							'rooms',
							'Inspect hotelOptions[].choices in get-calendar-context and use a valid choice index.'
						);
					}
				}

				if ($oRequired && $chosenOptIndex <= 0) {
					return $this->makeError(
						'REQUIRED_OPTION_MISSING',
						sprintf('Required hotel option "%s" (optionKey %d) is missing for room %d.', $oName, $oKey, $roomIdx + 1),
						400,
						'rooms',
						sprintf('Provide a positive choice index (>= 1) for optionKey %d in rooms[%d].options.', $oKey, $roomIdx)
					);
				}

				$builtRoomOptions[$oKey] = array('index' => $chosenOptIndex);
			}

			$roomsPayload[(string) $roomIdx] = array(
				'guests'  => $builtRoomGuests,
				'options' => $builtRoomOptions,
			);
		}

		// Build stay nights list matching Hotel.js verifySchedule(true)
		$stayList = array();
		$inDt = new DateTimeImmutable(sprintf('%04d-%02d-%02d', intval($checkInRow['year']), intval($checkInRow['month']), intval($checkInRow['day'])), $tz);
		$checkInUnix = intval($checkInRow['unixTime']);
		for ($i = 0; $i < $nights; $i++) {
			$nightDt = $inDt->modify('+' . $i . ' days');
			$nightRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT `key`, `unixTime`, `remainder`, `stop` FROM `" . $schedulesTable . "` WHERE `accountKey` = %d AND `year` = %d AND `month` = %d AND `day` = %d AND `status` = 'open' ORDER BY `unixTime` ASC LIMIT 1;",
					array($accountCalendarKey, intval($nightDt->format('Y')), intval($nightDt->format('n')), intval($nightDt->format('j')))
				),
				ARRAY_A
			);
			if (!is_array($nightRow)) {
				return $this->makeError(
					'SLOT_UNAVAILABLE',
					sprintf('No open room schedule exists for %s.', $nightDt->format('Y-m-d')),
					409,
					'checkInDate',
					'Choose dates where all stay nights have open schedules.'
				);
			}
			$stayList[(string) $i] = array(
				'key'      => intval($nightRow['key']),
				'unixTime' => intval($nightRow['unixTime']),
			);
		}

		$hotelJson = array(
			'applicantCount' => $applicantCount,
			'checkInKey'     => intval($checkInRow['key']),
			'checkOutKey'    => intval($checkOutRow['key']),
			'list'           => $stayList,
			'rooms'          => $roomsPayload,
		);

		$accommodationDetails = $schedule->createAccommodationDetails($originKey, $accountCalendarKey, $hotelJson, $checkInUnix, $applicantCount, 'book', null);
		if (!is_array($accommodationDetails) || (isset($accommodationDetails['status']) && $accommodationDetails['status'] === 'error')) {
			$msg = (is_array($accommodationDetails) && isset($accommodationDetails['message'])) ? (string) $accommodationDetails['message'] : 'Invalid hotel booking data.';
			$code = 'INVALID_BOOKING_DATA';
			$httpStatus = 400;
			if (stripos($msg, 'vacancy') !== false) {
				$code = 'CAPACITY_EXCEEDED';
				$httpStatus = 409;
			} else if (stripos($msg, 'closed') !== false || stripos($msg, 'suspended') !== false) {
				$code = 'SLOT_UNAVAILABLE';
				$httpStatus = 409;
			} else if (stripos($msg, 'rooms') !== false) {
				$code = 'INVALID_ROOM_COUNT';
			} else if (stripos($msg, 'nights') !== false) {
				$code = 'INVALID_STAY_LENGTH';
			}
			return $this->makeError($code, $msg, $httpStatus, 'checkInDate', 'Verify stay dates, room count, occupancy, and required options.');
		}

		return array(
			'checkInRow'           => $checkInRow,
			'checkOutRow'          => $checkOutRow,
			'nights'               => $nights,
			'applicantCount'       => intval($accommodationDetails['applicantCount']),
			'hotelJson'            => $hotelJson,
			'accommodationDetails' => $accommodationDetails,
		);
	}

	/**
	 * Detect raw PCI-DSS sensitive card fields or un-tokenized PANs in incoming payloads.
	 *
	 * @param mixed  $value     Input value to inspect.
	 * @param string $parentKey Parent key name for context.
	 * @return bool
	 */
	private function containsRawCardData($value, $parentKey = '') {
		$forbiddenRawCardKeys = array(
			'cardnumber', 'card_number', 'pan', 'cvc', 'cvv', 'cvv2',
			'securitycode', 'security_code', 'expmonth', 'exp_month',
			'expyear', 'exp_year', 'expiry', 'track1', 'track2',
		);

		if (is_array($value)) {
			foreach ($value as $k => $v) {
				$lowerKey = strtolower((string) $k);
				if (in_array($lowerKey, $forbiddenRawCardKeys, true)) {
					return true;
				}
				if ($lowerKey === 'number' && ($parentKey === 'card' || $parentKey === 'paymentdetails' || $parentKey === 'payment_details')) {
					return true;
				}
				if (($lowerKey === 'paymenttoken' || $lowerKey === 'payment_token' || $lowerKey === 'token') && is_string($v)) {
					$stripped = preg_replace('/[\s-]+/', '', trim($v));
					if (is_string($stripped) && preg_match('/^\d{13,19}$/', $stripped) === 1) {
						return true;
					}
				}
				if (is_array($v) && $this->containsRawCardData($v, $lowerKey)) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Return supported paymentTokenType values for a paymentMethod.
	 *
	 * @param string             $paymentMethod     Payment method id.
	 * @param array<string, int> $settings          AI Agent settings.
	 * @param bool               $isExtensionsValid Whether paid plan is active.
	 * @return array<int, string>
	 */
	private function getSupportedTokenTypesForMethod($paymentMethod, $settings, $isExtensionsValid) {
		if (!$isExtensionsValid || $paymentMethod === 'locally') {
			return array();
		}
		if ($paymentMethod === 'paypal') {
			return array('paypal_order');
		}
		if ($paymentMethod === 'stripe_paypay' || $paymentMethod === 'stripe_konbini') {
			return array('stripe_payment_intent');
		}
		if ($paymentMethod === 'stripe') {
			$types = array('stripe_payment_intent');
			if (isset($settings['ai_agent_accept_agent_payment_tokens']) && intval($settings['ai_agent_accept_agent_payment_tokens']) === 1) {
				$types[] = 'stripe_spt';
				$types[] = 'agent_network_token';
			}
			return $types;
		}
		return array();
	}

	/**
	 * Check whether a payment method's provider is active and configured on the site.
	 *
	 * @param string $paymentMethod Payment method id.
	 * @return bool
	 */
	private function isPaymentProviderReady($paymentMethod) {
		if ($paymentMethod === 'paypal') {
			return (
				intval(get_option($this->prefix . 'paypal_active', 0)) === 1
				&& !empty(get_option($this->prefix . 'paypal_client_id', ''))
				&& !empty(get_option($this->prefix . 'paypal_secret_key', ''))
			);
		}
		if (in_array($paymentMethod, array('stripe', 'stripe_paypay', 'stripe_konbini'), true)) {
			return (
				is_ssl() === true
				&& intval(get_option($this->prefix . 'stripe_active', 0)) === 1
				&& !empty(get_option($this->prefix . 'stripe_public_key', ''))
				&& !empty(get_option($this->prefix . 'stripe_secret_key', ''))
			);
		}
		return ($paymentMethod === 'locally');
	}

	/**
	 * Build safe paymentSession metadata for prepareBooking() when online payment is required.
	 *
	 * @param string                          $quoteToken        Quote token.
	 * @param string                          $paymentMethod     Selected payment method id.
	 * @param int                             $totalMinor        Authoritative total in smallest unit.
	 * @param string                          $currencyUpper     Uppercase currency code.
	 * @param int                             $isoDigits         ISO minor digits.
	 * @param string                          $expiresAtIso      Quote expiration ISO8601 timestamp.
	 * @param string                          $permalink         Booking page URL.
	 * @param array<int, array<string,string>> $availableMethods Available methods from buildPaymentMethods().
	 * @param array<string, int>              $settings          AI Agent settings.
	 * @param bool                            $isExtensionsValid Whether paid plan is active.
	 * @return array<string, mixed>
	 */
	private function buildPaymentSession($quoteToken, $paymentMethod, $totalMinor, $currencyUpper, $isoDigits, $expiresAtIso, $permalink, $availableMethods, $settings, $isExtensionsValid) {
		$provider = ($paymentMethod === 'paypal') ? 'paypal' : 'stripe';
		$supportedTokenTypes = $this->getSupportedTokenTypesForMethod($paymentMethod, $settings, $isExtensionsValid);
		$agentTokenAccepted = ($isExtensionsValid && intval($settings['ai_agent_accept_agent_payment_tokens']) === 1 && $paymentMethod === 'stripe');

		$flowMap = array(
			'stripe'         => 'stripe_payment_intent',
			'stripe_paypay'  => 'stripe_paypay_intent',
			'stripe_konbini' => 'stripe_konbini_intent',
			'paypal'         => 'paypal_orders_v2',
		);
		$browserCheckout = array(
			'bookingPageUrl' => $permalink,
			'flow'           => isset($flowMap[$paymentMethod]) ? $flowMap[$paymentMethod] : 'stripe_payment_intent',
		);

		if ($provider === 'stripe') {
			$browserCheckout['publishableKey'] = (string) get_option($this->prefix . 'stripe_public_key', '');
			if ($paymentMethod === 'stripe') {
				$browserCheckout['captureMethod'] = (string) get_option($this->prefix . 'stripe_capture_method', 'automatic');
			} else if ($paymentMethod === 'stripe_konbini') {
				$browserCheckout['expirationMinutes'] = intval(get_option($this->prefix . 'stripe_konbini_expiration_date', 1440));
			}
		} else {
			$browserCheckout['clientId'] = (string) get_option($this->prefix . 'paypal_client_id', '');
			$browserCheckout['mode'] = (intval(get_option($this->prefix . 'paypal_live', 0)) === 1) ? 'live' : 'sandbox';
			$browserCheckout['intent'] = 'capture';
		}

		$availableOnlineMethods = array();
		foreach ($availableMethods as $am) {
			if (isset($am['type']) && $am['type'] === 'online') {
				$availableOnlineMethods[] = $am;
			}
		}

		return array(
			'sessionId'              => 'bp_ps_' . substr($quoteToken, 0, 24),
			'provider'               => $provider,
			'paymentMethod'          => $paymentMethod,
			'amountMinor'            => $totalMinor,
			'currency'               => $currencyUpper,
			'isoDigits'              => $isoDigits,
			'expiresAtIso'           => $expiresAtIso,
			'supportedTokenTypes'    => $supportedTokenTypes,
			'agentTokenAccepted'     => $agentTokenAccepted,
			'browserCheckout'        => $browserCheckout,
			'finalizeEndpoint'       => rest_url('booking-package/v1/agent/bookings/finalize'),
			'availableOnlineMethods' => $availableOnlineMethods,
			'instructions'           => $agentTokenAccepted
				? 'Complete browser checkout on bookingPageUrl to obtain a payment token, or submit an authorized single-use agent token (stripe_spt / agent_network_token) with agentApprovalProof to POST /bookings/finalize.'
				: 'Complete browser checkout on bookingPageUrl to obtain a payment token (stripe_payment_intent / paypal_order), then call POST /bookings/finalize with quoteToken, idempotencyKey, humanConfirmed=true, paymentTokenType, and paymentToken.',
		);
	}

	/**
	 * Parse and validate optional agentApprovalProof metadata.
	 *
	 * @param mixed $rawProof Raw agentApprovalProof input.
	 * @return array<string, mixed>|WP_Error
	 */
	private function parseAndValidateApprovalProof($rawProof) {
		$parsed = array(
			'present'     => false,
			'protocol'    => null,
			'mandateId'   => null,
			'verifiedAt'  => null,
			'claimedAt'   => null,
			'amountMinor' => null,
			'currency'    => null,
		);

		if ($rawProof === null) {
			return $parsed;
		}
		if (!is_array($rawProof)) {
			return $this->makeError(
				'INVALID_APPROVAL_PROOF',
				'agentApprovalProof must be an object containing protocol and mandateId.',
				400,
				'agentApprovalProof',
				'Provide agentApprovalProof as {protocol, mandateId} or omit it for browser checkout.'
			);
		}

		$protocol = isset($rawProof['protocol']) && is_string($rawProof['protocol'])
			? preg_replace('/[^a-z0-9_.-]/', '', strtolower(trim($rawProof['protocol'])))
			: '';
		$protocol = is_string($protocol) ? substr($protocol, 0, 30) : '';

		$mandateId = isset($rawProof['mandateId']) && is_string($rawProof['mandateId'])
			? substr(sanitize_text_field(trim($rawProof['mandateId'])), 0, 255)
			: '';

		if ($protocol === '' || $mandateId === '' || preg_match('/^[\x21-\x7E]{1,255}$/', $mandateId) !== 1) {
			return $this->makeError(
				'INVALID_APPROVAL_PROOF',
				'agentApprovalProof requires a valid protocol and printable ASCII mandateId.',
				400,
				'agentApprovalProof',
				'Set agentApprovalProof.protocol (e.g., "ap2") and agentApprovalProof.mandateId.'
			);
		}

		$claimedAt = null;
		foreach (array('approvedAt', 'verifiedAt', 'claimedAt') as $tsKey) {
			if (isset($rawProof[$tsKey]) && is_numeric($rawProof[$tsKey]) && intval($rawProof[$tsKey]) > 0) {
				$claimedAt = intval($rawProof[$tsKey]);
				break;
			}
		}

		$parsed['present'] = true;
		$parsed['protocol'] = $protocol;
		$parsed['mandateId'] = $mandateId;
		// Keep approval_verified_at NULL unless server performs independent cryptographic/issuer verification.
		$parsed['verifiedAt'] = null;
		$parsed['claimedAt'] = $claimedAt;

		if (array_key_exists('amountMinor', $rawProof) && $rawProof['amountMinor'] !== null && $rawProof['amountMinor'] !== '') {
			$parsed['amountMinor'] = intval($rawProof['amountMinor']);
		}
		if (isset($rawProof['currency']) && is_string($rawProof['currency']) && trim($rawProof['currency']) !== '') {
			$parsed['currency'] = strtoupper(trim($rawProof['currency']));
		}

		return $parsed;
	}

	/**
	 * paymentTokenType abstraction layer: validate token type, permissions, currency/amount constraints,
	 * replay protection, and resolve agent-issued tokens into provider PaymentIntents.
	 *
	 * @param string                   $paymentTokenType  Requested paymentTokenType.
	 * @param string                   $paymentToken      Submitted payment token (never persisted).
	 * @param array<string, mixed>     $quoteRecord       Server-side quote record.
	 * @param array<string, int>       $settings          AI Agent settings.
	 * @param bool                     $isExtensionsValid Whether paid plan is active.
	 * @param string                   $currencyLower     Lowercase currency code.
	 * @param booking_package_schedule $schedule          Schedule instance.
	 * @param string                   $idempotencyKey    Request idempotencyKey.
	 * @param string                   $bookingPageUrl    Browser checkout fallback URL.
	 * @param array<string, mixed>     $paymentTracker    By-ref tracker for side-effects and created PI compensation.
	 * @return array<string, mixed>|WP_Error
	 */
	private function resolveAndVerifyPaymentToken($paymentTokenType, $paymentToken, $quoteRecord, $settings, $isExtensionsValid, $currencyLower, $schedule, $idempotencyKey, $bookingPageUrl, &$paymentTracker = array()) {
		$paymentTracker = array(
			'providerAttempted' => false,
			'createdIntentId'   => '',
			'compensation'      => null,
		);
		if (!$isExtensionsValid) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'Online payment processing requires an active Booking Package paid plan.',
				403,
				'paymentMethod',
				'Activate a paid plan or use a calendar configured with Local Payment.'
			);
		}

		$quotePaymentMethod = isset($quoteRecord['nextAction']['paymentMethod']) ? strtolower((string) $quoteRecord['nextAction']['paymentMethod']) : '';
		$totalMinor = isset($quoteRecord['pricing']['totalMinor']) ? intval($quoteRecord['pricing']['totalMinor']) : 0;

		if (in_array($quotePaymentMethod, array('stripe_paypay', 'stripe_konbini'), true) && $currencyLower !== 'jpy') {
			return $this->makeError(
				'CURRENCY_NOT_SUPPORTED',
				sprintf('Payment method "%s" is only available in JPY.', $quotePaymentMethod),
				400,
				'paymentMethod',
				'Use a payment method supported for the current currency.'
			);
		}

		if ($paymentTokenType === '' || $paymentToken === '') {
			return $this->makeError(
				'PAYMENT_NOT_CONFIRMED',
				'Online payment confirmation is required before finalizing this booking.',
				402,
				'paymentToken',
				sprintf('Complete payment via the booking page (%s) or paymentSession and retry with paymentTokenType and paymentToken.', $bookingPageUrl)
			);
		}

		if (!in_array($paymentTokenType, self::$allowedPaymentTokenTypes, true)) {
			return $this->makeError(
				'INVALID_PAYMENT_TOKEN_TYPE',
				sprintf('Unsupported paymentTokenType "%s".', $paymentTokenType),
				400,
				'paymentTokenType',
				sprintf('Use one of: %s.', implode(', ', self::$allowedPaymentTokenTypes))
			);
		}

		$isAgentToken = in_array($paymentTokenType, self::$agentPaymentTokenTypes, true);
		if ($isAgentToken && intval($settings['ai_agent_accept_agent_payment_tokens']) !== 1) {
			$fallbackTypes = ($quotePaymentMethod === 'paypal') ? 'paypal_order' : 'stripe_payment_intent';
			$err = $this->makeError(
				'AGENT_PAYMENT_TOKEN_DISABLED',
				'Agent-issued payment tokens are disabled on this site.',
				403,
				'paymentTokenType',
				sprintf('Fall back to standard browser checkout (%s), obtain a %s token, and retry finalize-booking.', $bookingPageUrl, $fallbackTypes)
			);
			$errData = $err->get_error_data();
			if (is_array($errData)) {
				$errData['fallback'] = array(
					'method'              => 'browser_checkout',
					'bookingPageUrl'      => $bookingPageUrl,
					'supportedTokenTypes' => array($fallbackTypes),
				);
				$err->add_data($errData);
			}
			return $err;
		}

		$compatibilityMap = array(
			'stripe_payment_intent' => array('stripe', 'stripe_paypay', 'stripe_konbini'),
			'paypal_order'          => array('paypal'),
			'stripe_spt'            => array('stripe'),
			'agent_network_token'   => array('stripe'),
		);
		if (!in_array($quotePaymentMethod, $compatibilityMap[$paymentTokenType], true)) {
			return $this->makeError(
				'PAYMENT_TOKEN_TYPE_MISMATCH',
				sprintf('paymentTokenType "%s" cannot be used with paymentMethod "%s".', $paymentTokenType, $quotePaymentMethod),
				400,
				'paymentTokenType',
				sprintf('Complete browser checkout at %s or prepare a new quote with a compatible paymentMethod.', $bookingPageUrl)
			);
		}

		if (!$this->isPaymentProviderReady($quotePaymentMethod)) {
			return $this->makeError(
				'PAYMENT_PROVIDER_UNAVAILABLE',
				sprintf('Payment provider for "%s" is not active, missing credentials, or requires HTTPS.', $quotePaymentMethod),
				403,
				'paymentMethod',
				'Verify payment gateway credentials and HTTPS configuration in Booking Package settings.'
			);
		}

		$digitsOnly = preg_replace('/[\s-]+/', '', $paymentToken);
		if (is_string($digitsOnly) && preg_match('/^\d{13,19}$/', $digitsOnly) === 1) {
			return $this->makeError(
				'RAW_CARD_DATA_NOT_ALLOWED',
				'Raw card numbers are never accepted.',
				400,
				'paymentToken',
				'Provide a tokenized payment credential (paymentTokenType + paymentToken).'
			);
		}

		if ($paymentTokenType === 'stripe_payment_intent') {
			if (preg_match('/^pi_[A-Za-z0-9_]{6,250}$/', $paymentToken) !== 1) {
				return $this->makeError(
					'INVALID_PAYMENT_TOKEN',
					'Invalid Stripe PaymentIntent identifier format.',
					400,
					'paymentToken',
					'Provide a valid Stripe PaymentIntent ID (pi_...).'
				);
			}
			if ($schedule->isPayTokenUsed($paymentToken) === true) {
				return $this->makeError(
					'PAYMENT_TOKEN_ALREADY_USED',
					'This payment token has already been used for a booking.',
					409,
					'paymentToken',
					'Initiate a new payment session via browser checkout.'
				);
			}
			return array(
				'payType'                => 'stripe',
				'payToken'               => $paymentToken,
				'stripeKonbini'          => ($quotePaymentMethod === 'stripe_konbini') ? 1 : 0,
				'stripePayPay'           => ($quotePaymentMethod === 'stripe_paypay') ? 1 : 0,
				'tokenType'              => $paymentTokenType,
				'resolvedFromAgentToken' => false,
				'providerStatus'         => '',
				'captureMethod'          => ($quotePaymentMethod === 'stripe') ? (string) get_option($this->prefix . 'stripe_capture_method', 'automatic') : 'automatic',
			);
		}

		if ($paymentTokenType === 'paypal_order') {
			if (preg_match('/^[A-Za-z0-9_-]{8,128}$/', $paymentToken) !== 1) {
				return $this->makeError(
					'INVALID_PAYMENT_TOKEN',
					'Invalid PayPal Order identifier format.',
					400,
					'paymentToken',
					'Provide a valid PayPal Order ID.'
				);
			}
			if ($schedule->isPayTokenUsed($paymentToken) === true) {
				return $this->makeError(
					'PAYMENT_TOKEN_ALREADY_USED',
					'This PayPal order has already been used for a booking.',
					409,
					'paymentToken',
					'Create a new PayPal checkout order.'
				);
			}
			return array(
				'payType'                => 'paypal',
				'payToken'               => $paymentToken,
				'stripeKonbini'          => 0,
				'stripePayPay'           => 0,
				'tokenType'              => $paymentTokenType,
				'resolvedFromAgentToken' => false,
				'providerStatus'         => '',
				'captureMethod'          => 'automatic',
			);
		}

		// Single-use agent tokens: stripe_spt / agent_network_token
		$tokenRegex = ($paymentTokenType === 'stripe_spt') ? '/^[A-Za-z0-9_-]{8,255}$/' : '/^[A-Za-z0-9_.:-]{8,512}$/';
		if (preg_match($tokenRegex, $paymentToken) !== 1) {
			return $this->makeError(
				'INVALID_PAYMENT_TOKEN',
				sprintf('Invalid %s token format.', $paymentTokenType),
				400,
				'paymentToken',
				'Provide a valid single-use agent payment token or complete browser checkout.'
			);
		}

		$agentTokenHash = hash('sha256', $paymentTokenType . ':' . $paymentToken);
		$usedTokenTransient = 'bp_ai_used_ptok_' . $agentTokenHash;
		if (get_transient($usedTokenTransient) !== false) {
			return $this->makeError(
				'PAYMENT_TOKEN_ALREADY_USED',
				'This single-use agent payment token has already been consumed.',
				409,
				'paymentToken',
				'Obtain a fresh single-use agent payment token or complete browser checkout.'
			);
		}

		$secretKey = (string) get_option($this->prefix . 'stripe_secret_key', '');
		$captureMethod = (string) get_option($this->prefix . 'stripe_capture_method', 'automatic');
		$creditCard = new booking_package_CreditCard($this->pluginName, $this->prefix);
		$paymentTracker['providerAttempted'] = true;
		// Prefer manual capture hold first so Stripe settles only after Schedule::sendBooking() validates capacity & locks.
		$intentResult = $creditCard->createAndConfirmIntentFromAgentToken(
			$paymentTokenType,
			$secretKey,
			$paymentToken,
			$totalMinor,
			$currencyLower,
			'manual',
			'bp_ai_' . $idempotencyKey
		);

		$compIdemBase = 'bp_ai_comp_' . hash('sha256', $idempotencyKey);
		if (!is_array($intentResult) || isset($intentResult['error']) || empty($intentResult['id'])) {
			if (is_array($intentResult) && !empty($intentResult['intentId']) && $secretKey !== '') {
				$createdErrPi = sanitize_text_field(trim((string) $intentResult['intentId']));
				if (preg_match('/^pi_[A-Za-z0-9_-]+$/', $createdErrPi) === 1) {
					$paymentTracker['createdIntentId'] = $createdErrPi;
					$compRes = $creditCard->compensateAgentPaymentIntent($secretKey, $createdErrPi, $compIdemBase);
					$paymentTracker['compensation'] = $compRes;
					if (($compRes['compensationStatus'] ?? '') === 'reconciliation_required') {
						set_transient(
							$this->prefix . 'pi_' . md5($createdErrPi),
							array(
								'status'          => 'reconciliation_required',
								'paymentIntentId' => $createdErrPi,
								'updatedAt'       => time(),
							),
							30 * DAY_IN_SECONDS
						);
					}
				}
			}
			$errCode = (is_array($intentResult) && !empty($intentResult['errorCode'])) ? (string) $intentResult['errorCode'] : 'PAYMENT_NOT_CONFIRMED';
			$errMsg = (is_array($intentResult) && !empty($intentResult['error'])) ? (string) $intentResult['error'] : 'Agent payment token verification failed.';
			return $this->makeError(
				$errCode,
				$errMsg,
				402,
				'paymentToken',
				sprintf('Retry with a valid single-use agent token or fall back to browser checkout at %s.', $bookingPageUrl)
			);
		}

		$resolvedIntentId = sanitize_text_field(trim((string) $intentResult['id']));
		$intentAmount = isset($intentResult['amount']) ? intval($intentResult['amount']) : -1;
		$intentCurrency = isset($intentResult['currency']) ? strtolower(trim((string) $intentResult['currency'])) : '';
		$intentStatus = isset($intentResult['status']) ? strtolower(trim((string) $intentResult['status'])) : '';
		$paymentTracker['createdIntentId'] = $resolvedIntentId;

		if ($intentAmount !== $totalMinor || $intentCurrency !== $currencyLower) {
			if ($secretKey !== '' && preg_match('/^pi_[A-Za-z0-9_-]+$/', $resolvedIntentId) === 1) {
				$compRes = $creditCard->compensateAgentPaymentIntent($secretKey, $resolvedIntentId, $compIdemBase);
				$paymentTracker['compensation'] = $compRes;
				if (($compRes['compensationStatus'] ?? '') === 'reconciliation_required') {
					set_transient(
						$this->prefix . 'pi_' . md5($resolvedIntentId),
						array(
							'status'          => 'reconciliation_required',
							'paymentIntentId' => $resolvedIntentId,
							'updatedAt'       => time(),
						),
						30 * DAY_IN_SECONDS
					);
				}
			}
			return $this->makeError(
				'AMOUNT_OR_CURRENCY_MISMATCH',
				'Payment intent amount or currency does not match the prepared quote.',
				402,
				'paymentToken',
				'Prepare a new quote and confirm payment for the exact quoted amount and currency.'
			);
		}

		if ($schedule->isPayTokenUsed($resolvedIntentId) === true) {
			return $this->makeError(
				'PAYMENT_TOKEN_ALREADY_USED',
				'The resolved payment intent has already been used for a booking.',
				409,
				'paymentToken',
				'Obtain a fresh single-use agent payment token.'
			);
		}

		// Record only the SHA-256 hash in transient name (never store plaintext token).
		set_transient($usedTokenTransient, 1, self::IDEMPOTENCY_COMPLETED_TTL);
		set_transient(
			$this->prefix . 'pi_' . md5($resolvedIntentId),
			array(
				'agentToken' => 1,
				'status'     => 'created',
				'createdAt'  => time(),
			),
			2 * HOUR_IN_SECONDS
		);

		return array(
			'payType'                => 'stripe',
			'payToken'               => $resolvedIntentId,
			'stripeKonbini'          => 0,
			'stripePayPay'           => 0,
			'tokenType'              => $paymentTokenType,
			'resolvedFromAgentToken' => true,
			'providerStatus'         => $intentStatus,
			'captureMethod'          => $captureMethod,
		);
	}

	/**
	 * Pure PHP helper 4 (Phase 2A): Validate booking parameters, calculate authoritative pricing,
	 * check online-payment guard, and issue a short-lived quoteToken (without locking inventory).
	 *
	 * @param array<string, mixed> $input   Structured booking parameters.
	 * @param string               $channel Caller channel ('abilities', 'rest', 'mcp').
	 * @return array<string, mixed>|WP_Error
	 */
	public function prepareBooking($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$bookingContext = isset($input['bookingContext']) && is_string($input['bookingContext'])
			? trim($input['bookingContext'])
			: (isset($input['context']) && is_string($input['context']) ? trim($input['context']) : 'public');
		$calendarKeyInput = isset($input['calendarKey']) ? intval($input['calendarKey']) : 0;
		$scheduleKeyInput = isset($input['scheduleKey']) ? intval($input['scheduleKey']) : 0;

		$finalizeAudit = function ($result, $extraMeta = array()) use ($channel, $bookingContext, $startTime, $calendarKeyInput, $scheduleKeyInput) {
			$meta = array_merge(array(
				'calendar_key' => $calendarKeyInput,
				'schedule_key' => $scheduleKeyInput,
			), $extraMeta);
			$this->logOutcome($channel, 'booking-package/prepare-booking', $bookingContext, $startTime, $result, $meta);
			return $result;
		};

		$schedule = $this->createSchedule();
		$accessGate = $this->validateBookingAccess($bookingContext, $schedule);
		if (is_wp_error($accessGate)) {
			return $finalizeAudit($accessGate);
		}

		if ($this->containsRawCardData($input)) {
			return $finalizeAudit($this->makeError(
				'RAW_CARD_DATA_NOT_ALLOWED',
				'Raw card numbers, expiry dates, and CVC/CVV codes are never accepted.',
				400,
				'paymentToken',
				'Complete checkout in the browser or submit a tokenized payment credential only during finalize-booking.'
			));
		}

		$isAdmin = ($bookingContext === 'admin');
		if ($calendarKeyInput <= 0) {
			return $finalizeAudit($this->makeError(
				'INVALID_CALENDAR_KEY',
				'calendarKey must be a positive integer.',
				400,
				'calendarKey',
				'Call list-calendars first and pass a valid numeric calendarKey.'
			));
		}

		$account = $schedule->getCalendarAccount($calendarKeyInput);
		if ($account === false || !is_array($account)) {
			return $finalizeAudit($this->makeError(
				'CALENDAR_NOT_FOUND',
				'The requested calendar was not found.',
				404,
				'calendarKey',
				'Call list-calendars to retrieve available calendarKey values.'
			));
		}

		$keyInt = intval($account['key']);
		$aiAgentMode = $this->normalizeAiAgentMode(isset($account['aiAgentMode']) ? $account['aiAgentMode'] : 'disabled');
		$accountStatus = isset($account['status']) ? (string) $account['status'] : 'closed';

		if (!$isAdmin && ($accountStatus !== 'open' || $aiAgentMode !== 'booking_enabled')) {
			return $finalizeAudit($this->makeError(
				'CALENDAR_UNAVAILABLE',
				'This calendar is not enabled for AI agent booking creation.',
				403,
				'calendarKey',
				'Choose a calendar whose status is open and aiAgentMode is booking_enabled.'
			));
		}

		$registeredUserId = null;
		if (isset($input['registeredUserId']) && $input['registeredUserId'] !== null && $input['registeredUserId'] !== '' && intval($input['registeredUserId']) !== 0) {
			if (!$isAdmin) {
				return $finalizeAudit($this->makeError(
					'UNAUTHORIZED',
					'registeredUserId can only be specified in admin bookingContext.',
					403,
					'registeredUserId',
					'Omit registeredUserId for public or member bookings.'
				));
			}
			$memberGate = $this->checkMemberFeatureAvailability($account);
			if (!$memberGate['ok']) {
				return $finalizeAudit($this->makeError(
					$memberGate['code'],
					$memberGate['message'],
					403,
					'registeredUserId',
					$memberGate['hint']
				));
			}
			$candidateUserId = intval($input['registeredUserId']);
			$wpUser = get_user_by('id', $candidateUserId);
			$memberCheck = ($wpUser instanceof WP_User) ? $schedule->get_user($candidateUserId, false, true) : array('status' => 0);
			if (!($wpUser instanceof WP_User) || !is_array($memberCheck) || intval($memberCheck['status']) !== 1) {
				return $finalizeAudit($this->makeError(
					'INVALID_USER',
					sprintf('Registered booking user ID %d was not found or is not a Booking Package member.', $candidateUserId),
					400,
					'registeredUserId',
					'Provide a valid WordPress user ID enrolled as a Booking Package member.'
				));
			}
			$registeredUserId = $candidateUserId;
		}

		$resolvedUserIdForForm = $registeredUserId;
		if ($bookingContext === 'member') {
			$memberGate = $this->checkMemberFeatureAvailability($account);
			if (!$memberGate['ok']) {
				return $finalizeAudit($this->makeError(
					$memberGate['code'],
					$memberGate['message'],
					403,
					'bookingContext',
					$memberGate['hint']
				));
			}
			$curMember = $schedule->get_user();
			if (is_array($curMember) && intval($curMember['status']) === 1 && isset($curMember['user']['current_member_id'])) {
				$resolvedUserIdForForm = intval($curMember['user']['current_member_id']);
			}
		}

		$accountCalendarKey = (intval($account['schedulesSharing']) === 1 && intval($account['targetSchedules']) > 0)
			? intval($account['targetSchedules'])
			: $keyInt;
		$type = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
			? $account['timezone']
			: 'UTC';
		$tz = $this->createDateTimeZone($tzName);
		$currencyUpper = $this->getSiteCurrencyUpper();
		$currencyLower = strtolower($currencyUpper);
		$isoDigits = $this->getIsoDigits($currencyLower);
		$isExtensionsValid = (isset($account['isExtensionsValid']) && intval($account['isExtensionsValid']) === 1);

		$previousTimezone = date_default_timezone_get();
		date_default_timezone_set($tzName);

		try {
			$customerFormValidation = $this->validateAndBuildCustomerForm(
				$keyInt,
				isset($input['customerForm']) ? $input['customerForm'] : array(),
				$isAdmin,
				$resolvedUserIdForForm,
				$schedule
			);
			if (is_wp_error($customerFormValidation)) {
				return $finalizeAudit($customerFormValidation);
			}

			$servicesPayload = array();
			$servicesObject = array();
			$responseGuests = array('isGuests' => false, 'guests' => array(), 'applicantCount' => 0, 'reflectAdditional' => 1);
			$guestsPostJson = null;
			$accommodationDetails = array();
			$taxes = array();
			$coupon = null;
			$couponCode = isset($input['couponCode']) && is_string($input['couponCode']) ? sanitize_text_field(trim($input['couponCode'])) : '';

			$subtotalMinor = 0;
			$discountMinor = 0;
			$taxMinor = 0;
			$surchargeMinor = 0;
			$totalMinor = 0;
			$scheduleKey = 0;
			$startUnix = 0;
			$month = 1;
			$day = 1;
			$year = 1970;
			$applicantCount = 1;
			$hotelJsonString = null;
			$nightsCount = 0;

			if ($type === 'hotel') {
				$hotelPrepared = $this->buildAndValidateHotelBooking($account, $accountCalendarKey, $input, $tz, $isAdmin, $schedule);
				if (is_wp_error($hotelPrepared)) {
					return $finalizeAudit($hotelPrepared);
				}

				$checkInRow = $hotelPrepared['checkInRow'];
				$scheduleKey = intval($checkInRow['key']);
				$startUnix = intval($checkInRow['unixTime']);
				$month = intval($checkInRow['month']);
				$day = 1;
				$year = intval($checkInRow['year']);
				$applicantCount = intval($hotelPrepared['applicantCount']);
				$nightsCount = intval($hotelPrepared['nights']);
				$accommodationDetails = $hotelPrepared['accommodationDetails'];
				unset($accommodationDetails['sql'], $accommodationDetails['valueArray'], $accommodationDetails['sql_max_unixTime']);
				$hotelJsonString = wp_slash(wp_json_encode($hotelPrepared['hotelJson'], JSON_UNESCAPED_UNICODE));

				$personAmount = isset($accommodationDetails['personAmount']) ? intval($accommodationDetails['personAmount']) : 0;
				$optionsAmount = isset($accommodationDetails['optionsAmount']) ? intval($accommodationDetails['optionsAmount']) : 0;
				$additionalFee = isset($accommodationDetails['additionalFee']) ? intval($accommodationDetails['additionalFee']) : 0;
				$accommodationFee = isset($accommodationDetails['accommodationFee']) ? intval($accommodationDetails['accommodationFee']) : 0;
				$subtotalMinor = $accommodationFee + (($personAmount > 0 || $optionsAmount > 0) ? ($personAmount + $optionsAmount) : $additionalFee);

				if (isset($accommodationDetails['taxes']) && is_array($accommodationDetails['taxes'])) {
					foreach ($accommodationDetails['taxes'] as $tItem) {
						if (!is_array($tItem)) {
							continue;
						}
						$tv = isset($tItem['taxValue']) ? intval($tItem['taxValue']) : 0;
						if (isset($tItem['type']) && $tItem['type'] === 'surcharge') {
							$surchargeMinor += $tv;
						} else if (isset($tItem['tax']) && $tItem['tax'] === 'tax_exclusive') {
							$taxMinor += $tv;
						}
					}
				}
				$totalMinor = $schedule->getAmount(null, $account, $accommodationDetails, $servicesObject, $responseGuests, $taxes, $coupon);
			} else {
				if ($scheduleKeyInput <= 0) {
					return $finalizeAudit($this->makeError(
						'INVALID_SCHEDULE_KEY',
						'scheduleKey must be a positive integer for day calendars.',
						400,
						'scheduleKey',
						'Call get-availability first and pass a valid scheduleKey.'
					));
				}

				global $wpdb;
				$schedulesTable = $wpdb->prefix . 'booking_package_schedules';
				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT *, `unixTime` - (`deadlineTime` * 60) as `unixTimeDeadline` FROM `" . $schedulesTable . "` WHERE `key` = %d AND `accountKey` = %d AND `status` = 'open' AND `stop` = 'false';",
						array($scheduleKeyInput, $accountCalendarKey)
					),
					ARRAY_A
				);
				if (is_array($row) && !$isAdmin && intval($row['publishingDate']) > 0) {
					$row = null;
				}
				if (!is_array($row)) {
					return $finalizeAudit($this->makeError(
						'SLOT_UNAVAILABLE',
						'The requested schedule slot was not found or is closed.',
						409,
						'scheduleKey',
						'Call get-availability to select an open scheduleKey.'
					));
				}

				$row = $schedule->fixUnixTimeShift($row, $tzName);
				if ($schedule->confirmRegularHolidays($keyInt, $row['month'], $row['day'], $row['year']) === true) {
					return $finalizeAudit($this->makeError(
						'SLOT_UNAVAILABLE',
						'The requested schedule date is closed (regular holiday).',
						409,
						'scheduleKey',
						'Call get-availability to choose an open date.'
					));
				}

				if (!$isAdmin && intval($row['unixTimeDeadline']) < time()) {
					return $finalizeAudit($this->makeError(
						'SLOT_UNAVAILABLE',
						'The booking deadline for this schedule slot has passed.',
						409,
						'scheduleKey',
						'Call get-availability to choose a future slot within the deadline.'
					));
				}

				if ($couponCode !== '') {
					if (intval($account['couponsBool']) !== 1) {
						return $finalizeAudit($this->makeError(
							'COUPON_INVALID',
							'Coupons are not enabled on this calendar.',
							400,
							'couponCode',
							'Omit couponCode when preparing a booking for this calendar.'
						));
					}
					$couponRes = $schedule->serachCoupons($row['unixTime'], $couponCode, $keyInt);
					if (!is_array($couponRes) || intval($couponRes['status']) !== 1) {
						return $finalizeAudit($this->makeError(
							'COUPON_INVALID',
							(is_array($couponRes) && !empty($couponRes['message'])) ? strip_tags((string) $couponRes['message']) : 'Invalid coupon code.',
							400,
							'couponCode',
							'Verify the coupon code and its validity period, or omit couponCode.'
						));
					}
					$coupon = $couponRes['coupon'];
				}

				$applicantCount = isset($input['applicantCount']) ? intval($input['applicantCount']) : 1;
				if ($applicantCount <= 0) {
					return $finalizeAudit($this->makeError(
						'INVALID_APPLICANT_COUNT',
						'applicantCount must be a positive integer.',
						400,
						'applicantCount',
						'Set applicantCount >= 1.'
					));
				}

				if (intval($account['guestsBool']) === 1) {
					$guestValidation = $this->buildAndValidateDayGuests($account, isset($input['guests']) ? $input['guests'] : array(), $schedule);
					if (is_wp_error($guestValidation)) {
						return $finalizeAudit($guestValidation);
					}
					$guestsPostJson = $guestValidation['guestsPostJson'];
					$responseGuests = $guestValidation['responseGuests'];
					$applicantCount = max(1, intval($responseGuests['applicantCount']));
				}

				if (intval($row['remainder']) < $applicantCount) {
					return $finalizeAudit($this->makeError(
						'CAPACITY_EXCEEDED',
						sprintf('Remaining capacity (%d) is insufficient for %d applicant(s).', intval($row['remainder']), $applicantCount),
						409,
						'applicantCount',
						'Reduce guest/applicant count or select another time slot.'
					));
				}

				$dailyCapCheck = $schedule->verificationMaxBookingSlotsPerDay($account, $row, $applicantCount);
				if (is_array($dailyCapCheck) && isset($dailyCapCheck['status']) && $dailyCapCheck['status'] === false) {
					return $finalizeAudit($this->makeError(
						'CAPACITY_EXCEEDED',
						isset($dailyCapCheck['message']) ? (string) $dailyCapCheck['message'] : 'Daily booking limit exceeded.',
						409,
						'scheduleKey',
						'Select a different date with remaining daily capacity.'
					));
				}

				$servicesValidation = $this->buildAndValidateDayServices(
					$account,
					isset($input['services']) ? $input['services'] : array(),
					isset($responseGuests['guests']) ? $responseGuests['guests'] : array(),
					$applicantCount,
					$isAdmin,
					$schedule
				);
				if (is_wp_error($servicesValidation)) {
					return $finalizeAudit($servicesValidation);
				}

				$servicesPayload = $servicesValidation['courseList'];
				$servicesDetails = $servicesValidation['servicesDetails'];
				$servicesObject = isset($servicesDetails['object']) && is_array($servicesDetails['object']) ? $servicesDetails['object'] : array();
				$bookingYMD = intval($row['year'] . sprintf('%02d%02d', intval($row['month']), intval($row['day'])));

				foreach ($servicesObject as $svc) {
					$svcSearch = $schedule->serachCourse($keyInt, $scheduleKeyInput, $svc['key'], $servicesDetails, $bookingYMD);
					if (is_array($svcSearch) && isset($svcSearch['status']) && $svcSearch['status'] === 'error') {
						$errMsg = sprintf((string) $svcSearch['message'], (string) $svc['name']);
						return $finalizeAudit($this->makeError(
							'SLOT_UNAVAILABLE',
							$errMsg,
							409,
							'services',
							'Choose a different service or time slot.'
						));
					}
				}

				$courseTime = intval($servicesDetails['time']);
				$sqlStartUnix = intval($row['unixTime']);
				$sqlMaxUnix = ($courseTime > 0) ? ($sqlStartUnix + ($courseTime * 60)) : null;
				if (intval($account['blockSameTimeBookingByUser']) === 1) {
					$sameTimeBlock = $schedule->blockSameTimeBookingByUser($resolvedUserIdForForm, $account, $sqlStartUnix, $sqlMaxUnix, $customerFormValidation['emails']);
					if (is_array($sameTimeBlock) && isset($sameTimeBlock['status']) && $sameTimeBlock['status'] === 'error') {
						return $finalizeAudit($this->makeError(
							'BOOKING_CONFLICT',
							(string) $sameTimeBlock['message'],
							409,
							'scheduleKey',
							'Choose a different time slot that does not overlap with an existing booking.'
						));
					}
				}

				$scheduleKey = intval($row['key']);
				$startUnix = intval($row['unixTime']);
				$month = intval($row['month']);
				$day = 1;
				$year = intval($row['year']);

				$guestTotal = (intval($account['guestsBool']) === 1)
					? intval($schedule->getSelectedGuestTotalAmount($account, $responseGuests['guests'], true))
					: 0;
				$servicesCost = intval($servicesDetails['cost']);
				$subtotalMinor = $servicesCost + $guestTotal;
				$afterDiscount = intval($schedule->getDiscountCostByCoupon($coupon, $subtotalMinor));
				$discountMinor = max(0, $subtotalMinor - $afterDiscount);

				$reflectAdditional = (isset($responseGuests['reflectAdditional']) && intval($responseGuests['reflectAdditional']) > 0)
					? intval($responseGuests['reflectAdditional'])
					: 1;
				$taxes = $schedule->createTaxesDetails($keyInt, 'day', $afterDiscount, $bookingYMD, $reflectAdditional, null);
				foreach ((array) $taxes as $tItem) {
					if (!is_array($tItem)) {
						continue;
					}
					$tv = isset($tItem['taxValue']) ? intval($tItem['taxValue']) : 0;
					if (isset($tItem['type']) && $tItem['type'] === 'tax' && isset($tItem['tax']) && $tItem['tax'] === 'tax_exclusive') {
						$taxMinor += $tv;
					} else if (isset($tItem['type']) && $tItem['type'] === 'surcharge') {
						$surchargeMinor += ($tv * $reflectAdditional);
					}
				}

				$totalMinor = $schedule->getAmount(null, $account, $accommodationDetails, $servicesObject, $responseGuests, $taxes, $coupon);
			}

			// Evaluate payment methods and Phase 2A/2B online-payment rules
			$settings = $this->getSettings();
			$availableMethods = $this->buildPaymentMethods($account, $isExtensionsValid, $currencyLower);
			$availableMethodIds = array();
			foreach ($availableMethods as $am) {
				if (isset($am['id'])) {
					$availableMethodIds[] = (string) $am['id'];
				}
			}
			$allowsLocally = in_array('locally', $availableMethodIds, true);
			$onlineIds = array('stripe', 'stripe_paypay', 'stripe_konbini', 'paypal');
			$hasOnlineMethod = !empty(array_intersect($availableMethodIds, $onlineIds));

			$requestedPayMethod = (isset($input['paymentMethod']) && is_string($input['paymentMethod']))
				? strtolower(trim($input['paymentMethod']))
				: '';

			if (!$isExtensionsValid && in_array($requestedPayMethod, $onlineIds, true)) {
				return $finalizeAudit($this->makeError(
					'FEATURE_DISABLED',
					'Online payment methods require an active Booking Package paid plan.',
					403,
					'paymentMethod',
					'Use "locally" (Local Payment) or activate a Booking Package paid plan.'
				));
			}

			if ($isExtensionsValid && in_array($requestedPayMethod, array('stripe_paypay', 'stripe_konbini'), true) && $currencyLower !== 'jpy') {
				return $finalizeAudit($this->makeError(
					'CURRENCY_NOT_SUPPORTED',
					sprintf('Payment method "%s" is only available when site currency is JPY.', $requestedPayMethod),
					400,
					'paymentMethod',
					sprintf('Choose one of: %s.', implode(', ', $availableMethodIds))
				));
			}

			if ($requestedPayMethod !== '' && $requestedPayMethod !== 'locally' && !in_array($requestedPayMethod, $availableMethodIds, true)) {
				return $finalizeAudit($this->makeError(
					'INVALID_PAYMENT_METHOD',
					sprintf('Payment method "%s" is not available for this calendar/currency.', $requestedPayMethod),
					400,
					'paymentMethod',
					sprintf('Choose one of: %s.', implode(', ', $availableMethodIds))
				));
			}

			if ($isAdmin) {
				$paymentMethod = 'locally';
				$nextActionType = 'ready_to_finalize';
			} else if ($totalMinor > 0 && $hasOnlineMethod && !$allowsLocally) {
				$paymentMethod = ($requestedPayMethod !== '' && in_array($requestedPayMethod, $availableMethodIds, true))
					? $requestedPayMethod
					: $availableMethodIds[0];
				$nextActionType = 'human_payment_required';
			} else if ($totalMinor > 0 && $requestedPayMethod !== '' && $requestedPayMethod !== 'locally') {
				$paymentMethod = $requestedPayMethod;
				$nextActionType = 'human_payment_required';
			} else {
				if ($requestedPayMethod === 'locally' && !$allowsLocally && $totalMinor > 0 && $hasOnlineMethod) {
					$paymentMethod = $availableMethodIds[0];
					$nextActionType = 'human_payment_required';
				} else {
					$paymentMethod = 'locally';
					$nextActionType = 'ready_to_finalize';
				}
			}

			$totalFormatted = html_entity_decode(strip_tags((string) $schedule->formatCost($totalMinor, $currencyLower)), ENT_QUOTES, 'UTF-8');
			$startIso = (new DateTimeImmutable('@' . $startUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM);
			$expiresAt = time() + self::QUOTE_TTL_SECONDS;
			$expiresAtIso = (new DateTimeImmutable('@' . $expiresAt))->setTimezone($tz)->format(DateTimeInterface::ATOM);

			$pricing = array(
				'currency'       => $currencyUpper,
				'isoDigits'      => $isoDigits,
				'subtotalMinor'  => $subtotalMinor,
				'discountMinor'  => $discountMinor,
				'taxMinor'       => $taxMinor,
				'surchargeMinor' => $surchargeMinor,
				'totalMinor'     => $totalMinor,
				'totalFormatted' => $totalFormatted,
			);

			$summaryText = ($nextActionType === 'human_payment_required')
				? sprintf('Online payment (%s) of %s is required to complete this booking on %s.', $paymentMethod, $totalFormatted, $startIso)
				: sprintf('Ready to finalize %s booking on %s (%s). Please confirm to complete.', $type, $startIso, $totalFormatted);

			$nextAction = array(
				'type'                      => $nextActionType,
				'humanConfirmationRequired' => true,
				'paymentMethod'             => $paymentMethod,
				'summaryForHuman'           => $summaryText,
			);

			$permalink = home_url('/');
			if (isset($input['permalink']) && is_string($input['permalink']) && trim($input['permalink']) !== '') {
				$permalink = wp_validate_redirect(esc_url_raw($input['permalink']), home_url('/'));
			}

			$sendEmail = 1;
			if ($isAdmin && array_key_exists('sendEmail', $input) && $input['sendEmail'] === false) {
				$sendEmail = 0;
			}

			$postPayload = array_merge(
				$customerFormValidation['formPost'],
				array(
					'accountKey'     => $keyInt,
					'month'          => $month,
					'day'            => $day,
					'year'           => $year,
					'timeKey'        => $scheduleKey,
					'unixTime'       => $startUnix,
					'applicantCount' => (string) $applicantCount,
					'permission'     => 'public',
					'public'         => 1,
					'permalink'      => $permalink,
					'sendEmail'      => $sendEmail,
					'payType'        => $paymentMethod,
				)
			);

			if ($registeredUserId !== null) {
				$postPayload['userId'] = $registeredUserId;
			}
			if ($guestsPostJson !== null) {
				$postPayload['guests'] = $guestsPostJson;
			}
			if (!empty($servicesPayload)) {
				$postPayload['selectedCourseList'] = wp_slash(wp_json_encode($servicesPayload, JSON_UNESCAPED_UNICODE));
				$svcKeysList = array();
				foreach ($servicesPayload as $sp) {
					$svcKeysList[] = intval($sp['key']);
				}
				$postPayload['selectedCourseKeyList'] = wp_slash(wp_json_encode($svcKeysList, JSON_UNESCAPED_UNICODE));
				$postPayload['courseKey'] = $svcKeysList[0];
			}
			if ($couponCode !== '') {
				$postPayload['couponID'] = $couponCode;
			}
			if ($hotelJsonString !== null) {
				$postPayload['json'] = $hotelJsonString;
			}

			$quoteToken = bin2hex(random_bytes(24));
			$paymentRequired = ($nextActionType === 'human_payment_required');
			$paymentSession = $paymentRequired
				? $this->buildPaymentSession(
					$quoteToken,
					$paymentMethod,
					$totalMinor,
					$currencyUpper,
					$isoDigits,
					$expiresAtIso,
					$permalink,
					$availableMethods,
					$settings,
					$isExtensionsValid
				)
				: null;

			$quoteRecord = array(
				'quoteToken'         => $quoteToken,
				'createdAt'          => time(),
				'expiresAt'          => $expiresAt,
				'calendarKey'        => $keyInt,
				'accountCalendarKey' => $accountCalendarKey,
				'type'               => $type,
				'timezone'           => $tzName,
				'bookingContext'     => $bookingContext,
				'actorUserId'        => get_current_user_id(),
				'registeredUserId'   => $registeredUserId,
				'scheduleKey'        => $scheduleKey,
				'startUnix'          => $startUnix,
				'startIso'           => $startIso,
				'applicantCount'     => $applicantCount,
				'nights'             => $nightsCount,
				'isPaidPlanActive'   => $isExtensionsValid,
				'currencyLower'      => $currencyLower,
				'pricing'            => $pricing,
				'nextAction'         => $nextAction,
				'paymentRequired'    => $paymentRequired,
				'paymentSession'     => $paymentSession,
				'postPayload'        => $postPayload,
			);

			set_transient('bp_ai_quote_' . $quoteToken, $quoteRecord, self::QUOTE_TTL_SECONDS);

			$response = array(
				'schemaVersion'    => '1.0',
				'status'           => 'ready',
				'quoteToken'       => $quoteToken,
				'expiresAtIso'     => $expiresAtIso,
				'validationPassed' => true,
				'calendarKey'      => $keyInt,
				'scheduleKey'      => $scheduleKey,
				'startIso'         => $startIso,
				'pricing'          => $pricing,
				'paymentRequired'  => $paymentRequired,
				'paymentSession'   => $paymentSession,
				'nextAction'       => $nextAction,
			);

			return $finalizeAudit($response, array(
				'calendar_key'   => $keyInt,
				'schedule_key'   => $scheduleKey,
				'payment_method' => $paymentMethod,
				'amount_minor'   => $totalMinor,
				'currency'       => $currencyUpper,
				'summary'        => array(
					'type'           => $type,
					'applicantCount' => $applicantCount,
					'nights'         => $nightsCount,
					'nextActionType' => $nextActionType,
					'quotePrefix'    => substr($quoteToken, 0, 8),
				),
			));
		} finally {
			if (is_string($previousTimezone) && $previousTimezone !== '') {
				date_default_timezone_set($previousTimezone);
			}
		}
	}

	/**
	 * Compute deterministic SHA-256 hash of normalized finalizeBooking input.
	 *
	 * @param array<string, mixed> $input          Input payload.
	 * @param string               $bookingContext Normalized bookingContext.
	 * @return string
	 */
	private function computeFinalizeRequestHash($input, $bookingContext) {
		$paymentTokenRaw = isset($input['paymentToken']) && is_string($input['paymentToken']) ? trim($input['paymentToken']) : '';
		$proofProtocol = '';
		$proofMandateId = '';
		if (isset($input['agentApprovalProof']) && is_array($input['agentApprovalProof'])) {
			if (isset($input['agentApprovalProof']['protocol']) && is_string($input['agentApprovalProof']['protocol'])) {
				$proofProtocol = strtolower(trim($input['agentApprovalProof']['protocol']));
			}
			if (isset($input['agentApprovalProof']['mandateId']) && is_string($input['agentApprovalProof']['mandateId'])) {
				$proofMandateId = trim($input['agentApprovalProof']['mandateId']);
			}
		}

		$normalized = array(
			'bookingContext'    => $bookingContext,
			'quoteToken'        => isset($input['quoteToken']) ? (string) $input['quoteToken'] : '',
			'idempotencyKey'    => isset($input['idempotencyKey']) ? (string) $input['idempotencyKey'] : '',
			'humanConfirmed'    => isset($input['humanConfirmed']) && $input['humanConfirmed'] === true,
			'paymentMethod'     => isset($input['paymentMethod']) ? strtolower(trim((string) $input['paymentMethod'])) : '',
			'paymentTokenType'  => isset($input['paymentTokenType']) && is_string($input['paymentTokenType']) ? strtolower(trim($input['paymentTokenType'])) : '',
			'paymentTokenHash'  => ($paymentTokenRaw !== '') ? hash('sha256', $paymentTokenRaw) : '',
			'approvalProtocol'  => $proofProtocol,
			'approvalMandateId' => $proofMandateId,
			'calendarKey'       => isset($input['calendarKey']) ? intval($input['calendarKey']) : 0,
			'amountMinor'       => (array_key_exists('amountMinor', $input) && $input['amountMinor'] !== null && $input['amountMinor'] !== '') ? intval($input['amountMinor']) : null,
			'currency'          => isset($input['currency']) && is_string($input['currency']) ? strtoupper(trim($input['currency'])) : '',
		);
		ksort($normalized);
		return hash('sha256', (string) wp_json_encode($normalized));
	}

	/**
	 * Pure PHP helper 5 (Phase 2A & 2B-1): Finalize a prepared quote with strict idempotency control,
	 * paymentTokenType abstraction verification, and safe delegation to Schedule::sendBooking().
	 *
	 * @param array<string, mixed> $input   Finalize parameters (quoteToken, idempotencyKey, humanConfirmed, paymentTokenType, paymentToken, agentApprovalProof).
	 * @param string               $channel Caller channel ('abilities', 'rest', 'mcp').
	 * @return array<string, mixed>|WP_Error
	 */
	public function finalizeBooking($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$bookingContext = isset($input['bookingContext']) && is_string($input['bookingContext'])
			? trim($input['bookingContext'])
			: (isset($input['context']) && is_string($input['context']) ? trim($input['context']) : 'public');
		$idempotencyKey = isset($input['idempotencyKey']) && is_string($input['idempotencyKey']) ? trim($input['idempotencyKey']) : '';
		$quoteToken = isset($input['quoteToken']) && is_string($input['quoteToken']) ? trim($input['quoteToken']) : '';
		$paymentTokenTypeInput = isset($input['paymentTokenType']) && is_string($input['paymentTokenType']) ? strtolower(trim($input['paymentTokenType'])) : '';
		$paymentTokenInput = isset($input['paymentToken']) && is_string($input['paymentToken']) ? trim($input['paymentToken']) : '';
		$requestedPayMethod = isset($input['paymentMethod']) && is_string($input['paymentMethod']) ? strtolower(trim($input['paymentMethod'])) : '';
		$requestHash = $this->computeFinalizeRequestHash($input, $bookingContext);

		$auditMeta = array(
			'idempotency_key'      => $idempotencyKey,
			'request_hash'         => $requestHash,
			'calendar_key'         => 0,
			'schedule_key'         => 0,
			'booking_key'          => 0,
			'payment_token_type'   => ($paymentTokenTypeInput !== '') ? $paymentTokenTypeInput : null,
			'approval_protocol'    => null,
			'approval_mandate_id'  => null,
			'approval_verified_at' => null,
			'summary'              => array(),
		);

		$finalizeAudit = function ($result, $extraMeta = array()) use ($channel, $bookingContext, $startTime, &$auditMeta) {
			$baseSummary = (isset($auditMeta['summary']) && is_array($auditMeta['summary'])) ? $auditMeta['summary'] : array();
			$extraSummary = (isset($extraMeta['summary']) && is_array($extraMeta['summary'])) ? $extraMeta['summary'] : array();
			$meta = array_merge($auditMeta, $extraMeta);
			$mergedSummary = array_merge($baseSummary, $extraSummary);
			if (!empty($mergedSummary)) {
				$meta['summary'] = $mergedSummary;
			} else {
				unset($meta['summary']);
			}
			$this->logOutcome($channel, 'booking-package/finalize-booking', $bookingContext, $startTime, $result, $meta);
			return $result;
		};

		$schedule = $this->createSchedule();
		$accessGate = $this->validateBookingAccess($bookingContext, $schedule);
		if (is_wp_error($accessGate)) {
			return $finalizeAudit($accessGate);
		}

		if ($this->containsRawCardData($input)) {
			return $finalizeAudit($this->makeError(
				'RAW_CARD_DATA_NOT_ALLOWED',
				'Raw card numbers, expiry dates, and CVC/CVV codes are never accepted.',
				400,
				'paymentToken',
				'Complete checkout in the browser or submit a tokenized payment credential (paymentTokenType + paymentToken).'
			));
		}

		$approvalProof = $this->parseAndValidateApprovalProof(
			array_key_exists('agentApprovalProof', $input) ? $input['agentApprovalProof'] : null
		);
		if (is_wp_error($approvalProof)) {
			return $finalizeAudit($approvalProof);
		}
		if ($approvalProof['present']) {
			$auditMeta['approval_protocol'] = $approvalProof['protocol'];
			$auditMeta['approval_mandate_id'] = $approvalProof['mandateId'];
			$auditMeta['approval_verified_at'] = null;
			if ($approvalProof['claimedAt'] !== null) {
				$auditMeta['summary']['approvalClaimedAt'] = $approvalProof['claimedAt'];
			}
		}

		$idemLen = strlen($idempotencyKey);
		if ($idemLen < 16 || $idemLen > 128 || preg_match('/^[\x21-\x7E]{16,128}$/', $idempotencyKey) !== 1) {
			return $finalizeAudit($this->makeError(
				'INVALID_IDEMPOTENCY_KEY',
				'idempotencyKey must be a printable ASCII string between 16 and 128 characters.',
				400,
				'idempotencyKey',
				'Generate a unique 16-128 character idempotencyKey (e.g., UUID v4) per booking attempt.'
			));
		}

		if (empty($input['humanConfirmed']) || $input['humanConfirmed'] !== true) {
			return $finalizeAudit($this->makeError(
				'HUMAN_CONFIRMATION_REQUIRED',
				'Explicit human confirmation (humanConfirmed: true) is required before finalizing a booking.',
				400,
				'humanConfirmed',
				'Present the quote summary to the user and set humanConfirmed to true only after explicit user approval.'
			));
		}

		if (preg_match('/^[a-f0-9]{48}$/', $quoteToken) !== 1) {
			return $finalizeAudit($this->makeError(
				'QUOTE_EXPIRED_OR_INVALID',
				'quoteToken is invalid or missing.',
				400,
				'quoteToken',
				'Call prepare-booking to obtain a valid quoteToken.'
			));
		}

		if ($paymentTokenTypeInput !== '' && !in_array($paymentTokenTypeInput, self::$allowedPaymentTokenTypes, true)) {
			return $finalizeAudit($this->makeError(
				'INVALID_PAYMENT_TOKEN_TYPE',
				sprintf('Unsupported paymentTokenType "%s".', $paymentTokenTypeInput),
				400,
				'paymentTokenType',
				sprintf('Use one of: %s.', implode(', ', self::$allowedPaymentTokenTypes))
			));
		}

		global $wpdb;
		$idemKeyHash = hash('sha256', $idempotencyKey);
		$idemTransientKey = 'bp_ai_idem_' . $idemKeyHash;
		$idemLockName = 'bp_ai_idem_' . substr($idemKeyHash, 0, 40);
		$quoteHash = sha1($quoteToken);
		$quoteStateKey = 'bp_ai_quote_state_' . $quoteHash;
		$quoteLockName = 'bp_ai_quote_' . $quoteHash;

		$buildReplayMeta = function ($existingRecord, $cachedResponse) {
			return array(
				'result_status'        => 'replayed',
				'calendar_key'         => isset($cachedResponse['calendarKey']) ? intval($cachedResponse['calendarKey']) : 0,
				'booking_key'          => isset($cachedResponse['bookingKey']) ? intval($cachedResponse['bookingKey']) : 0,
				'amount_minor'         => isset($cachedResponse['totalMinor']) ? intval($cachedResponse['totalMinor']) : null,
				'currency'             => isset($cachedResponse['currency']) ? (string) $cachedResponse['currency'] : null,
				'payment_method'       => isset($existingRecord['paymentMethod']) ? (string) $existingRecord['paymentMethod'] : null,
				'payment_token_type'   => isset($existingRecord['paymentTokenType']) ? $existingRecord['paymentTokenType'] : null,
				'approval_protocol'    => isset($existingRecord['approvalProtocol']) ? $existingRecord['approvalProtocol'] : null,
				'approval_mandate_id'  => isset($existingRecord['approvalMandateId']) ? $existingRecord['approvalMandateId'] : null,
				'approval_verified_at' => isset($existingRecord['approvalVerifiedAt']) ? $existingRecord['approvalVerifiedAt'] : null,
				'summary'              => array('replayed' => true),
			);
		};

		$handleIdempotencyTerminalState = function ($existingRecord) use ($requestHash, $finalizeAudit, $buildReplayMeta) {
			if (!is_array($existingRecord) || !isset($existingRecord['state'])) {
				return null;
			}
			$state = (string) $existingRecord['state'];
			if ($state === 'completed') {
				if (isset($existingRecord['requestHash']) && hash_equals((string) $existingRecord['requestHash'], $requestHash)) {
					$cachedResponse = isset($existingRecord['response']) && is_array($existingRecord['response']) ? $existingRecord['response'] : array();
					return $finalizeAudit($cachedResponse, $buildReplayMeta($existingRecord, $cachedResponse));
				}
				return $finalizeAudit($this->makeError(
					'IDEMPOTENCY_CONFLICT',
					'This idempotencyKey was already used with a different booking payload.',
					409,
					'idempotencyKey',
					'Use a new idempotencyKey for a different booking request.'
				), array('result_status' => 'conflict'));
			}
			if ($state === 'in_progress') {
				return $finalizeAudit($this->makeError(
					'REQUEST_IN_PROGRESS',
					'A booking request with this idempotencyKey is currently in progress.',
					409,
					'idempotencyKey',
					'Wait briefly and retry with the same idempotencyKey.'
				), array('result_status' => 'in_progress'));
			}
			if ($state === 'reconciliation_required' || $state === 'failed') {
				if (isset($existingRecord['requestHash']) && !hash_equals((string) $existingRecord['requestHash'], $requestHash)) {
					return $finalizeAudit($this->makeError(
						'IDEMPOTENCY_CONFLICT',
						'This idempotencyKey was already used with a different booking payload.',
						409,
						'idempotencyKey',
						'Use a new idempotencyKey for a different booking request.'
					), array('result_status' => 'conflict'));
				}
				$errResp = isset($existingRecord['errorResponse']) && is_array($existingRecord['errorResponse']) ? $existingRecord['errorResponse'] : array();
				$errCode = isset($errResp['code']) ? (string) $errResp['code'] : ($state === 'reconciliation_required' ? 'PAYMENT_RECONCILIATION_REQUIRED' : 'BOOKING_FAILED');
				$errMsg = isset($errResp['message']) ? (string) $errResp['message'] : 'Previous booking attempt with this idempotencyKey failed.';
				$errStatus = isset($errResp['status']) ? intval($errResp['status']) : ($state === 'reconciliation_required' ? 500 : 400);
				$errHint = isset($errResp['recoveryHint']) ? (string) $errResp['recoveryHint'] : 'Use a new idempotencyKey and quoteToken to retry.';
				return $finalizeAudit($this->makeError($errCode, $errMsg, $errStatus, null, $errHint), array(
					'result_status'      => ($state === 'reconciliation_required') ? 'reconcile_required' : 'error',
					'payment_method'     => isset($existingRecord['paymentMethod']) ? $existingRecord['paymentMethod'] : null,
					'payment_token_type' => isset($existingRecord['paymentTokenType']) ? $existingRecord['paymentTokenType'] : null,
					'summary'            => array(
						'replayedFailure'    => true,
						'retryable'          => !empty($existingRecord['retryable']),
						'compensationStatus' => isset($existingRecord['compensationStatus']) ? $existingRecord['compensationStatus'] : null,
						'paymentIntentId'    => isset($existingRecord['paymentIntentId']) ? $existingRecord['paymentIntentId'] : null,
					),
				));
			}
			return null;
		};

		$existingRecord = get_transient($idemTransientKey);
		$terminalFastResult = $handleIdempotencyTerminalState($existingRecord);
		if ($terminalFastResult !== null) {
			return $terminalFastResult;
		}

		$lockAcquired = intval($wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0);', array($idemLockName))));
		if ($lockAcquired !== 1) {
			return $finalizeAudit($this->makeError(
				'REQUEST_IN_PROGRESS',
				'A booking request with this idempotencyKey is currently in progress.',
				409,
				'idempotencyKey',
				'Wait briefly and retry with the same idempotencyKey.'
			), array('result_status' => 'in_progress'));
		}

		try {
			// Re-check idempotency inside lock to eliminate race window.
			$existingRecord = get_transient($idemTransientKey);
			$terminalLockedResult = $handleIdempotencyTerminalState($existingRecord);
			if ($terminalLockedResult !== null) {
				return $terminalLockedResult;
			}

			set_transient(
				$idemTransientKey,
				array(
					'state'       => 'in_progress',
					'requestHash' => $requestHash,
					'startedAt'   => time(),
				),
				self::IDEMPOTENCY_IN_PROGRESS_TTL
			);

			$quoteStateFast = get_transient($quoteStateKey);
			if (is_array($quoteStateFast) && isset($quoteStateFast['state'])) {
				if ($quoteStateFast['state'] === 'consumed' || $quoteStateFast['state'] === 'reconciliation_required') {
					delete_transient($idemTransientKey);
					return $finalizeAudit($this->makeError(
						'QUOTE_ALREADY_USED',
						'This quoteToken has already been consumed by another booking request.',
						409,
						'quoteToken',
						'Call prepare-booking to obtain a fresh quoteToken and use a new idempotencyKey.'
					), array('result_status' => 'conflict'));
				}
				if ($quoteStateFast['state'] === 'in_progress') {
					delete_transient($idemTransientKey);
					return $finalizeAudit($this->makeError(
						'REQUEST_IN_PROGRESS',
						'Another finalize-booking request for this quoteToken is currently in progress.',
						409,
						'quoteToken',
						'Wait for the in-progress request to complete before checking status or preparing a new quote.'
					), array('result_status' => 'in_progress'));
				}
			}

			$quoteLockAcquired = intval($wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0);', array($quoteLockName))));
			if ($quoteLockAcquired !== 1) {
				$quoteStateAfterFail = get_transient($quoteStateKey);
				delete_transient($idemTransientKey);
				if (is_array($quoteStateAfterFail) && isset($quoteStateAfterFail['state']) && ($quoteStateAfterFail['state'] === 'consumed' || $quoteStateAfterFail['state'] === 'reconciliation_required')) {
					return $finalizeAudit($this->makeError(
						'QUOTE_ALREADY_USED',
						'This quoteToken has already been consumed by another booking request.',
						409,
						'quoteToken',
						'Call prepare-booking to obtain a fresh quoteToken and use a new idempotencyKey.'
					), array('result_status' => 'conflict'));
				}
				return $finalizeAudit($this->makeError(
					'REQUEST_IN_PROGRESS',
					'Another finalize-booking request for this quoteToken is currently in progress.',
					409,
					'quoteToken',
					'Wait briefly or prepare a fresh quoteToken if you intended to create a separate reservation.'
				), array('result_status' => 'in_progress'));
			}

			try {
				// Re-check atomic quote state inside the quote DB lock.
				$quoteStateLocked = get_transient($quoteStateKey);
				if (is_array($quoteStateLocked) && isset($quoteStateLocked['state'])) {
					if ($quoteStateLocked['state'] === 'consumed' || $quoteStateLocked['state'] === 'reconciliation_required') {
						delete_transient($idemTransientKey);
						return $finalizeAudit($this->makeError(
							'QUOTE_ALREADY_USED',
							'This quoteToken has already been consumed by another booking request.',
							409,
							'quoteToken',
							'Call prepare-booking to obtain a fresh quoteToken and use a new idempotencyKey.'
						), array('result_status' => 'conflict'));
					}
					if ($quoteStateLocked['state'] === 'in_progress') {
						delete_transient($idemTransientKey);
						return $finalizeAudit($this->makeError(
							'REQUEST_IN_PROGRESS',
							'Another finalize-booking request for this quoteToken is currently in progress.',
							409,
							'quoteToken',
							'Wait briefly or prepare a fresh quoteToken if you intended to create a separate reservation.'
						), array('result_status' => 'in_progress'));
					}
				}

				set_transient(
					$quoteStateKey,
					array(
						'state'              => 'in_progress',
						'idempotencyKeyHash' => $idemKeyHash,
						'startedAt'          => time(),
					),
					self::IDEMPOTENCY_IN_PROGRESS_TTL
				);

			$quoteRecord = get_transient('bp_ai_quote_' . $quoteToken);
			if (!is_array($quoteRecord) || empty($quoteRecord['calendarKey']) || empty($quoteRecord['postPayload'])) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'QUOTE_EXPIRED_OR_INVALID',
					'The quoteToken has expired or does not exist.',
					400,
					'quoteToken',
					'Call prepare-booking again to generate a fresh quoteToken.'
				));
			}

			$quoteCalendarKey = intval($quoteRecord['calendarKey']);
			$quotePaymentMethod = isset($quoteRecord['nextAction']['paymentMethod']) ? strtolower((string) $quoteRecord['nextAction']['paymentMethod']) : 'locally';
			$quoteTotalMinor = isset($quoteRecord['pricing']['totalMinor']) ? intval($quoteRecord['pricing']['totalMinor']) : 0;
			$quoteCurrencyUpper = isset($quoteRecord['pricing']['currency']) ? strtoupper((string) $quoteRecord['pricing']['currency']) : $this->getSiteCurrencyUpper();

			$auditMeta['calendar_key'] = $quoteCalendarKey;
			$auditMeta['schedule_key'] = isset($quoteRecord['scheduleKey']) ? intval($quoteRecord['scheduleKey']) : 0;
			$auditMeta['payment_method'] = $quotePaymentMethod;
			$auditMeta['amount_minor'] = $quoteTotalMinor;
			$auditMeta['currency'] = $quoteCurrencyUpper;

			$quoteContext = isset($quoteRecord['bookingContext']) ? (string) $quoteRecord['bookingContext'] : 'public';
			if ($quoteContext !== $bookingContext || (($quoteContext === 'admin' || $quoteContext === 'member') && intval($quoteRecord['actorUserId']) !== get_current_user_id())) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'UNAUTHORIZED',
					'This quoteToken cannot be finalized in the current bookingContext or user session.',
					403,
					'quoteToken',
					'Call prepare-booking and finalize-booking within the same bookingContext and user session.'
				));
			}

			// Enforce strict consistency with server-stored quote values (reject tampering).
			if (isset($input['calendarKey']) && intval($input['calendarKey']) > 0 && intval($input['calendarKey']) !== $quoteCalendarKey) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'CALENDAR_MISMATCH',
					'calendarKey does not match the prepared quote.',
					400,
					'calendarKey',
					'Prepare a new quote for the target calendarKey.'
				));
			}
			if ($requestedPayMethod !== '' && $requestedPayMethod !== $quotePaymentMethod) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'PAYMENT_METHOD_MISMATCH',
					sprintf('paymentMethod "%s" does not match the prepared quote ("%s").', $requestedPayMethod, $quotePaymentMethod),
					400,
					'paymentMethod',
					'Pass the same paymentMethod as prepare-booking, or prepare a new quote.'
				));
			}
			if (
				(array_key_exists('amountMinor', $input) && $input['amountMinor'] !== null && $input['amountMinor'] !== '' && intval($input['amountMinor']) !== $quoteTotalMinor)
				|| ($approvalProof['present'] && $approvalProof['amountMinor'] !== null && intval($approvalProof['amountMinor']) !== $quoteTotalMinor)
			) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'AMOUNT_MISMATCH',
					'Submitted amount does not match the authoritative quote totalMinor.',
					402,
					'amountMinor',
					'Confirm payment for the exact quoted totalMinor returned by prepare-booking.'
				));
			}
			if (
				(isset($input['currency']) && is_string($input['currency']) && trim($input['currency']) !== '' && strtoupper(trim($input['currency'])) !== $quoteCurrencyUpper)
				|| ($approvalProof['present'] && $approvalProof['currency'] !== null && $approvalProof['currency'] !== $quoteCurrencyUpper)
			) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'CURRENCY_MISMATCH',
					'Submitted currency does not match the prepared quote currency.',
					402,
					'currency',
					'Confirm payment in the exact currency returned by prepare-booking.'
				));
			}

			$siteCurrencyUpper = $this->getSiteCurrencyUpper();
			$siteCurrencyLower = strtolower($siteCurrencyUpper);
			if ($siteCurrencyUpper !== $quoteCurrencyUpper) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'CURRENCY_MISMATCH',
					'Site currency changed since the quote was prepared.',
					409,
					'currency',
					'Call prepare-booking again to generate a fresh quote in the active currency.'
				));
			}

			// Re-verify global feature toggles and live calendar availability/mode before any payment or booking write.
			$latestSettings = $this->getSettings();
			$isAdminContext = ($bookingContext === 'admin');
			if ($latestSettings['ai_agent_enabled'] !== 1 || (!$isAdminContext && $latestSettings['ai_agent_public_booking'] !== 1) || ($isAdminContext && $latestSettings['ai_agent_admin_booking_write'] !== 1)) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'FEATURE_DISABLED',
					'AI Agent booking creation is currently disabled.',
					403,
					'bookingContext',
					'Verify AI Agent permissions in Booking Package General Settings before retrying.'
				));
			}

			$account = $schedule->getCalendarAccount($quoteCalendarKey);
			if ($account === false || !is_array($account)) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'CALENDAR_NOT_FOUND',
					'The calendar for this quote no longer exists.',
					404,
					'calendarKey',
					'Call list-calendars to retrieve active calendarKey values.'
				));
			}

			$liveStatus = isset($account['status']) ? (string) $account['status'] : 'closed';
			$liveAiAgentMode = $this->normalizeAiAgentMode(isset($account['aiAgentMode']) ? $account['aiAgentMode'] : 'disabled');
			if (!$isAdminContext && ($liveStatus !== 'open' || $liveAiAgentMode !== 'booking_enabled')) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'CALENDAR_UNAVAILABLE',
					'This calendar is no longer open or enabled for AI agent booking creation.',
					403,
					'calendarKey',
					'Choose a calendar whose status is open and aiAgentMode is booking_enabled.'
				));
			}

			$isExtensionsValid = (isset($account['isExtensionsValid']) && intval($account['isExtensionsValid']) === 1);
			$nextActionType = isset($quoteRecord['nextAction']['type']) ? (string) $quoteRecord['nextAction']['type'] : '';

			if (!$isExtensionsValid && ($nextActionType === 'human_payment_required' || $quotePaymentMethod !== 'locally' || $paymentTokenTypeInput !== '' || $paymentTokenInput !== '')) {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'FEATURE_DISABLED',
					'Online payment processing requires an active Booking Package paid plan.',
					403,
					'paymentMethod',
					'Use Local Payment ("locally") or activate a Booking Package paid plan.'
				));
			}

			$postPayload = $quoteRecord['postPayload'];
			$resolvedPayment = null;
			$paymentTracker = array(
				'providerAttempted' => false,
				'createdIntentId'   => '',
				'compensation'      => null,
			);
			$bookingPageUrl = isset($quoteRecord['paymentSession']['browserCheckout']['bookingPageUrl'])
				? (string) $quoteRecord['paymentSession']['browserCheckout']['bookingPageUrl']
				: (isset($postPayload['permalink']) ? (string) $postPayload['permalink'] : home_url('/'));

			if ($nextActionType === 'human_payment_required') {
				$resolvedPayment = $this->resolveAndVerifyPaymentToken(
					$paymentTokenTypeInput,
					$paymentTokenInput,
					$quoteRecord,
					$latestSettings,
					$isExtensionsValid,
					$siteCurrencyLower,
					$schedule,
					$idempotencyKey,
					$bookingPageUrl,
					$paymentTracker
				);
				if (is_wp_error($resolvedPayment)) {
					$providerAttempted = !empty($paymentTracker['providerAttempted']);
					$compInfo = is_array($paymentTracker['compensation']) ? $paymentTracker['compensation'] : null;
					$compStatus = (is_array($compInfo) && !empty($compInfo['compensationStatus'])) ? (string) $compInfo['compensationStatus'] : null;
					$createdErrPi = !empty($paymentTracker['createdIntentId']) ? (string) $paymentTracker['createdIntentId'] : null;

					if (!$providerAttempted) {
						delete_transient($idemTransientKey);
						delete_transient($quoteStateKey);
						return $finalizeAudit($resolvedPayment);
					}

					$errData = $resolvedPayment->get_error_data();
					$origStatus = (is_array($errData) && isset($errData['status'])) ? intval($errData['status']) : 402;
					$origHint = (is_array($errData) && isset($errData['recoveryHint'])) ? (string) $errData['recoveryHint'] : 'Prepare a new quote and payment token.';
					$isReconcile = ($compStatus === 'reconciliation_required');

					$finalErrObj = $isReconcile
						? $this->makeError(
							'PAYMENT_RECONCILIATION_REQUIRED',
							'Payment verification failed after provider authorization and automatic compensation could not be completed. Manual reconciliation is required.',
							500,
							'paymentToken',
							'Do not retry immediately with the same payment; inspect the PaymentIntent in Stripe and reconcile manually.'
						)
						: $resolvedPayment;
					$storedState = $isReconcile ? 'reconciliation_required' : 'failed';
					$storedCode = $finalErrObj->get_error_code();
					$storedMsg = $finalErrObj->get_error_message();
					$storedHttp = $isReconcile ? 500 : $origStatus;

					set_transient(
						$idemTransientKey,
						array(
							'state'              => $storedState,
							'requestHash'        => $requestHash,
							'failedAt'           => time(),
							'retryable'          => false,
							'errorCode'          => $storedCode,
							'compensationStatus' => $compStatus,
							'paymentIntentId'    => $createdErrPi,
							'refundId'           => (is_array($compInfo) && isset($compInfo['refundId'])) ? $compInfo['refundId'] : null,
							'paymentMethod'      => $quotePaymentMethod,
							'paymentTokenType'   => ($paymentTokenTypeInput !== '') ? $paymentTokenTypeInput : null,
							'errorResponse'      => array(
								'code'         => $storedCode,
								'message'      => $storedMsg,
								'status'       => $storedHttp,
								'recoveryHint' => $isReconcile ? 'Inspect PaymentIntent in Stripe and reconcile manually.' : $origHint,
							),
						),
						self::IDEMPOTENCY_COMPLETED_TTL
					);
					if ($isReconcile) {
						set_transient(
							$quoteStateKey,
							array(
								'state'              => 'reconciliation_required',
								'idempotencyKeyHash' => $idemKeyHash,
								'paymentIntentId'    => $createdErrPi,
								'updatedAt'          => time(),
							),
							self::IDEMPOTENCY_COMPLETED_TTL
						);
						delete_transient('bp_ai_quote_' . $quoteToken);
					} else {
						delete_transient($quoteStateKey);
					}
					return $finalizeAudit($finalErrObj, array(
						'result_status' => $isReconcile ? 'reconcile_required' : 'error',
						'summary'       => array(
							'retryable'          => false,
							'compensationStatus' => $compStatus,
							'paymentIntentId'    => $createdErrPi,
							'refundId'           => (is_array($compInfo) && isset($compInfo['refundId'])) ? $compInfo['refundId'] : null,
						),
					));
				}

				$postPayload['payType'] = $resolvedPayment['payType'];
				$postPayload['payToken'] = $resolvedPayment['payToken'];
				if (intval($resolvedPayment['stripeKonbini']) === 1) {
					$postPayload['stripe_konbini'] = 1;
				}
				if (intval($resolvedPayment['stripePayPay']) === 1) {
					$postPayload['stripe_paypay'] = 1;
				}
			} else if ($paymentTokenTypeInput !== '' || $paymentTokenInput !== '') {
				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError(
					'PAYMENT_NOT_REQUIRED',
					'This booking does not require an online payment token.',
					400,
					'paymentToken',
					'Omit paymentTokenType and paymentToken when finalizing a local or free booking.'
				));
			}

			$isAdmin = $isAdminContext;
			$tzName = isset($quoteRecord['timezone']) ? (string) $quoteRecord['timezone'] : 'UTC';
			$previousTimezone = date_default_timezone_get();
			$savedPost = $_POST;
			$bookingResult = null;
			$paymentOutcome = null;

			try {
				date_default_timezone_set($tzName);
				$_POST = $postPayload;
				$schedule->setAiAgentVerifiedQuote($quoteToken, $this);
				$bookingResult = $schedule->sendBooking($isAdmin);
				$paymentOutcome = $schedule->getAiAgentLastPaymentOutcome();
			} finally {
				$_POST = $savedPost;
				if (is_string($previousTimezone) && $previousTimezone !== '') {
					date_default_timezone_set($previousTimezone);
				}
			}

			if (!is_array($bookingResult) || !isset($bookingResult['status']) || $bookingResult['status'] !== 'success' || empty($bookingResult['lastID'])) {
				$compStatus = null;
				$compRefundId = null;
				$resolvedPi = null;
				$isAgentPi = (is_array($resolvedPayment) && !empty($resolvedPayment['resolvedFromAgentToken']) && !empty($resolvedPayment['payToken']));

				// Compensate single-use agent token PaymentIntent created in this request when booking persistence fails.
				if ($isAgentPi) {
					$resolvedPi = (string) $resolvedPayment['payToken'];
					$piTransientKey = $this->prefix . 'pi_' . md5($resolvedPi);
					if ($schedule->isPayTokenUsed($resolvedPi) === false) {
						$secretKey = (string) get_option($this->prefix . 'stripe_secret_key', '');
						$creditCard = new booking_package_CreditCard($this->pluginName, $this->prefix);
						$compRes = $creditCard->compensateAgentPaymentIntent($secretKey, $resolvedPi, 'bp_ai_comp_' . $idemKeyHash);
						$compStatus = isset($compRes['compensationStatus']) ? (string) $compRes['compensationStatus'] : 'reconciliation_required';
						$compRefundId = isset($compRes['refundId']) ? $compRes['refundId'] : null;

						if ($compStatus === 'canceled' || $compStatus === 'refunded') {
							delete_transient($piTransientKey);
						} else {
							// Preserve marker on compensation failure so stranded payments remain traceable.
							set_transient(
								$piTransientKey,
								array(
									'status'          => 'reconciliation_required',
									'paymentIntentId' => $resolvedPi,
									'updatedAt'       => time(),
								),
								30 * DAY_IN_SECONDS
							);
						}
					} else {
						$compStatus = 'already_bound_to_booking';
					}
				}

				$errMsg = (is_array($bookingResult) && !empty($bookingResult['message']))
					? strip_tags((string) $bookingResult['message'])
					: 'Failed to finalize booking.';
				$errCode = 'BOOKING_FAILED';
				$httpCode = 400;
				$isPaymentFailure = (
					(is_array($bookingResult) && isset($bookingResult['action']) && $bookingResult['action'] === 'pay')
					|| (is_array($paymentOutcome) && isset($paymentOutcome['status']) && $paymentOutcome['status'] === 'failed')
				);
				if (stripos($errMsg, 'mismatch') !== false) {
					$errCode = 'AMOUNT_OR_CURRENCY_MISMATCH';
					$httpCode = 402;
				} else if ($isPaymentFailure || stripos($errMsg, 'online payment') !== false || stripos($errMsg, 'payment') !== false || stripos($errMsg, 'invalid token') !== false) {
					$errCode = 'PAYMENT_NOT_CONFIRMED';
					$httpCode = 402;
				} else if (stripos($errMsg, 'vacancy') !== false || stripos($errMsg, 'remaining') !== false || stripos($errMsg, 'maximum') !== false) {
					$errCode = 'CAPACITY_EXCEEDED';
					$httpCode = 409;
				} else if (stripos($errMsg, 'closed') !== false || stripos($errMsg, 'not found') !== false) {
					$errCode = 'SLOT_UNAVAILABLE';
					$httpCode = 409;
				}

				$hasPaymentSideEffect = ($isAgentPi || !empty($paymentTracker['providerAttempted']) || $isPaymentFailure || ($paymentOutcome !== null && $nextActionType === 'human_payment_required'));
				$isReconcile = ($compStatus === 'reconciliation_required');

				if ($isReconcile) {
					$reconcileHint = 'Automatic payment cancellation/refund failed after booking persistence failed. Reconcile PaymentIntent manually before creating another booking.';
					$reconcileMsg = sprintf('Booking failed (%s) and automatic payment compensation requires manual reconciliation.', $errMsg);
					set_transient(
						$idemTransientKey,
						array(
							'state'              => 'reconciliation_required',
							'requestHash'        => $requestHash,
							'failedAt'           => time(),
							'retryable'          => false,
							'errorCode'          => 'PAYMENT_RECONCILIATION_REQUIRED',
							'originalErrorCode'  => $errCode,
							'compensationStatus' => 'reconciliation_required',
							'paymentIntentId'    => $resolvedPi,
							'refundId'           => null,
							'paymentMethod'      => $quotePaymentMethod,
							'paymentTokenType'   => ($paymentTokenTypeInput !== '') ? $paymentTokenTypeInput : null,
							'errorResponse'      => array(
								'code'         => 'PAYMENT_RECONCILIATION_REQUIRED',
								'message'      => $reconcileMsg,
								'status'       => 500,
								'recoveryHint' => $reconcileHint,
							),
						),
						self::IDEMPOTENCY_COMPLETED_TTL
					);
					set_transient(
						$quoteStateKey,
						array(
							'state'              => 'reconciliation_required',
							'idempotencyKeyHash' => $idemKeyHash,
							'paymentIntentId'    => $resolvedPi,
							'updatedAt'          => time(),
						),
						self::IDEMPOTENCY_COMPLETED_TTL
					);
					delete_transient('bp_ai_quote_' . $quoteToken);

					return $finalizeAudit(
						$this->makeError('PAYMENT_RECONCILIATION_REQUIRED', $reconcileMsg, 500, null, $reconcileHint),
						array(
							'result_status' => 'reconcile_required',
							'summary'       => array(
								'retryable'          => false,
								'compensationStatus' => 'reconciliation_required',
								'paymentIntentId'    => $resolvedPi,
								'originalErrorCode'  => $errCode,
							),
						)
					);
				}

				$recoveryHint = 'Call get-availability and prepare-booking again to re-verify slot availability and payment.';
				if ($hasPaymentSideEffect) {
					if (!$isAgentPi) {
						$compStatus = 'not_applicable_browser_token';
					}
					set_transient(
						$idemTransientKey,
						array(
							'state'              => 'failed',
							'requestHash'        => $requestHash,
							'failedAt'           => time(),
							'retryable'          => false,
							'errorCode'          => $errCode,
							'compensationStatus' => $compStatus,
							'paymentIntentId'    => $resolvedPi,
							'refundId'           => $compRefundId,
							'paymentMethod'      => $quotePaymentMethod,
							'paymentTokenType'   => ($paymentTokenTypeInput !== '') ? $paymentTokenTypeInput : null,
							'errorResponse'      => array(
								'code'         => $errCode,
								'message'      => $errMsg,
								'status'       => $httpCode,
								'recoveryHint' => $recoveryHint,
							),
						),
						self::IDEMPOTENCY_COMPLETED_TTL
					);
					// No unresolved charge remains, so clear in_progress quote lock (caller still needs a new idempotencyKey).
					delete_transient($quoteStateKey);
					return $finalizeAudit(
						$this->makeError($errCode, $errMsg, $httpCode, null, $recoveryHint),
						array(
							'result_status' => 'error',
							'summary'       => array(
								'retryable'          => false,
								'compensationStatus' => $compStatus,
								'paymentIntentId'    => $resolvedPi,
								'refundId'           => $compRefundId,
							),
						)
					);
				}

				delete_transient($idemTransientKey);
				delete_transient($quoteStateKey);
				return $finalizeAudit($this->makeError($errCode, $errMsg, $httpCode, null, $recoveryHint));
			}

			// Consume quoteToken atomically so it cannot be reused with a different idempotencyKey.
			set_transient(
				$quoteStateKey,
				array(
					'state'              => 'consumed',
					'bookingKey'         => intval($bookingResult['lastID']),
					'idempotencyKeyHash' => $idemKeyHash,
					'consumedAt'         => time(),
				),
				self::IDEMPOTENCY_COMPLETED_TTL
			);
			delete_transient('bp_ai_quote_' . $quoteToken);
			if (is_array($resolvedPayment) && !empty($resolvedPayment['payToken'])) {
				delete_transient($this->prefix . 'pi_' . md5((string) $resolvedPayment['payToken']));
			}

			$bookingKey = intval($bookingResult['lastID']);
			$customersTable = $wpdb->prefix . 'booking_package_booked_customers';
			$customerRow = $wpdb->get_row(
				$wpdb->prepare("SELECT `status`, `permalink`, `cancellationToken` FROM `" . $customersTable . "` WHERE `key` = %d;", array($bookingKey)),
				ARRAY_A
			);
			$bookingStatus = (is_array($customerRow) && !empty($customerRow['status']))
				? (string) $customerRow['status']
				: ((!empty($bookingResult['automaticApprove'])) ? 'approved' : 'pending');

			$cancellationUrl = null;
			if (!$isAdmin && is_array($customerRow) && !empty($customerRow['permalink']) && !empty($customerRow['cancellationToken'])) {
				if (is_array($account) && intval($account['cancellationOfBooking']) === 1) {
					$cancellationUrl = $schedule->getCancellationUri(
						(string) $customerRow['permalink'],
						$bookingKey,
						(string) $customerRow['cancellationToken']
					);
				}
			}

			if ($quoteTotalMinor === 0) {
				$paymentStatus = 'not_required';
			} else if ($quotePaymentMethod === 'locally') {
				$paymentStatus = 'pending_local';
			} else {
				$outcomeStatus = (is_array($paymentOutcome) && isset($paymentOutcome['status']))
					? strtolower((string) $paymentOutcome['status'])
					: (is_array($resolvedPayment) ? (string) $resolvedPayment['providerStatus'] : '');
				$captureMethodUsed = (is_array($paymentOutcome) && isset($paymentOutcome['captureMethod']))
					? (string) $paymentOutcome['captureMethod']
					: (is_array($resolvedPayment) ? (string) $resolvedPayment['captureMethod'] : 'automatic');

				if ($quotePaymentMethod === 'stripe_konbini' && in_array($outcomeStatus, array('requires_action', 'requires_payment_method'), true)) {
					$paymentStatus = 'pending';
				} else if ($quotePaymentMethod === 'paypal' && $outcomeStatus === 'pending') {
					$paymentStatus = 'pending';
				} else if ($quotePaymentMethod === 'stripe' && $captureMethodUsed === 'manual' && $outcomeStatus === 'requires_capture') {
					$paymentStatus = 'authorized';
				} else {
					$paymentStatus = 'paid';
				}
			}

			$resolvedTokenType = is_array($resolvedPayment) ? (string) $resolvedPayment['tokenType'] : null;

			$finalResponse = array(
				'schemaVersion'    => '1.0',
				'status'           => 'booked',
				'bookingKey'       => $bookingKey,
				'bookingStatus'    => $bookingStatus,
				'calendarKey'      => $quoteCalendarKey,
				'startIso'         => (string) $quoteRecord['startIso'],
				'totalMinor'       => $quoteTotalMinor,
				'currency'         => $quoteCurrencyUpper,
				'totalFormatted'   => (string) $quoteRecord['pricing']['totalFormatted'],
				'paymentMethod'    => $quotePaymentMethod,
				'paymentTokenType' => $resolvedTokenType,
				'paymentStatus'    => $paymentStatus,
				'cancellationUrl'  => $cancellationUrl,
			);

			set_transient(
				$idemTransientKey,
				array(
					'state'              => 'completed',
					'requestHash'        => $requestHash,
					'response'           => $finalResponse,
					'paymentMethod'      => $auditMeta['payment_method'],
					'paymentTokenType'   => $resolvedTokenType,
					'approvalProtocol'   => $auditMeta['approval_protocol'],
					'approvalMandateId'  => $auditMeta['approval_mandate_id'],
					'approvalVerifiedAt' => $auditMeta['approval_verified_at'],
					'completedAt'        => time(),
				),
				self::IDEMPOTENCY_COMPLETED_TTL
			);

			return $finalizeAudit($finalResponse, array(
				'booking_key'        => $bookingKey,
				'payment_token_type' => $resolvedTokenType,
				'summary'            => array(
					'bookingStatus'    => $bookingStatus,
					'paymentStatus'    => $paymentStatus,
					'paymentTokenType' => $resolvedTokenType,
					'approvalProtocol' => $auditMeta['approval_protocol'],
					'type'             => isset($quoteRecord['type']) ? (string) $quoteRecord['type'] : 'day',
					'applicantCount'   => isset($quoteRecord['applicantCount']) ? intval($quoteRecord['applicantCount']) : 1,
				),
			));
			} finally {
				$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s);', array($quoteLockName)));
			}
		} finally {
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s);', array($idemLockName)));
		}
	}

	/**
	 * Validate printable ASCII idempotencyKey format (16-128 chars).
	 *
	 * @param string $idempotencyKey Raw idempotency key.
	 * @return true|WP_Error
	 */
	private function validateIdempotencyKeyFormat($idempotencyKey) {
		$len = strlen($idempotencyKey);
		if ($len < 16 || $len > 128 || preg_match('/^[\x21-\x7E]{16,128}$/', $idempotencyKey) !== 1) {
			return $this->makeError(
				'INVALID_IDEMPOTENCY_KEY',
				'idempotencyKey must be a printable ASCII string between 16 and 128 characters.',
				400,
				'idempotencyKey',
				'Generate a unique 16-128 character idempotencyKey (e.g., UUID v4) per write operation.'
			);
		}
		return true;
	}

	/**
	 * Execute a callback while temporarily applying $_POST overrides and default timezone, restoring both afterwards.
	 *
	 * @param array<string, mixed> $postOverrides Values to inject into $_POST.
	 * @param string|null          $timezoneName  Optional timezone identifier.
	 * @param callable             $callback      Callback to execute.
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
			if (is_string($timezoneName) && $timezoneName !== '') {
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
	 * Issue a short-lived single-use confirmationToken for a destructive Phase 3 operation.
	 *
	 * @param string               $action      Operation identifier.
	 * @param int                  $calendarKey Calendar account key (0 when N/A).
	 * @param string               $targetHash  SHA-256 hash of canonical target parameters.
	 * @param array<string, mixed> $extraData   Optional extra metadata persisted with the token.
	 * @return array<string, string>
	 */
	private function issueConfirmationToken($action, $calendarKey, $targetHash, $extraData = array()) {
		$token = bin2hex(random_bytes(24));
		$expiresAt = time() + self::CONFIRMATION_TTL_SECONDS;
		$record = array_merge(
			is_array($extraData) ? $extraData : array(),
			array(
				'action'      => (string) $action,
				'actorUserId' => get_current_user_id(),
				'calendarKey' => intval($calendarKey),
				'targetHash'  => (string) $targetHash,
				'createdAt'   => time(),
			)
		);
		set_transient(
			'bp_ai_confirm_' . sha1($token),
			$record,
			self::CONFIRMATION_TTL_SECONDS
		);
		return array(
			'token'        => $token,
			'expiresAtIso' => gmdate('c', $expiresAt),
		);
	}

	/**
	 * Validate a confirmationToken against actor, action, calendarKey, and optional paramsHash without consuming it.
	 *
	 * @param string      $token               Raw confirmation token.
	 * @param string      $expectedAction      Expected action identifier.
	 * @param int         $expectedCalendarKey Expected calendar key.
	 * @param string|null $expectedParamsHash  Optional SHA-256 hash of caller request parameters.
	 * @return array<string, mixed>|WP_Error
	 */
	private function inspectConfirmationToken($token, $expectedAction, $expectedCalendarKey, $expectedParamsHash = null) {
		if (!is_string($token) || preg_match('/^[a-f0-9]{48}$/', $token) !== 1) {
			return new WP_Error(
				'CONFIRMATION_TOKEN_INVALID',
				'confirmationToken is missing or malformed.',
				array(
					'status'               => 400,
					'field'                => 'confirmationToken',
					'recoveryHint'         => 'Run with dryRun=true first to obtain a valid confirmationToken.',
					'skipIdempotencyStore' => true,
				)
			);
		}

		$transientKey = 'bp_ai_confirm_' . sha1($token);
		$record = get_transient($transientKey);
		if (!is_array($record)) {
			return new WP_Error(
				'CONFIRMATION_TOKEN_INVALID',
				'confirmationToken is expired, already used, or invalid.',
				array(
					'status'               => 400,
					'field'                => 'confirmationToken',
					'recoveryHint'         => 'Run with dryRun=true to generate a fresh confirmationToken.',
					'skipIdempotencyStore' => true,
				)
			);
		}

		$actorMatch = (isset($record['actorUserId']) && intval($record['actorUserId']) === get_current_user_id());
		$actionMatch = (isset($record['action']) && $record['action'] === $expectedAction);
		$calendarMatch = (isset($record['calendarKey']) && intval($record['calendarKey']) === intval($expectedCalendarKey));
		$paramsMatch = true;
		if ($expectedParamsHash !== null) {
			$paramsMatch = (isset($record['paramsHash']) && is_string($record['paramsHash']) && hash_equals($expectedParamsHash, $record['paramsHash']));
		}

		if (!$actorMatch || !$actionMatch || !$calendarMatch || !$paramsMatch) {
			return new WP_Error(
				'CONFIRMATION_TOKEN_MISMATCH',
				'confirmationToken does not match the current user or target parameters.',
				array(
					'status'               => 403,
					'field'                => 'confirmationToken',
					'recoveryHint'         => 'Run with dryRun=true using the exact same parameters and user account.',
					'skipIdempotencyStore' => true,
				)
			);
		}

		$record['transientKey'] = $transientKey;
		return $record;
	}

	/**
	 * Normalize localized or numeric Schedule error payloads into fixed English messages for AI callers.
	 *
	 * @param mixed  $result          Schedule method return value.
	 * @param string $fallbackMessage Fixed English fallback message.
	 * @return string
	 */
	private function normalizeScheduleErrorMessage($result, $fallbackMessage) {
		if (!is_array($result)) {
			return $fallbackMessage;
		}
		if (isset($result['error'])) {
			$errCode = (string) $result['error'];
			if ($errCode === '9503') {
				return 'The remaining capacity in the target schedule slots is insufficient or out of range.';
			}
			if ($errCode === '9504') {
				return 'Failed to update remaining schedule capacity.';
			}
		}
		$locale = function_exists('get_locale') ? (string) get_locale() : 'en_US';
		$isEnglishLocale = ($locale === '' || strpos($locale, 'en') === 0);
		if ($isEnglishLocale && !empty($result['message'])) {
			$clean = trim(html_entity_decode(strip_tags((string) $result['message']), ENT_QUOTES, 'UTF-8'));
			if ($clean !== '' && preg_match('/^[\x20-\x7E]+$/', $clean) === 1) {
				return $clean;
			}
		}
		return $fallbackMessage;
	}

	/**
	 * Validate and consume a single-use confirmationToken for a destructive Phase 3 operation.
	 *
	 * Returns WP_Error with skipIdempotencyStore=true on failure so callers can correct the token without burning idempotencyKey.
	 *
	 * @param string $token               Raw confirmation token.
	 * @param string $expectedAction      Expected action identifier.
	 * @param int    $expectedCalendarKey Expected calendar key.
	 * @param string $expectedTargetHash  Expected SHA-256 hash of canonical target parameters.
	 * @return true|WP_Error
	 */
	private function verifyAndConsumeConfirmationToken($token, $expectedAction, $expectedCalendarKey, $expectedTargetHash) {
		if (!is_string($token) || preg_match('/^[a-f0-9]{48}$/', $token) !== 1) {
			return new WP_Error(
				'CONFIRMATION_TOKEN_INVALID',
				'confirmationToken is missing or malformed.',
				array(
					'status'               => 400,
					'field'                => 'confirmationToken',
					'recoveryHint'         => 'Run with dryRun=true first to obtain a valid confirmationToken.',
					'skipIdempotencyStore' => true,
				)
			);
		}

		$transientKey = 'bp_ai_confirm_' . sha1($token);
		$record = get_transient($transientKey);
		if (!is_array($record)) {
			return new WP_Error(
				'CONFIRMATION_TOKEN_INVALID',
				'confirmationToken is expired, already used, or invalid.',
				array(
					'status'               => 400,
					'field'                => 'confirmationToken',
					'recoveryHint'         => 'Run with dryRun=true to generate a fresh confirmationToken.',
					'skipIdempotencyStore' => true,
				)
			);
		}

		$actorMatch = (isset($record['actorUserId']) && intval($record['actorUserId']) === get_current_user_id());
		$actionMatch = (isset($record['action']) && $record['action'] === $expectedAction);
		$calendarMatch = (isset($record['calendarKey']) && intval($record['calendarKey']) === intval($expectedCalendarKey));
		$targetMatch = (isset($record['targetHash']) && is_string($record['targetHash']) && hash_equals($expectedTargetHash, $record['targetHash']));

		if (!$actorMatch || !$actionMatch || !$calendarMatch || !$targetMatch) {
			return new WP_Error(
				'CONFIRMATION_TOKEN_MISMATCH',
				'confirmationToken does not match the current user or target parameters.',
				array(
					'status'               => 403,
					'field'                => 'confirmationToken',
					'recoveryHint'         => 'Run with dryRun=true using the exact same parameters and user account.',
					'skipIdempotencyStore' => true,
				)
			);
		}

		delete_transient($transientKey);
		return true;
	}

	/**
	 * Fast-path check for an existing Phase 3 idempotency record prior to target-state validation.
	 *
	 * Ensures replays of completed destructive writes return the cached 200 response even after
	 * the target booking is canceled or target schedule slots are deleted.
	 *
	 * @param string               $abilityName      Ability identifier.
	 * @param string               $channel          Invocation channel.
	 * @param string               $bookingContext   Audit context.
	 * @param float                $startTime        microtime(true) start timestamp.
	 * @param string               $idempotencyKey   Caller idempotencyKey.
	 * @param array<string, mixed> $canonicalPayload Canonical payload for conflict check.
	 * @param array<string, mixed> $auditMeta        Base audit metadata.
	 * @return array<string, mixed>|WP_Error|null
	 */
	private function checkPhase3IdempotentReplayFastPath($abilityName, $channel, $bookingContext, $startTime, $idempotencyKey, $canonicalPayload, $auditMeta) {
		$keyValid = $this->validateIdempotencyKeyFormat($idempotencyKey);
		if (is_wp_error($keyValid)) {
			return null;
		}
		$requestHash = hash('sha256', (string) wp_json_encode($canonicalPayload));
		$scopedHash = hash('sha256', $abilityName . '|u' . get_current_user_id() . '|' . $idempotencyKey);
		$existing = get_transient('bp_ai_p3_idem_' . $scopedHash);
		if (!is_array($existing) || !isset($existing['state'])) {
			return null;
		}
		$finishAudit = function ($result, $extraMeta = array()) use ($channel, $abilityName, $bookingContext, $startTime, $auditMeta, $idempotencyKey, $requestHash) {
			$meta = array_merge($auditMeta, array(
				'idempotency_key' => $idempotencyKey,
				'request_hash'    => $requestHash,
			), $extraMeta);
			$this->logOutcome($channel, $abilityName, $bookingContext, $startTime, $result, $meta);
			return $result;
		};
		$state = (string) $existing['state'];
		if ($state === 'completed') {
			if (isset($existing['requestHash']) && hash_equals((string) $existing['requestHash'], $requestHash)) {
				$cached = (isset($existing['response']) && is_array($existing['response'])) ? $existing['response'] : array();
				return $finishAudit($cached, array(
					'result_status' => 'replayed',
					'calendar_key'  => isset($cached['calendarKey']) ? intval($cached['calendarKey']) : 0,
					'booking_key'   => isset($cached['bookingKey']) ? intval($cached['bookingKey']) : 0,
					'summary'       => array('replayed' => true),
				));
			}
			return $finishAudit($this->makeError(
				'IDEMPOTENCY_CONFLICT',
				'This idempotencyKey was already used with a different request payload.',
				409,
				'idempotencyKey',
				'Use a new idempotencyKey for a different request.'
			), array('result_status' => 'conflict'));
		}
		if ($state === 'in_progress') {
			return $finishAudit($this->makeError(
				'REQUEST_IN_PROGRESS',
				'A request with this idempotencyKey is currently in progress.',
				409,
				'idempotencyKey',
				'Wait briefly and retry with the same idempotencyKey.'
			), array('result_status' => 'in_progress'));
		}
		if ($state === 'failed') {
			if (isset($existing['requestHash']) && !hash_equals((string) $existing['requestHash'], $requestHash)) {
				return $finishAudit($this->makeError(
					'IDEMPOTENCY_CONFLICT',
					'This idempotencyKey was already used with a different request payload.',
					409,
					'idempotencyKey',
					'Use a new idempotencyKey for a different request.'
				), array('result_status' => 'conflict'));
			}
			$errResp = (isset($existing['errorResponse']) && is_array($existing['errorResponse'])) ? $existing['errorResponse'] : array();
			$err = $this->makeError(
				isset($errResp['code']) ? (string) $errResp['code'] : 'OPERATION_FAILED',
				isset($errResp['message']) ? (string) $errResp['message'] : 'Previous attempt with this idempotencyKey failed.',
				isset($errResp['status']) ? intval($errResp['status']) : 400,
				isset($errResp['field']) ? $errResp['field'] : null,
				isset($errResp['recoveryHint']) ? (string) $errResp['recoveryHint'] : 'Use a new idempotencyKey to retry.'
			);
			return $finishAudit($err, array('summary' => array('replayedFailure' => true)));
		}
		return null;
	}

	/**
	 * Execute a Phase 3 write operation with 3-state idempotency control, MySQL GET_LOCK, and audit logging.
	 *
	 * @param string               $abilityName      Ability identifier.
	 * @param string               $channel          Invocation channel ('abilities' or 'rest').
	 * @param string               $bookingContext   Audit context ('member' or 'admin').
	 * @param float                $startTime        microtime(true) start timestamp.
	 * @param string               $idempotencyKey   Caller idempotencyKey.
	 * @param array<string, mixed> $canonicalPayload Canonical payload for conflict detection.
	 * @param array<string, mixed> $auditMeta        Base audit metadata.
	 * @param callable             $executor         Callback returning array|WP_Error.
	 * @return array<string, mixed>|WP_Error
	 */
	private function executePhase3IdempotentWrite($abilityName, $channel, $bookingContext, $startTime, $idempotencyKey, $canonicalPayload, $auditMeta, $executor) {
		$requestHash = hash('sha256', (string) wp_json_encode($canonicalPayload));
		$baseMeta = array_merge($auditMeta, array(
			'idempotency_key' => $idempotencyKey,
			'request_hash'    => $requestHash,
		));

		$finishAudit = function ($result, $extraMeta = array()) use ($channel, $abilityName, $bookingContext, $startTime, $baseMeta) {
			$meta = array_merge($baseMeta, $extraMeta);
			$this->logOutcome($channel, $abilityName, $bookingContext, $startTime, $result, $meta);
			return $result;
		};

		$keyValid = $this->validateIdempotencyKeyFormat($idempotencyKey);
		if (is_wp_error($keyValid)) {
			return $finishAudit($keyValid);
		}

		$scopedHash = hash('sha256', $abilityName . '|u' . get_current_user_id() . '|' . $idempotencyKey);
		$idemTransientKey = 'bp_ai_p3_idem_' . $scopedHash;
		$idemLockName = 'bp_ai_p3_' . substr($scopedHash, 0, 40);

		$checkExisting = function ($existing) use ($requestHash, $finishAudit) {
			if (!is_array($existing) || !isset($existing['state'])) {
				return null;
			}
			$state = (string) $existing['state'];
			if ($state === 'completed') {
				if (isset($existing['requestHash']) && hash_equals((string) $existing['requestHash'], $requestHash)) {
					$cached = (isset($existing['response']) && is_array($existing['response'])) ? $existing['response'] : array();
					return $finishAudit($cached, array(
						'result_status' => 'replayed',
						'calendar_key'  => isset($cached['calendarKey']) ? intval($cached['calendarKey']) : 0,
						'booking_key'   => isset($cached['bookingKey']) ? intval($cached['bookingKey']) : 0,
						'summary'       => array('replayed' => true),
					));
				}
				return $finishAudit($this->makeError(
					'IDEMPOTENCY_CONFLICT',
					'This idempotencyKey was already used with a different request payload.',
					409,
					'idempotencyKey',
					'Use a new idempotencyKey for a different request.'
				), array('result_status' => 'conflict'));
			}
			if ($state === 'in_progress') {
				return $finishAudit($this->makeError(
					'REQUEST_IN_PROGRESS',
					'A request with this idempotencyKey is currently in progress.',
					409,
					'idempotencyKey',
					'Wait briefly and retry with the same idempotencyKey.'
				), array('result_status' => 'in_progress'));
			}
			if ($state === 'failed') {
				if (isset($existing['requestHash']) && !hash_equals((string) $existing['requestHash'], $requestHash)) {
					return $finishAudit($this->makeError(
						'IDEMPOTENCY_CONFLICT',
						'This idempotencyKey was already used with a different request payload.',
						409,
						'idempotencyKey',
						'Use a new idempotencyKey for a different request.'
					), array('result_status' => 'conflict'));
				}
				$errResp = (isset($existing['errorResponse']) && is_array($existing['errorResponse'])) ? $existing['errorResponse'] : array();
				$err = $this->makeError(
					isset($errResp['code']) ? (string) $errResp['code'] : 'OPERATION_FAILED',
					isset($errResp['message']) ? (string) $errResp['message'] : 'Previous attempt with this idempotencyKey failed.',
					isset($errResp['status']) ? intval($errResp['status']) : 400,
					isset($errResp['field']) ? $errResp['field'] : null,
					isset($errResp['recoveryHint']) ? (string) $errResp['recoveryHint'] : 'Use a new idempotencyKey to retry.'
				);
				return $finishAudit($err, array('summary' => array('replayedFailure' => true)));
			}
			return null;
		};

		$fastResult = $checkExisting(get_transient($idemTransientKey));
		if ($fastResult !== null) {
			return $fastResult;
		}

		global $wpdb;
		$lockAcquired = intval($wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0);', array($idemLockName))));
		if ($lockAcquired !== 1) {
			return $finishAudit($this->makeError(
				'REQUEST_IN_PROGRESS',
				'A request with this idempotencyKey is currently in progress.',
				409,
				'idempotencyKey',
				'Wait briefly and retry with the same idempotencyKey.'
			), array('result_status' => 'in_progress'));
		}

		try {
			$lockedExisting = $checkExisting(get_transient($idemTransientKey));
			if ($lockedExisting !== null) {
				return $lockedExisting;
			}

			set_transient(
				$idemTransientKey,
				array(
					'state'       => 'in_progress',
					'requestHash' => $requestHash,
					'startedAt'   => time(),
				),
				self::IDEMPOTENCY_IN_PROGRESS_TTL
			);

			$result = $executor();
			if (is_wp_error($result)) {
				$errData = $result->get_error_data();
				$skipStore = (is_array($errData) && !empty($errData['skipIdempotencyStore']));
				if ($skipStore) {
					delete_transient($idemTransientKey);
					unset($errData['skipIdempotencyStore']);
					$cleanErr = new WP_Error($result->get_error_code(), $result->get_error_message(), $errData);
					return $finishAudit($cleanErr);
				}

				set_transient(
					$idemTransientKey,
					array(
						'state'         => 'failed',
						'requestHash'   => $requestHash,
						'errorResponse' => array(
							'code'         => $result->get_error_code(),
							'message'      => $result->get_error_message(),
							'status'       => (is_array($errData) && isset($errData['status'])) ? intval($errData['status']) : 400,
							'field'        => (is_array($errData) && isset($errData['field'])) ? $errData['field'] : null,
							'recoveryHint' => (is_array($errData) && isset($errData['recoveryHint'])) ? (string) $errData['recoveryHint'] : '',
						),
					),
					self::IDEMPOTENCY_COMPLETED_TTL
				);
				return $finishAudit($result);
			}

			set_transient(
				$idemTransientKey,
				array(
					'state'       => 'completed',
					'requestHash' => $requestHash,
					'response'    => $result,
				),
				self::IDEMPOTENCY_COMPLETED_TTL
			);

			$extraMeta = array();
			if (isset($result['calendarKey'])) {
				$extraMeta['calendar_key'] = intval($result['calendarKey']);
			}
			if (isset($result['bookingKey'])) {
				$extraMeta['booking_key'] = intval($result['bookingKey']);
			}
			if (isset($result['scheduleKey'])) {
				$extraMeta['schedule_key'] = intval($result['scheduleKey']);
			}
			if (isset($result['auditSummary']) && is_array($result['auditSummary'])) {
				$extraMeta['summary'] = $result['auditSummary'];
				unset($result['auditSummary']);
				set_transient(
					$idemTransientKey,
					array(
						'state'       => 'completed',
						'requestHash' => $requestHash,
						'response'    => $result,
					),
					self::IDEMPOTENCY_COMPLETED_TTL
				);
			}
			return $finishAudit($result, $extraMeta);
		} finally {
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s);', array($idemLockName)));
		}
	}

	/**
	 * Ensure a booking row has a non-empty cancellationToken for internal Schedule::updateStatus() verification.
	 *
	 * @param int                  $bookingKey  Booking key.
	 * @param array<string, mixed> $customerRow Customer row from DB.
	 * @return string
	 */
	private function ensureBookingCancellationToken($bookingKey, $customerRow) {
		$token = isset($customerRow['cancellationToken']) ? trim((string) $customerRow['cancellationToken']) : '';
		if ($token !== '' && $token !== '0') {
			return $token;
		}
		global $wpdb;
		$newToken = wp_generate_password(64, false, false);
		$tableName = $wpdb->prefix . 'booking_package_booked_customers';
		$wpdb->update(
			$tableName,
			array('cancellationToken' => $newToken),
			array('key' => intval($bookingKey)),
			array('%s'),
			array('%d')
		);
		return $newToken;
	}

	/**
	 * Parse a strict boolean parameter when supplied.
	 *
	 * @param array<string, mixed> $input   Request input.
	 * @param string               $key     Parameter key.
	 * @param bool                 $default Default value if omitted.
	 * @return bool|WP_Error
	 */
	private function parseOptionalBooleanParam($input, $key, $default) {
		if (!array_key_exists($key, $input) || $input[$key] === null || $input[$key] === '') {
			return $default;
		}
		$raw = $input[$key];
		if (is_bool($raw)) {
			return $raw;
		}
		if ($raw === 1 || $raw === '1' || $raw === 'true') {
			return true;
		}
		if ($raw === 0 || $raw === '0' || $raw === 'false') {
			return false;
		}
		return $this->makeError(
			'INVALID_PARAMETER',
			sprintf('%s must be a boolean.', $key),
			400,
			$key,
			sprintf('Provide %s as true or false.', $key)
		);
	}

	/**
	 * Phase 3 Member Self-Service: List bookings belonging exclusively to the authenticated current user.
	 *
	 * @param string   $status      Filter status ('all', 'pending', 'approved', 'canceled').
	 * @param int      $limit       Max records (1-100).
	 * @param int      $offset      Pagination offset (>= 0).
	 * @param int|null $calendarKey Optional calendarKey filter.
	 * @return array<string, mixed>|WP_Error
	 */
	public function memberListBookings($status = 'all', $limit = 20, $offset = 0, $calendarKey = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.');
		}
		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_member_self_service'] !== 1) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'User self-service via AI Agent is disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration and User Self-Service in General Settings > AI Agent.'
			);
		}
		$memberGate = $this->checkMemberFeatureAvailability();
		if (!$memberGate['ok']) {
			return $this->makeError($memberGate['code'], $memberGate['message'], 403, null, $memberGate['hint']);
		}
		$currentUserId = get_current_user_id();
		if (!is_user_logged_in() || $currentUserId <= 0) {
			return $this->makeError(
				'AUTHENTICATION_REQUIRED',
				'Authentication is required to view your bookings.',
				401,
				null,
				'Authenticate using WordPress Application Passwords (HTTP Basic Auth) or a logged-in session.'
			);
		}

		$statusNormalized = is_string($status) ? strtolower(trim($status)) : 'all';
		if ($statusNormalized === '') {
			$statusNormalized = 'all';
		}
		if (!in_array($statusNormalized, array('all', 'pending', 'approved', 'canceled'), true)) {
			return $this->makeError('INVALID_STATUS', 'status must be one of: all, pending, approved, canceled.', 400, 'status', 'Pass status as all, pending, approved, or canceled.');
		}

		$limitInt = max(1, min(100, intval($limit)));
		$offsetInt = max(0, intval($offset));
		$calendarKeyFilter = ($calendarKey !== null && $calendarKey !== '') ? intval($calendarKey) : 0;
		if ($calendarKey !== null && $calendarKey !== '' && $calendarKeyFilter <= 0) {
			return $this->makeError('INVALID_CALENDAR_KEY', 'calendarKey must be a positive integer.', 400, 'calendarKey', 'Provide a valid numeric calendarKey.');
		}

		global $wpdb;
		$schedule = $this->createSchedule();
		$customersTable = $wpdb->prefix . 'booking_package_booked_customers';
		$columns = '`key`, `reserveTime`, `status`, `type`, `accountKey`, `checkIn`, `checkOut`, `scheduleUnixTime`, `scheduleTitle`, `scheduleKey`, `applicantCount`, `courseKey`, `courseName`, `courseTime`, `options`, `guests`, `accommodationDetails`, `payMode`, `payName`, `currency`, `user_id`';

		$whereSql = '`user_id` = %d';
		$params = array($currentUserId);
		if ($calendarKeyFilter > 0) {
			$whereSql .= ' AND `accountKey` = %d';
			$params[] = $calendarKeyFilter;
		}
		if ($statusNormalized !== 'all') {
			$whereSql .= ' AND `status` = %s';
			$params[] = $statusNormalized;
		}
		$params[] = $offsetInt;
		$params[] = $limitInt;

		$sql = $wpdb->prepare(
			"SELECT {$columns} FROM `{$customersTable}` WHERE {$whereSql} ORDER BY `scheduleUnixTime` DESC, `key` DESC LIMIT %d, %d;",
			$params
		);
		$rows = $wpdb->get_results($sql, ARRAY_A);

		$calendarCache = array();
		$bookings = array();
		foreach ((array) $rows as $row) {
			if (!is_array($row) || intval($row['user_id'] ?? 0) !== $currentUserId) {
				continue;
			}
			$acctKey = intval($row['accountKey'] ?? 0);
			if (!array_key_exists($acctKey, $calendarCache)) {
				$calendarCache[$acctKey] = ($acctKey > 0) ? $schedule->getCalendarAccount($acctKey) : false;
			}
			$account = is_array($calendarCache[$acctKey]) ? $calendarCache[$acctKey] : array();
			$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
				? $account['timezone']
				: 'UTC';
			$tz = $this->createDateTimeZone($tzName);

			$rowStatus = strtolower((string) ($row['status'] ?? 'pending'));
			$canCancel = false;
			if ($rowStatus !== 'canceled' && !empty($account)) {
				$verify = $schedule->verifyCancellation($row, $currentUserId);
				$canCancel = (is_array($verify) && !empty($verify['cancel']));
			}

			$options = json_decode((string) ($row['options'] ?? ''), true);
			$guests = json_decode((string) ($row['guests'] ?? ''), true);
			$accommodation = json_decode((string) ($row['accommodationDetails'] ?? ''), true);

			$schedUnix = intval($row['scheduleUnixTime'] ?? 0);
			$checkInUnix = intval($row['checkIn'] ?? 0);
			$checkOutUnix = intval($row['checkOut'] ?? 0);
			$reserveUnix = intval($row['reserveTime'] ?? 0);

			$bookings[] = array(
				'bookingKey'           => intval($row['key']),
				'calendarKey'          => $acctKey,
				'calendarName'         => isset($account['name']) ? (string) $account['name'] : '',
				'timezone'             => $tzName,
				'status'               => $rowStatus,
				'canCancel'            => $canCancel,
				'type'                 => isset($row['type']) ? (string) $row['type'] : 'day',
				'scheduleKey'          => intval($row['scheduleKey'] ?? 0),
				'scheduleTitle'        => isset($row['scheduleTitle']) ? (string) $row['scheduleTitle'] : '',
				'startIso'             => ($schedUnix > 0) ? (new DateTimeImmutable('@' . $schedUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
				'checkInIso'           => ($checkInUnix > 0) ? (new DateTimeImmutable('@' . $checkInUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
				'checkOutIso'          => ($checkOutUnix > 0) ? (new DateTimeImmutable('@' . $checkOutUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
				'applicantCount'       => max(1, intval($row['applicantCount'] ?? 1)),
				'courseKey'            => isset($row['courseKey']) ? (string) $row['courseKey'] : '',
				'courseName'           => isset($row['courseName']) ? (string) $row['courseName'] : '',
				'courseTimeMinutes'    => intval($row['courseTime'] ?? 0),
				'options'              => $this->sanitizeOptionsForNonPii(is_array($options) ? $options : array()),
				'guests'               => $this->sanitizeGuestsForNonPii(is_array($guests) ? $guests : null),
				'accommodationDetails' => $this->sanitizeAccommodationDetailsForNonPii(is_array($accommodation) ? $accommodation : null),
				'payMode'              => isset($row['payMode']) ? (string) $row['payMode'] : '',
				'payName'              => isset($row['payName']) ? (string) $row['payName'] : '',
				'currency'             => isset($row['currency']) ? strtoupper((string) $row['currency']) : '',
				'bookedAtIso'          => ($reserveUnix > 0) ? (new DateTimeImmutable('@' . $reserveUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
			);
		}

		return array(
			'schemaVersion' => '1.0',
			'userId'        => $currentUserId,
			'offset'        => $offsetInt,
			'limit'         => $limitInt,
			'count'         => count($bookings),
			'bookings'      => $bookings,
		);
	}

	/**
	 * Phase 3 Member Self-Service: Cancel an owned booking (allowRefund strictly prohibited).
	 *
	 * @param array<string, mixed> $input   Request input.
	 * @param string               $channel 'abilities' or 'rest'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function memberCancelBooking($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$bookingKey = isset($input['bookingKey']) ? intval($input['bookingKey']) : 0;
		$idempotencyKey = isset($input['idempotencyKey']) && is_string($input['idempotencyKey']) ? trim($input['idempotencyKey']) : '';
		$auditMeta = array('booking_key' => $bookingKey, 'idempotency_key' => $idempotencyKey);

		if (!self::isKillSwitchEnabled()) {
			$err = $this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.');
			$this->logOutcome($channel, 'booking-package/member-cancel-booking', 'member', $startTime, $err, $auditMeta);
			return $err;
		}
		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_member_self_service'] !== 1) {
			$err = $this->makeError(
				'FEATURE_DISABLED',
				'User self-service via AI Agent is disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration and User Self-Service in General Settings > AI Agent.'
			);
			$this->logOutcome($channel, 'booking-package/member-cancel-booking', 'member', $startTime, $err, $auditMeta);
			return $err;
		}
		$memberGate = $this->checkMemberFeatureAvailability();
		if (!$memberGate['ok']) {
			$err = $this->makeError($memberGate['code'], $memberGate['message'], 403, null, $memberGate['hint']);
			$this->logOutcome($channel, 'booking-package/member-cancel-booking', 'member', $startTime, $err, $auditMeta);
			return $err;
		}
		$currentUserId = get_current_user_id();
		if (!is_user_logged_in() || $currentUserId <= 0) {
			$err = $this->makeError('AUTHENTICATION_REQUIRED', 'Authentication is required to cancel your booking.', 401, null, 'Authenticate with WordPress Application Passwords or log in.');
			$this->logOutcome($channel, 'booking-package/member-cancel-booking', 'member', $startTime, $err, $auditMeta);
			return $err;
		}

		$allowRefundParam = $this->parseOptionalBooleanParam($input, 'allowRefund', false);
		if (is_wp_error($allowRefundParam)) {
			$this->logOutcome($channel, 'booking-package/member-cancel-booking', 'member', $startTime, $allowRefundParam, $auditMeta);
			return $allowRefundParam;
		}
		$refundParam = $this->parseOptionalBooleanParam($input, 'refund', false);
		if (is_wp_error($refundParam)) {
			$this->logOutcome($channel, 'booking-package/member-cancel-booking', 'member', $startTime, $refundParam, $auditMeta);
			return $refundParam;
		}
		if ($allowRefundParam === true || $refundParam === true) {
			$err = $this->makeError(
				'REFUND_NOT_ALLOWED',
				'Online payment refunds are not permitted via member self-service.',
				403,
				'allowRefund',
				'Member self-service cancels reservations without issuing automatic refunds (allowRefund must be false).'
			);
			$this->logOutcome($channel, 'booking-package/member-cancel-booking', 'member', $startTime, $err, $auditMeta);
			return $err;
		}

		if ($bookingKey <= 0) {
			$err = $this->makeError('INVALID_BOOKING_KEY', 'bookingKey must be a positive integer.', 400, 'bookingKey', 'Call member-list-bookings first to obtain your bookingKey.');
			$this->logOutcome($channel, 'booking-package/member-cancel-booking', 'member', $startTime, $err, $auditMeta);
			return $err;
		}

		$sendEmail = $this->parseOptionalBooleanParam($input, 'sendEmail', true);
		if (is_wp_error($sendEmail)) {
			$this->logOutcome($channel, 'booking-package/member-cancel-booking', 'member', $startTime, $sendEmail, $auditMeta);
			return $sendEmail;
		}

		$canonical = array(
			'userId'     => $currentUserId,
			'bookingKey' => $bookingKey,
			'sendEmail'  => $sendEmail,
		);

		return $this->executePhase3IdempotentWrite(
			'booking-package/member-cancel-booking',
			$channel,
			'member',
			$startTime,
			$idempotencyKey,
			$canonical,
			$auditMeta,
			function () use ($bookingKey, $currentUserId, $sendEmail) {
				$schedule = $this->createSchedule();
				$customer = $schedule->getCustomer($bookingKey);
				if (!is_array($customer) || empty($customer['key'])) {
					return $this->makeError('BOOKING_NOT_FOUND', 'The requested booking was not found.', 404, 'bookingKey', 'Verify bookingKey via member-list-bookings.');
				}

				$ownerId = isset($customer['user_id']) ? intval($customer['user_id']) : 0;
				if ($ownerId <= 0 || $ownerId !== $currentUserId) {
					return $this->makeError(
						'BOOKING_ACCESS_DENIED',
						'You do not have permission to access or cancel this booking.',
						403,
						'bookingKey',
						'Members can only cancel bookings belonging to their own account.'
					);
				}

				$previousStatus = strtolower((string) ($customer['status'] ?? 'pending'));
				if ($previousStatus === 'canceled') {
					return $this->makeError('ALREADY_CANCELED', 'This booking has already been canceled.', 409, 'bookingKey', 'No further action is needed.');
				}

				$verify = $schedule->verifyCancellation($customer, $currentUserId);
				if (!is_array($verify) || empty($verify['cancel'])) {
					return $this->makeError(
						'CANCELLATION_NOT_ALLOWED',
						'Self-service cancellation is disabled or the cancellation deadline has passed for this booking.',
						403,
						'bookingKey',
						'Contact the site administrator if you need assistance canceling this booking.'
					);
				}

				$accountKey = intval($customer['accountKey'] ?? 0);
				$account = $schedule->getCalendarAccount($accountKey);
				$tzName = (is_array($account) && isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
					? $account['timezone']
					: 'UTC';
				$token = $this->ensureBookingCancellationToken($bookingKey, $customer);

				// Strictly force refound=0 so member path can never trigger online refunds.
				$updateRes = $this->withScheduleContext(
					array(
						'accountKey' => $accountKey,
						'sendEmail'  => $sendEmail ? 1 : 0,
						'refound'    => 0,
						'reload'     => 0,
					),
					$tzName,
					function () use ($schedule, $bookingKey, $token) {
						return $schedule->updateStatus($bookingKey, $token, 'canceled', false);
					}
				);

				if (!is_array($updateRes) || (isset($updateRes['status']) && $updateRes['status'] === 'error')) {
					$msg = $this->normalizeScheduleErrorMessage($updateRes, 'Failed to cancel booking.');
					return $this->makeError('CANCELLATION_FAILED', $msg, 400, 'bookingKey', 'Check cancellation rules and retry with a new idempotencyKey.');
				}

				return array(
					'schemaVersion'  => '1.0',
					'status'         => 'canceled',
					'bookingKey'     => $bookingKey,
					'calendarKey'    => $accountKey,
					'previousStatus' => $previousStatus,
					'bookingStatus'  => 'canceled',
					'refundExecuted' => false,
					'sendEmail'      => $sendEmail,
					'auditSummary'   => array('previousStatus' => $previousStatus, 'newStatus' => 'canceled'),
				);
			}
		);
	}

	/**
	 * Extract normalized lowercase email addresses registered on a booking row.
	 *
	 * @param array<string, mixed> $customer Customer row from booking_package_booked_customers.
	 * @return array<int, string>
	 */
	private function extractBookingRegisteredEmails($customer) {
		$emails = array();
		if (isset($customer['emails']) && is_string($customer['emails']) && $customer['emails'] !== '') {
			$decodedEmails = json_decode($customer['emails'], true);
			if (is_array($decodedEmails)) {
				foreach ($decodedEmails as $em) {
					if (is_string($em) && trim($em) !== '') {
						$emails[] = strtolower(trim($em));
					}
				}
			}
		}
		if (isset($customer['praivateData']) && is_string($customer['praivateData']) && $customer['praivateData'] !== '') {
			$decodedForm = json_decode($customer['praivateData'], true);
			if (is_array($decodedForm)) {
				foreach ($decodedForm as $field) {
					if (!is_array($field)) {
						continue;
					}
					$isEmailField = (
						(isset($field['isEmail']) && ($field['isEmail'] === true || $field['isEmail'] === 'true' || $field['isEmail'] === 1 || $field['isEmail'] === '1'))
						|| (isset($field['id']) && strtolower((string) $field['id']) === 'email')
						|| (isset($field['type']) && strtoupper((string) $field['type']) === 'EMAIL')
					);
					if ($isEmailField && isset($field['value']) && is_string($field['value']) && trim($field['value']) !== '') {
						$emails[] = strtolower(trim($field['value']));
					}
				}
			}
		}
		return array_values(array_unique($emails));
	}

	/**
	 * Compute authoritative total minor amount and optionally recalculated taxes for a booking row.
	 *
	 * @param array<string, mixed>     $customer         Customer row.
	 * @param array<string, mixed>     $account          Calendar account row.
	 * @param booking_package_schedule $schedule         Schedule instance.
	 * @param bool                     $recalculateTaxes Whether to recalculate stored taxes via Schedule::getValueForTaxex().
	 * @return array{totalMinor: int, taxes: array<int, array<string, mixed>>}
	 */
	private function computeBookingPricingDetails($customer, $account, $schedule, $recalculateTaxes = false) {
		$type = (isset($customer['type']) && is_string($customer['type']) && $customer['type'] !== '')
			? $customer['type']
			: ((isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day');

		$taxes = isset($customer['taxes']) ? json_decode((string) $customer['taxes'], true) : array();
		if (!is_array($taxes)) {
			$taxes = array();
		}

		if ($type === 'hotel') {
			$accommodation = isset($customer['accommodationDetails']) ? json_decode((string) $customer['accommodationDetails'], true) : null;
			if (is_array($accommodation) && isset($accommodation['totalCost'])) {
				return array(
					'totalMinor' => max(0, intval($accommodation['totalCost'])),
					'taxes'      => $taxes,
				);
			}
			return array(
				'totalMinor' => max(0, intval($customer['scheduleCost'] ?? 0)),
				'taxes'      => $taxes,
			);
		}

		$amount = intval($customer['scheduleCost'] ?? 0) + intval($customer['courseCost'] ?? 0);
		$responseGuests = json_decode(isset($customer['guests']) ? (string) $customer['guests'] : '', true);
		$guestsForService = (is_array($responseGuests) && isset($responseGuests['guests']) && is_array($responseGuests['guests']))
			? $responseGuests['guests']
			: array();
		$reflectAdditional = (is_array($responseGuests) && isset($responseGuests['reflectAdditional']) && intval($responseGuests['reflectAdditional']) > 0)
			? intval($responseGuests['reflectAdditional'])
			: 1;
		$decodedOptions = isset($customer['options']) ? json_decode((string) $customer['options'], true) : array();
		if (!is_array($decodedOptions)) {
			$decodedOptions = array();
		}
		if (!empty($guestsForService)) {
			$amount += intval($schedule->getSelectedGuestTotalAmount($account, $guestsForService));
		}
		$applicantCount = max(1, intval($customer['applicantCount'] ?? 1));
		$servicesDetails = $schedule->getSelectedServices($account, $decodedOptions, $guestsForService, 'options', array(), $applicantCount, false);
		if (is_array($servicesDetails) && isset($servicesDetails['cost'])) {
			$amount += intval($servicesDetails['cost']);
		}

		$coupon = null;
		if (isset($customer['coupon']) && is_string($customer['coupon']) && $customer['coupon'] !== '') {
			$decodedCoupon = json_decode($customer['coupon'], true);
			if (is_array($decodedCoupon)) {
				$coupon = $decodedCoupon;
			}
		}
		$amount = intval($schedule->getDiscountCostByCoupon($coupon, $amount));

		if ($recalculateTaxes && !empty($taxes)) {
			$normalizedTaxes = array();
			foreach ($taxes as $taxItem) {
				if (!is_array($taxItem) || !isset($taxItem['type'])) {
					continue;
				}
				if (!isset($taxItem['generation'])) {
					$taxItem['generation'] = 1;
				}
				if (!isset($taxItem['expirationDateStatus'])) {
					$taxItem['expirationDateStatus'] = 0;
				}
				$normalizedTaxes[] = $taxItem;
			}
			if (!empty($normalizedTaxes)) {
				usort($normalizedTaxes, static function ($a, $b) {
					$typeOrder = array('surcharge' => 0, 'tax' => 1);
					$aOrd = isset($typeOrder[$a['type']]) ? $typeOrder[$a['type']] : 2;
					$bOrd = isset($typeOrder[$b['type']]) ? $typeOrder[$b['type']] : 2;
					return $aOrd - $bOrd;
				});
				$recalculated = $schedule->getValueForTaxex($normalizedTaxes, $amount, $reflectAdditional, 'day', 0);
				if (is_array($recalculated)) {
					$taxes = $recalculated;
				}
			}
		}

		foreach ($taxes as $tax) {
			if (!is_array($tax) || !isset($tax['type'])) {
				continue;
			}
			if ($tax['type'] === 'tax' && isset($tax['tax']) && $tax['tax'] === 'tax_exclusive') {
				$amount += isset($tax['taxValue']) ? intval($tax['taxValue']) : 0;
			} else if ($tax['type'] === 'surcharge') {
				$amount += (isset($tax['taxValue']) ? intval($tax['taxValue']) : 0) * $reflectAdditional;
			}
		}

		return array(
			'totalMinor' => max(0, $amount),
			'taxes'      => $taxes,
		);
	}

	/**
	 * Compute authoritative total minor amount for a stored booking row.
	 *
	 * @param array<string, mixed>     $customer Customer row.
	 * @param array<string, mixed>     $account  Calendar account row.
	 * @param booking_package_schedule $schedule Schedule instance.
	 * @return int
	 */
	private function computeBookingTotalMinor($customer, $account, $schedule) {
		$pricing = $this->computeBookingPricingDetails($customer, $account, $schedule, false);
		return intval($pricing['totalMinor']);
	}

	/**
	 * Determine human-readable English reason when Schedule::verifyCancellation() disallows cancellation.
	 *
	 * @param array<string, mixed> $customer Customer row.
	 * @param array<string, mixed> $account  Calendar account row.
	 * @return string
	 */
	private function resolveGuestCancellationReason($customer, $account) {
		$status = strtolower((string) ($customer['status'] ?? 'pending'));
		if ($status === 'canceled') {
			return 'This booking has already been canceled.';
		}
		if (!isset($account['cancellationOfBooking']) || intval($account['cancellationOfBooking']) !== 1) {
			return 'Guest booking cancellation is disabled for this calendar.';
		}
		$currentLimit = isset($account['allowCancellationVisitor']) ? intval($account['allowCancellationVisitor']) : 0;
		$limitMinutes = apply_filters('booking_package_override_cancellation_limit_time', $currentLimit, intval($account['key'] ?? 0));
		if (!is_numeric($limitMinutes) || intval($limitMinutes) <= 0) {
			$limitMinutes = $currentLimit;
		} else {
			$limitMinutes = intval($limitMinutes);
		}
		$deadlineCutoff = time() + ($limitMinutes * 60);
		if ($deadlineCutoff >= intval($customer['scheduleUnixTime'] ?? 0)) {
			return 'The cancellation deadline for this booking has passed.';
		}
		$refuseRule = isset($account['refuseCancellationOfBooking']) ? (string) $account['refuseCancellationOfBooking'] : 'not_refuse';
		if ($refuseRule !== 'not_refuse' && ((string) ($customer['status'] ?? '')) !== $refuseRule) {
			return 'This booking status cannot be canceled under the calendar cancellation policy.';
		}
		return 'Cancellation is not allowed for this booking.';
	}

	/**
	 * Verify guest booking access: enumeration-safe credential verification, calendar status/aiAgentMode gate,
	 * and paid-plan + cancellationOfBooking dual check.
	 *
	 * @param array<string, mixed>     $input    Request input.
	 * @param booking_package_schedule $schedule Schedule instance.
	 * @param string                   $action   Guest action context ('read' or 'cancel').
	 * @return array<string, mixed>|WP_Error
	 */
	private function verifyGuestBookingAccess($input, $schedule, $action = 'read') {
		$bookingKey = isset($input['bookingKey']) ? intval($input['bookingKey']) : 0;
		if ($bookingKey <= 0) {
			return $this->makeError(
				'INVALID_BOOKING_KEY',
				'bookingKey must be a positive integer.',
				400,
				'bookingKey',
				'Provide a valid numeric bookingKey.'
			);
		}

		$cancellationToken = (isset($input['cancellationToken']) && is_string($input['cancellationToken'])) ? trim($input['cancellationToken']) : '';
		$email = (isset($input['email']) && is_string($input['email'])) ? trim($input['email']) : '';
		if ($cancellationToken === '' && $email === '') {
			return $this->makeError(
				'VERIFICATION_REQUIRED',
				'bookingKey must be paired with either cancellationToken or email.',
				400,
				'cancellationToken',
				'Provide cancellationToken or the guest email address used for this booking.'
			);
		}

		// Use identical external error code, HTTP status, message, and hint for missing booking and credential mismatch to prevent bookingKey enumeration.
		$verificationFailed = function () use ($cancellationToken) {
			return $this->makeError(
				'VERIFICATION_FAILED',
				'Booking verification failed.',
				403,
				($cancellationToken !== '') ? 'cancellationToken' : 'email',
				'Check your bookingKey and cancellationToken or email and retry.'
			);
		};

		$customer = $schedule->getCustomer($bookingKey);
		if (!is_array($customer) || empty($customer['key'])) {
			return $verificationFailed();
		}

		if ($cancellationToken !== '') {
			$storedToken = isset($customer['cancellationToken']) ? trim((string) $customer['cancellationToken']) : '';
			if ($storedToken === '' || $storedToken === '0' || !hash_equals($storedToken, $cancellationToken)) {
				return $verificationFailed();
			}
		} else {
			$registeredEmails = $this->extractBookingRegisteredEmails($customer);
			$normalizedEmail = strtolower($email);
			if (empty($registeredEmails) || !in_array($normalizedEmail, $registeredEmails, true)) {
				return $verificationFailed();
			}
		}

		$accountKey = intval($customer['accountKey'] ?? 0);
		$account = ($accountKey > 0) ? $schedule->getCalendarAccount($accountKey) : false;
		$accountStatus = (is_array($account) && isset($account['status'])) ? (string) $account['status'] : 'closed';
		$aiAgentMode = $this->normalizeAiAgentMode((is_array($account) && isset($account['aiAgentMode'])) ? $account['aiAgentMode'] : 'disabled');

		if (!is_array($account) || $accountStatus !== 'open' || $aiAgentMode === 'disabled') {
			return $this->makeError(
				'CALENDAR_DISABLED',
				'This calendar is closed or disabled for public AI agent access.',
				403,
				'calendarKey',
				'Choose an open calendar whose aiAgentMode is enabled for public AI agent access.'
			);
		}

		if ($action === 'cancel' && $aiAgentMode !== 'booking_enabled') {
			return $this->makeError(
				'FEATURE_DISABLED',
				'This calendar is in read-only AI agent mode; guest booking cancellation is not allowed.',
				403,
				'calendarKey',
				'Enable booking_enabled aiAgentMode on this calendar to allow guest self-service cancellation.'
			);
		}

		if (!isset($account['isExtensionsValid']) || intval($account['isExtensionsValid']) !== 1) {
			return $this->makeError(
				'PAID_PLAN_REQUIRED',
				'Guest booking lookup and cancellation require an active paid plan on this calendar.',
				403,
				'calendarKey',
				'Upgrade the calendar to a paid plan or contact the site administrator.'
			);
		}

		if (!isset($account['cancellationOfBooking']) || intval($account['cancellationOfBooking']) !== 1) {
			return $this->makeError(
				'CANCELLATION_DISABLED',
				'Guest booking cancellation is disabled for this calendar.',
				403,
				'calendarKey',
				'Enable visitor cancellation in the calendar settings or contact the site administrator.'
			);
		}

		return array(
			'bookingKey'        => $bookingKey,
			'customer'          => $customer,
			'account'           => $account,
			'accountKey'        => $accountKey,
			'cancellationToken' => $cancellationToken,
			'email'             => $email,
		);
	}

	/**
	 * Phase 4 Step 1: Public guest booking lookup (Paid plan + cancellationOfBooking enabled only).
	 *
	 * @param array<string, mixed> $input   Request input.
	 * @param string               $channel 'abilities' or 'rest'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function guestGetBooking($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$bookingKey = isset($input['bookingKey']) ? intval($input['bookingKey']) : 0;
		$auditMeta = array('booking_key' => $bookingKey);

		if (!self::isKillSwitchEnabled()) {
			$err = $this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.');
			$this->logOutcome($channel, 'booking-package/guest-get-booking', 'public', $startTime, $err, $auditMeta);
			return $err;
		}
		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_public_read'] !== 1) {
			$err = $this->makeError(
				'FEATURE_DISABLED',
				'Public AI Agent read access is disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration and Public Read Access in General Settings > AI Agent.'
			);
			$this->logOutcome($channel, 'booking-package/guest-get-booking', 'public', $startTime, $err, $auditMeta);
			return $err;
		}

		$schedule = $this->createSchedule();
		$verified = $this->verifyGuestBookingAccess($input, $schedule, 'read');
		if (is_wp_error($verified)) {
			$this->logOutcome($channel, 'booking-package/guest-get-booking', 'public', $startTime, $verified, $auditMeta);
			return $verified;
		}

		$customer = $verified['customer'];
		$account = $verified['account'];
		$accountKey = intval($verified['accountKey']);
		$auditMeta['calendar_key'] = $accountKey;

		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
			? $account['timezone']
			: 'UTC';
		$tz = $this->createDateTimeZone($tzName);

		$status = strtolower((string) ($customer['status'] ?? 'pending'));
		$schedUnix = intval($customer['scheduleUnixTime'] ?? 0);
		$checkInUnix = intval($customer['checkIn'] ?? 0);
		$checkOutUnix = intval($customer['checkOut'] ?? 0);

		$currencyUpper = isset($customer['currency']) && is_string($customer['currency']) && trim($customer['currency']) !== ''
			? strtoupper(trim($customer['currency']))
			: $this->getSiteCurrencyUpper();
		$currencyLower = strtolower($currencyUpper);

		$totalMinor = $this->computeBookingTotalMinor($customer, $account, $schedule);
		$totalFormatted = html_entity_decode(strip_tags((string) $schedule->formatCost($totalMinor, $currencyLower)), ENT_QUOTES, 'UTF-8');

		$payId = isset($customer['payId']) ? strtolower(trim((string) $customer['payId'])) : '';
		$payMode = isset($customer['payMode']) ? trim((string) $customer['payMode']) : '';
		$paymentMethod = ($payId !== '') ? $payId : (($payMode !== '' && strtolower($payMode) !== 'locally') ? strtolower($payMode) : 'locally');

		if ($totalMinor === 0) {
			$paymentStatus = 'not_required';
		} else if ($paymentMethod === 'locally') {
			$paymentStatus = 'pending_local';
		} else if ($paymentMethod === 'stripe_konbini' && $status === 'pending') {
			$paymentStatus = 'pending';
		} else {
			$paymentStatus = 'paid';
		}

		$canCancel = false;
		$cancellationReason = null;
		if ($status === 'canceled') {
			$cancellationReason = 'This booking has already been canceled.';
		} else {
			$verifyCancel = $schedule->verifyCancellation($customer, 0);
			$canCancel = (is_array($verifyCancel) && !empty($verifyCancel['cancel']));
			if (!$canCancel) {
				$cancellationReason = $this->resolveGuestCancellationReason($customer, $account);
			}
		}

		$result = array(
			'schemaVersion'  => '1.0',
			'bookingKey'     => intval($customer['key']),
			'calendarKey'    => $accountKey,
			'type'           => isset($customer['type']) ? (string) $customer['type'] : 'day',
			'status'         => $status,
			'startIso'       => ($schedUnix > 0) ? (new DateTimeImmutable('@' . $schedUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
			'checkInIso'     => ($checkInUnix > 0) ? (new DateTimeImmutable('@' . $checkInUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
			'checkOutIso'    => ($checkOutUnix > 0) ? (new DateTimeImmutable('@' . $checkOutUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
			'totalMinor'     => $totalMinor,
			'currency'       => $currencyUpper,
			'totalFormatted' => $totalFormatted,
			'paymentMethod'  => $paymentMethod,
			'paymentStatus'  => $paymentStatus,
			'canCancel'      => $canCancel,
		);
		if (!$canCancel && $cancellationReason !== null) {
			$result['cancellationReason'] = $cancellationReason;
		}

		$this->logOutcome($channel, 'booking-package/guest-get-booking', 'public', $startTime, $result, $auditMeta);
		return $result;
	}

	/**
	 * Phase 4 Step 1: Public guest booking cancellation (Paid plan + cancellationOfBooking enabled only, no online refund).
	 *
	 * @param array<string, mixed> $input   Request input.
	 * @param string               $channel 'abilities' or 'rest'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function guestCancelBooking($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$bookingKey = isset($input['bookingKey']) ? intval($input['bookingKey']) : 0;
		$idempotencyKey = (isset($input['idempotencyKey']) && is_string($input['idempotencyKey'])) ? trim($input['idempotencyKey']) : '';
		$auditMeta = array('booking_key' => $bookingKey, 'idempotency_key' => $idempotencyKey);

		$failAndLog = function ($err, $ctx = 'public') use ($channel, $startTime, $auditMeta) {
			$this->logOutcome($channel, 'booking-package/guest-cancel-booking', $ctx, $startTime, $err, $auditMeta);
			return $err;
		};

		if (!self::isKillSwitchEnabled()) {
			return $failAndLog($this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.'));
		}

		$requestedContext = isset($input['bookingContext']) && is_string($input['bookingContext'])
			? trim($input['bookingContext'])
			: (isset($input['context']) && is_string($input['context']) ? trim($input['context']) : 'public');
		if ($requestedContext === 'admin') {
			return $failAndLog($this->makeError(
				'UNAUTHORIZED',
				'Admin booking context is not permitted on guest cancellation endpoints.',
				403,
				'bookingContext',
				'Use admin-cancel-booking with authenticated admin credentials, or omit bookingContext.'
			), 'admin');
		}

		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_public_booking'] !== 1) {
			return $failAndLog($this->makeError(
				'FEATURE_DISABLED',
				'Public AI Agent booking actions are disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration and Public Booking Creation in General Settings > AI Agent.'
			));
		}

		$allowRefundParam = $this->parseOptionalBooleanParam($input, 'allowRefund', false);
		if (is_wp_error($allowRefundParam)) {
			return $failAndLog($allowRefundParam);
		}
		$refundParam = $this->parseOptionalBooleanParam($input, 'refund', false);
		if (is_wp_error($refundParam)) {
			return $failAndLog($refundParam);
		}
		if ($allowRefundParam === true || $refundParam === true) {
			return $failAndLog($this->makeError(
				'REFUND_NOT_ALLOWED',
				'Online payment refunds are not permitted via guest self-service.',
				403,
				'allowRefund',
				'Guest self-service cancels reservations without issuing automatic refunds (allowRefund must be false).'
			));
		}

		if (empty($input['humanConfirmed']) || $input['humanConfirmed'] !== true) {
			return $failAndLog($this->makeError(
				'CONFIRMATION_REQUIRED',
				'Explicit human confirmation (humanConfirmed: true) is required to cancel this booking.',
				400,
				'humanConfirmed',
				'Present the booking summary from guest-get-booking to the user, ask for confirmation, and retry with humanConfirmed=true.'
			));
		}

		$sendEmail = $this->parseOptionalBooleanParam($input, 'sendEmail', true);
		if (is_wp_error($sendEmail)) {
			return $failAndLog($sendEmail);
		}

		$cancellationToken = (isset($input['cancellationToken']) && is_string($input['cancellationToken'])) ? trim($input['cancellationToken']) : '';
		$email = (isset($input['email']) && is_string($input['email'])) ? trim($input['email']) : '';
		$verifHash = ($cancellationToken !== '')
			? hash('sha256', 'token:' . $cancellationToken)
			: hash('sha256', 'email:' . strtolower($email));

		$canonical = array(
			'bookingKey'       => $bookingKey,
			'verificationHash' => $verifHash,
			'sendEmail'        => $sendEmail,
		);

		$replayFast = $this->checkPhase3IdempotentReplayFastPath(
			'booking-package/guest-cancel-booking',
			$channel,
			'public',
			$startTime,
			$idempotencyKey,
			$canonical,
			$auditMeta
		);
		if ($replayFast !== null) {
			return $replayFast;
		}

		$schedule = $this->createSchedule();
		$verified = $this->verifyGuestBookingAccess($input, $schedule, 'cancel');
		if (is_wp_error($verified)) {
			return $failAndLog($verified);
		}

		$accountKey = intval($verified['accountKey']);
		$auditMeta['calendar_key'] = $accountKey;

		return $this->executePhase3IdempotentWrite(
			'booking-package/guest-cancel-booking',
			$channel,
			'public',
			$startTime,
			$idempotencyKey,
			$canonical,
			$auditMeta,
			function () use ($bookingKey, $accountKey, $sendEmail, $schedule, $verified) {
				$customer = $verified['customer'];
				$account = $verified['account'];

				$previousStatus = strtolower((string) ($customer['status'] ?? 'pending'));
				if ($previousStatus === 'canceled') {
					return $this->makeError(
						'ALREADY_CANCELED',
						'This booking has already been canceled.',
						409,
						'bookingKey',
						'No further action is needed.'
					);
				}

				$verifyCancel = $schedule->verifyCancellation($customer, 0);
				if (!is_array($verifyCancel) || empty($verifyCancel['cancel'])) {
					$reason = $this->resolveGuestCancellationReason($customer, $account);
					return $this->makeError(
						'CANCELLATION_NOT_ALLOWED',
						$reason,
						409,
						'bookingKey',
						'Contact the site administrator if you need assistance canceling this booking.'
					);
				}

				$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
					? $account['timezone']
					: 'UTC';
				$token = $this->ensureBookingCancellationToken($bookingKey, $customer);

				// Strictly force refound=0 so public guest path can never trigger online refunds.
				$cancelRes = $this->withScheduleContext(
					array(
						'accountKey' => $accountKey,
						'sendEmail'  => $sendEmail ? 1 : 0,
						'refound'    => 0,
						'reload'     => 0,
					),
					$tzName,
					function () use ($schedule, $bookingKey, $token) {
						return $schedule->cancelBookingData($bookingKey, $token, 'canceled');
					}
				);

				if (!is_array($cancelRes) || (isset($cancelRes['status']) && $cancelRes['status'] === 'error')) {
					$msg = $this->normalizeScheduleErrorMessage($cancelRes, 'Failed to cancel booking.');
					return $this->makeError(
						'CANCELLATION_FAILED',
						$msg,
						400,
						'bookingKey',
						'Check cancellation rules and retry with a new idempotencyKey.'
					);
				}

				return array(
					'schemaVersion'  => '1.0',
					'status'         => 'canceled',
					'bookingKey'     => $bookingKey,
					'calendarKey'    => $accountKey,
					'previousStatus' => $previousStatus,
					'bookingStatus'  => 'canceled',
					'refundExecuted' => false,
					'sendEmail'      => $sendEmail,
					'auditSummary'   => array('previousStatus' => $previousStatus, 'newStatus' => 'canceled'),
				);
			}
		);
	}

	/**
	 * Phase 3 Admin: Update booking status (pending, approved, canceled) without refund.
	 *
	 * @param array<string, mixed> $input   Request input.
	 * @param string               $channel 'abilities' or 'rest'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function adminUpdateBookingStatus($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$calendarKey = isset($input['calendarKey']) ? intval($input['calendarKey']) : 0;
		$bookingKey = isset($input['bookingKey']) ? intval($input['bookingKey']) : 0;
		$idempotencyKey = isset($input['idempotencyKey']) && is_string($input['idempotencyKey']) ? trim($input['idempotencyKey']) : '';
		$auditMeta = array('calendar_key' => $calendarKey, 'booking_key' => $bookingKey, 'idempotency_key' => $idempotencyKey);

		if (!self::isKillSwitchEnabled()) {
			$err = $this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.');
			$this->logOutcome($channel, 'booking-package/admin-update-booking-status', 'admin', $startTime, $err, $auditMeta);
			return $err;
		}
		if (!is_user_logged_in()) {
			$err = $this->makeError('AUTHENTICATION_REQUIRED', 'Authentication is required for admin booking management.', 401, null, 'Authenticate with WordPress Application Passwords.');
			$this->logOutcome($channel, 'booking-package/admin-update-booking-status', 'admin', $startTime, $err, $auditMeta);
			return $err;
		}
		if ($this->setting->verifyPermissionRules('updateStatus') !== true) {
			$err = $this->makeError('INSUFFICIENT_PERMISSION', 'Your account lacks permission to update booking status.', 403, null, 'Use an administrator, manager, or editor account.');
			$this->logOutcome($channel, 'booking-package/admin-update-booking-status', 'admin', $startTime, $err, $auditMeta);
			return $err;
		}
		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_admin_booking_write'] !== 1) {
			$err = $this->makeError(
				'FEATURE_DISABLED',
				'Admin booking write access is disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration and Admin Booking Write in General Settings > AI Agent.'
			);
			$this->logOutcome($channel, 'booking-package/admin-update-booking-status', 'admin', $startTime, $err, $auditMeta);
			return $err;
		}

		$allowRefundParam = $this->parseOptionalBooleanParam($input, 'allowRefund', false);
		if (is_wp_error($allowRefundParam)) {
			$this->logOutcome($channel, 'booking-package/admin-update-booking-status', 'admin', $startTime, $allowRefundParam, $auditMeta);
			return $allowRefundParam;
		}
		if ($allowRefundParam === true) {
			$err = $this->makeError(
				'USE_CANCEL_ENDPOINT_FOR_REFUND',
				'Refunds are not supported on the status update endpoint.',
				400,
				'allowRefund',
				'Use admin-cancel-booking with the two-step dryRun=true -> confirmationToken flow for refunds.'
			);
			$this->logOutcome($channel, 'booking-package/admin-update-booking-status', 'admin', $startTime, $err, $auditMeta);
			return $err;
		}

		$newStatus = isset($input['status']) && is_string($input['status']) ? strtolower(trim($input['status'])) : '';
		if (!in_array($newStatus, array('pending', 'approved', 'canceled'), true)) {
			$err = $this->makeError('INVALID_STATUS', 'status must be one of: pending, approved, canceled.', 400, 'status', 'Provide status as pending, approved, or canceled.');
			$this->logOutcome($channel, 'booking-package/admin-update-booking-status', 'admin', $startTime, $err, $auditMeta);
			return $err;
		}
		if ($bookingKey <= 0) {
			$err = $this->makeError('INVALID_BOOKING_KEY', 'bookingKey must be a positive integer.', 400, 'bookingKey', 'Provide a valid bookingKey from list-bookings.');
			$this->logOutcome($channel, 'booking-package/admin-update-booking-status', 'admin', $startTime, $err, $auditMeta);
			return $err;
		}

		$sendEmail = $this->parseOptionalBooleanParam($input, 'sendEmail', true);
		if (is_wp_error($sendEmail)) {
			$this->logOutcome($channel, 'booking-package/admin-update-booking-status', 'admin', $startTime, $sendEmail, $auditMeta);
			return $sendEmail;
		}

		$canonical = array(
			'calendarKey' => $calendarKey,
			'bookingKey'  => $bookingKey,
			'status'      => $newStatus,
			'sendEmail'   => $sendEmail,
		);

		return $this->executePhase3IdempotentWrite(
			'booking-package/admin-update-booking-status',
			$channel,
			'admin',
			$startTime,
			$idempotencyKey,
			$canonical,
			$auditMeta,
			function () use ($calendarKey, $bookingKey, $newStatus, $sendEmail) {
				$schedule = $this->createSchedule();
				$resolved = $this->resolveAuthorizedCalendar($calendarKey, 'admin', $schedule);
				if (is_wp_error($resolved)) {
					return $resolved;
				}
				$account = $resolved['account'];
				$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
					? $account['timezone']
					: 'UTC';

				$customer = $schedule->getCustomer($bookingKey);
				if (!is_array($customer) || empty($customer['key']) || intval($customer['accountKey'] ?? 0) !== $calendarKey) {
					return $this->makeError('BOOKING_NOT_FOUND', 'The requested booking was not found on this calendar.', 404, 'bookingKey', 'Verify calendarKey and bookingKey via list-bookings.');
				}

				$previousStatus = strtolower((string) ($customer['status'] ?? 'pending'));
				if ($previousStatus === 'canceled') {
					return $this->makeError(
						'BOOKING_ALREADY_CANCELED',
						'Cannot change the status of an already canceled booking.',
						409,
						'status',
						'Canceled bookings cannot be reverted to pending or approved.'
					);
				}

				$token = $this->ensureBookingCancellationToken($bookingKey, $customer);
				$updateRes = $this->withScheduleContext(
					array(
						'accountKey' => $calendarKey,
						'sendEmail'  => $sendEmail ? 1 : 0,
						'refound'    => 0,
						'reload'     => 0,
					),
					$tzName,
					function () use ($schedule, $bookingKey, $token, $newStatus) {
						return $schedule->updateStatus($bookingKey, $token, $newStatus, true);
					}
				);

				if (!is_array($updateRes) || (isset($updateRes['status']) && $updateRes['status'] === 'error')) {
					$msg = $this->normalizeScheduleErrorMessage($updateRes, 'Failed to update booking status.');
					return $this->makeError('STATUS_UPDATE_FAILED', $msg, 400, 'status', 'Check booking state and retry.');
				}

				return array(
					'schemaVersion'  => '1.0',
					'status'         => 'updated',
					'calendarKey'    => $calendarKey,
					'bookingKey'     => $bookingKey,
					'previousStatus' => $previousStatus,
					'bookingStatus'  => $newStatus,
					'sendEmail'      => $sendEmail,
					'auditSummary'   => array('previousStatus' => $previousStatus, 'newStatus' => $newStatus, 'sendEmail' => $sendEmail),
				);
			}
		);
	}

	/**
	 * Phase 3 Admin Destructive: Two-stage booking cancel / delete / refund.
	 *
	 * Stage 1 (dryRun=true, default): returns impact preview + short-lived confirmationToken.
	 * Stage 2 (dryRun=false): requires confirmationToken, humanConfirmed=true, and idempotencyKey.
	 *
	 * @param array<string, mixed> $input   Request input.
	 * @param string               $channel 'abilities' or 'rest'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function adminCancelBooking($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$calendarKey = isset($input['calendarKey']) ? intval($input['calendarKey']) : 0;
		$bookingKey = isset($input['bookingKey']) ? intval($input['bookingKey']) : 0;
		$idempotencyKey = isset($input['idempotencyKey']) && is_string($input['idempotencyKey']) ? trim($input['idempotencyKey']) : '';
		$auditMeta = array('calendar_key' => $calendarKey, 'booking_key' => $bookingKey, 'idempotency_key' => $idempotencyKey);

		$failAndLog = function ($err) use ($channel, $startTime, $auditMeta) {
			$this->logOutcome($channel, 'booking-package/admin-cancel-booking', 'admin', $startTime, $err, $auditMeta);
			return $err;
		};

		if (!self::isKillSwitchEnabled()) {
			return $failAndLog($this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.'));
		}
		if (!is_user_logged_in()) {
			return $failAndLog($this->makeError('AUTHENTICATION_REQUIRED', 'Authentication is required for admin booking cancellation.', 401, null, 'Authenticate with WordPress Application Passwords.'));
		}

		$dryRun = $this->parseOptionalBooleanParam($input, 'dryRun', true);
		if (is_wp_error($dryRun)) {
			return $failAndLog($dryRun);
		}
		$allowRefund = $this->parseOptionalBooleanParam($input, 'allowRefund', false);
		if (is_wp_error($allowRefund)) {
			return $failAndLog($allowRefund);
		}
		$deleteRecord = $this->parseOptionalBooleanParam($input, 'deleteRecord', false);
		if (is_wp_error($deleteRecord)) {
			return $failAndLog($deleteRecord);
		}
		$sendEmail = $this->parseOptionalBooleanParam($input, 'sendEmail', true);
		if (is_wp_error($sendEmail)) {
			return $failAndLog($sendEmail);
		}

		if ($allowRefund || $deleteRecord) {
			if ($this->setting->verifyPermissionRules('deleteBookingData') !== true) {
				return $failAndLog($this->makeError(
					'INSUFFICIENT_PERMISSION',
					'Only administrators or Booking Package managers can issue refunds or delete booking records.',
					403,
					$allowRefund ? 'allowRefund' : 'deleteRecord',
					'Authenticate as a WordPress administrator or booking_package_manager user.'
				));
			}
		} else if ($this->setting->verifyPermissionRules('updateStatus') !== true) {
			return $failAndLog($this->makeError(
				'INSUFFICIENT_PERMISSION',
				'Your account lacks permission to cancel bookings.',
				403,
				null,
				'Use an administrator, manager, or editor account.'
			));
		}

		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_admin_booking_write'] !== 1) {
			return $failAndLog($this->makeError(
				'FEATURE_DISABLED',
				'Admin booking write access is disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration and Admin Booking Write in General Settings > AI Agent.'
			));
		}

		if ($bookingKey <= 0) {
			return $failAndLog($this->makeError('INVALID_BOOKING_KEY', 'bookingKey must be a positive integer.', 400, 'bookingKey', 'Provide a valid bookingKey from list-bookings.'));
		}

		$schedule = $this->createSchedule();
		$resolved = $this->resolveAuthorizedCalendar($calendarKey, 'admin', $schedule);
		if (is_wp_error($resolved)) {
			return $failAndLog($resolved);
		}
		$account = $resolved['account'];
		$isExtensionsValid = (isset($account['isExtensionsValid']) && intval($account['isExtensionsValid']) === 1);
		if ($allowRefund && !$isExtensionsValid) {
			return $failAndLog($this->makeError(
				'PAID_PLAN_REQUIRED',
				'Online payment refunds require an active paid subscription.',
				403,
				'allowRefund',
				'Set allowRefund to false on free plan installations or activate a paid subscription.'
			));
		}

		$targetSpec = array(
			'calendarKey'  => $calendarKey,
			'bookingKey'   => $bookingKey,
			'allowRefund'  => $allowRefund,
			'deleteRecord' => $deleteRecord,
			'sendEmail'    => $sendEmail,
		);
		$targetHash = hash('sha256', (string) wp_json_encode($targetSpec));

		if ($dryRun === false) {
			if (empty($input['humanConfirmed']) || $input['humanConfirmed'] !== true) {
				return $failAndLog($this->makeError(
					'HUMAN_CONFIRMATION_REQUIRED',
					'Explicit human confirmation (humanConfirmed: true) is required when dryRun is false.',
					400,
					'humanConfirmed',
					'Present the dryRun=true impact preview to the user and set humanConfirmed=true after confirmation.'
				));
			}
			$replayFast = $this->checkPhase3IdempotentReplayFastPath(
				'booking-package/admin-cancel-booking',
				$channel,
				'admin',
				$startTime,
				$idempotencyKey,
				array_merge($targetSpec, array('dryRun' => false)),
				$auditMeta
			);
			if ($replayFast !== null) {
				return $replayFast;
			}
		}

		$customer = $schedule->getCustomer($bookingKey);
		if (!is_array($customer) || empty($customer['key']) || intval($customer['accountKey'] ?? 0) !== $calendarKey) {
			return $failAndLog($this->makeError('BOOKING_NOT_FOUND', 'The requested booking was not found on this calendar.', 404, 'bookingKey', 'Verify calendarKey and bookingKey via list-bookings.'));
		}

		$currentStatus = strtolower((string) ($customer['status'] ?? 'pending'));
		if (!$deleteRecord && $currentStatus === 'canceled') {
			return $failAndLog($this->makeError('ALREADY_CANCELED', 'This booking has already been canceled.', 409, 'bookingKey', 'Pass deleteRecord=true to permanently remove a canceled booking, or choose another booking.'));
		}

		$payId = strtolower(trim((string) ($customer['payId'] ?? 'locally')));
		$payToken = trim((string) ($customer['payToken'] ?? ''));
		// Must match booking_package_schedule::deleteBookingData() $refundablePayIds (stripe_konbini is voided/canceled via the same gateway call).
		$refundableMethods = array('stripe', 'stripe_konbini', 'stripe_paypay', 'paypal');
		$refundableOnline = (in_array($payId, $refundableMethods, true) && $payToken !== '');
		$applicantCount = max(1, intval($customer['applicantCount'] ?? 1));
		$capacityToRelease = ($currentStatus !== 'canceled') ? $applicantCount : 0;

		if ($dryRun === true) {
			$issued = $this->issueConfirmationToken('admin-cancel-booking', $calendarKey, $targetHash);
			$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none') ? $account['timezone'] : 'UTC';
			$tz = $this->createDateTimeZone($tzName);
			$schedUnix = intval($customer['scheduleUnixTime'] ?? 0);

			$preview = array(
				'schemaVersion'     => '1.0',
				'status'            => 'dry_run',
				'dryRun'            => true,
				'confirmationToken' => $issued['token'],
				'expiresAtIso'      => $issued['expiresAtIso'],
				'calendarKey'       => $calendarKey,
				'bookingKey'        => $bookingKey,
				'impact'            => array(
					'currentStatus'      => $currentStatus,
					'targetStatus'       => $deleteRecord ? 'deleted' : 'canceled',
					'deleteRecord'       => $deleteRecord,
					'scheduleKey'        => intval($customer['scheduleKey'] ?? 0),
					'startIso'           => ($schedUnix > 0) ? (new DateTimeImmutable('@' . $schedUnix))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
					'capacityToRelease'  => $capacityToRelease,
					'paymentMethod'      => isset($customer['payMode']) ? (string) $customer['payMode'] : $payId,
					'refundableOnline'   => $refundableOnline,
					'allowRefund'        => $allowRefund,
					'willAttemptRefund'  => ($allowRefund && $refundableOnline),
					'sendEmail'          => $sendEmail,
				),
				'nextAction'        => array(
					'instruction' => 'Present this impact preview to the human operator, obtain explicit confirmation, then call again with dryRun=false, confirmationToken, humanConfirmed=true, and a unique idempotencyKey.',
				),
			);
			$this->logOutcome($channel, 'booking-package/admin-cancel-booking', 'admin', $startTime, $preview, array_merge($auditMeta, array(
				'summary' => array('dryRun' => true, 'allowRefund' => $allowRefund, 'deleteRecord' => $deleteRecord),
			)));
			return $preview;
		}

		if (empty($input['humanConfirmed']) || $input['humanConfirmed'] !== true) {
			return $failAndLog($this->makeError(
				'HUMAN_CONFIRMATION_REQUIRED',
				'Explicit human confirmation (humanConfirmed: true) is required when dryRun is false.',
				400,
				'humanConfirmed',
				'Present the dryRun=true impact preview to the user and set humanConfirmed=true after confirmation.'
			));
		}

		$confirmationToken = isset($input['confirmationToken']) && is_string($input['confirmationToken']) ? trim($input['confirmationToken']) : '';
		$canonical = array_merge($targetSpec, array('dryRun' => false));

		return $this->executePhase3IdempotentWrite(
			'booking-package/admin-cancel-booking',
			$channel,
			'admin',
			$startTime,
			$idempotencyKey,
			$canonical,
			$auditMeta,
			function () use ($confirmationToken, $calendarKey, $bookingKey, $targetHash, $allowRefund, $deleteRecord, $sendEmail, $schedule, $account) {
				$tokenCheck = $this->verifyAndConsumeConfirmationToken($confirmationToken, 'admin-cancel-booking', $calendarKey, $targetHash);
				if (is_wp_error($tokenCheck)) {
					return $tokenCheck;
				}

				$customer = $schedule->getCustomer($bookingKey);
				if (!is_array($customer) || empty($customer['key']) || intval($customer['accountKey'] ?? 0) !== $calendarKey) {
					return $this->makeError('BOOKING_NOT_FOUND', 'The requested booking was not found on this calendar.', 404, 'bookingKey', 'Verify bookingKey via list-bookings.');
				}
				$previousStatus = strtolower((string) ($customer['status'] ?? 'pending'));
				if (!$deleteRecord && $previousStatus === 'canceled') {
					return $this->makeError('ALREADY_CANCELED', 'This booking has already been canceled.', 409, 'bookingKey', 'Booking is already canceled.');
				}

				$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
					? $account['timezone']
					: 'UTC';
				$cancellationToken = $this->ensureBookingCancellationToken($bookingKey, $customer);

				$execResult = $this->withScheduleContext(
					array(
						'accountKey' => $calendarKey,
						'sendEmail'  => $sendEmail ? 1 : 0,
						'refound'    => $allowRefund ? 1 : 0,
						'reload'     => 0,
					),
					$tzName,
					function () use ($schedule, $bookingKey, $calendarKey, $cancellationToken, $deleteRecord, $sendEmail) {
						if ($deleteRecord) {
							return $schedule->deleteBookingData($bookingKey, $calendarKey, false, true, $sendEmail ? 1 : 0, false);
						}
						return $schedule->updateStatus($bookingKey, $cancellationToken, 'canceled', true);
					}
				);

				if (!is_array($execResult) || (isset($execResult['status']) && $execResult['status'] === 'error')) {
					$msg = $this->normalizeScheduleErrorMessage($execResult, 'Failed to cancel booking.');
					return $this->makeError('CANCEL_EXECUTION_FAILED', $msg, 400, 'bookingKey', 'Check payment gateway credentials or booking state and retry with a fresh dryRun.');
				}

				$refundDetails = (isset($execResult['refound']) && $execResult['refound'] !== null) ? $execResult['refound'] : null;
				if (is_array($refundDetails)) {
					$refundDetails = $this->sanitizeAuditSummary($refundDetails);
				}

				return array(
					'schemaVersion'   => '1.0',
					'status'          => $deleteRecord ? 'deleted' : 'canceled',
					'dryRun'          => false,
					'calendarKey'     => $calendarKey,
					'bookingKey'      => $bookingKey,
					'previousStatus'  => $previousStatus,
					'bookingStatus'   => $deleteRecord ? 'deleted' : 'canceled',
					'deletedRecord'   => $deleteRecord,
					'refundRequested' => $allowRefund,
					'refundExecuted'  => ($refundDetails !== null),
					'refundDetails'   => $refundDetails,
					'sendEmail'       => $sendEmail,
					'auditSummary'    => array(
						'previousStatus'  => $previousStatus,
						'newStatus'       => $deleteRecord ? 'deleted' : 'canceled',
						'deleteRecord'    => $deleteRecord,
						'refundRequested' => $allowRefund,
						'refundExecuted'  => ($refundDetails !== null),
					),
				);
			}
		);
	}

	/**
	 * Fetch open schedule rows covering a booking time window (optionally locking them with FOR UPDATE).
	 *
	 * @param int  $sourceKey    Schedule source calendar key (target calendar when schedules are shared).
	 * @param int  $startUnix    Window start unix time.
	 * @param int  $endUnix      Window end unix time (equal to start for a single slot).
	 * @param bool $forUpdate    Whether to append FOR UPDATE.
	 * @param bool $inclusiveEnd Whether to use <= $endUnix instead of < $endUnix.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function fetchRescheduleSlotRows($sourceKey, $startUnix, $endUnix, $forUpdate, $inclusiveEnd = false) {
		global $wpdb;
		$schedulesTable = $wpdb->prefix . 'booking_package_schedules';
		$lock = $forUpdate ? ' FOR UPDATE' : '';
		if ($endUnix < $startUnix || ($endUnix === $startUnix && !$inclusiveEnd)) {
			$sql = $wpdb->prepare(
				"SELECT * FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `unixTime` = %d AND `status` = 'open' ORDER BY `unixTime` ASC, `key` ASC{$lock};",
				array(intval($sourceKey), intval($startUnix))
			);
		} else if ($inclusiveEnd) {
			$sql = $wpdb->prepare(
				"SELECT * FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `unixTime` >= %d AND `unixTime` <= %d AND `status` = 'open' ORDER BY `unixTime` ASC, `key` ASC{$lock};",
				array(intval($sourceKey), intval($startUnix), intval($endUnix))
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT * FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `unixTime` >= %d AND `unixTime` < %d AND `status` = 'open' ORDER BY `unixTime` ASC, `key` ASC{$lock};",
				array(intval($sourceKey), intval($startUnix), intval($endUnix))
			);
		}
		if (!is_string($sql) || $sql === '') {
			return $this->makeError(
				'DB_QUERY_FAILED',
				'Failed to prepare schedule slot query for rescheduling.',
				500,
				'newScheduleKey',
				'Retry the operation; if the issue persists, check database health.'
			);
		}
		$wpdb->last_error = '';
		$rows = $wpdb->get_results($sql, ARRAY_A);
		if ($rows === null || !is_array($rows) || $wpdb->last_error !== '') {
			return $this->makeError(
				'DB_QUERY_FAILED',
				'Failed to query schedule slots for rescheduling.',
				500,
				'newScheduleKey',
				'Retry the operation; if the issue persists, check database health.'
			);
		}
		return $rows;
	}

	/**
	 * Compute occupied slot time window matching Schedule::sendBooking(), deleteBookingData(), and updateBooking().
	 *
	 * @param int                      $slotUnix              Slot start unix timestamp.
	 * @param array<string, mixed>     $customer              Booking customer row.
	 * @param array<string, mixed>     $account               Calendar account row.
	 * @param booking_package_schedule $schedule              Schedule instance.
	 * @param bool                     $useAccountPreparation True to use live calendar preparationTime/position (target slot); false to use stored booking preparation (old slot).
	 * @return array{windowStart: int, windowEnd: int, inclusiveEnd: bool, courseMinutes: int, preparation: array<string, mixed>}
	 */
	private function computeRescheduleSlotWindow($slotUnix, $customer, $account, $schedule, $useAccountPreparation = false) {
		$applicantCount = max(1, intval($customer['applicantCount'] ?? 1));
		$maintenanceMinutes = max(0, intval($customer['maintenanceTime'] ?? 0));

		$responseGuests = json_decode(isset($customer['guests']) ? (string) $customer['guests'] : '', true);
		$guestsForService = (is_array($responseGuests) && isset($responseGuests['guests']) && is_array($responseGuests['guests']))
			? $responseGuests['guests']
			: array();
		$decodedOptions = isset($customer['options']) ? json_decode((string) $customer['options'], true) : array();
		if (!is_array($decodedOptions)) {
			$decodedOptions = array();
		}
		$coupon = null;
		if (isset($customer['coupon']) && is_string($customer['coupon']) && $customer['coupon'] !== '') {
			$decodedCoupon = json_decode($customer['coupon'], true);
			if (is_array($decodedCoupon)) {
				$coupon = $decodedCoupon;
			}
		}

		$servicesDetails = $schedule->getSelectedServices($account, $decodedOptions, $guestsForService, 'options', $coupon, $applicantCount, false);
		$services = (is_array($servicesDetails) && isset($servicesDetails['object']) && is_array($servicesDetails['object']))
			? $servicesDetails['object']
			: array();
		$servicesTime = (is_array($servicesDetails) && isset($servicesDetails['time']))
			? max(0, intval($servicesDetails['time']))
			: 0;

		$hasMultipleServices = false;
		foreach ($services as $svc) {
			if (is_array($svc) && isset($svc['service']) && intval($svc['service']) === 1) {
				$hasMultipleServices = true;
				break;
			}
		}

		if ($hasMultipleServices || (!empty($services) && $servicesTime > 0)) {
			$courseMinutes = $servicesTime;
			$hasServices = true;
		} else {
			$selectedOptions = $schedule->getSelectedOptions($account, $decodedOptions, $guestsForService, $applicantCount);
			$optionsTime = (is_array($selectedOptions) && isset($selectedOptions['time']))
				? max(0, intval($selectedOptions['time']))
				: 0;
			$courseMinutes = max(0, intval($customer['courseTime'] ?? 0)) + $optionsTime;
			$hasServices = ($courseMinutes > 0 || $maintenanceMinutes > 0);
		}

		if ($useAccountPreparation) {
			$prepTime = max(0, intval($account['preparationTime'] ?? 0));
			$prepPos = isset($account['positionPreparationTime']) ? (string) $account['positionPreparationTime'] : 'before_after';
			$preparation = array('time' => $prepTime, 'position' => $prepPos, 'v' => 1);
		} else {
			$decodedPrep = isset($customer['preparation']) ? json_decode((string) $customer['preparation'], true) : null;
			if (is_array($decodedPrep)) {
				$prepTime = max(0, intval($decodedPrep['time'] ?? 0));
				$prepPos = isset($decodedPrep['position']) ? (string) $decodedPrep['position'] : 'before_after';
				$preparation = $decodedPrep;
			} else {
				$prepTime = 0;
				$prepPos = 'before_after';
				$preparation = array('time' => 0, 'position' => 'before_after', 'v' => 1);
			}
		}

		$windowStart = intval($slotUnix);
		$windowEnd = intval($slotUnix) + ($courseMinutes * 60) + ($maintenanceMinutes * 60);
		if ($prepTime > 0) {
			if ($prepPos === 'before_after' || $prepPos === 'before') {
				$windowStart -= ($prepTime * 60);
			}
			if ($prepPos === 'before_after' || $prepPos === 'after') {
				$windowEnd += ($prepTime * 60);
			}
		}

		$inclusiveEnd = (!$hasServices && $prepTime > 0);
		return array(
			'windowStart'   => $windowStart,
			'windowEnd'     => $windowEnd,
			'inclusiveEnd'  => $inclusiveEnd,
			'courseMinutes' => $courseMinutes,
			'preparation'   => $preparation,
		);
	}

	/**
	 * Format a minor-unit amount using the schedule currency formatter (plain text, signed).
	 *
	 * @param int                      $minor         Amount in minor units (may be negative).
	 * @param string                   $currencyLower Lowercase currency code.
	 * @param booking_package_schedule $schedule      Schedule instance.
	 * @return string
	 */
	private function formatSignedMinorAmount($minor, $currencyLower, $schedule) {
		$abs = abs(intval($minor));
		$text = html_entity_decode(strip_tags((string) $schedule->formatCost($abs, $currencyLower)), ENT_QUOTES, 'UTF-8');
		return (intval($minor) < 0) ? ('-' . $text) : $text;
	}

	/**
	 * Resolve and validate a Day booking reschedule (optionally locking booking and schedule rows).
	 *
	 * @param int                      $calendarKey    Calendar account key.
	 * @param int                      $bookingKey     Booking key.
	 * @param int                      $newScheduleKey Target schedule slot key.
	 * @param array<string, mixed>     $account        Calendar account row.
	 * @param booking_package_schedule $schedule       Schedule instance.
	 * @param bool                     $forUpdate      Whether to lock rows with FOR UPDATE (call inside a transaction).
	 * @return array<string, mixed>|WP_Error
	 */
	private function resolveRescheduleContext($calendarKey, $bookingKey, $newScheduleKey, $account, $schedule, $forUpdate) {
		global $wpdb;
		$lock = $forUpdate ? ' FOR UPDATE' : '';
		$customersTable = $wpdb->prefix . 'booking_package_booked_customers';
		$schedulesTable = $wpdb->prefix . 'booking_package_schedules';

		$wpdb->last_error = '';
		$customer = $wpdb->get_row(
			$wpdb->prepare("SELECT * FROM `{$customersTable}` WHERE `key` = %d{$lock};", array(intval($bookingKey))),
			ARRAY_A
		);
		if ($wpdb->last_error !== '') {
			return $this->makeError('DB_QUERY_FAILED', 'Failed to load booking record for rescheduling.', 500, 'bookingKey', 'Retry the operation; if the issue persists, check database health.');
		}
		if (!is_array($customer) || empty($customer['key']) || intval($customer['accountKey'] ?? 0) !== intval($calendarKey)) {
			return $this->makeError('BOOKING_NOT_FOUND', 'The requested booking was not found on this calendar.', 404, 'bookingKey', 'Verify calendarKey and bookingKey via list-bookings.');
		}
		if (isset($customer['type']) && (string) $customer['type'] === 'hotel') {
			return $this->makeError('HOTEL_NOT_SUPPORTED', 'Rescheduling is only supported for Day calendar bookings.', 400, 'bookingKey', 'Hotel bookings must be changed from the Booking Package admin screen.');
		}
		$currentStatus = strtolower((string) ($customer['status'] ?? 'pending'));
		if ($currentStatus === 'canceled') {
			return $this->makeError('BOOKING_CANCELED', 'A canceled booking cannot be rescheduled.', 409, 'bookingKey', 'Choose an active (pending or approved) booking.');
		}

		$oldScheduleKey = intval($customer['scheduleKey'] ?? 0);
		if ($oldScheduleKey === intval($newScheduleKey)) {
			return $this->makeError('SAME_SCHEDULE_SLOT', 'The booking is already assigned to the requested schedule slot.', 400, 'newScheduleKey', 'Choose a different newScheduleKey from get-availability.');
		}

		$sourceKey = intval($calendarKey);
		if (isset($account['schedulesSharing']) && intval($account['schedulesSharing']) === 1 && !empty($account['targetSchedules'])) {
			$sourceKey = intval($account['targetSchedules']);
		}

		$wpdb->last_error = '';
		$newRow = $wpdb->get_row(
			$wpdb->prepare("SELECT * FROM `{$schedulesTable}` WHERE `key` = %d{$lock};", array(intval($newScheduleKey))),
			ARRAY_A
		);
		if ($wpdb->last_error !== '') {
			return $this->makeError('DB_QUERY_FAILED', 'Failed to load target schedule slot for rescheduling.', 500, 'newScheduleKey', 'Retry the operation; if the issue persists, check database health.');
		}
		if (!is_array($newRow) || intval($newRow['accountKey'] ?? 0) !== $sourceKey || (string) ($newRow['status'] ?? '') !== 'open') {
			return $this->makeError('SCHEDULE_NOT_FOUND', 'The requested schedule slot was not found on this calendar.', 404, 'newScheduleKey', 'Call get-availability to obtain a valid open scheduleKey.');
		}
		if ((string) ($newRow['stop'] ?? 'false') === 'true') {
			return $this->makeError('SCHEDULE_STOPPED', 'The requested schedule slot is paused and cannot accept bookings.', 409, 'newScheduleKey', 'Choose an open, non-paused slot from get-availability.');
		}

		$applicantCount = max(1, intval($customer['applicantCount'] ?? 1));
		$oldStart = intval($customer['scheduleUnixTime'] ?? 0);
		$newStart = intval($newRow['unixTime']);

		$oldWindow = $this->computeRescheduleSlotWindow($oldStart, $customer, $account, $schedule, false);
		$newWindow = $this->computeRescheduleSlotWindow($newStart, $customer, $account, $schedule, true);
		$courseTime = intval($newWindow['courseMinutes']);

		$newRows = $this->fetchRescheduleSlotRows($sourceKey, $newWindow['windowStart'], $newWindow['windowEnd'], $forUpdate, $newWindow['inclusiveEnd']);
		if (is_wp_error($newRows)) {
			return $newRows;
		}
		$newHasStart = false;
		foreach ($newRows as $nr) {
			if (intval($nr['key']) === intval($newScheduleKey)) {
				$newHasStart = true;
			}
			if ((string) ($nr['stop'] ?? 'false') === 'true') {
				$isStartSlot = (intval($nr['key']) === intval($newScheduleKey));
				return $this->makeError(
					'SCHEDULE_STOPPED',
					$isStartSlot
						? 'The requested schedule slot is paused and cannot accept bookings.'
						: 'A schedule slot within the requested time range is paused.',
					409,
					'newScheduleKey',
					'Choose a slot whose entire service and preparation duration is open.'
				);
			}
		}
		if (!$newHasStart) {
			return $this->makeError('SCHEDULE_NOT_FOUND', 'The requested schedule slot was not found on this calendar.', 404, 'newScheduleKey', 'Call get-availability to obtain a valid open scheduleKey.');
		}
		$oldRows = $this->fetchRescheduleSlotRows($sourceKey, $oldWindow['windowStart'], $oldWindow['windowEnd'], $forUpdate, $oldWindow['inclusiveEnd']);
		if (is_wp_error($oldRows)) {
			return $oldRows;
		}

		$rowsByKey = array();
		$deltas = array();
		foreach ($oldRows as $or) {
			$k = intval($or['key']);
			$rowsByKey[$k] = $or;
			$deltas[$k] = (isset($deltas[$k]) ? $deltas[$k] : 0) + $applicantCount;
		}
		foreach ($newRows as $nr) {
			$k = intval($nr['key']);
			$rowsByKey[$k] = $nr;
			$deltas[$k] = (isset($deltas[$k]) ? $deltas[$k] : 0) - $applicantCount;
		}

		$updates = array();
		foreach ($deltas as $k => $delta) {
			if ($delta === 0) {
				continue;
			}
			$row = $rowsByKey[$k];
			$prevRemainder = intval($row['remainder']);
			$targetRemainder = $prevRemainder + $delta;
			if ($delta < 0) {
				if ((string) ($row['stop'] ?? 'false') === 'true') {
					return $this->makeError('SCHEDULE_STOPPED', 'A schedule slot within the requested time range is paused.', 409, 'newScheduleKey', 'Choose a slot whose entire service duration is open.');
				}
				if ($targetRemainder < 0) {
					return $this->makeError(
						'INSUFFICIENT_CAPACITY',
						sprintf('The requested time range lacks capacity for %d applicant(s).', $applicantCount),
						409,
						'newScheduleKey',
						'Choose another slot with enough remaining capacity from get-availability.'
					);
				}
			} else {
				$targetRemainder = min(intval($row['capacity']), $targetRemainder);
			}
			$updates[$k] = array('prev' => $prevRemainder, 'next' => $targetRemainder, 'delta' => $delta);
		}

		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none') ? $account['timezone'] : 'UTC';
		$tz = $this->createDateTimeZone($tzName);
		$currencyUpper = (isset($customer['currency']) && is_string($customer['currency']) && trim($customer['currency']) !== '') ? strtoupper(trim($customer['currency'])) : $this->getSiteCurrencyUpper();
		$currencyLower = strtolower($currencyUpper);

		$oldPricing = $this->computeBookingPricingDetails($customer, $account, $schedule, false);
		$oldTotalMinor = intval($oldPricing['totalMinor']);
		$newCustomerView = $customer;
		$newCustomerView['scheduleCost'] = intval($newRow['cost'] ?? 0);
		$newPricing = $this->computeBookingPricingDetails($newCustomerView, $account, $schedule, true);
		$newTotalMinor = intval($newPricing['totalMinor']);
		$diffMinor = $newTotalMinor - $oldTotalMinor;
		$hasStoredTaxes = (isset($customer['taxes']) && is_string($customer['taxes']) && trim($customer['taxes']) !== '');

		$oldSlotRow = null;
		foreach ($oldRows as $or) {
			if (intval($or['key']) === $oldScheduleKey) {
				$oldSlotRow = $or;
			}
		}
		$oldSlot = array(
			'scheduleKey'      => $oldScheduleKey,
			'startIso'         => ($oldStart > 0) ? (new DateTimeImmutable('@' . $oldStart))->setTimezone($tz)->format(DateTimeInterface::ATOM) : null,
			'title'            => isset($customer['scheduleTitle']) ? (string) $customer['scheduleTitle'] : '',
			'costMinor'        => intval($customer['scheduleCost'] ?? 0),
			'costFormatted'    => $this->formatSignedMinorAmount(intval($customer['scheduleCost'] ?? 0), $currencyLower, $schedule),
			'remainderBefore'  => is_array($oldSlotRow) ? intval($oldSlotRow['remainder']) : null,
			'remainderAfter'   => (is_array($oldSlotRow) && isset($updates[$oldScheduleKey])) ? intval($updates[$oldScheduleKey]['next']) : (is_array($oldSlotRow) ? intval($oldSlotRow['remainder']) : null),
		);
		$newSlot = array(
			'scheduleKey'      => intval($newScheduleKey),
			'startIso'         => (new DateTimeImmutable('@' . $newStart))->setTimezone($tz)->format(DateTimeInterface::ATOM),
			'title'            => isset($newRow['title']) ? (string) $newRow['title'] : '',
			'costMinor'        => intval($newRow['cost'] ?? 0),
			'costFormatted'    => $this->formatSignedMinorAmount(intval($newRow['cost'] ?? 0), $currencyLower, $schedule),
			'remainderBefore'  => intval($newRow['remainder']),
			'remainderAfter'   => isset($updates[intval($newScheduleKey)]) ? intval($updates[intval($newScheduleKey)]['next']) : intval($newRow['remainder']),
		);

		return array(
			'customer'          => $customer,
			'newRow'            => $newRow,
			'oldScheduleKey'    => $oldScheduleKey,
			'oldSlotUnixTime'   => $oldStart,
			'newSlotUnixTime'   => $newStart,
			'applicantCount'    => $applicantCount,
			'courseTime'        => $courseTime,
			'oldRows'           => $oldRows,
			'newRows'           => $newRows,
			'updates'           => $updates,
			'oldSlot'           => $oldSlot,
			'newSlot'           => $newSlot,
			'currency'          => $currencyUpper,
			'oldTotalMinor'     => $oldTotalMinor,
			'newTotalMinor'     => $newTotalMinor,
			'diffMinor'         => $diffMinor,
			'newTaxes'          => $newPricing['taxes'],
			'hasStoredTaxes'    => $hasStoredTaxes,
			'newPreparation'    => $newWindow['preparation'],
			'oldTotalFormatted' => $this->formatSignedMinorAmount($oldTotalMinor, $currencyLower, $schedule),
			'newTotalFormatted' => $this->formatSignedMinorAmount($newTotalMinor, $currencyLower, $schedule),
			'diffFormatted'     => $this->formatSignedMinorAmount($diffMinor, $currencyLower, $schedule),
			'previousStatus'    => $currentStatus,
		);
	}

	/**
	 * Build deterministic state-snapshot hash for reschedule confirmationToken validation.
	 *
	 * @param array<string, mixed> $params Base request parameters.
	 * @param array<string, mixed> $ctx    Resolved reschedule context.
	 * @return string
	 */
	private function buildRescheduleSnapshotHash($params, $ctx) {
		$normalizeSlots = static function ($rows) {
			$out = array();
			foreach ((array) $rows as $r) {
				if (!is_array($r)) {
					continue;
				}
				$out[] = array(
					'key'       => intval($r['key'] ?? 0),
					'unixTime'  => intval($r['unixTime'] ?? 0),
					'cost'      => intval($r['cost'] ?? 0),
					'remainder' => intval($r['remainder'] ?? 0),
					'stop'      => (string) ($r['stop'] ?? 'false'),
				);
			}
			return $out;
		};

		$snapshot = array(
			'calendarKey'      => intval($params['calendarKey']),
			'bookingKey'       => intval($params['bookingKey']),
			'oldScheduleKey'   => intval($ctx['oldScheduleKey']),
			'oldSlotUnixTime'  => intval($ctx['oldSlotUnixTime']),
			'newScheduleKey'   => intval($params['newScheduleKey']),
			'newSlotUnixTime'  => intval($ctx['newSlotUnixTime']),
			'applicantCount'   => intval($ctx['applicantCount']),
			'courseTime'       => intval($ctx['courseTime']),
			'oldTotalMinor'    => intval($ctx['oldTotalMinor']),
			'newTotalMinor'    => intval($ctx['newTotalMinor']),
			'oldSlotCostMinor' => intval($ctx['oldSlot']['costMinor'] ?? 0),
			'newSlotCostMinor' => intval($ctx['newSlot']['costMinor'] ?? 0),
			'sendEmail'        => !empty($params['sendEmail']),
			'oldSlots'         => $normalizeSlots($ctx['oldRows']),
			'newSlots'         => $normalizeSlots($ctx['newRows']),
		);
		return hash('sha256', (string) wp_json_encode($snapshot));
	}

	/**
	 * Phase 4 Admin: Reschedule a Day calendar booking to another open schedule slot (two-step confirmation, atomic).
	 *
	 * dryRun=true returns an impact preview and a short-lived confirmationToken without changing data.
	 * dryRun=false requires confirmationToken and idempotencyKey and runs inside a DB transaction with row locks.
	 *
	 * @param array<string, mixed> $input   Request input.
	 * @param string               $channel 'abilities' or 'rest'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function adminRescheduleBooking($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$calendarKey = isset($input['calendarKey']) ? intval($input['calendarKey']) : 0;
		$bookingKey = isset($input['bookingKey']) ? intval($input['bookingKey']) : 0;
		$newScheduleKey = isset($input['newScheduleKey']) ? intval($input['newScheduleKey']) : 0;
		$idempotencyKey = isset($input['idempotencyKey']) && is_string($input['idempotencyKey']) ? trim($input['idempotencyKey']) : '';
		$auditMeta = array(
			'calendar_key'    => $calendarKey,
			'booking_key'     => $bookingKey,
			'schedule_key'    => $newScheduleKey,
			'idempotency_key' => $idempotencyKey,
		);

		$failAndLog = function ($err) use ($channel, $startTime, $auditMeta) {
			$this->logOutcome($channel, 'booking-package/admin-reschedule-booking', 'admin', $startTime, $err, $auditMeta);
			return $err;
		};

		if (!self::isKillSwitchEnabled()) {
			return $failAndLog($this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.'));
		}
		if (!is_user_logged_in()) {
			return $failAndLog($this->makeError('AUTHENTICATION_REQUIRED', 'Authentication is required for admin booking rescheduling.', 401, null, 'Authenticate with WordPress Application Passwords.'));
		}
		if ($this->setting->verifyPermissionRules('updateBooking') !== true) {
			return $failAndLog($this->makeError('INSUFFICIENT_PERMISSION', 'Your account lacks permission to reschedule bookings.', 403, null, 'Use an administrator, manager, or editor account.'));
		}
		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_admin_booking_write'] !== 1) {
			return $failAndLog($this->makeError(
				'FEATURE_DISABLED',
				'Admin booking write access is disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration and Admin Booking Write in General Settings > AI Agent.'
			));
		}

		$dryRun = $this->parseOptionalBooleanParam($input, 'dryRun', false);
		if (is_wp_error($dryRun)) {
			return $failAndLog($dryRun);
		}
		$sendEmail = $this->parseOptionalBooleanParam($input, 'sendEmail', false);
		if (is_wp_error($sendEmail)) {
			return $failAndLog($sendEmail);
		}
		if ($bookingKey <= 0) {
			return $failAndLog($this->makeError('INVALID_BOOKING_KEY', 'bookingKey must be a positive integer.', 400, 'bookingKey', 'Provide a valid bookingKey from list-bookings.'));
		}
		if ($newScheduleKey <= 0) {
			return $failAndLog($this->makeError('INVALID_SCHEDULE_KEY', 'newScheduleKey must be a positive integer.', 400, 'newScheduleKey', 'Provide a valid open scheduleKey from get-availability.'));
		}

		$schedule = $this->createSchedule();
		$resolved = $this->resolveAuthorizedCalendar($calendarKey, 'admin', $schedule);
		if (is_wp_error($resolved)) {
			return $failAndLog($resolved);
		}
		$account = $resolved['account'];
		$calType = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		if ($calType !== 'day') {
			return $failAndLog($this->makeError('HOTEL_NOT_SUPPORTED', 'Rescheduling is only supported on Day calendars.', 400, 'calendarKey', 'Hotel bookings must be changed from the Booking Package admin screen.'));
		}

		$targetSpec = array(
			'calendarKey'    => $calendarKey,
			'bookingKey'     => $bookingKey,
			'newScheduleKey' => $newScheduleKey,
			'sendEmail'      => $sendEmail,
		);
		$paramsHash = hash('sha256', (string) wp_json_encode($targetSpec));

		if ($dryRun === true) {
			$ctx = $this->resolveRescheduleContext($calendarKey, $bookingKey, $newScheduleKey, $account, $schedule, false);
			if (is_wp_error($ctx)) {
				return $failAndLog($ctx);
			}

			$impact = array(
				'oldSlot'                  => $ctx['oldSlot'],
				'newSlot'                  => $ctx['newSlot'],
				'applicantCount'           => $ctx['applicantCount'],
				'courseTimeMinutes'        => $ctx['courseTime'],
				'currency'                 => $ctx['currency'],
				'oldTotalMinor'            => $ctx['oldTotalMinor'],
				'oldTotalFormatted'        => $ctx['oldTotalFormatted'],
				'newTotalMinor'            => $ctx['newTotalMinor'],
				'newTotalFormatted'        => $ctx['newTotalFormatted'],
				'priceDifferenceMinor'     => $ctx['diffMinor'],
				'priceDifferenceFormatted' => $ctx['diffFormatted'],
			);

			$snapshotHash = $this->buildRescheduleSnapshotHash($targetSpec, $ctx);
			$issued = $this->issueConfirmationToken('admin-reschedule-booking', $calendarKey, $snapshotHash, array('paramsHash' => $paramsHash));
			$preview = array_merge(
				array(
					'schemaVersion'     => '1.0',
					'status'            => 'dry_run',
					'dryRun'            => true,
					'confirmationToken' => $issued['token'],
					'expiresAtIso'      => $issued['expiresAtIso'],
					'calendarKey'       => $calendarKey,
					'bookingKey'        => $bookingKey,
					'previousStatus'    => $ctx['previousStatus'],
					'sendEmail'         => $sendEmail,
				),
				$impact,
				array(
					'nextAction' => array(
						'instruction' => 'Present oldSlot, newSlot, and priceDifferenceMinor to the human operator, obtain explicit confirmation, then call again with dryRun=false, confirmationToken, and a unique idempotencyKey. The price difference is informational; no payment or refund is processed.',
					),
				)
			);
			$this->logOutcome($channel, 'booking-package/admin-reschedule-booking', 'admin', $startTime, $preview, array_merge($auditMeta, array(
				'summary' => array('dryRun' => true, 'oldScheduleKey' => $ctx['oldScheduleKey'], 'newScheduleKey' => $newScheduleKey, 'priceDifferenceMinor' => $ctx['diffMinor']),
			)));
			return $preview;
		}

		$replayFast = $this->checkPhase3IdempotentReplayFastPath(
			'booking-package/admin-reschedule-booking',
			$channel,
			'admin',
			$startTime,
			$idempotencyKey,
			array_merge($targetSpec, array('dryRun' => false)),
			$auditMeta
		);
		if ($replayFast !== null) {
			return $replayFast;
		}

		$confirmationToken = isset($input['confirmationToken']) && is_string($input['confirmationToken']) ? trim($input['confirmationToken']) : '';
		if ($confirmationToken === '') {
			return $failAndLog($this->makeError(
				'CONFIRMATION_TOKEN_INVALID',
				'confirmationToken is required when dryRun is false.',
				400,
				'confirmationToken',
				'Run with dryRun=true first to obtain a confirmationToken, then retry with dryRun=false.'
			));
		}

		$canonical = array_merge($targetSpec, array('dryRun' => false));

		return $this->executePhase3IdempotentWrite(
			'booking-package/admin-reschedule-booking',
			$channel,
			'admin',
			$startTime,
			$idempotencyKey,
			$canonical,
			$auditMeta,
			function () use ($confirmationToken, $calendarKey, $bookingKey, $newScheduleKey, $targetSpec, $paramsHash, $sendEmail, $schedule, $account) {
				global $wpdb;
				$tokenRecord = $this->inspectConfirmationToken($confirmationToken, 'admin-reschedule-booking', $calendarKey, $paramsHash);
				if (is_wp_error($tokenRecord)) {
					return $tokenRecord;
				}

				$customersTable = $wpdb->prefix . 'booking_package_booked_customers';
				$schedulesTable = $wpdb->prefix . 'booking_package_schedules';

				$txStarted = $wpdb->query('START TRANSACTION');
				if ($txStarted === false) {
					return $this->makeError('RESCHEDULE_FAILED', 'Failed to start database transaction for rescheduling.', 500, 'bookingKey', 'Retry with a fresh dryRun=true to obtain a new confirmationToken.');
				}

				$txFinished = false;
				try {
					$ctx = $this->resolveRescheduleContext($calendarKey, $bookingKey, $newScheduleKey, $account, $schedule, true);
					if (is_wp_error($ctx)) {
						$wpdb->query('ROLLBACK');
						$txFinished = true;
						return $ctx;
					}

					$lockedSnapshotHash = $this->buildRescheduleSnapshotHash($targetSpec, $ctx);
					if (!isset($tokenRecord['targetHash']) || !is_string($tokenRecord['targetHash']) || !hash_equals($tokenRecord['targetHash'], $lockedSnapshotHash)) {
						$wpdb->query('ROLLBACK');
						$txFinished = true;
						delete_transient((string) $tokenRecord['transientKey']);
						return new WP_Error(
							'RESCHEDULE_STATE_CHANGED',
							'Booking or schedule state has changed since the dry-run preview was generated.',
							array(
								'status'               => 409,
								'field'                => 'confirmationToken',
								'recoveryHint'         => 'Run with dryRun=true again to obtain an updated preview and a fresh confirmationToken.',
								'skipIdempotencyStore' => true,
							)
						);
					}

					delete_transient((string) $tokenRecord['transientKey']);

					$applicantCount = intval($ctx['applicantCount']);
					foreach ($ctx['updates'] as $slotKey => $upd) {
						$res = $wpdb->query($wpdb->prepare(
							"UPDATE `{$schedulesTable}` SET `remainder` = %d WHERE `key` = %d AND `status` = 'open';",
							array(intval($upd['next']), intval($slotKey))
						));
						if ($res === false) {
							throw new RuntimeException('Failed to update remaining capacity.');
						}
					}

					$oldScheduleKey = intval($ctx['oldScheduleKey']);
					$oldBcRes = $wpdb->query($wpdb->prepare(
						"UPDATE `{$schedulesTable}` SET `bookingCount` = GREATEST(0, COALESCE(`bookingCount`, 0) - %d) WHERE `key` = %d AND `status` = 'open';",
						array($applicantCount, $oldScheduleKey)
					));
					if ($oldBcRes === false) {
						throw new RuntimeException('Failed to decrement booking count on the previous slot.');
					}
					$bcRes = $wpdb->query($wpdb->prepare(
						"UPDATE `{$schedulesTable}` SET `bookingCount` = COALESCE(`bookingCount`, 0) + %d WHERE `key` = %d AND `status` = 'open';",
						array($applicantCount, intval($newScheduleKey))
					));
					if ($bcRes === false) {
						throw new RuntimeException('Failed to increment booking count on the new slot.');
					}

					$newRow = $ctx['newRow'];
					$updateData = array(
						'scheduleUnixTime' => intval($newRow['unixTime']),
						'scheduleWeek'     => intval($newRow['weekKey']),
						'scheduleTitle'    => (string) $newRow['title'],
						'scheduleCost'     => intval($newRow['cost']),
						'scheduleKey'      => intval($newRow['key']),
						'preparation'      => (string) wp_json_encode($ctx['newPreparation']),
					);
					$updateFormats = array('%d', '%d', '%s', '%d', '%d', '%s');
					if (!empty($ctx['hasStoredTaxes'])) {
						$updateData['taxes'] = (string) wp_json_encode($ctx['newTaxes']);
						$updateFormats[] = '%s';
					}

					$bookingUpdate = $wpdb->update(
						$customersTable,
						$updateData,
						array('key' => intval($bookingKey)),
						$updateFormats,
						array('%d')
					);
					if ($bookingUpdate === false || intval($bookingUpdate) < 1) {
						throw new RuntimeException('Failed to update the booking record.');
					}

					$txCommitted = $wpdb->query('COMMIT');
					if ($txCommitted === false) {
						throw new RuntimeException('Failed to commit reschedule transaction.');
					}
					$txFinished = true;
				} catch (Throwable $e) {
					if (!$txFinished) {
						$wpdb->query('ROLLBACK');
					}
					return $this->makeError('RESCHEDULE_FAILED', 'Failed to reschedule the booking; no changes were applied.', 500, 'bookingKey', 'Retry with a fresh dryRun=true to obtain a new confirmationToken.');
				}

				$emailSent = false;
				if ($sendEmail) {
					$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none') ? $account['timezone'] : 'UTC';
					try {
						$this->withScheduleContext(
							array('accountKey' => $calendarKey, 'sendEmail' => 1, 'reload' => 0),
							$tzName,
							function () use ($schedule, $calendarKey, $bookingKey) {
								$method = new ReflectionMethod($schedule, 'createEmailMessage');
								return $method->invoke($schedule, $calendarKey, 'booking_updated_notification', $bookingKey);
							}
						);
						$emailSent = true;
					} catch (Throwable $e) {
						$emailSent = false;
					}
				}

				return array(
					'schemaVersion'            => '1.0',
					'status'                   => 'rescheduled',
					'dryRun'                   => false,
					'calendarKey'              => $calendarKey,
					'bookingKey'               => $bookingKey,
					'previousStatus'           => $ctx['previousStatus'],
					'bookingStatus'            => $ctx['previousStatus'],
					'oldSlot'                  => $ctx['oldSlot'],
					'newSlot'                  => $ctx['newSlot'],
					'applicantCount'           => $ctx['applicantCount'],
					'currency'                 => $ctx['currency'],
					'oldTotalMinor'            => $ctx['oldTotalMinor'],
					'oldTotalFormatted'        => $ctx['oldTotalFormatted'],
					'newTotalMinor'            => $ctx['newTotalMinor'],
					'newTotalFormatted'        => $ctx['newTotalFormatted'],
					'priceDifferenceMinor'     => $ctx['diffMinor'],
					'priceDifferenceFormatted' => $ctx['diffFormatted'],
					'sendEmail'                => $sendEmail,
					'emailSent'                => $emailSent,
					'auditSummary'             => array(
						'oldScheduleKey'       => $ctx['oldScheduleKey'],
						'newScheduleKey'       => intval($newScheduleKey),
						'priceDifferenceMinor' => $ctx['diffMinor'],
						'sendEmail'            => $sendEmail,
					),
				);
			}
		);
	}

	/**
	 * Phase 3 Calendar Settings: Create or update calendar schedule slots (capacity, remainder, stop, title, deadlineTime).
	 *
	 * @param array<string, mixed> $input   Request input.
	 * @param string               $channel 'abilities' or 'rest'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function adminUpsertSchedule($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$calendarKey = isset($input['calendarKey']) ? intval($input['calendarKey']) : 0;
		$idempotencyKey = isset($input['idempotencyKey']) && is_string($input['idempotencyKey']) ? trim($input['idempotencyKey']) : '';
		$auditMeta = array('calendar_key' => $calendarKey, 'idempotency_key' => $idempotencyKey);

		$failAndLog = function ($err) use ($channel, $startTime, $auditMeta) {
			$this->logOutcome($channel, 'booking-package/admin-upsert-schedule', 'admin', $startTime, $err, $auditMeta);
			return $err;
		};

		$access = $this->checkAdminScheduleWritePermission();
		if (is_wp_error($access)) {
			return $failAndLog($access);
		}

		$rawSlots = null;
		if (isset($input['slots']) && is_array($input['slots'])) {
			$rawSlots = $input['slots'];
		} else {
			$singleSlot = array();
			foreach (array('scheduleKey', 'date', 'hour', 'min', 'minute', 'title', 'capacity', 'rooms', 'remainder', 'stop', 'paused', 'deadlineTime', 'bookingDeadlineMinutes', 'cost', 'nightlyRate') as $fKey) {
				if (array_key_exists($fKey, $input)) {
					$singleSlot[$fKey] = $input[$fKey];
				}
			}
			$rawSlots = array($singleSlot);
		}

		if (empty($rawSlots) || count($rawSlots) > 50) {
			return $failAndLog($this->makeError('INVALID_SLOTS', 'Provide between 1 and 50 schedule slot definitions.', 400, 'slots', 'Provide a valid slot or slots array (1-50 entries).'));
		}

		$canonical = array(
			'calendarKey' => $calendarKey,
			'slots'       => $rawSlots,
		);

		return $this->executePhase3IdempotentWrite(
			'booking-package/admin-upsert-schedule',
			$channel,
			'admin',
			$startTime,
			$idempotencyKey,
			$canonical,
			$auditMeta,
			function () use ($calendarKey, $rawSlots) {
				global $wpdb;
				$schedule = $this->createSchedule();
				$resolved = $this->resolveAuthorizedCalendar($calendarKey, 'admin', $schedule);
				if (is_wp_error($resolved)) {
					return $resolved;
				}
				$account = $resolved['account'];
				$type = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
				$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
					? $account['timezone']
					: 'UTC';
				$tz = $this->createDateTimeZone($tzName);
				$schedulesTable = $wpdb->prefix . 'booking_package_schedules';

				$plans = array();
				foreach ($rawSlots as $idx => $slotIn) {
					if (!is_array($slotIn)) {
						return $this->makeError('INVALID_SLOT', 'Each slot entry must be an object.', 400, 'slots', 'Provide valid slot objects.');
					}
					$slotKey = isset($slotIn['scheduleKey']) ? intval($slotIn['scheduleKey']) : 0;
					$existingRow = null;

					if ($slotKey > 0) {
						$existingRow = $wpdb->get_row(
							$wpdb->prepare(
								"SELECT * FROM `{$schedulesTable}` WHERE `key` = %d AND `accountKey` = %d AND `status` = 'open';",
								array($slotKey, $calendarKey)
							),
							ARRAY_A
						);
						if (!is_array($existingRow)) {
							return $this->makeError('SCHEDULE_NOT_FOUND', sprintf('Schedule slot %d was not found on calendar %d.', $slotKey, $calendarKey), 404, 'scheduleKey', 'Inspect availability first to get valid scheduleKey values.');
						}
						$year = intval($existingRow['year']);
						$month = intval($existingRow['month']);
						$day = intval($existingRow['day']);
						$hour = intval($existingRow['hour']);
						$min = intval($existingRow['min']);
						$unixTime = intval($existingRow['unixTime']);

						if (isset($slotIn['date']) && is_string($slotIn['date']) && trim($slotIn['date']) !== '') {
							$reqDt = $this->parseStrictDate(trim($slotIn['date']), $tz);
							if ($reqDt === false || intval($reqDt->format('Y')) !== $year || intval($reqDt->format('n')) !== $month || intval($reqDt->format('j')) !== $day) {
								return $this->makeError('CANNOT_CHANGE_SLOT_TIME', 'Changing the date of an existing scheduleKey is not supported; delete and create a new slot instead.', 400, 'date', 'Omit date when updating an existing scheduleKey.');
							}
						}
					} else {
						$dateStr = isset($slotIn['date']) && is_string($slotIn['date']) ? trim($slotIn['date']) : '';
						$dt = $this->parseStrictDate($dateStr, $tz);
						if ($dt === false) {
							return $this->makeError('INVALID_DATE_FORMAT', 'date must be in YYYY-MM-DD format when scheduleKey is not provided.', 400, 'date', 'Provide date in YYYY-MM-DD format, e.g. 2026-12-25.');
						}
						$year = intval($dt->format('Y'));
						$month = intval($dt->format('n'));
						$day = intval($dt->format('j'));
						$hour = ($type === 'hotel') ? 0 : (isset($slotIn['hour']) ? intval($slotIn['hour']) : -1);
						$minRaw = array_key_exists('min', $slotIn) ? $slotIn['min'] : (array_key_exists('minute', $slotIn) ? $slotIn['minute'] : null);
						$min = ($type === 'hotel') ? 0 : (($minRaw !== null) ? intval($minRaw) : 0);
						if ($hour < 0 || $hour > 23 || $min < 0 || $min > 59) {
							return $this->makeError('INVALID_TIME', 'hour (0-23) and min (0-59) must be valid integers.', 400, 'hour', 'Specify hour (0-23) and min (0-59).');
						}
						$unixTime = $dt->setTime($hour, $min, 0)->getTimestamp();

						$existingRow = $wpdb->get_row(
							$wpdb->prepare(
								"SELECT * FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `unixTime` = %d AND `status` = 'open';",
								array($calendarKey, $unixTime)
							),
							ARRAY_A
						);
						if (is_array($existingRow)) {
							$slotKey = intval($existingRow['key']);
						}
					}

					$hasCapIn = ($type === 'hotel' && array_key_exists('rooms', $slotIn)) || array_key_exists('capacity', $slotIn);
					$rawCapIn = ($type === 'hotel' && array_key_exists('rooms', $slotIn)) ? $slotIn['rooms'] : (array_key_exists('capacity', $slotIn) ? $slotIn['capacity'] : null);
					$pauseFieldKey = array_key_exists('paused', $slotIn) ? 'paused' : 'stop';
					$hasDeadlineIn = array_key_exists('bookingDeadlineMinutes', $slotIn) || array_key_exists('deadlineTime', $slotIn);
					$rawDeadlineIn = array_key_exists('bookingDeadlineMinutes', $slotIn) ? $slotIn['bookingDeadlineMinutes'] : (array_key_exists('deadlineTime', $slotIn) ? $slotIn['deadlineTime'] : null);
					if (is_array($existingRow)) {
						$capacity = $hasCapIn ? intval($rawCapIn) : intval($existingRow['capacity']);
						if ($capacity < 0) {
							return $this->makeError('INVALID_CAPACITY', ($type === 'hotel' ? 'rooms' : 'capacity') . ' must be a non-negative integer.', 400, ($type === 'hotel' ? 'rooms' : 'capacity'), 'Provide a non-negative integer.');
						}
						if (array_key_exists('remainder', $slotIn)) {
							$remainder = intval($slotIn['remainder']);
						} else if ($hasCapIn) {
							$bookedDelta = max(0, intval($existingRow['capacity']) - intval($existingRow['remainder']));
							$remainder = max(0, $capacity - $bookedDelta);
						} else {
							$remainder = intval($existingRow['remainder']);
						}
						if ($remainder < 0 || $remainder > $capacity) {
							return $this->makeError('INVALID_REMAINDER', 'remainder must be between 0 and capacity.', 400, 'remainder', 'Set remainder between 0 and capacity.');
						}
						$title = array_key_exists('title', $slotIn) ? sanitize_text_field((string) $slotIn['title']) : (string) ($existingRow['title'] ?? '');
						$stopBool = $this->parseOptionalBooleanParam($slotIn, $pauseFieldKey, ((string) ($existingRow['stop'] ?? 'false') === 'true'));
						if (is_wp_error($stopBool)) {
							return $stopBool;
						}
						$deadlineTime = $hasDeadlineIn ? max(0, intval($rawDeadlineIn)) : max(0, intval($existingRow['deadlineTime'] ?? 0));
					} else {
						if (!$hasCapIn || intval($rawCapIn) < 0) {
							return $this->makeError('INVALID_CAPACITY', ($type === 'hotel' ? 'rooms' : 'capacity') . ' (>= 0) is required when creating a new schedule slot.', 400, ($type === 'hotel' ? 'rooms' : 'capacity'), 'Provide a non-negative integer.');
						}
						$capacity = intval($rawCapIn);
						$remainder = array_key_exists('remainder', $slotIn) ? intval($slotIn['remainder']) : $capacity;
						if ($remainder < 0 || $remainder > $capacity) {
							return $this->makeError('INVALID_REMAINDER', 'remainder must be between 0 and capacity.', 400, 'remainder', 'Set remainder between 0 and capacity.');
						}
						$title = isset($slotIn['title']) ? sanitize_text_field((string) $slotIn['title']) : '';
						$stopBool = $this->parseOptionalBooleanParam($slotIn, $pauseFieldKey, false);
						if (is_wp_error($stopBool)) {
							return $stopBool;
						}
						$deadlineTime = $hasDeadlineIn ? max(0, intval($rawDeadlineIn)) : 0;
					}

					$rawCostIn = ($type === 'hotel')
						? (array_key_exists('nightlyRate', $slotIn) ? $slotIn['nightlyRate'] : (array_key_exists('cost', $slotIn) ? $slotIn['cost'] : null))
						: null;
					$costOverride = ($type === 'hotel' && $rawCostIn !== null && is_numeric($rawCostIn)) ? max(0, intval($rawCostIn)) : null;

					$plans[] = array(
						'isUpdate'     => is_array($existingRow),
						'scheduleKey'  => $slotKey,
						'year'         => $year,
						'month'        => $month,
						'day'          => $day,
						'hour'         => $hour,
						'min'          => $min,
						'unixTime'     => $unixTime,
						'title'        => $title,
						'capacity'     => $capacity,
						'remainder'    => $remainder,
						'stop'         => $stopBool ? 'true' : 'false',
						'deadlineTime' => $deadlineTime,
						'costOverride' => $costOverride,
					);
				}

				$createdCount = 0;
				$updatedCount = 0;
				$resultingSlots = array();

				foreach ($plans as $plan) {
					$slotPayload = array(
						'hour'         => $plan['hour'],
						'min'          => $plan['min'],
						'title'        => $plan['title'],
						'capacity'     => $plan['capacity'],
						'remainder'    => $plan['remainder'],
						'stop'         => $plan['stop'],
						'deadlineTime' => $plan['deadlineTime'],
						'delete'       => 'false',
					);
					if ($plan['isUpdate']) {
						$slotPayload['key'] = $plan['scheduleKey'];
						$this->withScheduleContext(
							array(
								'accountKey'     => $calendarKey,
								'year'           => $plan['year'],
								'month'          => $plan['month'],
								'day'            => $plan['day'],
								'timeCount'      => 1,
								'publishingDate' => null,
								'schedule0'      => wp_slash((string) wp_json_encode($slotPayload)),
							),
							$tzName,
							function () use ($schedule) {
								$schedule->updateAccountSchedule();
							}
						);
						$updatedCount++;
					} else {
						$this->withScheduleContext(
							array(
								'accountKey'     => $calendarKey,
								'multipleDays'   => sprintf('%04d%02d%02d', $plan['year'], $plan['month'], $plan['day']),
								'timeCount'      => 1,
								'publishingDate' => null,
								'schedule0'      => wp_slash((string) wp_json_encode($slotPayload)),
							),
							$tzName,
							function () use ($schedule) {
								$schedule->addAccountSchedule();
							}
						);
						$createdCount++;
					}

					$savedRow = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT `key`, `accountKey`, `unixTime`, `year`, `month`, `day`, `hour`, `min`, `title`, `capacity`, `remainder`, `stop`, `deadlineTime`, `cost`, `status` FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `unixTime` = %d AND `status` = 'open';",
							array($calendarKey, $plan['unixTime'])
						),
						ARRAY_A
					);
					if (!is_array($savedRow)) {
						return $this->makeError('SCHEDULE_UPSERT_FAILED', 'Schedule slot could not be verified after write.', 500, 'slots', 'Retry with a new idempotencyKey.');
					}
					if ($plan['costOverride'] !== null) {
						$wpdb->update($schedulesTable, array('cost' => $plan['costOverride']), array('key' => intval($savedRow['key'])), array('%d'), array('%d'));
						$savedRow['cost'] = $plan['costOverride'];
					}

					$startIso = (new DateTimeImmutable('@' . intval($savedRow['unixTime'])))->setTimezone($tz)->format(DateTimeInterface::ATOM);
					$isPaused = ((string) ($savedRow['stop'] ?? 'false') === 'true');
					$dateIso = sprintf('%04d-%02d-%02d', intval($savedRow['year']), intval($savedRow['month']), intval($savedRow['day']));
					if ($type === 'hotel') {
						$resultingSlots[] = array(
							'scheduleKey' => intval($savedRow['key']),
							'calendarKey' => intval($savedRow['accountKey']),
							'date'        => $dateIso,
							'startIso'    => $startIso,
							'rooms'       => intval($savedRow['capacity']),
							'remainder'   => intval($savedRow['remainder']),
							'nightlyRate' => intval($savedRow['cost']),
							'paused'      => $isPaused,
							'status'      => (string) $savedRow['status'],
						);
					} else {
						$resultingSlots[] = array(
							'scheduleKey'            => intval($savedRow['key']),
							'calendarKey'            => intval($savedRow['accountKey']),
							'date'                   => $dateIso,
							'hour'                   => intval($savedRow['hour']),
							'min'                    => intval($savedRow['min']),
							'startIso'               => $startIso,
							'title'                  => (string) ($savedRow['title'] ?? ''),
							'capacity'               => intval($savedRow['capacity']),
							'remainder'              => intval($savedRow['remainder']),
							'paused'                 => $isPaused,
							'bookingDeadlineMinutes' => intval($savedRow['deadlineTime']),
							'status'                 => (string) $savedRow['status'],
						);
					}
				}

				return array(
					'schemaVersion' => '1.0',
					'status'        => 'upserted',
					'calendarKey'   => $calendarKey,
					'scheduleKey'   => (count($resultingSlots) === 1) ? $resultingSlots[0]['scheduleKey'] : 0,
					'createdCount'  => $createdCount,
					'updatedCount'  => $updatedCount,
					'count'         => count($resultingSlots),
					'schedules'     => $resultingSlots,
					'auditSummary'  => array('createdCount' => $createdCount, 'updatedCount' => $updatedCount),
				);
			}
		);
	}

	/**
	 * Phase 3 Calendar Settings: Two-stage schedule slot deletion.
	 *
	 * Stage 1 (dryRun=true, default): previews affected slots + active booking count and issues confirmationToken.
	 * Stage 2 (dryRun=false): requires confirmationToken, humanConfirmed=true, and idempotencyKey.
	 *
	 * @param array<string, mixed> $input   Request input.
	 * @param string               $channel 'abilities' or 'rest'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function adminDeleteSchedule($input, $channel = 'abilities') {
		$startTime = microtime(true);
		$input = is_array($input) ? $input : array();
		$calendarKey = isset($input['calendarKey']) ? intval($input['calendarKey']) : 0;
		$idempotencyKey = isset($input['idempotencyKey']) && is_string($input['idempotencyKey']) ? trim($input['idempotencyKey']) : '';
		$auditMeta = array('calendar_key' => $calendarKey, 'idempotency_key' => $idempotencyKey);

		$failAndLog = function ($err) use ($channel, $startTime, $auditMeta) {
			$this->logOutcome($channel, 'booking-package/admin-delete-schedule', 'admin', $startTime, $err, $auditMeta);
			return $err;
		};

		$access = $this->checkAdminScheduleWritePermission();
		if (is_wp_error($access)) {
			return $failAndLog($access);
		}

		$dryRun = $this->parseOptionalBooleanParam($input, 'dryRun', true);
		if (is_wp_error($dryRun)) {
			return $failAndLog($dryRun);
		}
		$cancelAffected = $this->parseOptionalBooleanParam($input, 'cancelAffectedBookings', false);
		if (is_wp_error($cancelAffected)) {
			return $failAndLog($cancelAffected);
		}
		$deletionType = isset($input['deletionType']) && is_string($input['deletionType']) ? strtolower(trim($input['deletionType'])) : 'incomplete';
		if (!in_array($deletionType, array('incomplete', 'perfect'), true)) {
			return $failAndLog($this->makeError('INVALID_DELETION_TYPE', 'deletionType must be incomplete or perfect.', 400, 'deletionType', 'Use incomplete (soft delete) or perfect (permanent row delete).'));
		}

		$schedule = $this->createSchedule();
		$resolved = $this->resolveAuthorizedCalendar($calendarKey, 'admin', $schedule);
		if (is_wp_error($resolved)) {
			return $failAndLog($resolved);
		}
		$account = $resolved['account'];
		$type = (isset($account['type']) && is_string($account['type']) && $account['type'] !== '') ? $account['type'] : 'day';
		$tzName = (isset($account['timezone']) && is_string($account['timezone']) && $account['timezone'] !== '' && $account['timezone'] !== 'none')
			? $account['timezone']
			: 'UTC';
		$tz = $this->createDateTimeZone($tzName);

		$requestedKeys = array();
		if (isset($input['scheduleKey']) && intval($input['scheduleKey']) > 0) {
			$requestedKeys[] = intval($input['scheduleKey']);
		}
		if (isset($input['scheduleKeys']) && is_array($input['scheduleKeys'])) {
			foreach ($input['scheduleKeys'] as $rk) {
				$rkInt = intval($rk);
				if ($rkInt > 0 && !in_array($rkInt, $requestedKeys, true)) {
					$requestedKeys[] = $rkInt;
				}
			}
		}

		$startDateStr = isset($input['startDate']) && is_string($input['startDate']) ? trim($input['startDate']) : '';
		$endDateStr = isset($input['endDate']) && is_string($input['endDate']) ? trim($input['endDate']) : '';
		$isRangeMode = (empty($requestedKeys) && $startDateStr !== '');

		if (empty($requestedKeys) && !$isRangeMode) {
			return $failAndLog($this->makeError(
				'MISSING_SCHEDULE_TARGET',
				'Provide scheduleKey, scheduleKeys, or startDate/endDate to specify slots for deletion.',
				400,
				'scheduleKey',
				'Inspect availability to choose scheduleKey(s) or specify a YYYY-MM-DD startDate/endDate range.'
			));
		}

		if ($dryRun === false) {
			if (empty($input['humanConfirmed']) || $input['humanConfirmed'] !== true) {
				return $failAndLog($this->makeError(
					'HUMAN_CONFIRMATION_REQUIRED',
					'Explicit human confirmation (humanConfirmed: true) is required when dryRun is false.',
					400,
					'humanConfirmed',
					'Present the dryRun=true impact preview to the user and set humanConfirmed=true after confirmation.'
				));
			}
			$sortedReqKeys = $requestedKeys;
			sort($sortedReqKeys);
			$replayFastSched = $this->checkPhase3IdempotentReplayFastPath(
				'booking-package/admin-delete-schedule',
				$channel,
				'admin',
				$startTime,
				$idempotencyKey,
				array(
					'calendarKey'            => $calendarKey,
					'mode'                   => $isRangeMode ? 'range' : 'keys',
					'requestedKeys'          => $sortedReqKeys,
					'startDate'              => $isRangeMode ? $startDateStr : '',
					'endDate'                => $isRangeMode ? ($endDateStr !== '' ? $endDateStr : $startDateStr) : '',
					'deletionType'           => $deletionType,
					'cancelAffectedBookings' => $cancelAffected,
					'dryRun'                 => false,
				),
				$auditMeta
			);
			if ($replayFastSched !== null) {
				return $replayFastSched;
			}
		}

		global $wpdb;
		$schedulesTable = $wpdb->prefix . 'booking_package_schedules';
		$customersTable = $wpdb->prefix . 'booking_package_booked_customers';
		$targetRows = array();
		$startDt = null;
		$endDt = null;

		if ($isRangeMode) {
			if ($endDateStr === '') {
				$endDateStr = $startDateStr;
			}
			$startDt = $this->parseStrictDate($startDateStr, $tz);
			$endDt = $this->parseStrictDate($endDateStr, $tz);
			if ($startDt === false || $endDt === false || $endDt < $startDt) {
				return $failAndLog($this->makeError('INVALID_DATE_RANGE', 'startDate and endDate must be valid YYYY-MM-DD dates with endDate >= startDate.', 400, 'startDate', 'Provide valid YYYY-MM-DD dates.'));
			}
			if ((intval($startDt->diff($endDt)->days) + 1) > 62) {
				return $failAndLog($this->makeError('DATE_RANGE_EXCEEDED', 'Date range for schedule deletion cannot exceed 62 days.', 400, 'endDate', 'Limit the range to at most 62 days.'));
			}
			$fromUnix = $startDt->setTime(0, 0, 0)->getTimestamp();
			$toUnix = $endDt->setTime(23, 59, 59)->getTimestamp();
			$targetRows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT `key`, `unixTime`, `year`, `month`, `day`, `hour`, `min`, `title`, `capacity`, `remainder` FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `status` = 'open' AND `unixTime` >= %d AND `unixTime` <= %d ORDER BY `unixTime` ASC;",
					array($calendarKey, $fromUnix, $toUnix)
				),
				ARRAY_A
			);
		} else {
			sort($requestedKeys);
			$placeholders = implode(',', array_fill(0, count($requestedKeys), '%d'));
			$params = array_merge(array($calendarKey), $requestedKeys);
			$targetRows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT `key`, `unixTime`, `year`, `month`, `day`, `hour`, `min`, `title`, `capacity`, `remainder` FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `status` = 'open' AND `key` IN ({$placeholders}) ORDER BY `unixTime` ASC;",
					$params
				),
				ARRAY_A
			);
		}

		if (empty($targetRows)) {
			return $failAndLog($this->makeError('SCHEDULE_NOT_FOUND', 'No open schedule slots matched the specified target.', 404, 'scheduleKey', 'Check availability first to confirm open scheduleKey values.'));
		}

		$targetKeys = array();
		$affectedSlots = array();
		foreach ($targetRows as $row) {
			$sk = intval($row['key']);
			$targetKeys[] = $sk;
			$affectedSlots[] = array(
				'scheduleKey' => $sk,
				'date'        => sprintf('%04d-%02d-%02d', intval($row['year']), intval($row['month']), intval($row['day'])),
				'startIso'    => (new DateTimeImmutable('@' . intval($row['unixTime'])))->setTimezone($tz)->format(DateTimeInterface::ATOM),
				'title'       => (string) ($row['title'] ?? ''),
				'capacity'    => intval($row['capacity']),
				'remainder'   => intval($row['remainder']),
			);
		}
		sort($targetKeys);

		// Count affected non-canceled bookings across target schedule slots.
		$affectedBookings = array();
		if ($isRangeMode && $type === 'hotel') {
			$fromUnix = $startDt->setTime(0, 0, 0)->getTimestamp();
			$toUnix = $endDt->setTime(23, 59, 59)->getTimestamp();
			// Stay-night overlap rule matching Schedule::deletePublishedSchedules(): at least one stay night falls in [fromUnix, toUnix] (check-out day itself is excluded).
			$affectedBookings = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT `key`, `cancellationToken` FROM `{$customersTable}` WHERE `accountKey` = %d AND `status` != 'canceled' AND `checkIn` <= %d AND `checkOut` > %d;",
					array($calendarKey, $toUnix, $fromUnix)
				),
				ARRAY_A
			);
		} elseif ($isRangeMode) {
			$fromUnix = $startDt->setTime(0, 0, 0)->getTimestamp();
			$toUnix = $endDt->setTime(23, 59, 59)->getTimestamp();
			// Match Schedule::deletePublishedSchedules() which cancels all non-canceled bookings in [fromUnix, toUnix] regardless of slot status.
			$affectedBookings = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT `key`, `cancellationToken` FROM `{$customersTable}` WHERE `accountKey` = %d AND `status` != 'canceled' AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d;",
					array($calendarKey, $fromUnix, $toUnix)
				),
				ARRAY_A
			);
		} else {
			$kPlaceholders = implode(',', array_fill(0, count($targetKeys), '%d'));
			$bParams = array_merge(array($calendarKey), $targetKeys);
			$affectedBookings = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT `key`, `cancellationToken`, `scheduleKey`, `applicantCount`, `checkIn`, `checkOut` FROM `{$customersTable}` WHERE `accountKey` = %d AND `status` != 'canceled' AND `scheduleKey` IN ({$kPlaceholders});",
					$bParams
				),
				ARRAY_A
			);
			if (!is_array($affectedBookings)) {
				$affectedBookings = array();
			}
			if (!$isRangeMode && $type === 'hotel') {
				// Hotel stays are stored on the check-in slot only; also detect stays that cover a targeted mid-stay night.
				$stayClauses = array();
				$stayParams = array($calendarKey);
				foreach ($targetRows as $stayRow) {
					$stayClauses[] = '(`checkIn` <= %d AND `checkOut` > %d)';
					$stayParams[] = intval($stayRow['unixTime']);
					$stayParams[] = intval($stayRow['unixTime']);
				}
				if (!empty($stayClauses)) {
					$stayBookings = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT `key`, `cancellationToken`, `scheduleKey`, `applicantCount`, `checkIn`, `checkOut` FROM `{$customersTable}` WHERE `accountKey` = %d AND `status` != 'canceled' AND (" . implode(' OR ', $stayClauses) . ");",
							$stayParams
						),
						ARRAY_A
					);
					$knownBookingKeys = array();
					foreach ($affectedBookings as $knownRow) {
						$knownBookingKeys[intval($knownRow['key'])] = true;
					}
					foreach ((array) $stayBookings as $stayBooking) {
						if (!isset($knownBookingKeys[intval($stayBooking['key'])])) {
							$knownBookingKeys[intval($stayBooking['key'])] = true;
							$affectedBookings[] = $stayBooking;
						}
					}
				}
			}
		}
		if ($isRangeMode) {
			// deletePublishedSchedules() also cancels bookings of calendars that share this calendar's schedules (schedulesSharing).
			$sharedKeys = array();
			foreach ((array) $schedule->getCalendarAccountsWithHavingSchedulesSharing($calendarKey) as $sharedAccount) {
				$sharedKey = isset($sharedAccount['key']) ? intval($sharedAccount['key']) : 0;
				if ($sharedKey > 0 && $sharedKey !== $calendarKey && !in_array($sharedKey, $sharedKeys, true)) {
					$sharedKeys[] = $sharedKey;
				}
			}
			if (!is_array($affectedBookings)) {
				$affectedBookings = array();
			}
			$sharedFrom = $startDt->setTime(0, 0, 0)->getTimestamp();
			$sharedTo = $endDt->setTime(23, 59, 59)->getTimestamp();
			foreach ($sharedKeys as $sharedKey) {
				if ($type === 'hotel') {
					$sharedSql = $wpdb->prepare(
						"SELECT `key`, `cancellationToken` FROM `{$customersTable}` WHERE `accountKey` = %d AND `status` != 'canceled' AND `checkIn` <= %d AND `checkOut` > %d;",
						array($sharedKey, $sharedTo, $sharedFrom)
					);
				} else {
					$sharedSql = $wpdb->prepare(
						"SELECT `key`, `cancellationToken` FROM `{$customersTable}` WHERE `accountKey` = %d AND `status` != 'canceled' AND `scheduleUnixTime` >= %d AND `scheduleUnixTime` <= %d;",
						array($sharedKey, $sharedFrom, $sharedTo)
					);
				}
				$sharedRows = $wpdb->get_results($sharedSql, ARRAY_A);
				foreach ((array) $sharedRows as $sharedRow) {
					$affectedBookings[] = $sharedRow;
				}
			}
		}
		$affectedBookingCount = is_array($affectedBookings) ? count($affectedBookings) : 0;

		$targetSpec = array(
			'calendarKey'            => $calendarKey,
			'mode'                   => $isRangeMode ? 'range' : 'keys',
			'targetKeys'             => $targetKeys,
			'startDate'              => $isRangeMode ? $startDt->format('Y-m-d') : '',
			'endDate'                => $isRangeMode ? $endDt->format('Y-m-d') : '',
			'deletionType'           => $deletionType,
			'cancelAffectedBookings' => $cancelAffected,
		);
		$targetHash = hash('sha256', (string) wp_json_encode($targetSpec));

		if ($dryRun === true) {
			$issued = $this->issueConfirmationToken('admin-delete-schedule', $calendarKey, $targetHash);
			$preview = array(
				'schemaVersion'         => '1.0',
				'status'                => 'dry_run',
				'dryRun'                => true,
				'confirmationToken'     => $issued['token'],
				'expiresAtIso'          => $issued['expiresAtIso'],
				'calendarKey'           => $calendarKey,
				'affectedScheduleCount' => count($targetKeys),
				'affectedScheduleKeys'  => $targetKeys,
				'affectedSlots'         => $affectedSlots,
				'affectedBookingCount'  => $affectedBookingCount,
				'hasActiveBookings'     => ($affectedBookingCount > 0),
				'deletionType'          => $deletionType,
				'cancelAffectedBookings' => $cancelAffected,
				'nextAction'            => array(
					'instruction' => 'Present the affected slots and booking impact to the human operator, obtain explicit confirmation, then call again with dryRun=false, confirmationToken, humanConfirmed=true, and a unique idempotencyKey.',
				),
			);
			$this->logOutcome($channel, 'booking-package/admin-delete-schedule', 'admin', $startTime, $preview, array_merge($auditMeta, array(
				'schedule_key' => (count($targetKeys) === 1) ? $targetKeys[0] : 0,
				'summary'      => array('dryRun' => true, 'affectedScheduleCount' => count($targetKeys), 'affectedBookingCount' => $affectedBookingCount),
			)));
			return $preview;
		}

		if (empty($input['humanConfirmed']) || $input['humanConfirmed'] !== true) {
			return $failAndLog($this->makeError(
				'HUMAN_CONFIRMATION_REQUIRED',
				'Explicit human confirmation (humanConfirmed: true) is required when dryRun is false.',
				400,
				'humanConfirmed',
				'Present the dryRun=true impact preview to the user and set humanConfirmed=true after confirmation.'
			));
		}

		$confirmationToken = isset($input['confirmationToken']) && is_string($input['confirmationToken']) ? trim($input['confirmationToken']) : '';
		$sortedReqKeysExec = $requestedKeys;
		sort($sortedReqKeysExec);
		$canonical = array(
			'calendarKey'            => $calendarKey,
			'mode'                   => $isRangeMode ? 'range' : 'keys',
			'requestedKeys'          => $sortedReqKeysExec,
			'startDate'              => $isRangeMode ? $startDateStr : '',
			'endDate'                => $isRangeMode ? ($endDateStr !== '' ? $endDateStr : $startDateStr) : '',
			'deletionType'           => $deletionType,
			'cancelAffectedBookings' => $cancelAffected,
			'dryRun'                 => false,
		);

		return $this->executePhase3IdempotentWrite(
			'booking-package/admin-delete-schedule',
			$channel,
			'admin',
			$startTime,
			$idempotencyKey,
			$canonical,
			array_merge($auditMeta, array('schedule_key' => (count($targetKeys) === 1) ? $targetKeys[0] : 0)),
			function () use ($confirmationToken, $calendarKey, $targetHash, $targetRows, $targetKeys, $affectedBookings, $affectedBookingCount, $isRangeMode, $startDt, $endDt, $deletionType, $cancelAffected, $type, $tzName, $schedule, $schedulesTable) {
				if ($affectedBookingCount > 0 && !$cancelAffected) {
					return $this->makeError(
						'SCHEDULE_HAS_ACTIVE_BOOKINGS',
						sprintf('Cannot delete schedule slot(s) because %d active booking(s) exist.', $affectedBookingCount),
						409,
						'scheduleKey',
						'Cancel affected bookings first or re-run dryRun=true with cancelAffectedBookings=true.'
					);
				}

				if (!$isRangeMode) {
					foreach ($targetRows as $preRow) {
						$recoverableCount = 0;
						if ($cancelAffected && $affectedBookingCount > 0) {
							$preKey = intval($preRow['key']);
							$preUnix = intval($preRow['unixTime']);
							foreach ((array) $affectedBookings as $preBooking) {
								$matchesSlot = (intval($preBooking['scheduleKey'] ?? 0) === $preKey);
								if (!$matchesSlot && $type === 'hotel') {
									$bCheckIn = intval($preBooking['checkIn'] ?? 0);
									$bCheckOut = intval($preBooking['checkOut'] ?? 0);
									if ($bCheckIn <= $preUnix && $bCheckOut > $preUnix) {
										$matchesSlot = true;
									}
								}
								if ($matchesSlot) {
									$recoverableCount += max(0, intval($preBooking['applicantCount'] ?? 1));
								}
							}
						}
						if (intval($preRow['capacity']) !== (intval($preRow['remainder']) + $recoverableCount)) {
							return $this->makeError(
								'SCHEDULE_HAS_ACTIVE_BOOKINGS',
								'One or more slots cannot be deleted because booked capacity remains reserved.',
								409,
								'scheduleKey',
								'Ensure remaining capacity matches total capacity or cancel active bookings first.'
							);
						}
					}
				}

				// Consume the confirmation token only after the 409 pre-check so a rejected call does not burn the token.
				$tokenCheck = $this->verifyAndConsumeConfirmationToken($confirmationToken, 'admin-delete-schedule', $calendarKey, $targetHash);
				if (is_wp_error($tokenCheck)) {
					return $tokenCheck;
				}

				$canceledBookingsCount = 0;
				if (!$isRangeMode) {
					if ($cancelAffected && $affectedBookingCount > 0) {
						foreach ((array) $affectedBookings as $bRow) {
							$bKey = intval($bRow['key']);
							$bTok = $this->ensureBookingCancellationToken($bKey, $bRow);
							$this->withScheduleContext(
								array('accountKey' => $calendarKey, 'sendEmail' => 0, 'refound' => 0, 'reload' => 0),
								$tzName,
								function () use ($schedule, $bKey, $bTok) {
									return $schedule->updateStatus($bKey, $bTok, 'canceled', true);
								}
							);
							$canceledBookingsCount++;
						}
					}

					// Group by Y-m-d because Schedule::updateAccountSchedule() reads $_POST['year'/'month'/'day'] for the batch.
					$byDate = array();
					foreach ($targetRows as $row) {
						$dateKey = sprintf('%04d-%02d-%02d', intval($row['year']), intval($row['month']), intval($row['day']));
						$byDate[$dateKey][] = $row;
					}
					foreach ($byDate as $dateRows) {
						$first = $dateRows[0];
						$postOverrides = array(
							'accountKey'     => $calendarKey,
							'year'           => intval($first['year']),
							'month'          => intval($first['month']),
							'day'            => intval($first['day']),
							'timeCount'      => count($dateRows),
							'publishingDate' => null,
						);
						foreach (array_values($dateRows) as $idx => $dRow) {
							$postOverrides['schedule' . $idx] = wp_slash((string) wp_json_encode(array(
								'key'    => intval($dRow['key']),
								'hour'   => intval($dRow['hour']),
								'min'    => intval($dRow['min']),
								'delete' => 'true',
							)));
						}
						$this->withScheduleContext($postOverrides, $tzName, function () use ($schedule) {
							$schedule->updateAccountSchedule();
						});
					}

					// Verify slots are no longer 'open' (e.g. if capacity !== remainder mismatch existed).
					global $wpdb;
					$placeholders = implode(',', array_fill(0, count($targetKeys), '%d'));
					$remainingOpen = intval($wpdb->get_var($wpdb->prepare(
						"SELECT COUNT(*) FROM `{$schedulesTable}` WHERE `accountKey` = %d AND `status` = 'open' AND `key` IN ({$placeholders});",
						array_merge(array($calendarKey), $targetKeys)
					)));
					if ($remainingOpen > 0) {
						return $this->makeError(
							'SCHEDULE_HAS_ACTIVE_BOOKINGS',
							'One or more slots could not be deleted because booked capacity remains reserved.',
							409,
							'scheduleKey',
							'Ensure remaining capacity matches total capacity or cancel active bookings first.'
						);
					}
				} else {
					$rangeRes = $this->withScheduleContext(
						array(
							'deletePublishedSchedules_from_month' => intval($startDt->format('n')),
							'deletePublishedSchedules_from_day'   => intval($startDt->format('j')),
							'deletePublishedSchedules_from_year'  => intval($startDt->format('Y')),
							'deletePublishedSchedules_to_month'   => intval($endDt->format('n')),
							'deletePublishedSchedules_to_day'     => intval($endDt->format('j')),
							'deletePublishedSchedules_to_year'    => intval($endDt->format('Y')),
							'delete_action'                       => 'delete',
							'deletionType'                        => $deletionType,
							'period'                              => 'period_within',
						),
						$tzName,
						function () use ($schedule, $calendarKey, $type) {
							return $schedule->deletePublishedSchedules($calendarKey, $type);
						}
					);
					if (!is_array($rangeRes) || (isset($rangeRes['status']) && $rangeRes['status'] !== 'success')) {
						return $this->makeError('SCHEDULE_DELETE_FAILED', 'Failed to delete schedule slots in the specified date range.', 500, 'startDate', 'Verify date range and retry.');
					}
					$canceledBookingsCount = $affectedBookingCount;
				}

				return array(
					'schemaVersion'         => '1.0',
					'status'                => 'deleted',
					'dryRun'                => false,
					'calendarKey'           => $calendarKey,
					'scheduleKey'           => (count($targetKeys) === 1) ? $targetKeys[0] : 0,
					'deletedScheduleCount'  => count($targetKeys),
					'deletedScheduleKeys'   => $targetKeys,
					'affectedBookingCount'  => $affectedBookingCount,
					'canceledBookingsCount' => $canceledBookingsCount,
					'deletionType'          => $deletionType,
					'auditSummary'          => array(
						'deletedScheduleCount'  => count($targetKeys),
						'canceledBookingsCount' => $canceledBookingsCount,
						'deletionType'          => $deletionType,
					),
				);
			}
		);
	}

	/**
	 * Register WordPress Ability categories.
	 *
	 * @return void
	 */
	public function registerAbilityCategories() {
		if (!self::isKillSwitchEnabled() || !function_exists('wp_register_ability_category')) {
			return;
		}

		wp_register_ability_category(
			'booking-package-booking',
			array(
				'label'       => 'Booking Package Booking',
				'description' => 'Discovery, availability, and two-stage booking abilities for Booking Package calendars.',
			)
		);

		wp_register_ability_category(
			'booking-package-admin',
			array(
				'label'       => 'Booking Package Admin',
				'description' => 'Administrative abilities for Booking Package.',
			)
		);
	}

	/**
	 * Permission callback shared by Phase 1 read Abilities.
	 *
	 * @param mixed $input Validated ability input.
	 * @return bool|WP_Error
	 */
	public function checkAbilityPermission($input = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use this ability.'
			);
		}

		$context = (is_array($input) && isset($input['context']) && $input['context'] === 'admin') ? 'admin' : 'public';
		if ($context === 'admin') {
			if (!is_user_logged_in()) {
				return $this->makeError(
					'AUTHENTICATION_REQUIRED',
					'Authentication is required for admin AI Agent read access.',
					401,
					'context',
					'Authenticate with an administrator, manager, or editor account, or use context=public.'
				);
			}
			if ($this->setting->verifyPermissionRules($this->prefix . 'getReservationData') !== true) {
				return $this->makeError(
					'INSUFFICIENT_PERMISSION',
					'Your account lacks permission for admin AI Agent read access.',
					403,
					'context',
					'Use an account with administrator, manager, or editor permissions, or use context=public.'
				);
			}
		} else if (!is_user_logged_in()) {
			$rateError = $this->enforcePublicIpRateLimit();
			if (is_wp_error($rateError)) {
				return $rateError;
			}
		}

		return true;
	}

	/**
	 * Permission callback shared by Phase 2A booking Abilities (prepare-booking / finalize-booking).
	 *
	 * @param mixed $input Validated ability input.
	 * @return bool|WP_Error
	 */
	public function checkBookingAbilityPermission($input = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use this ability.'
			);
		}

		$bookingContext = 'public';
		if (is_array($input)) {
			if (isset($input['bookingContext']) && is_string($input['bookingContext'])) {
				$bookingContext = trim($input['bookingContext']);
			} else if (isset($input['context']) && is_string($input['context'])) {
				$bookingContext = trim($input['context']);
			}
		}

		if ($bookingContext === 'admin') {
			if (!is_user_logged_in()) {
				return $this->makeError(
					'AUTHENTICATION_REQUIRED',
					'Authentication is required for admin booking creation.',
					401,
					'bookingContext',
					'Authenticate with an account with booking creation permission, or use bookingContext=public.'
				);
			}
			if ($this->setting->verifyPermissionRules('sendBooking') !== true) {
				return $this->makeError(
					'INSUFFICIENT_PERMISSION',
					'Your account lacks permission for admin booking creation.',
					403,
					'bookingContext',
					'Use an account with booking creation permission, or use bookingContext=public.'
				);
			}
		}

		return true;
	}

	/**
	 * Permission callback for public guest lookup Abilities.
	 *
	 * @param mixed $input Validated ability input.
	 * @return bool|WP_Error
	 */
	public function checkPublicGuestAbilityPermission($input = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use this ability.'
			);
		}
		if (!is_user_logged_in()) {
			$rateError = $this->enforcePublicIpRateLimit();
			if (is_wp_error($rateError)) {
				return $rateError;
			}
		}
		return true;
	}

	/**
	 * Permission callback for public guest cancellation Abilities (always rejects bookingContext=admin).
	 *
	 * @param mixed $input Validated ability input.
	 * @return bool|WP_Error
	 */
	public function checkPublicGuestCancelAbilityPermission($input = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use this ability.'
			);
		}
		$bookingContext = 'public';
		if (is_array($input)) {
			if (isset($input['bookingContext']) && is_string($input['bookingContext'])) {
				$bookingContext = trim($input['bookingContext']);
			} else if (isset($input['context']) && is_string($input['context'])) {
				$bookingContext = trim($input['context']);
			}
		}
		if ($bookingContext === 'admin') {
			return $this->makeError(
				'UNAUTHORIZED',
				'Admin booking context is not permitted on guest cancellation endpoints.',
				403,
				'bookingContext',
				'Use admin-cancel-booking with authenticated admin credentials, or omit bookingContext.'
			);
		}
		if (!is_user_logged_in()) {
			$rateError = $this->enforcePublicIpRateLimit();
			if (is_wp_error($rateError)) {
				return $rateError;
			}
		}
		return true;
	}

	/**
	 * Permission callback for admin-only reservation/customer read Abilities & REST endpoints.
	 *
	 * @param mixed $input Validated ability input or WP_REST_Request.
	 * @return bool|WP_Error
	 */
	public function checkAdminBookingsAbilityPermission($input = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use this ability.'
			);
		}

		if (!is_user_logged_in()) {
			return $this->makeError(
				'AUTHENTICATION_REQUIRED',
				'Authentication is required to view booked customer details.',
				401,
				null,
				'Authenticate with a WordPress administrator, manager, or editor account.'
			);
		}

		if ($this->setting->verifyPermissionRules($this->prefix . 'getReservationData') !== true) {
			return $this->makeError(
				'INSUFFICIENT_PERMISSION',
				'Your account lacks permission to view booked customer details.',
				403,
				null,
				'Use an account with administrator, manager, or editor permissions.'
			);
		}

		return true;
	}

	/**
	 * Permission callback for member self-service Abilities & REST endpoints.
	 *
	 * @param mixed $input Ability input or WP_REST_Request.
	 * @return bool|WP_Error
	 */
	public function checkMemberSelfServicePermission($input = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use member self-service.'
			);
		}
		if (!is_user_logged_in() || get_current_user_id() <= 0) {
			return $this->makeError(
				'AUTHENTICATION_REQUIRED',
				'Authentication is required for member self-service endpoints.',
				401,
				null,
				'Authenticate with WordPress Application Passwords (HTTP Basic Auth) or a logged-in session.'
			);
		}
		return true;
	}

	/**
	 * Permission callback for admin booking status update Abilities & REST endpoints.
	 *
	 * @param mixed $input Ability input or WP_REST_Request.
	 * @return bool|WP_Error
	 */
	public function checkAdminBookingStatusPermission($input = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.');
		}
		if (!is_user_logged_in()) {
			return $this->makeError('AUTHENTICATION_REQUIRED', 'Authentication is required for admin booking status updates.', 401, null, 'Authenticate with WordPress Application Passwords.');
		}
		if ($this->setting->verifyPermissionRules('updateStatus') !== true) {
			return $this->makeError('INSUFFICIENT_PERMISSION', 'Your account lacks permission to update booking status.', 403, null, 'Use an administrator, manager, or editor account.');
		}
		return true;
	}

	/**
	 * Permission callback for admin booking cancel/refund Abilities & REST endpoints.
	 *
	 * @param mixed $input Ability input or WP_REST_Request.
	 * @return bool|WP_Error
	 */
	public function checkAdminCancelBookingPermission($input = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.');
		}
		if (!is_user_logged_in()) {
			return $this->makeError('AUTHENTICATION_REQUIRED', 'Authentication is required for admin booking cancellation.', 401, null, 'Authenticate with WordPress Application Passwords.');
		}
		$params = ($input instanceof WP_REST_Request) ? $this->extractRestParams($input) : (is_array($input) ? $input : array());
		$allowRefund = $this->parseOptionalBooleanParam($params, 'allowRefund', false);
		$deleteRecord = $this->parseOptionalBooleanParam($params, 'deleteRecord', false);
		if ($allowRefund === true || $deleteRecord === true) {
			if ($this->setting->verifyPermissionRules('deleteBookingData') !== true) {
				return $this->makeError(
					'INSUFFICIENT_PERMISSION',
					'Only administrators or Booking Package managers can issue refunds or delete booking records.',
					403,
					$allowRefund === true ? 'allowRefund' : 'deleteRecord',
					'Use an administrator or booking_package_manager account.'
				);
			}
		} else if ($this->setting->verifyPermissionRules('updateStatus') !== true) {
			return $this->makeError('INSUFFICIENT_PERMISSION', 'Your account lacks permission to cancel bookings.', 403, null, 'Use an administrator, manager, or editor account.');
		}
		return true;
	}

	/**
	 * Permission callback for admin booking reschedule Abilities & REST endpoints (administrator/manager/editor only; members and guests rejected).
	 *
	 * @param mixed $input Ability input or WP_REST_Request.
	 * @return bool|WP_Error
	 */
	public function checkAdminRescheduleBookingPermission($input = null) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403, null, 'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT.');
		}
		if (!is_user_logged_in()) {
			return $this->makeError('AUTHENTICATION_REQUIRED', 'Authentication is required for admin booking rescheduling.', 401, null, 'Authenticate with WordPress Application Passwords.');
		}
		if ($this->setting->verifyPermissionRules('updateBooking') !== true) {
			return $this->makeError('INSUFFICIENT_PERMISSION', 'Your account lacks permission to reschedule bookings.', 403, null, 'Use an administrator, manager, or editor account.');
		}
		return true;
	}

	/** External calendar tools never inherit the dashboard switch or session. */
	private function checkCalendarPermission($feature) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError('FEATURE_DISABLED', 'AI Agent integration is disabled by site configuration.', 403);
		}
		if (!is_user_logged_in()) {
			return $this->makeError('AUTHENTICATION_REQUIRED', 'WordPress authentication is required for calendar settings.', 401);
		}
		if ($this->setting->verifyPermissionRules('calendarSettings') !== true) {
			return $this->makeError('INSUFFICIENT_PERMISSION', 'Calendar settings permission is required.', 403);
		}
		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings[$feature] !== 1) {
			return $this->makeError('FEATURE_DISABLED', 'This calendar operation is disabled in General Settings > AI Agent.', 403);
		}
		return true;
	}

	public function checkCalendarReadPermission($input = null) {
		return $this->checkCalendarPermission('ai_agent_admin_read');
	}

	public function checkAdminScheduleWritePermission($input = null) {
		return $this->checkCalendarPermission('ai_agent_admin_settings_write');
	}

	public function checkMemberSettingsWritePermission($input = null) {
		$access = $this->checkAdminScheduleWritePermission($input);
		if (is_wp_error($access)) {
			return $access;
		}
		if ($this->setting->verifyPermissionRules('updateMemberSetting') !== true) {
			return $this->makeError('INSUFFICIENT_PERMISSION', 'User account settings permission is required.', 403);
		}
		return true;
	}

	/**
	 * Validate AI Agent feature toggles for Phase 1 read ability execution context.
	 *
	 * @param string $context 'public' or 'admin'.
	 * @return true|WP_Error
	 */
	private function checkAbilityFeatureEnabled($context) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use this ability.'
			);
		}

		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration in General Settings > AI Agent.'
			);
		}

		if ($context === 'admin') {
			if ($settings['ai_agent_admin_read'] !== 1) {
				return $this->makeError(
					'FEATURE_DISABLED',
					'Admin read access for AI Agent is disabled in Booking Package General Settings.',
					403,
					'context',
					'Enable Admin Read Access in General Settings > AI Agent, or use context=public.'
				);
			}
			return true;
		}

		if ($settings['ai_agent_public_read'] !== 1) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'Public read access for AI Agent is disabled in Booking Package General Settings.',
				403,
				'context',
				'Enable Public Read Access in General Settings > AI Agent.'
			);
		}

		return true;
	}

	/** Convert legacy guest count rows before the Abilities API validates the map. */
	public function normalizeBookingGuests($input, $abilityName) {
		if ($abilityName !== 'booking-package/prepare-booking' || !is_array($input)) {
			return $input;
		}
		if (isset($input['guests']) && is_array($input['guests'])) {
			$input['guests'] = $this->guestCountMap($input['guests']);
		}
		if (isset($input['rooms']) && is_array($input['rooms'])) {
			foreach ($input['rooms'] as $index => $room) {
				if (is_array($room) && isset($room['guests']) && is_array($room['guests'])) {
					$input['rooms'][$index]['guests'] = $this->guestCountMap($room['guests']);
				}
			}
		}
		return $input;
	}

	private function guestCountMap($guests) {
		$counts = array();
		foreach ($guests as $key => $value) {
			if (is_array($value) && isset($value['number']) && !isset($value['index'])) {
				$key = $value['guestKey'] ?? $value['key'] ?? $key;
				if (!is_numeric($key)) {
					return $guests;
				}
				$value = $value['number'];
			}
			$counts[$key] = $value;
		}
		return $counts;
	}

	/**
	 * Register Phase 1 and Phase 2A WordPress Abilities (for Abilities API & MCP Adapter).
	 *
	 * @return void
	 */
	public function registerAbilities() {
		if (!self::isKillSwitchEnabled() || !function_exists('wp_register_ability')) {
			return;
		}

		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1) {
			return;
		}

		foreach (booking_package_AiAgentSchemas::getAbilitySchemas($settings) as $name => $args) {
			$permission = array($this, $args['permission_callback']);
			if ($args['execute_callback'] === 'executeAdminSettingsAbility') {
				// Bind the registered name and channel here, never from a request parameter.
				$args['permission_callback'] = function ($input = null) use ($name, $permission) {
					$start = microtime(true);
					$result = $permission($input);
					if (is_wp_error($result)) {
						$this->logOutcome('abilities', $name, 'admin', $start, $result);
					}
					return $result;
				};
				$args['execute_callback'] = function ($input = array()) use ($name) {
					return $this->executeAdminSettingsAbility($name, $input);
				};
			} else {
				$args['permission_callback'] = $permission;
				$args['execute_callback'] = array($this, $args['execute_callback']);
			}
			wp_register_ability($name, $args);
		}
	}

	/** The shared operations recheck the external feature and permission at execution. */
	private function executeAdminSettingsAbility($name, $input) {
		$start = microtime(true);
		$admin = $this->getAdminAssistant();
		$key = intval($input['calendarKey'] ?? 0);
		switch ($name) {
			case 'booking-package/admin-get-calendar-state':
				$result = $admin->getCalendarState($key, $input['startDate'] ?? '', $input['endDate'] ?? '', 'abilities');
				break;
			case 'booking-package/admin-bulk-upsert-schedules':
				$result = $admin->bulkUpsertSchedules($input, 'abilities');
				break;
			case 'booking-package/admin-manage-regular-holidays':
				$result = $admin->manageRegularHolidays($input, 'abilities');
				break;
			case 'booking-package/admin-bulk-upsert-services':
				$result = $admin->bulkUpsertServices($input, 'abilities');
				break;
			case 'booking-package/admin-bulk-add-form-fields':
				$result = $admin->bulkAddFormFields($input, 'abilities');
				break;
			case 'booking-package/admin-bulk-upsert-guests':
				$result = $admin->bulkUpsertGuests($input, 'abilities');
				break;
			case 'booking-package/admin-bulk-upsert-coupons':
				$result = $admin->bulkUpsertCoupons($input, 'abilities');
				break;
			case 'booking-package/admin-bulk-upsert-hotel-options':
				$result = $admin->bulkUpsertHotelOptions($input, 'abilities');
				break;
			case 'booking-package/admin-bulk-upsert-taxes':
				$result = $admin->bulkUpsertTaxes($input, 'abilities');
				break;
			case 'booking-package/admin-bulk-update-notifications':
				$result = $admin->bulkUpdateNotifications($input, 'abilities');
				break;
			case 'booking-package/admin-get-user-state':
				$result = $admin->getUserState('abilities');
				break;
			case 'booking-package/admin-bulk-update-user-form-fields':
				$result = $admin->bulkUpdateUserFormFields($input, 'abilities');
				break;
			case 'booking-package/admin-bulk-update-user-notifications':
				$result = $admin->bulkUpdateUserNotifications($input, 'abilities');
				break;
			case 'booking-package/admin-update-user-settings':
				$result = $admin->updateUserSettingsAi($input, 'abilities');
				break;
			default:
				$result = $this->makeError('INVALID_ABILITY', 'Unknown admin settings operation.', 400);
		}
		$this->logOutcome('abilities', $name, 'admin', $start, $result, array('calendar_key' => $key));
		return $result;
	}

	/**
	 * Execute callback for booking-package/list-calendars.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeListCalendarsAbility($input = array()) {
		$startTime = microtime(true);
		$context = (is_array($input) && isset($input['context']) && $input['context'] === 'admin') ? 'admin' : 'public';
		$gate = $this->checkAbilityFeatureEnabled($context);
		if (is_wp_error($gate)) {
			$this->logOutcome('abilities', 'booking-package/list-calendars', $context, $startTime, $gate);
			return $gate;
		}
		$res = $this->listCalendars($context);
		$this->logOutcome('abilities', 'booking-package/list-calendars', $context, $startTime, $res);
		return $res;
	}

	/**
	 * Execute callback for booking-package/get-calendar-context.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeGetCalendarContextAbility($input = array()) {
		$startTime = microtime(true);
		$calendarKey = (is_array($input) && isset($input['calendarKey'])) ? $input['calendarKey'] : 0;
		$context = (is_array($input) && isset($input['context']) && $input['context'] === 'admin') ? 'admin' : 'public';
		$gate = $this->checkAbilityFeatureEnabled($context);
		if (is_wp_error($gate)) {
			$this->logOutcome('abilities', 'booking-package/get-calendar-context', $context, $startTime, $gate, array('calendar_key' => intval($calendarKey)));
			return $gate;
		}
		$res = $this->getCalendarContext($calendarKey, $context);
		$this->logOutcome('abilities', 'booking-package/get-calendar-context', $context, $startTime, $res, array('calendar_key' => intval($calendarKey)));
		return $res;
	}

	/**
	 * Execute callback for booking-package/get-availability.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeGetAvailabilityAbility($input = array()) {
		$startTime = microtime(true);
		$calendarKey = (is_array($input) && isset($input['calendarKey'])) ? $input['calendarKey'] : 0;
		$startDate = (is_array($input) && isset($input['startDate'])) ? (string) $input['startDate'] : '';
		$endDate = (is_array($input) && isset($input['endDate'])) ? (string) $input['endDate'] : '';
		$onlyAvailable = (is_array($input) && array_key_exists('onlyAvailable', $input)) ? (bool) $input['onlyAvailable'] : true;
		$context = (is_array($input) && isset($input['context']) && $input['context'] === 'admin') ? 'admin' : 'public';
		$gate = $this->checkAbilityFeatureEnabled($context);
		if (is_wp_error($gate)) {
			$this->logOutcome('abilities', 'booking-package/get-availability', $context, $startTime, $gate, array('calendar_key' => intval($calendarKey)));
			return $gate;
		}
		$res = $this->getAvailability($calendarKey, $startDate, $endDate, $onlyAvailable, $context);
		$this->logOutcome('abilities', 'booking-package/get-availability', $context, $startTime, $res, array('calendar_key' => intval($calendarKey)));
		return $res;
	}

	/**
	 * Execute callback for booking-package/find-available-slots.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeFindAvailableSlotsAbility($input = array()) {
		$startTime = microtime(true);
		$in = is_array($input) ? $input : array();
		$calendarKey = isset($in['calendarKey']) ? $in['calendarKey'] : 0;
		$context = (isset($in['context']) && $in['context'] === 'admin') ? 'admin' : 'public';
		$gate = $this->checkAbilityFeatureEnabled($context);
		if (is_wp_error($gate)) {
			$this->logOutcome('abilities', 'booking-package/find-available-slots', $context, $startTime, $gate, array('calendar_key' => intval($calendarKey)));
			return $gate;
		}
		$res = $this->findAvailableSlots($in, $context);
		$this->logOutcome('abilities', 'booking-package/find-available-slots', $context, $startTime, $res, array('calendar_key' => intval($calendarKey)));
		return $res;
	}

	/**
	 * Execute callback for booking-package/guest-get-booking.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeGuestGetBookingAbility($input = array()) {
		return $this->guestGetBooking(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Execute callback for booking-package/guest-cancel-booking.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeGuestCancelBookingAbility($input = array()) {
		return $this->guestCancelBooking(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Execute callback for booking-package/list-bookings.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeListBookingsAbility($input = array()) {
		$startTime = microtime(true);
		$calendarKey = (is_array($input) && isset($input['calendarKey'])) ? $input['calendarKey'] : 0;
		$startDate = (is_array($input) && isset($input['startDate'])) ? (string) $input['startDate'] : '';
		$endDate = (is_array($input) && isset($input['endDate'])) ? (string) $input['endDate'] : $startDate;
		$status = (is_array($input) && isset($input['status'])) ? (string) $input['status'] : 'all';
		$limit = (is_array($input) && isset($input['limit'])) ? intval($input['limit']) : 100;
		$gate = $this->checkAbilityFeatureEnabled('admin');
		if (is_wp_error($gate)) {
			$this->logOutcome('abilities', 'booking-package/list-bookings', 'admin', $startTime, $gate, array('calendar_key' => intval($calendarKey)));
			return $gate;
		}
		$res = $this->listBookings($calendarKey, $startDate, $endDate, $status, $limit);
		$this->logOutcome('abilities', 'booking-package/list-bookings', 'admin', $startTime, $res, array('calendar_key' => intval($calendarKey)));
		return $res;
	}

	/**
	 * Execute callback for booking-package/prepare-booking.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executePrepareBookingAbility($input = array()) {
		return $this->prepareBooking(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Execute callback for booking-package/finalize-booking.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeFinalizeBookingAbility($input = array()) {
		return $this->finalizeBooking(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Execute callback for booking-package/member-list-bookings.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeMemberListBookingsAbility($input = array()) {
		$startTime = microtime(true);
		$in = is_array($input) ? $input : array();
		$status = isset($in['status']) ? (string) $in['status'] : 'all';
		$limit = isset($in['limit']) ? intval($in['limit']) : 20;
		$offset = isset($in['offset']) ? intval($in['offset']) : 0;
		$calendarKey = array_key_exists('calendarKey', $in) ? $in['calendarKey'] : null;
		$res = $this->memberListBookings($status, $limit, $offset, $calendarKey);
		$this->logOutcome('abilities', 'booking-package/member-list-bookings', 'member', $startTime, $res, array(
			'calendar_key' => ($calendarKey !== null) ? intval($calendarKey) : 0,
		));
		return $res;
	}

	/**
	 * Execute callback for booking-package/member-cancel-booking.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeMemberCancelBookingAbility($input = array()) {
		return $this->memberCancelBooking(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Execute callback for booking-package/admin-update-booking-status.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeAdminUpdateBookingStatusAbility($input = array()) {
		return $this->adminUpdateBookingStatus(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Execute callback for booking-package/admin-cancel-booking.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeAdminCancelBookingAbility($input = array()) {
		return $this->adminCancelBooking(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Execute callback for booking-package/admin-reschedule-booking.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeAdminRescheduleBookingAbility($input = array()) {
		return $this->adminRescheduleBooking(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Execute callback for booking-package/admin-upsert-schedule.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeAdminUpsertScheduleAbility($input = array()) {
		return $this->adminUpsertSchedule(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Execute callback for booking-package/admin-delete-schedule.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function executeAdminDeleteScheduleAbility($input = array()) {
		return $this->adminDeleteSchedule(is_array($input) ? $input : array(), 'abilities');
	}

	/**
	 * Register public Agent REST API routes.
	 *
	 * @return void
	 */
	public function registerRestRoutes() {
		$publicEnabled = self::isKillSwitchEnabled();
		$adminEnabled = self::isAdminKillSwitchEnabled();

		if ($adminEnabled) {
			register_rest_route(
				'booking-package/v1',
				'/admin-ai/schemas',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array($this, 'restGetAdminAiSchemas'),
					'permission_callback' => array($this, 'checkAdminDashboardRestPermission'),
				)
			);

			register_rest_route(
				'booking-package/v1',
				'/admin-ai/calendars',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array($this, 'restAdminAiListCalendars'),
					'permission_callback' => array($this, 'checkAdminDashboardRestPermission'),
				)
			);

			register_rest_route(
				'booking-package/v1',
				'/admin-ai/calendars/(?P<calendarKey>\d+)/state',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array($this, 'restAdminAiGetCalendarState'),
					'permission_callback' => array($this, 'checkAdminDashboardRestPermission'),
					'args'                => array(
						'calendarKey' => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'startDate'   => array(
							'required'          => false,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'endDate'     => array(
							'required'          => false,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				)
			);

			register_rest_route(
				'booking-package/v1',
				'/admin-ai/calendars/(?P<calendarKey>\d+)/schedules/bulk-upsert',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array($this, 'restAdminAiBulkUpsertSchedules'),
					'permission_callback' => array($this, 'checkAdminDashboardRestPermission'),
					'args'                => array(
						'calendarKey' => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					),
				)
			);

			foreach (array(
				'holidays/bulk'=>'manageRegularHolidays',
				'form-fields/bulk'=>'bulkAddFormFields',
				'services/bulk-upsert'=>'bulkUpsertServices',
				'guests/bulk-upsert'=>'bulkUpsertGuests',
				'coupons/bulk-upsert'=>'bulkUpsertCoupons',
				'hotel-options/bulk-upsert'=>'bulkUpsertHotelOptions',
				'taxes/bulk-upsert'=>'bulkUpsertTaxes',
				'notifications/bulk-update'=>'bulkUpdateNotifications',
			) as $path=>$method) {
				register_rest_route('booking-package/v1', '/admin-ai/calendars/(?P<calendarKey>\d+)/'.$path, array(
					'methods'=>WP_REST_Server::CREATABLE,
					'permission_callback'=>function ($request) {
						$access = $this->checkAdminDashboardRestPermission($request);
						if (is_wp_error($access)) {
							return $access;
						}
						if (!wp_verify_nonce((string)$request->get_header('X-WP-Nonce'), 'wp_rest')) {
							return $this->makeError('INVALID_NONCE', __('Reload the dashboard and try again.', 'booking-package'), 403);
						}
						if (PHP_SAPI !== 'cli' && (int)wp_validate_auth_cookie('', 'logged_in') !== get_current_user_id()) {
							return $this->makeError('AUTHENTICATION_REQUIRED', __('Sign in to WordPress.', 'booking-package'), 401);
						}
						return true;
					},
					'callback'=>function ($request) use ($method) {
						$params = $request->get_json_params();
						$params = is_array($params) ? $params : array();
						$params['calendarKey'] = intval($request->get_url_params()['calendarKey']);
						$result = $this->getAdminAssistant()->$method($params);
						return is_wp_error($result) ? $result : $this->createNoCacheRestResponse($result, 200);
					},
				));
			}

			register_rest_route(
				'booking-package/v1',
				'/admin-ai/calendars/(?P<calendarKey>\d+)/ai-generate',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => function ($request) {
						$access = $this->checkAdminDashboardRestPermission($request);
						if (is_wp_error($access)) {
							return $access;
						}
						if (!wp_verify_nonce((string) $request->get_header('X-WP-Nonce'), 'wp_rest')) {
							return $this->makeError('INVALID_NONCE', __('Reload the dashboard and try again.', 'booking-package'), 403);
						}
						if (PHP_SAPI !== 'cli' && (int) wp_validate_auth_cookie('', 'logged_in') !== get_current_user_id()) {
							return $this->makeError('AUTHENTICATION_REQUIRED', __('Sign in to WordPress.', 'booking-package'), 401);
						}
						return true;
					},
					'callback'            => function ($request) {
						$params = $this->extractRestParams($request);
						$params['calendarKey'] = intval($request->get_url_params()['calendarKey']);
						$result = $this->getAdminAssistant()->generateWithCloudAi($params);
						return is_wp_error($result) ? $result : $this->createNoCacheRestResponse($result, 200);
					},
				)
			);

			register_rest_route(
				'booking-package/v1',
				'/admin-ai/users/state',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array($this, 'restAdminAiGetUserState'),
					'permission_callback' => array($this, 'checkAdminDashboardRestPermission'),
				)
			);

			foreach (array(
				'form-fields/bulk'         => 'bulkUpdateUserFormFields',
				'notifications/bulk-update' => 'bulkUpdateUserNotifications',
				'settings/update'          => 'updateUserSettingsAi',
			) as $userPath => $userMethod) {
				register_rest_route(
					'booking-package/v1',
					'/admin-ai/users/' . $userPath,
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'permission_callback' => array($this, 'checkAdminDashboardRestWritePermission'),
						'callback'            => function ($request) use ($userMethod) {
							$params = $request->get_json_params();
							$params = is_array($params) ? $params : array();
							$result = $this->getAdminAssistant()->$userMethod($params);
							return is_wp_error($result) ? $result : $this->createNoCacheRestResponse($result, 200);
						},
					)
				);
			}

			register_rest_route(
				'booking-package/v1',
				'/admin-ai/users/ai-generate',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array($this, 'checkAdminDashboardRestWritePermission'),
					'callback'            => function ($request) {
						$params = $this->extractRestParams($request);
						$result = $this->getAdminAssistant()->generateUserWithCloudAi($params);
						return is_wp_error($result) ? $result : $this->createNoCacheRestResponse($result, 200);
					},
				)
			);

			register_rest_route(
				'booking-package/v1',
				'/admin-ai/onboarding',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array($this, 'restAdminAiUpdateOnboarding'),
					'permission_callback' => array($this, 'checkAdminOnboardingRestPermission'),
				)
			);
		}

		if (!$publicEnabled) {
			return;
		}

		register_rest_route(
			'booking-package/v1',
			'/agent',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array($this, 'restGetAgentGuide'),
				'permission_callback' => array($this, 'checkPublicRestPermission'),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/openapi.json',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array($this, 'restGetOpenApiSchema'),
				'permission_callback' => array($this, 'checkPublicRestPermission'),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/webmcp-schemas',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array($this, 'restGetWebMcpSchemas'),
				'permission_callback' => array($this, 'checkPublicRestPermission'),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array($this, 'restListCalendars'),
				'permission_callback' => array($this, 'checkPublicRestPermission'),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars/(?P<calendarKey>\d+)/context',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array($this, 'restGetCalendarContext'),
				'permission_callback' => array($this, 'checkPublicRestPermission'),
				'args'                => array(
					'calendarKey' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars/(?P<calendarKey>\d+)/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array($this, 'restGetAvailability'),
				'permission_callback' => array($this, 'checkPublicRestPermission'),
				'args'                => array(
					'calendarKey'   => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'startDate'     => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'endDate'       => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'onlyAvailable' => array(
						'required' => false,
						'default'  => true,
					),
				),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars/(?P<calendarKey>\d+)/available-slots',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array($this, 'restFindAvailableSlots'),
				'permission_callback' => array($this, 'checkPublicRestPermission'),
				'args'                => array(
					'calendarKey' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'startDate'   => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'endDate'     => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'timeFrom'    => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'timeTo'      => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/guest-bookings/lookup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restGuestGetBooking'),
				'permission_callback' => array($this, 'checkPublicRestPermission'),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/guest-bookings/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restGuestCancelBooking'),
				'permission_callback' => array($this, 'checkPublicBookingRestPermission'),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars/(?P<calendarKey>\d+)/bookings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array($this, 'restListBookings'),
				'permission_callback' => array($this, 'checkAdminBookingsAbilityPermission'),
				'args'                => array(
					'calendarKey' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'startDate'   => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'endDate'     => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'status'      => array(
						'required'          => false,
						'default'           => 'all',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'limit'       => array(
						'required'          => false,
						'default'           => 100,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/bookings/prepare',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restPrepareBooking'),
				'permission_callback' => array($this, 'checkPublicBookingRestPermission'),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/bookings/finalize',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restFinalizeBooking'),
				'permission_callback' => array($this, 'checkPublicBookingRestPermission'),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/me/bookings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array($this, 'restMemberListBookings'),
				'permission_callback' => array($this, 'checkMemberSelfServicePermission'),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/me/bookings/(?P<bookingKey>\d+)/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restMemberCancelBooking'),
				'permission_callback' => array($this, 'checkMemberSelfServicePermission'),
				'args'                => array(
					'bookingKey' => array('required' => true, 'sanitize_callback' => 'absint'),
				),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars/(?P<calendarKey>\d+)/bookings/(?P<bookingKey>\d+)/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restAdminUpdateBookingStatus'),
				'permission_callback' => array($this, 'checkAdminBookingStatusPermission'),
				'args'                => array(
					'calendarKey' => array('required' => true, 'sanitize_callback' => 'absint'),
					'bookingKey'  => array('required' => true, 'sanitize_callback' => 'absint'),
				),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars/(?P<calendarKey>\d+)/bookings/(?P<bookingKey>\d+)/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restAdminCancelBooking'),
				'permission_callback' => array($this, 'checkAdminCancelBookingPermission'),
				'args'                => array(
					'calendarKey' => array('required' => true, 'sanitize_callback' => 'absint'),
					'bookingKey'  => array('required' => true, 'sanitize_callback' => 'absint'),
				),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars/(?P<calendarKey>\d+)/bookings/(?P<bookingKey>\d+)/reschedule',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restAdminRescheduleBooking'),
				'permission_callback' => array($this, 'checkAdminRescheduleBookingPermission'),
				'args'                => array(
					'calendarKey' => array('required' => true, 'sanitize_callback' => 'absint'),
					'bookingKey'  => array('required' => true, 'sanitize_callback' => 'absint'),
				),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars/(?P<calendarKey>\d+)/schedules',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restAdminUpsertSchedule'),
				'permission_callback' => array($this, 'checkAdminScheduleWritePermission'),
				'args'                => array(
					'calendarKey' => array('required' => true, 'sanitize_callback' => 'absint'),
				),
			)
		);

		register_rest_route(
			'booking-package/v1',
			'/agent/calendars/(?P<calendarKey>\d+)/schedules/delete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array($this, 'restAdminDeleteSchedule'),
				'permission_callback' => array($this, 'checkAdminScheduleWritePermission'),
				'args'                => array(
					'calendarKey' => array('required' => true, 'sanitize_callback' => 'absint'),
				),
			)
		);
	}

	/**
	 * Permission and IP rate-limit check for public read Agent REST endpoints.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return bool|WP_Error
	 */
	public function checkPublicRestPermission($request) {
		if (!self::isKillSwitchEnabled()) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use this endpoint.'
			);
		}

		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_public_read'] !== 1) {
			return $this->makeError(
				'FEATURE_DISABLED',
				'Public AI Agent read endpoints are disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration and Public Read Access in General Settings > AI Agent.'
			);
		}

		if (!is_user_logged_in()) {
			$rateError = $this->enforcePublicIpRateLimit();
			if (is_wp_error($rateError)) {
				return $rateError;
			}
		}

		return true;
	}

	/**
	 * Permission and IP rate-limit check for public booking Agent REST endpoints.
	 *
	 * Always rejects bookingContext='admin' with 403 UNAUTHORIZED.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return bool|WP_Error
	 */
	public function checkPublicBookingRestPermission($request) {
		$startTime = microtime(true);
		$route = ($request instanceof WP_REST_Request) ? (string) $request->get_route() : '';
		if (strpos($route, '/guest-bookings/cancel') !== false) {
			$ability = 'booking-package/guest-cancel-booking';
		} else if (strpos($route, '/bookings/finalize') !== false) {
			$ability = 'booking-package/finalize-booking';
		} else {
			$ability = 'booking-package/prepare-booking';
		}

		if (!self::isKillSwitchEnabled()) {
			$err = $this->makeError(
				'FEATURE_DISABLED',
				'AI Agent integration is disabled by site configuration.',
				403,
				null,
				'Enable BOOKING_PACKAGE_ENABLE_AI_AGENT to use this endpoint.'
			);
			$this->logOutcome('rest', $ability, 'public', $startTime, $err);
			return $err;
		}

		$params = ($request instanceof WP_REST_Request) ? $this->extractRestParams($request) : array();
		$requestedContext = isset($params['bookingContext']) && is_string($params['bookingContext'])
			? trim($params['bookingContext'])
			: (isset($params['context']) && is_string($params['context']) ? trim($params['context']) : 'public');

		if ($requestedContext === 'admin') {
			$err = $this->makeError(
				'UNAUTHORIZED',
				'Admin booking context is not permitted on public REST endpoints.',
				403,
				'bookingContext',
				'Use WordPress Abilities API / MCP with authenticated admin credentials, or pass bookingContext=public.'
			);
			$this->logOutcome('rest', $ability, 'admin', $startTime, $err, array(
				'calendar_key'    => isset($params['calendarKey']) ? intval($params['calendarKey']) : 0,
				'idempotency_key' => isset($params['idempotencyKey']) ? (string) $params['idempotencyKey'] : '',
			));
			return $err;
		}

		$settings = $this->getSettings();
		if ($settings['ai_agent_enabled'] !== 1 || $settings['ai_agent_public_booking'] !== 1) {
			$err = $this->makeError(
				'FEATURE_DISABLED',
				'Public AI Agent booking endpoints are disabled in Booking Package General Settings.',
				403,
				null,
				'Enable AI Agent integration and Public Booking Creation in General Settings > AI Agent.'
			);
			$this->logOutcome('rest', $ability, $requestedContext, $startTime, $err);
			return $err;
		}

		if (!is_user_logged_in()) {
			$rateError = $this->enforcePublicIpRateLimit();
			if (is_wp_error($rateError)) {
				$this->logOutcome('rest', $ability, $requestedContext, $startTime, $rateError);
				return $rateError;
			}
		}

		return true;
	}

	/**
	 * Extract JSON or query/body params from a WP_REST_Request cleanly.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return array<string, mixed>
	 */
	private function extractRestParams($request) {
		$jsonParams = $request->get_json_params();
		if (is_array($jsonParams) && !empty($jsonParams)) {
			return $jsonParams;
		}
		$params = $request->get_params();
		return is_array($params) ? $params : array();
	}

	/**
	 * Enforce transient-based per-IP rate limit on unauthenticated REST requests.
	 *
	 * @return true|WP_Error
	 */
	private function enforcePublicIpRateLimit() {
		$limit = intval(apply_filters('booking_package_ai_agent_rate_limit_max', 60));
		$window = intval(apply_filters('booking_package_ai_agent_rate_limit_window', 60));
		if ($limit <= 0 || $window <= 0) {
			return true;
		}

		$ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0.0.0.0';
		if ($ip === '') {
			$ip = '0.0.0.0';
		}

		$transientKey = 'bp_ai_rl_' . md5($ip);
		$now = time();
		$bucket = get_transient($transientKey);

		if (!is_array($bucket) || !isset($bucket['reset']) || intval($bucket['reset']) <= $now) {
			set_transient(
				$transientKey,
				array(
					'count' => 1,
					'reset' => $now + $window,
				),
				$window
			);
			return true;
		}

		$count = isset($bucket['count']) ? intval($bucket['count']) + 1 : 1;
		$ttl = max(1, intval($bucket['reset']) - $now);
		set_transient(
			$transientKey,
			array(
				'count' => $count,
				'reset' => intval($bucket['reset']),
			),
			$ttl
		);

		if ($count > $limit) {
			return $this->makeError(
				'RATE_LIMITED',
				'Rate limit exceeded for public AI Agent requests.',
				429,
				'rateLimit',
				sprintf('Wait %d seconds before retrying.', $ttl)
			);
		}

		return true;
	}

	/**
	 * Build shared AI Agent guide metadata embedded in both /agent/openapi.json (x-booking-package-guide)
	 * and the legacy /agent discovery endpoint.
	 *
	 * @param array<string, mixed> $settings Normalized AI Agent settings.
	 * @param string               $baseUrl  Untrailingslashed base REST URL (/booking-package/v1/agent).
	 * @return array<string, mixed>
	 */
	private function buildAgentGuideMetadata($settings, $baseUrl) {
		$abilities = [];
		foreach (booking_package_AiAgentSchemas::getAbilitySchemas($settings) as $name => $schema) {
			if (in_array('public', $schema['meta']['scopes'] ?? [], true)) {
				$abilities[] = $name;
			}
		}
		$openapiUrl = $baseUrl . '/openapi.json';

		return array(
			'schemaVersion'     => '1.0',
			'service'           => 'Booking Package AI Agent API',
			'baseUrl'           => $baseUrl,
			'openapiUrl'        => $openapiUrl,
			'mcpEndpoint'       => function_exists('wp_register_ability') ? rest_url('mcp/mcp-adapter-default-server') : null,
			'abilities'         => $abilities,
			'capabilities'      => array(
				'onlinePaymentSupported'   => true,
				'acceptAgentPaymentTokens' => ($settings['ai_agent_accept_agent_payment_tokens'] === 1),
				'supportedTokenTypes'      => ($settings['ai_agent_accept_agent_payment_tokens'] === 1)
					? array('stripe_payment_intent', 'paypal_order', 'stripe_spt', 'agent_network_token')
					: array('stripe_payment_intent', 'paypal_order'),
				'pciRawCardRejected'       => true,
			),
			'authentication'    => array(
				'publicEndpoints'  => 'No authentication required for /openapi.json, /agent (legacy), /calendars, /context, /availability, /available-slots, /bookings/prepare, /bookings/finalize (with bookingContext=public), /guest-bookings/lookup, and /guest-bookings/cancel (guest lookup/cancel require bookingKey + cancellationToken/email on paid-plan calendars with cancellationOfBooking=1).',
				'openApiClients'   => 'Use the single OpenAPI URL ' . $openapiUrl . ' for public availability checks, custom REST API integrations, or OpenAPI-compatible AI clients (no authentication required for public availability & booking, or HTTP Basic Auth with WordPress Application Passwords for member self-service and admin management; use the MCP endpoint for MCP clients).',
				'memberEndpoints'  => 'WordPress Application Passwords (HTTP Basic Auth) or logged-in session required for GET /me/bookings and POST /me/bookings/{bookingKey}/cancel (own bookings only; refunds disallowed).',
				'adminEndpoints'   => 'WordPress Application Passwords (HTTP Basic Auth) with administrator, manager, or editor permissions required for GET /calendars/{calendarKey}/bookings, POST /calendars/{calendarKey}/bookings/{bookingKey}/status, POST /calendars/{calendarKey}/bookings/{bookingKey}/cancel (refund/delete restricted to admin/manager + paid plan), POST /calendars/{calendarKey}/bookings/{bookingKey}/reschedule (Day calendars only, two-step dryRun flow), POST /calendars/{calendarKey}/schedules, and POST /calendars/{calendarKey}/schedules/delete (both schedule routes require calendar settings permission).',
				'mcpEndpoint'      => 'WordPress MCP Adapter (/wp-json/mcp/mcp-adapter-default-server) requires WordPress Application Passwords (HTTP Basic Auth). Clients that only support OAuth or unauthenticated MCP should use these public REST endpoints instead.',
			),
			'instructionsForAi' => array(
				'bookingFlow'    => array(
					'1. Call GET /calendars to discover open calendars (calendarKey, type, timezone, currency). If multiple calendars exist, ask the user which calendar to use.',
					'2. Call GET /calendars/{calendarKey}/context to inspect services, guests, hotelOptions (for hotel calendars), payment methods, and required customerForm fields.',
					'3. Call GET /calendars/{calendarKey}/availability?startDate=YYYY-MM-DD&endDate=YYYY-MM-DD (or GET /calendars/{calendarKey}/available-slots with weekday/time/capacity/nights filters) to get bookable scheduleKey slots or hotel nights.',
					'4. Present the available choices from /context and /availability to the user and collect their explicit selections before preparing a quote: date/time or stay dates, services (for day calendars), guest types and counts, rooms and hotelOptions (for hotel calendars), paymentMethod (if multiple), and all required customerForm fields.',
					'5. Call POST /bookings/prepare only with the user-selected inputs to validate rules and obtain a short-lived quoteToken, authoritative pricing, and (if online payment is required) paymentRequired=true with paymentSession.',
					'6. Show the prepared summary (calendar, date/time or stay dates, selected services/options, guest breakdown, customer details, payment method, and total price) and ask for explicit confirmation. For online payments, complete browser checkout via paymentSession (to obtain paymentTokenType + paymentToken) or provide an authorized single-use agent token (stripe_spt / agent_network_token) with agentApprovalProof when enabled, then call POST /bookings/finalize with quoteToken, idempotencyKey, and humanConfirmed=true.',
				),
				'selectionRules' => array(
					'Never auto-select, assume, or default unspecified booking options on the user\'s behalf—including services, service sub-options (services[].options), guest types/counts, hotel rooms, hotelOptions, payment methods, or customerForm fields.',
					'When asking for guest counts, always display each guest type\'s selectable range (minCount to maxCount and choices from /context), per-choice price, required/optional flag, and remaining slot capacity.',
					'For day calendars, always list selectable services from /context. If a selected service has non-empty services[].options (hasOptions=true), always list all available sub-options (name, duration, cost, required flag) and ask the user to choose them before calling POST /bookings/prepare with services[].options.',
					'For hotel calendars, always ask the user for check-in/check-out dates, room count, guest types/counts per room (with selectable minCount to maxCount ranges), and applicable hotelOptions from /context before calling POST /bookings/prepare.',
					'Never invent or fill dummy/placeholder customerForm data (name, email, phone, address, etc.) unless the user explicitly instructs you to use specific test values.',
				),
				'guestFlow'      => array(
					'1. Guest booking lookup and cancellation are available ONLY on paid-plan calendars where cancellationOfBooking is enabled.',
					'2. Call POST /guest-bookings/lookup with bookingKey and either cancellationToken or the registered guest email address to inspect status, pricing, and canCancel eligibility.',
					'3. To cancel a guest booking, present the booking summary, obtain explicit user confirmation, and call POST /guest-bookings/cancel with bookingKey, cancellationToken or email, humanConfirmed=true, and a unique idempotencyKey (online refunds are never issued on guest paths).',
				),
				'memberFlow'     => array(
					'1. Call GET /me/bookings with the member\'s HTTP Basic Auth (WordPress Application Password) to inspect only their own bookings and canCancel eligibility.',
					'2. To cancel a member booking, confirm with the user and call POST /me/bookings/{bookingKey}/cancel with a unique idempotencyKey (allowRefund is always prohibited on member paths).',
				),
				'adminFlow'      => array(
					'1. To inspect reservations, call GET /calendars/{calendarKey}/bookings with administrator/manager/editor HTTP Basic Auth.',
					'2. To approve/pend/cancel a reservation without refund, call POST /calendars/{calendarKey}/bookings/{bookingKey}/status with status and idempotencyKey.',
					'3. To cancel/delete/refund a reservation, ALWAYS call POST /calendars/{calendarKey}/bookings/{bookingKey}/cancel with dryRun=true first, present the impact preview and confirmationToken to the human operator, then execute with dryRun=false, confirmationToken, humanConfirmed=true, and idempotencyKey.',
					'3b. To move a Day calendar booking to another open slot, ALWAYS call POST /calendars/{calendarKey}/bookings/{bookingKey}/reschedule with newScheduleKey and dryRun=true first to preview oldSlot, newSlot, and priceDifferenceMinor, then execute with dryRun=false, confirmationToken, and a unique idempotencyKey (hotel calendars and canceled bookings are rejected; price differences are informational only).',
					'4. To create or update schedule slots (capacity, remainder, stop, title), call POST /calendars/{calendarKey}/schedules with idempotencyKey and calendar settings permission.',
					'5. To delete schedule slots, ALWAYS call POST /calendars/{calendarKey}/schedules/delete with dryRun=true first to preview affected slots and bookings, then execute with dryRun=false, confirmationToken, humanConfirmed=true, and idempotencyKey.',
				),
				'errorHandling'  => 'If any request fails or is blocked (including permission errors, validation errors, online payment requirements, or client execution policy blocks), never assume or claim success. Report the exact error code, message, and recoveryHint to the user and guide them to adjust inputs or complete the booking on the site.',
			),
		);
	}

	/**
	 * REST callback: GET /booking-package/v1/agent (Legacy AI Agent discovery & usage guide; primary unified entry point is /agent/openapi.json)
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function restGetAgentGuide($request) {
		$settings = $this->getSettings();
		$baseUrl = untrailingslashit(rest_url('booking-package/v1/agent'));

		$guide = $this->buildAgentGuideMetadata($settings, $baseUrl);
		$guide['endpoints'] = array(
				array(
					'method'      => 'GET',
					'url'         => $baseUrl,
					'auth'        => 'public',
					'whenToUse'   => 'Legacy backward-compatible discovery endpoint. Prefer GET /agent/openapi.json as the single unified entry point.',
					'description' => 'Returns this legacy AI Agent discovery and usage guide (also embedded in /agent/openapi.json under x-booking-package-guide).',
				),
				array(
					'method'      => 'GET',
					'url'         => $baseUrl . '/openapi.json',
					'auth'        => 'public',
					'whenToUse'   => 'When integrating public availability checks, custom REST API clients, or OpenAPI-compatible AI clients (no authentication for public endpoints, or HTTP Basic Auth with WordPress Application Passwords for member/admin; use the MCP endpoint for MCP clients).',
					'example'     => array('url' => $baseUrl . '/openapi.json'),
					'description' => 'Returns the unified OpenAPI 3.1.0 schema covering all public (security: []), member, and admin (security: [{"basicAuth": []}]) endpoints.',
				),
				array(
					'method'      => 'GET',
					'url'         => $baseUrl . '/calendars',
					'auth'        => 'public',
					'whenToUse'   => 'When you need calendarKey, calendar type (day or hotel), timezone, or currency.',
					'example'     => array('url' => $baseUrl . '/calendars'),
					'description' => 'Lists open AI-enabled booking calendars.',
				),
				array(
					'method'      => 'GET',
					'url'         => $baseUrl . '/calendars/{calendarKey}/context',
					'auth'        => 'public',
					'whenToUse'   => 'Before preparing a booking, to get serviceKey, guestKey, payment methods, and required customerForm field IDs.',
					'example'     => array('url' => $baseUrl . '/calendars/1/context'),
					'description' => 'Returns booking rules, services, guests, options, payment methods, and required formFields.',
				),
				array(
					'method'      => 'GET',
					'url'         => $baseUrl . '/calendars/{calendarKey}/availability',
					'auth'        => 'public',
					'whenToUse'   => 'When checking open dates, time slots (scheduleKey), and remaining capacity for up to 62 days.',
					'params'      => array('startDate (YYYY-MM-DD)', 'endDate (YYYY-MM-DD, max 62 days)', 'onlyAvailable (bool, optional)'),
					'example'     => array('url' => $baseUrl . '/calendars/1/availability?startDate=2026-12-15&endDate=2026-12-15&onlyAvailable=false'),
					'description' => 'Returns bookable dates, slots, and remaining capacity.',
				),
				array(
					'method'      => 'GET',
					'url'         => $baseUrl . '/calendars/{calendarKey}/available-slots',
					'auth'        => 'public',
					'whenToUse'   => 'When searching for top matching bookable slots or hotel multi-night windows filtered by weekdays, timeFrom/timeTo, applicantCount, nights, or active serviceKeys.',
					'params'      => array('startDate', 'endDate (max 62 days)', 'weekdays (0..6)', 'timeFrom (HH:MM)', 'timeTo (HH:MM)', 'applicantCount (>=1)', 'nights (>=1, hotel)', 'serviceKeys', 'limit (1..50)'),
					'description' => 'Smart search returning top ranked available Day slots or Hotel check-in/check-out windows with totalMatched and truncated.',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/guest-bookings/lookup',
					'auth'        => 'public (bookingKey + cancellationToken or email; paid plan + cancellationOfBooking=1 required)',
					'whenToUse'   => 'When a guest wants to inspect an existing reservation without logging in (available only on paid-plan calendars with cancellationOfBooking enabled).',
					'description' => 'Verifies bookingKey with cancellationToken or email and returns sanitized booking summary and canCancel eligibility.',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/guest-bookings/cancel',
					'auth'        => 'public (bookingKey + cancellationToken or email; paid plan + cancellationOfBooking=1 required)',
					'whenToUse'   => 'When a guest confirms canceling an existing reservation without logging in (no online refunds).',
					'description' => 'Cancels a verified guest booking using humanConfirmed=true and idempotencyKey without issuing online refunds.',
				),
				array(
					'method'      => 'GET',
					'url'         => $baseUrl . '/calendars/{calendarKey}/bookings',
					'auth'        => 'admin (WordPress Application Passwords Basic Auth)',
					'whenToUse'   => 'When an administrator needs to inspect existing reservations, exact start times, services, and customer details.',
					'params'      => array('startDate (YYYY-MM-DD)', 'endDate (YYYY-MM-DD, optional)', 'status (all|pending|approved|canceled)', 'limit (1-200)'),
					'example'     => array(
						'url'     => $baseUrl . '/calendars/1/bookings?startDate=2026-12-15&endDate=2026-12-15',
						'headers' => array('Authorization' => 'Basic <base64(username:application_password)>'),
					),
					'description' => 'Lists booked reservations, start times, services, and customer details.',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/bookings/prepare',
					'auth'        => 'public (bookingContext=public)',
					'whenToUse'   => 'Only after presenting /context options and collecting the user\'s explicit choices (services, guests, hotel rooms/options, payment method, and required customerForm fields), to validate all inputs and get authoritative pricing and a quoteToken.',
					'example'     => array(
						'url'  => $baseUrl . '/bookings/prepare',
						'body' => array(
							'calendarKey'   => 1,
							'scheduleKey'   => 327509,
							'services'      => array(array('key' => 3, 'options' => array())),
							'guests'        => array('63' => 1, '64' => 1, '65' => 0),
							'customerForm'  => array('firstname' => 'Taro', 'lastname' => 'Test', 'email' => 'test@example.com'),
							'paymentMethod' => 'locally',
						),
					),
					'description' => 'Validates booking inputs and returns pricing and quoteToken without locking inventory.',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/bookings/finalize',
					'auth'        => 'public (bookingContext=public)',
					'whenToUse'   => 'Only after the user explicitly confirms the prepared quote summary and total price (and completes payment or supplies paymentTokenType + paymentToken when paymentRequired=true).',
					'example'     => array(
						'url'  => $baseUrl . '/bookings/finalize',
						'body' => array(
							'quoteToken'         => '<quoteToken from prepare>',
							'idempotencyKey'     => 'unique-request-key-001',
							'humanConfirmed'     => true,
							'paymentMethod'      => 'locally',
							'paymentTokenType'   => 'stripe_payment_intent',
							'paymentToken'       => '<optional when paymentRequired=true>',
							'agentApprovalProof' => array('protocol' => 'ap2', 'mandateId' => '<optional mandate id>'),
						),
					),
					'description' => 'Finalizes a prepared quote using quoteToken, idempotencyKey, humanConfirmed=true, and (for online payment) paymentTokenType + paymentToken (never raw card numbers/CVC).',
				),
				array(
					'method'      => 'GET',
					'url'         => $baseUrl . '/me/bookings',
					'auth'        => 'member (WordPress Application Passwords Basic Auth)',
					'whenToUse'   => 'When an authenticated member needs to view only their own reservations and cancellation eligibility.',
					'params'      => array('status (all|pending|approved|canceled)', 'limit (1-100)', 'offset (>=0)', 'calendarKey (optional)'),
					'description' => 'Lists reservations belonging to the authenticated current user.',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/me/bookings/{bookingKey}/cancel',
					'auth'        => 'member (WordPress Application Passwords Basic Auth)',
					'whenToUse'   => 'When an authenticated member confirms canceling their own reservation within allowed cancellation deadlines (no refunds).',
					'description' => 'Cancels an owned booking using idempotencyKey (allowRefund=false enforced).',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/calendars/{calendarKey}/bookings/{bookingKey}/status',
					'auth'        => 'admin (WordPress Application Passwords Basic Auth)',
					'whenToUse'   => 'When an administrator, manager, or editor updates booking status (pending, approved, or canceled without refund).',
					'description' => 'Updates booking status and syncs remaining capacity and notifications using idempotencyKey.',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/calendars/{calendarKey}/bookings/{bookingKey}/cancel',
					'auth'        => 'admin (WordPress Application Passwords Basic Auth)',
					'whenToUse'   => 'Destructive two-stage operation: call dryRun=true first to preview impact and get confirmationToken, then dryRun=false with confirmationToken, humanConfirmed=true, and idempotencyKey (refunds/delete require admin/manager + paid plan).',
					'description' => 'Cancels, optionally deletes, or optionally refunds a booking in two confirmed stages.',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/calendars/{calendarKey}/bookings/{bookingKey}/reschedule',
					'auth'        => 'admin (WordPress Application Passwords Basic Auth)',
					'whenToUse'   => 'When an administrator, manager, or editor moves an active Day calendar booking to another open schedule slot: call dryRun=true first to preview oldSlot, newSlot, and priceDifferenceMinor and get confirmationToken, then dryRun=false with confirmationToken and idempotencyKey.',
					'description' => 'Atomically reschedules a Day booking (row-locked transaction) and returns old/new slot details and price difference.',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/calendars/{calendarKey}/schedules',
					'auth'        => 'Calendar settings permission (WordPress Application Passwords Basic Auth)',
					'whenToUse'   => 'When an authorized calendar editor creates or updates schedule slots (capacity/rooms, remainder, paused, title, bookingDeadlineMinutes, nightlyRate).',
					'description' => 'Creates or updates calendar schedule slots using idempotencyKey.',
				),
				array(
					'method'      => 'POST',
					'url'         => $baseUrl . '/calendars/{calendarKey}/schedules/delete',
					'auth'        => 'Calendar settings permission (WordPress Application Passwords Basic Auth)',
					'whenToUse'   => 'Destructive two-stage operation: call dryRun=true first to preview affected slots and booking count, then dryRun=false with confirmationToken, humanConfirmed=true, and idempotencyKey.',
					'description' => 'Deletes schedule slots by scheduleKey(s) or date range in two confirmed stages.',
				),
		);

		return $this->createNoCacheRestResponse($guide);
	}

	private function hasGuestCancellation($calendarKeys) {
		$schedule = $this->createSchedule();
		$accounts = $schedule->getCalendarAccountListData('`key`, `status`, `aiAgentMode`, `cancellationOfBooking`');
		foreach ((array) $accounts as $account) {
			if ($calendarKeys && !in_array(intval($account['key']), $calendarKeys, true)) {
				continue;
			}
			if ($account['status'] !== 'open' || $this->normalizeAiAgentMode($account['aiAgentMode']) === 'disabled') {
				continue;
			}
			if (intval($account['isExtensionsValid'] ?? 0) === 1 && intval($account['cancellationOfBooking'] ?? 0) === 1) {
				return true;
			}
		}
		return false;
	}

	public function restGetWebMcpSchemas($request) {
		$settings = $this->getSettings();
		$tools = array();
		if ($settings['ai_agent_webmcp_enabled'] === 1) {
			$tools = booking_package_AiAgentSchemas::getWebMcpSchemas(
				$settings['ai_agent_public_booking'] === 1,
				$this->hasGuestCancellation(array())
			);
		}
		return $this->createNoCacheRestResponse(array('tools' => $tools), 200);
	}

	/**
	 * REST callback: GET /booking-package/v1/agent/openapi.json (Unified OpenAPI 3.1.0 schema & AI Agent guide)
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function restGetOpenApiSchema($request) {
		$settings = $this->getSettings();
		$baseUrl = untrailingslashit(rest_url('booking-package/v1/agent'));
		$guideMetadata = $this->buildAgentGuideMetadata($settings, $baseUrl);
		$siteName = trim((string) get_bloginfo('name'));
		if ($siteName === '') {
			$siteName = 'Booking Package Site';
		}

		$selectionRulesText = implode(' ', array(
			'MANDATORY SELECTION RULES:',
			'1) Never auto-select, assume, or default unspecified booking options on the user\'s behalf—including services, service sub-options (services[].options when hasOptions=true), guest types and counts, hotel rooms, hotelOptions, payment methods, or customerForm fields.',
			'2) Always call GET /calendars/{calendarKey}/context first. When asking for guest counts, always display each guest type\'s selectable range (guests[].minCount to guests[].maxCount and choices), per-choice price, required/optional flag, and remaining slot capacity.',
			'3) For day calendars, always list selectable services from /context; if a chosen service has hasOptions=true (non-empty services[].options), list all sub-options (name, duration, cost, required flag) and ask the user to choose before calling POST /bookings/prepare.',
			'4) For hotel calendars, always ask for check-in/check-out dates, room count, guest counts per room (with minCount to maxCount ranges), and applicable hotelOptions from /context before calling POST /bookings/prepare.',
			'5) Never invent or fill dummy/placeholder customerForm data (name, email, phone, address, etc.) unless the user explicitly provides test values.',
			'6) Before calling POST /bookings/finalize, always present the full prepared quote summary and authoritative total price returned by POST /bookings/prepare and obtain explicit human confirmation (humanConfirmed=true).',
		));

		$schema = array(
			'openapi'                 => '3.1.0',
			'info'                    => array(
				'title'       => sprintf('%s - Booking Package AI Agent API', $siteName),
				'version'     => '1.0.0',
				'description' => 'Unified Booking Package AI Agent API (public, member self-service, and admin booking/schedule management). '
					. 'AUTHENTICATION: Public booking operations (/calendars, /calendars/{calendarKey}/context, /calendars/{calendarKey}/availability, /calendars/{calendarKey}/available-slots, /bookings/prepare, /bookings/finalize, /guest-bookings/lookup, /guest-bookings/cancel) require NO WordPress login (security: []); guest booking lookup/cancel require bookingKey + cancellationToken or email and are restricted to paid-plan calendars with cancellationOfBooking=1 (no online refunds). '
					. 'Member self-service (/me/bookings, /me/bookings/{bookingKey}/cancel) and Admin operations (/calendars/{calendarKey}/bookings, /bookings/{bookingKey}/status, /bookings/{bookingKey}/cancel, /bookings/{bookingKey}/reschedule, /schedules, /schedules/delete) REQUIRE WordPress Application Passwords via HTTP Basic Auth (security: [{"basicAuth": []}]). '
					. 'ONLINE PAYMENTS: PCI raw card numbers/CVC are always rejected. When paymentRequired=true, complete browser checkout via paymentSession or submit an authorized payment token (supportedTokenTypes listed in x-booking-package-guide.capabilities). '
					. 'MEMBER FLOW: Call GET /me/bookings to inspect own bookings and canCancel eligibility; confirm with the user before calling POST /me/bookings/{bookingKey}/cancel with idempotencyKey (refunds are prohibited on member paths). '
					. 'ADMIN & DESTRUCTIVE OPERATIONS: POST /calendars/{calendarKey}/bookings/{bookingKey}/cancel, POST /calendars/{calendarKey}/bookings/{bookingKey}/reschedule, and POST /calendars/{calendarKey}/schedules/delete enforce a mandatory two-step flow: first call with dryRun=true to preview impact and obtain a short-lived confirmationToken, then re-call with dryRun=false, confirmationToken, humanConfirmed=true (cancel/delete), and a unique idempotencyKey. '
					. 'Public booking workflow: (1) GET /calendars, (2) GET /calendars/{calendarKey}/context, (3) GET /calendars/{calendarKey}/availability, '
					. '(4) POST /bookings/prepare after collecting all explicit user choices, (5) POST /bookings/finalize only after explicit user confirmation of the prepared summary and total price. '
					. 'ERROR HANDLING: Never assume or claim success on any error or policy block; report the exact error code, message, and recoveryHint. '
					. $selectionRulesText
					. ' Structured AI guidance, capabilities, authentication details, MCP endpoint, and enabled WordPress Abilities are embedded in x-booking-package-guide.',
			),
			'servers'                 => array(
				array(
					'url'         => $baseUrl,
					'description' => 'Booking Package AI Agent REST API',
				),
			),
			'security'                => array(),
			'x-booking-package-guide' => $guideMetadata,
		) + booking_package_AiAgentSchemas::getOpenApiSchema();

		$response = $this->createNoCacheRestResponse($schema, 200);
		$response->header('Content-Type', 'application/json; charset=utf-8');
		return $response;
	}

	/**
	 * REST callback: GET /booking-package/v1/agent/calendars
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restListCalendars($request) {
		$startTime = microtime(true);
		$result = $this->listCalendars('public');
		$this->logOutcome('rest', 'booking-package/list-calendars', 'public', $startTime, $result);
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result);
	}

	/**
	 * REST callback: GET /booking-package/v1/agent/calendars/{calendarKey}/context
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restGetCalendarContext($request) {
		$startTime = microtime(true);
		$calendarKey = $request->get_param('calendarKey');
		$result = $this->getCalendarContext($calendarKey, 'public');
		$this->logOutcome('rest', 'booking-package/get-calendar-context', 'public', $startTime, $result, array('calendar_key' => intval($calendarKey)));
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result);
	}

	/**
	 * REST callback: GET /booking-package/v1/agent/calendars/{calendarKey}/availability
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restGetAvailability($request) {
		$startTime = microtime(true);
		$calendarKey = $request->get_param('calendarKey');
		$startDate = $request->get_param('startDate');
		$endDate = $request->get_param('endDate');

		if ($startDate === null || $startDate === '') {
			$startDate = wp_date('Y-m-d');
		}
		if ($endDate === null || $endDate === '') {
			$startTs = strtotime((string) $startDate);
			$endDate = ($startTs !== false) ? gmdate('Y-m-d', $startTs + (6 * 86400)) : wp_date('Y-m-d');
		}

		$onlyAvailableRaw = $request->get_param('onlyAvailable');
		$onlyAvailable = ($onlyAvailableRaw === null) ? true : rest_sanitize_boolean($onlyAvailableRaw);

		$result = $this->getAvailability($calendarKey, (string) $startDate, (string) $endDate, $onlyAvailable, 'public');
		$this->logOutcome('rest', 'booking-package/get-availability', 'public', $startTime, $result, array('calendar_key' => intval($calendarKey)));
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result);
	}

	/**
	 * REST callback: GET /booking-package/v1/agent/calendars/{calendarKey}/available-slots
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restFindAvailableSlots($request) {
		$startTime = microtime(true);
		$calendarKey = $request->get_param('calendarKey');
		$input = array(
			'calendarKey'    => $calendarKey,
			'startDate'      => $request->get_param('startDate'),
			'endDate'        => $request->get_param('endDate'),
			'weekdays'       => $request->get_param('weekdays'),
			'timeFrom'       => $request->get_param('timeFrom'),
			'timeTo'         => $request->get_param('timeTo'),
			'applicantCount' => $request->get_param('applicantCount'),
			'nights'         => $request->get_param('nights'),
			'serviceKeys'    => $request->get_param('serviceKeys'),
			'limit'          => $request->get_param('limit'),
		);

		$result = $this->findAvailableSlots($input, 'public');
		$this->logOutcome('rest', 'booking-package/find-available-slots', 'public', $startTime, $result, array('calendar_key' => intval($calendarKey)));
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/guest-bookings/lookup
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restGuestGetBooking($request) {
		$params = $this->extractRestParams($request);
		$result = $this->guestGetBooking($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/guest-bookings/cancel
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restGuestCancelBooking($request) {
		$params = $this->extractRestParams($request);
		if (isset($params['bookingContext']) && $params['bookingContext'] === 'admin') {
			return $this->makeError(
				'UNAUTHORIZED',
				'Admin booking context is not permitted on public REST endpoints.',
				403,
				'bookingContext',
				'Use admin-cancel-booking with authenticated admin credentials, or pass bookingContext=public.'
			);
		}
		$result = $this->guestCancelBooking($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: GET /booking-package/v1/agent/calendars/{calendarKey}/bookings (Admin only)
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restListBookings($request) {
		$startTime = microtime(true);
		$calendarKey = $request->get_param('calendarKey');
		$gate = $this->checkAbilityFeatureEnabled('admin');
		if (is_wp_error($gate)) {
			$this->logOutcome('rest', 'booking-package/list-bookings', 'admin', $startTime, $gate, array('calendar_key' => intval($calendarKey)));
			return $gate;
		}

		$startDate = $request->get_param('startDate');
		$endDate = $request->get_param('endDate');
		if ($startDate === null || $startDate === '') {
			$startDate = wp_date('Y-m-d');
		}
		if ($endDate === null || $endDate === '') {
			$endDate = $startDate;
		}
		$status = $request->get_param('status');
		$limit = $request->get_param('limit');

		$result = $this->listBookings(
			$calendarKey,
			(string) $startDate,
			(string) $endDate,
			($status !== null) ? (string) $status : 'all',
			($limit !== null) ? intval($limit) : 100
		);
		$this->logOutcome('rest', 'booking-package/list-bookings', 'admin', $startTime, $result, array('calendar_key' => intval($calendarKey)));
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/bookings/prepare
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restPrepareBooking($request) {
		$params = $this->extractRestParams($request);
		if (isset($params['bookingContext']) && $params['bookingContext'] === 'admin') {
			return $this->makeError(
				'UNAUTHORIZED',
				'Admin booking context is not permitted on public REST endpoints.',
				403,
				'bookingContext',
				'Use WordPress Abilities API / MCP with authenticated admin credentials, or pass bookingContext=public.'
			);
		}
		$result = $this->prepareBooking($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/bookings/finalize
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restFinalizeBooking($request) {
		$params = $this->extractRestParams($request);
		if (isset($params['bookingContext']) && $params['bookingContext'] === 'admin') {
			return $this->makeError(
				'UNAUTHORIZED',
				'Admin booking context is not permitted on public REST endpoints.',
				403,
				'bookingContext',
				'Use WordPress Abilities API / MCP with authenticated admin credentials, or pass bookingContext=public.'
			);
		}
		$result = $this->finalizeBooking($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: GET /booking-package/v1/agent/me/bookings
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restMemberListBookings($request) {
		$startTime = microtime(true);
		$status = $request->get_param('status');
		$limit = $request->get_param('limit');
		$offset = $request->get_param('offset');
		$calendarKey = $request->get_param('calendarKey');
		$result = $this->memberListBookings(
			($status !== null) ? (string) $status : 'all',
			($limit !== null) ? intval($limit) : 20,
			($offset !== null) ? intval($offset) : 0,
			($calendarKey !== null && $calendarKey !== '') ? intval($calendarKey) : null
		);
		$this->logOutcome('rest', 'booking-package/member-list-bookings', 'member', $startTime, $result, array(
			'calendar_key' => ($calendarKey !== null) ? intval($calendarKey) : 0,
		));
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/me/bookings/{bookingKey}/cancel
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restMemberCancelBooking($request) {
		$params = $this->extractRestParams($request);
		$params['bookingKey'] = intval($request->get_param('bookingKey'));
		$result = $this->memberCancelBooking($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/calendars/{calendarKey}/bookings/{bookingKey}/status
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminUpdateBookingStatus($request) {
		$params = $this->extractRestParams($request);
		$params['calendarKey'] = intval($request->get_param('calendarKey'));
		$params['bookingKey'] = intval($request->get_param('bookingKey'));
		$result = $this->adminUpdateBookingStatus($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/calendars/{calendarKey}/bookings/{bookingKey}/cancel
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminCancelBooking($request) {
		$params = $this->extractRestParams($request);
		$params['calendarKey'] = intval($request->get_param('calendarKey'));
		$params['bookingKey'] = intval($request->get_param('bookingKey'));
		$result = $this->adminCancelBooking($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/calendars/{calendarKey}/bookings/{bookingKey}/reschedule
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminRescheduleBooking($request) {
		$params = $this->extractRestParams($request);
		$params['calendarKey'] = intval($request->get_param('calendarKey'));
		$params['bookingKey'] = intval($request->get_param('bookingKey'));
		$result = $this->adminRescheduleBooking($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/calendars/{calendarKey}/schedules
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminUpsertSchedule($request) {
		$params = $this->extractRestParams($request);
		$params['calendarKey'] = intval($request->get_param('calendarKey'));
		$result = $this->adminUpsertSchedule($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/agent/calendars/{calendarKey}/schedules/delete
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminDeleteSchedule($request) {
		$params = $this->extractRestParams($request);
		$params['calendarKey'] = intval($request->get_param('calendarKey'));
		$result = $this->adminDeleteSchedule($params, 'rest');
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * Build a WP_REST_Response with explicit no-store cache headers.
	 *
	 * @param mixed $data   Response payload.
	 * @param int   $status HTTP status code.
	 * @return WP_REST_Response
	 */
	private function createNoCacheRestResponse($data, $status = 200) {
		$response = new WP_REST_Response($data, $status);
		$response->header('Cache-Control', 'no-store, no-cache, must-revalidate');
		$response->header('Pragma', 'no-cache');
		return $response;
	}

	/**
	 * Verify WP REST cookie + wp_rest nonce + calendar settings permission for Dashboard Admin AI endpoints.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @param bool            $requireEnabledSetting Whether to enforce ai_agent_admin_assistant_enabled === 1.
	 * @return true|WP_Error
	 */
	private function verifyAdminDashboardRestAuth($request, $requireEnabledSetting = true) {
		$nonce = '';
		if ($request instanceof WP_REST_Request) {
			$nonce = (string) $request->get_header('X-WP-Nonce');
			if ($nonce === '') {
				$nonceParam = $request->get_param('_wpnonce');
				if (is_string($nonceParam)) {
					$nonce = $nonceParam;
				}
			}
		}

		if (PHP_SAPI !== 'cli' && !wp_verify_nonce($nonce, 'wp_rest')) {
			return $this->makeError(
				'INVALID_NONCE',
				'Valid wp_rest nonce is required.',
				403,
				null,
				'Reload the dashboard page and try again.'
			);
		}
		if ($nonce !== '' && !wp_verify_nonce($nonce, 'wp_rest')) {
			return $this->makeError(
				'INVALID_NONCE',
				'Invalid wp_rest nonce.',
				403,
				null,
				'Reload the dashboard page and try again.'
			);
		}

		return $this->getAdminAssistant()->checkAdminAccess($requireEnabledSetting);
	}

	/**
	 * Permission callback for Dashboard Admin AI calendar & bulk-upsert REST routes.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return bool|WP_Error
	 */
	public function checkAdminDashboardRestPermission($request) {
		return $this->verifyAdminDashboardRestAuth($request, true);
	}

	public function restGetAdminAiSchemas($request) {
		return $this->createNoCacheRestResponse(booking_package_AiAgentSchemas::getSchemas(), 200);
	}

	/**
	 * Permission callback for Dashboard Admin AI write/Cloud generation REST routes (capability + WP REST nonce + auth cookie).
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return bool|WP_Error
	 */
	public function checkAdminDashboardRestWritePermission($request) {
		$access = $this->checkAdminDashboardRestPermission($request);
		if (is_wp_error($access)) {
			return $access;
		}
		if (!wp_verify_nonce((string) $request->get_header('X-WP-Nonce'), 'wp_rest')) {
			return $this->makeError('INVALID_NONCE', __('Reload the dashboard and try again.', 'booking-package'), 403);
		}
		if (PHP_SAPI !== 'cli' && (int) wp_validate_auth_cookie('', 'logged_in') !== get_current_user_id()) {
			return $this->makeError('AUTHENTICATION_REQUIRED', __('Sign in to WordPress.', 'booking-package'), 401);
		}
		return true;
	}

	/**
	 * REST callback: GET /booking-package/v1/admin-ai/users/state
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminAiGetUserState($request) {
		$result = $this->getAdminAssistant()->getUserState();
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * Permission callback for Dashboard Admin AI onboarding preference endpoint.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return bool|WP_Error
	 */
	public function checkAdminOnboardingRestPermission($request) {
		return $this->verifyAdminDashboardRestAuth($request, false);
	}

	/**
	 * REST callback: GET /booking-package/v1/admin-ai/calendars
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminAiListCalendars($request) {
		$result = $this->getAdminAssistant()->listCalendars();
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: GET /booking-package/v1/admin-ai/calendars/{calendarKey}/state
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminAiGetCalendarState($request) {
		$calendarKey = intval($request->get_param('calendarKey'));
		$startDate = is_string($request->get_param('startDate')) ? (string) $request->get_param('startDate') : '';
		$endDate = is_string($request->get_param('endDate')) ? (string) $request->get_param('endDate') : '';
		$result = $this->getAdminAssistant()->getCalendarState($calendarKey, $startDate, $endDate);
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/admin-ai/calendars/{calendarKey}/schedules/bulk-upsert
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminAiBulkUpsertSchedules($request) {
		$params = $this->extractRestParams($request);
		$params['calendarKey'] = intval($request->get_param('calendarKey'));
		$result = $this->getAdminAssistant()->bulkUpsertSchedules($params);
		if (is_wp_error($result)) {
			return $result;
		}
		return $this->createNoCacheRestResponse($result, 200);
	}

	/**
	 * REST callback: POST /booking-package/v1/admin-ai/onboarding
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restAdminAiUpdateOnboarding($request) {
		$params = $this->extractRestParams($request);
		$dismissed = (!isset($params['dismissed']) || $params['dismissed'] === true || $params['dismissed'] === 1 || $params['dismissed'] === '1') ? 1 : 0;
		$userId = get_current_user_id();
		update_user_meta($userId, $this->prefix . 'ai_admin_onboarding_dismissed', $dismissed);
		return $this->createNoCacheRestResponse(
			array(
				'status'              => 'success',
				'onboardingDismissed' => ($dismissed === 1),
			),
			200
		);
	}

	/**
	 * Ensure all Agent REST responses (including WP_Error responses) include no-cache headers.
	 *
	 * @param WP_HTTP_Response $response Response object.
	 * @param WP_REST_Server   $server   REST server instance.
	 * @param WP_REST_Request  $request  Incoming request.
	 * @return WP_HTTP_Response
	 */
	public function addNoCacheHeadersToRestResponse($response, $server, $request) {
		if ($request instanceof WP_REST_Request && $response instanceof WP_HTTP_Response) {
			$route = (string) $request->get_route();
			if (strpos($route, '/booking-package/v1/agent') === 0 || strpos($route, '/booking-package/v1/admin-ai') === 0) {
				$response->header('Cache-Control', 'no-store, no-cache, must-revalidate');
				$response->header('Pragma', 'no-cache');
			}
		}
		return $response;
	}
}