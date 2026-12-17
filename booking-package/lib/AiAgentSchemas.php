<?php

if (!defined('ABSPATH')) {
	exit;
}

/** Shared tool contracts. Nested fields inherit their parent visibility and location. */
final class booking_package_AiAgentSchemas {
	private const NIGHTLY_RATE = 'Room nightly rate in minor units of the calendar currency (Hotel only). Supply on creation or to change the rate. Omit on update to preserve the existing rate.';
	private const UPDATE_RULE = 'Fields marked required on create are only required for new items. For partial updates, include the identifier and omit unchanged fields to preserve their values. Never substitute example values. For replacement lists, retain all entries you want to keep.';
	private const CALENDAR_WRITE_TABS = [
		'schedules', 'holidays', 'services', 'formFields', 'guests', 'coupons', 'hotelOptions', 'taxes', 'notifications',
	];
	private const USER_WRITE_TABS = ['userFormFields', 'userNotifications', 'userSettings'];
	private const ADMIN_CHANNELS = ['admin_dashboard', 'webmcp', 'abilities'];

	private static function definitions() {
		$allChannels = ['abilities', 'openapi', 'webmcp'];
		$idempotencyKey = [
			'type' => 'string',
			'minLength' => 16,
			'maxLength' => 128,
			'description' => 'Unique printable ASCII key (16-128 characters) for this operation. Reuse only for retries of the same request.',
			'in' => 'body',
		];
		$calendarPath = ['type' => 'integer', 'minimum' => 1, 'description' => 'Numeric key of the target booking calendar.', 'in' => 'path'];
		$bookingPath = ['type' => 'integer', 'minimum' => 1, 'description' => 'Numeric key of the reservation to look up or change.', 'in' => 'path'];
		$humanConfirmed = ['type' => 'boolean', 'description' => 'Set true only after showing the details and obtaining explicit user confirmation.', 'in' => 'body'];
		$sendEmail = ['type' => 'boolean', 'default' => true, 'description' => 'Send email notifications for this operation.', 'in' => 'body'];
		$slotFields = [
			'scheduleKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Existing schedule key identifying the target slot.'],
			'date' => ['type' => 'string', 'format' => 'date', 'description' => 'Local slot date in YYYY-MM-DD format for a new slot.'],
			'hour' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 23, 'description' => 'Local start hour (0-23) for a day slot.'],
			'min' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 59, 'description' => 'Local start minute (0-59) for a day slot.'],
			'minute' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 59, 'description' => 'Alias for min, the local start minute (0-59).'],
			'title' => ['type' => 'string', 'description' => 'Display title for this slot.'],
			'capacity' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Total slot capacity, required for a new day slot.'],
			'rooms' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Total number of hotel rooms available for the night.'],
			'remainder' => [
				'type' => 'integer',
				'minimum' => 0,
				'description' => 'Remaining inventory from zero through capacity. Omit to preserve booked inventory on capacity changes.',
			],
			'paused' => ['type' => 'boolean', 'description' => 'Set true to suspend bookings for this slot.'],
			'bookingDeadlineMinutes' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Number of minutes before the start time when booking closes.'],
			'nightlyRate' => ['type' => 'integer', 'minimum' => 0, 'description' => self::NIGHTLY_RATE],
		];
		return [
			'list-calendars' => [
				'scopes' => ['public', 'admin'],
				'channels' => $allChannels,
				'features' => ['public_read', 'admin_read'],
				'label' => 'List Booking Calendars',
				'description' => 'Lists Booking Package calendars with safe metadata (calendarKey, name, type, timezone, currency, status, aiAgentMode, aiAgentNotes). Excludes secrets and tokens. If rejected or an error occurs, report the exact error reason and recoveryHint to the user instead of guessing calendar availability. If multiple calendars exist, ask the user which one to use.',
				'permissionMode' => 'booking_package_getReservationData',
				'permission' => 'checkAbilityPermission',
				'execute' => 'executeListCalendarsAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/calendars',
				'method' => 'get',
				'operationId' => 'listCalendars',
				'summary' => 'List open AI-enabled booking calendars',
				'responses' => ['200' => 'List of open AI-enabled calendars.', '403' => 'AI Agent public read access is disabled.'],
				'required' => [],
				'properties' => [
					'context' => [
						'type' => 'string',
						'default' => 'public',
						'scopedValues' => ['public', 'admin'],
						'description' => 'Access context. Public access is limited to open AI-enabled calendars. Admin access requires authentication.',
						'channels' => ['abilities'],
						'in' => 'body',
					],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'calendars' => [
						'type' => 'array',
						'items' => [
							'type' => 'object',
							'properties' => [
								'calendarKey' => ['type' => 'integer'],
								'name' => ['type' => 'string'],
								'type' => ['type' => 'string', 'enum' => ['day', 'hotel']],
								'timezone' => ['type' => 'string'],
								'currency' => ['type' => 'string'],
								'status' => ['type' => 'string'],
								'aiAgentMode' => ['type' => 'string', 'enum' => ['disabled', 'read_only', 'booking_enabled']],
								'aiAgentNotes' => ['type' => 'string'],
							],
						],
					],
				],
			],
			'get-calendar-context' => [
				'scopes' => ['public', 'admin'],
				'channels' => $allChannels,
				'features' => ['public_read', 'admin_read'],
				'label' => 'Get Calendar Context',
				'description' => 'Retrieves booking rules, allowed payment methods, services, guest types, hotel options, taxes, and active form fields for a specific calendar. If rejected or an error occurs, report the exact error reason and recoveryHint to the user.',
				'permissionMode' => 'booking_package_getReservationData',
				'permission' => 'checkAbilityPermission',
				'execute' => 'executeGetCalendarContextAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/calendars/{calendarKey}/context',
				'method' => 'get',
				'operationId' => 'getCalendarContext',
				'summary' => 'Get calendar booking rules, services, guests, hotel options, payment methods, and customer form fields',
				'responses' => [
					'200' => 'Calendar configuration, selectable options, and required form fields.',
					'403' => 'Calendar is not available for public AI Agent access.',
					'404' => 'Calendar not found.',
				],
				'required' => ['calendarKey'],
				'properties' => [
					'calendarKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Numeric calendar account key.', 'in' => 'path'],
					'context' => [
						'type' => 'string',
						'default' => 'public',
						'scopedValues' => ['public', 'admin'],
						'description' => 'Access context. Public access is limited to open AI-enabled calendars. Admin access requires authentication.',
						'channels' => ['abilities'],
						'in' => 'body',
					],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'calendar' => ['type' => 'object'],
					'bookingRules' => ['type' => 'object'],
					'payment' => ['type' => 'object'],
					'services' => ['type' => 'array', 'items' => ['type' => 'object']],
					'guests' => ['type' => 'array', 'items' => ['type' => 'object']],
					'hotelOptions' => ['type' => 'array', 'items' => ['type' => 'object']],
					'taxes' => ['type' => 'array', 'items' => ['type' => 'object']],
					'formFields' => ['type' => 'array', 'items' => ['type' => 'object']],
				],
			],
			'get-availability' => [
				'scopes' => ['public', 'admin'],
				'channels' => $allChannels,
				'features' => ['public_read', 'admin_read'],
				'label' => 'Get Calendar Availability',
				'description' => 'Retrieves bookable dates and time slots/nights for a calendar across a YYYY-MM-DD date range (maximum 62 days). If rejected or an error occurs, report the exact error reason and recoveryHint to the user.',
				'permissionMode' => 'booking_package_getReservationData',
				'permission' => 'checkAbilityPermission',
				'execute' => 'executeGetAvailabilityAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/calendars/{calendarKey}/availability',
				'method' => 'get',
				'operationId' => 'getAvailability',
				'summary' => 'Check bookable dates, time slots, and remaining capacity',
				'responses' => [
					'200' => 'Available dates, time slots, and remaining capacity.',
					'400' => 'Invalid date format or date range exceeds 62 days.',
					'403' => 'Calendar is not available for public AI Agent access.',
				],
				'required' => ['calendarKey', 'startDate', 'endDate'],
				'properties' => [
					'calendarKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Numeric calendar account key.', 'in' => 'path'],
					'startDate' => ['type' => 'string', 'format' => 'date', 'description' => 'Range start date in YYYY-MM-DD format.', 'in' => 'query'],
					'endDate' => ['type' => 'string', 'format' => 'date', 'description' => 'Range end date in YYYY-MM-DD format (max 62 days from startDate).', 'in' => 'query'],
					'onlyAvailable' => ['type' => 'boolean', 'default' => true, 'description' => 'When true, returns only bookable days and slots.', 'in' => 'query'],
					'context' => [
						'type' => 'string',
						'default' => 'public',
						'scopedValues' => ['public', 'admin'],
						'description' => 'Access context. Public access is limited to open AI-enabled calendars. Admin access requires authentication.',
						'channels' => ['abilities'],
						'in' => 'body',
					],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'calendarKey' => ['type' => 'integer'],
					'type' => ['type' => 'string'],
					'timezone' => ['type' => 'string'],
					'currency' => ['type' => 'string'],
					'days' => ['type' => 'array', 'items' => ['type' => 'object']],
					'startDate' => ['type' => 'string'],
					'endDate' => ['type' => 'string'],
				],
			],
			'find-available-slots' => [
				'scopes' => ['public', 'admin'],
				'channels' => $allChannels,
				'features' => ['public_read', 'admin_read'],
				'label' => 'Find Available Slots',
				'description' => 'Smart search for open Day time slots or consecutive-night Hotel stay windows matching weekday, time-of-day, capacity/room count, stay length, and active service filters across up to 62 days. Returns top ranked candidates, totalMatched count, and truncated flag.',
				'permissionMode' => 'booking_package_getReservationData',
				'permission' => 'checkAbilityPermission',
				'execute' => 'executeFindAvailableSlotsAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/calendars/{calendarKey}/available-slots',
				'method' => 'get',
				'operationId' => 'findAvailableSlots',
				'summary' => 'Smart search for available Day time slots or Hotel consecutive-night windows',
				'responses' => [
					'200' => 'Ranked matching slots or hotel windows returned.',
					'400' => 'Invalid filter, date format, time format, or date range exceeding 62 days.',
					'403' => 'Calendar is not available for public AI Agent access.',
				],
				'required' => ['calendarKey'],
				'properties' => [
					'calendarKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Numeric calendar account key.', 'in' => 'path'],
					'startDate' => [
						'type' => 'string',
						'format' => 'date',
						'description' => 'Optional search start date in YYYY-MM-DD format (defaults to today in calendar timezone).',
						'in' => 'query',
					],
					'endDate' => ['type' => 'string', 'format' => 'date', 'description' => 'Optional search end date in YYYY-MM-DD format (max 62-day range).', 'in' => 'query'],
					'weekdays' => [
						'type' => 'array',
						'items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 6],
						'description' => 'Optional weekday filter (0=Sunday..6=Saturday).',
						'in' => 'query',
					],
					'timeFrom' => ['type' => 'string', 'description' => 'Optional earliest slot start time in 24-hour HH:MM format (Day calendars).', 'in' => 'query'],
					'timeTo' => ['type' => 'string', 'description' => 'Optional latest slot start time in 24-hour HH:MM format (Day calendars).', 'in' => 'query'],
					'applicantCount' => ['type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => 'Minimum required remaining capacity or rooms.', 'in' => 'query'],
					'nights' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Consecutive stay nights (Hotel calendars).', 'in' => 'query'],
					'serviceKeys' => [
						'type' => 'array',
						'items' => ['type' => 'integer', 'minimum' => 1],
						'description' => 'Optional active serviceKey values to validate on Day calendars.',
						'in' => 'query',
					],
					'limit' => [
						'type' => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 10,
						'description' => 'Maximum ranked candidates to return (1-50).',
						'in' => 'query',
					],
					'context' => [
						'type' => 'string',
						'default' => 'public',
						'scopedValues' => ['public', 'admin'],
						'description' => 'Access context. Public access is limited to open AI-enabled calendars. Admin access requires authentication.',
						'channels' => ['abilities'],
						'in' => 'body',
					],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'calendarKey' => ['type' => 'integer'],
					'type' => ['type' => 'string'],
					'timezone' => ['type' => 'string'],
					'currency' => ['type' => 'string'],
					'startDate' => ['type' => 'string'],
					'endDate' => ['type' => 'string'],
					'totalMatched' => ['type' => 'integer'],
					'truncated' => ['type' => 'boolean'],
					'candidates' => ['type' => 'array', 'items' => ['type' => 'object']],
				],
			],
			'guest-get-booking' => [
				'scopes' => ['public'],
				'channels' => $allChannels,
				'features' => ['public_read'],
				'label' => 'Lookup Guest Booking',
				'description' => 'Looks up a single guest reservation by bookingKey paired with either cancellationToken or the registered guest email address, returning sanitized status, pricing, and cancellation eligibility. Available ONLY on paid-plan calendars with guest cancellation enabled.',
				'permissionMode' => 'public',
				'permission' => 'checkPublicGuestAbilityPermission',
				'execute' => 'executeGuestGetBookingAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/guest-bookings/lookup',
				'method' => 'post',
				'operationId' => 'guestGetBooking',
				'summary' => 'Look up a guest booking (Paid plan + cancellationOfBooking=1 required)',
				'responses' => [
					'200' => 'Sanitized booking summary and canCancel status returned.',
					'400' => 'Missing bookingKey or verification credential.',
					'403' => 'Paid plan required, cancellation disabled on calendar, or verification failed.',
					'404' => 'Booking not found.',
				],
				'required' => ['bookingKey'],
				'properties' => [
					'bookingKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Numeric bookingKey to look up.', 'in' => 'body'],
					'cancellationToken' => ['type' => 'string', 'description' => 'Cancellation token issued for the booking (preferred).', 'in' => 'body'],
					'email' => ['type' => 'string', 'format' => 'email', 'description' => 'Registered guest email address when cancellationToken is omitted.', 'in' => 'body'],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'bookingKey' => ['type' => 'integer'],
					'calendarKey' => ['type' => 'integer'],
					'status' => ['type' => 'string'],
					'startIso' => ['type' => ['string', 'null']],
					'totalMinor' => ['type' => 'integer'],
					'currency' => ['type' => 'string'],
					'totalFormatted' => ['type' => 'string'],
					'paymentMethod' => ['type' => 'string'],
					'paymentStatus' => ['type' => 'string'],
					'canCancel' => ['type' => 'boolean'],
					'cancellationReason' => ['type' => 'string'],
				],
			],
			'guest-cancel-booking' => [
				'scopes' => ['public'],
				'channels' => $allChannels,
				'features' => ['public_booking'],
				'label' => 'Cancel Guest Booking',
				'description' => 'Cancels a guest reservation verified by bookingKey plus cancellationToken or email on paid-plan calendars with guest cancellation enabled, without issuing online refunds. Requires humanConfirmed=true after presenting booking details and a unique idempotencyKey (16-128 chars).',
				'permissionMode' => 'public',
				'permission' => 'checkPublicGuestCancelAbilityPermission',
				'execute' => 'executeGuestCancelBookingAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => true],
				],
				'path' => '/guest-bookings/cancel',
				'method' => 'post',
				'operationId' => 'guestCancelBooking',
				'summary' => 'Cancel a guest booking without refund (Paid plan + cancellationOfBooking=1 required)',
				'responses' => [
					'200' => 'Guest booking canceled without refund.',
					'400' => 'Missing humanConfirmed=true, invalid idempotencyKey, or missing verification.',
					'403' => 'Paid plan required, cancellation disabled, invalid booking context, refund requested, or verification failed.',
					'404' => 'Booking not found.',
					'409' => 'Already canceled, cancellation deadline/policy disallowed, or idempotency conflict.',
				],
				'required' => ['bookingKey', 'idempotencyKey', 'humanConfirmed'],
				'properties' => [
					'bookingKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Numeric key of the reservation to look up or change.', 'in' => 'body'],
					'cancellationToken' => [
						'type' => 'string',
						'description' => 'Cancellation token issued for this booking. Supply this token or the registered email address.',
						'in' => 'body',
					],
					'email' => ['type' => 'string', 'format' => 'email', 'description' => 'Registered guest email address when cancellationToken is omitted.', 'in' => 'body'],
					'idempotencyKey' => $idempotencyKey,
					'humanConfirmed' => $humanConfirmed,
					'sendEmail' => $sendEmail,
					'bookingContext' => [
						'type' => 'string',
						'default' => 'public',
						'scopedValues' => ['public'],
						'description' => 'Public guest cancellation context. Only public is accepted.',
						'in' => 'body',
					],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'status' => ['type' => 'string'],
					'bookingKey' => ['type' => 'integer'],
					'calendarKey' => ['type' => 'integer'],
					'previousStatus' => ['type' => 'string'],
					'bookingStatus' => ['type' => 'string'],
					'refundExecuted' => ['type' => 'boolean'],
					'sendEmail' => ['type' => 'boolean'],
				],
			],
			'prepare-booking' => [
				'scopes' => ['public', 'member', 'admin'],
				'channels' => $allChannels,
				'features' => ['public_booking', 'admin_booking_write'],
				'label' => 'Prepare Booking Quote',
				'description' => 'Validates booking rules, capacity, services, guests, hotel options, coupons, and customer form fields without locking inventory, returning authoritative pricing and a short-lived quoteToken. Before calling this tool, always present available services (including each service\'s sub-options in services[].options when present), guest types with their selectable ranges (minCount to maxCount / choices and prices), hotel rooms/options (for hotel calendars), payment methods, and required customer form fields from get-calendar-context and obtain the user\'s explicit choices; never auto-select, guess, or fabricate placeholder customer data unless the user explicitly asks to use specific test values. If rejected or an error occurs (including permission, validation, or client policy blocks), never assume the booking is ready; report the exact error code, reason, and recoveryHint to the user and guide them to adjust inputs or book directly on the site.',
				'permissionMode' => 'sendBooking',
				'permission' => 'checkBookingAbilityPermission',
				'execute' => 'executePrepareBookingAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/bookings/prepare',
				'method' => 'post',
				'operationId' => 'prepareBooking',
				'summary' => 'Validate booking inputs and prepare an authoritative price quote and quoteToken',
				'responses' => [
					'200' => 'Booking inputs validated and quote prepared.',
					'400' => 'Validation error (missing required fields, invalid service/guest/hotel option, insufficient capacity, etc.). Report error code, message, and recoveryHint to the user.',
					'403' => 'Public booking creation is disabled or calendar aiAgentMode is not booking_enabled.',
					'404' => 'Calendar or schedule slot not found.',
				],
				'required' => ['calendarKey'],
				'properties' => [
					'calendarKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Target calendarKey from GET /calendars.', 'in' => 'body'],
					'bookingContext' => [
						'type' => 'string',
						'default' => 'public',
						'scopedValues' => ['public', 'member', 'admin'],
						'description' => 'Booking context for this request. Use the same context for preparation and finalization.',
						'in' => 'body',
					],
					'context' => [
						'type' => 'string',
						'scopedValues' => ['public', 'member', 'admin'],
						'description' => 'Alias for bookingContext. Use only one context field.',
						'channels' => ['abilities'],
						'in' => 'body',
					],
					'scheduleKey' => [
						'type' => 'integer',
						'minimum' => 1,
						'description' => 'Required for day calendars: bookable scheduleKey from GET /calendars/{calendarKey}/availability.',
						'in' => 'body',
					],
					'checkInDate' => ['type' => 'string', 'format' => 'date', 'description' => 'For hotel calendars: check-in date in YYYY-MM-DD format.', 'in' => 'body'],
					'checkOutDate' => ['type' => 'string', 'format' => 'date', 'description' => 'For hotel calendars: check-out date in YYYY-MM-DD format.', 'in' => 'body'],
					'checkInKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Optional alternative to checkInDate for hotel calendars.', 'in' => 'body'],
					'checkOutKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Optional alternative to checkOutDate for hotel calendars.', 'in' => 'body'],
					'nights' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Optional stay length in nights for hotel calendars.', 'in' => 'body'],
					'applicantCount' => [
						'type' => 'integer',
						'minimum' => 1,
						'default' => 1,
						'description' => 'Number of applicants (day calendars without guest list) or rooms (hotel calendars).',
						'in' => 'body',
					],
					'services' => [
						'type' => 'array',
						'description' => 'For day calendars with services enabled: user-selected services and sub-options from /context.',
						'items' => [
							'type' => 'object',
							'description' => 'A selected day-calendar service and its optional sub-options from GET /calendars/{calendarKey}/context.',
							'properties' => [
								'key' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Service key (serviceKey from /context).'],
								'serviceKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Alias for key (serviceKey from /context).'],
								'options' => [
									'type' => 'array',
									'description' => 'Selected sub-option names from services[].options[].name (required when the service has required sub-options).',
									'items' => ['type' => 'string'],
								],
							],
						],
						'in' => 'body',
					],
					'guests' => [
						'type' => 'object',
						'description' => 'For day calendars with guests enabled: map of guestKey (stringified integer from /context guests[].guestKey) to user-chosen count within minCount..maxCount. Example: {"1": 2}.',
						'additionalProperties' => ['type' => 'integer', 'minimum' => 0],
						'in' => 'body',
					],
					'rooms' => [
						'type' => 'array',
						'description' => 'For hotel calendars: array of room objects specifying per-room guests and hotelOptions.',
						'items' => [
							'type' => 'object',
							'description' => 'Per-room guest counts and hotel option selections for hotel calendars.',
							'properties' => [
								'guests' => [
									'type' => 'object',
									'description' => 'Map of guestKey (stringified integer from /context guests[].guestKey) to chosen guest count within minCount..maxCount. Example: {"1": 2}.',
									'additionalProperties' => ['type' => 'integer', 'minimum' => 0],
								],
								'options' => [
									'type' => 'object',
									'description' => 'Map of hotel optionKey (stringified integer from /context hotelOptions[].optionKey) to chosen choice index (integer from hotelOptions[].choices[].index). Example: {"5": 1}.',
									'additionalProperties' => ['type' => 'integer', 'minimum' => 0],
								],
							],
						],
						'in' => 'body',
					],
					'couponCode' => ['type' => 'string', 'description' => 'Optional coupon code provided by the user.', 'in' => 'body'],
					'customerForm' => [
						'type' => 'object',
						'description' => 'User-provided customer form values keyed by formFields[].id from /context (never fabricate dummy values). Include every field where required is true or "frontend_only" (requiredForPublic: true) that applies to the caller target ("all", "customers" for guests, "users" for logged-in members). Example: {"name": "Alex", "interests": ["Music"]}.',
						'additionalProperties' => ['anyOf' => [['type' => 'string'], ['type' => 'array', 'items' => ['type' => 'string']]]],
						'in' => 'body',
					],
					'paymentMethod' => ['type' => 'string', 'description' => 'Payment method id from /context payment.methods[].id (e.g., "locally").', 'in' => 'body'],
					'registeredUserId' => [
						'type' => 'integer',
						'minimum' => 0,
						'description' => 'WordPress user ID for a booking made on behalf of a registered customer. Use zero for a guest.',
						'scopes' => ['admin'],
						'in' => 'body',
					],
					'permalink' => ['type' => 'string', 'format' => 'uri', 'description' => 'Optional booking page URL.', 'in' => 'body'],
					'sendEmail' => ['type' => 'boolean', 'default' => true, 'description' => 'Send email notifications for this operation.', 'scopes' => ['admin'], 'in' => 'body'],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'status' => ['type' => 'string'],
					'quoteToken' => ['type' => 'string'],
					'expiresAtIso' => ['type' => 'string'],
					'validationPassed' => ['type' => 'boolean'],
					'calendarKey' => ['type' => 'integer'],
					'scheduleKey' => ['type' => 'integer'],
					'startIso' => ['type' => 'string'],
					'pricing' => ['type' => 'object'],
					'paymentRequired' => ['type' => 'boolean'],
					'paymentSession' => ['type' => ['object', 'null']],
					'nextAction' => ['type' => 'object'],
				],
			],
			'finalize-booking' => [
				'scopes' => ['public', 'member', 'admin'],
				'channels' => $allChannels,
				'features' => ['public_booking', 'admin_booking_write'],
				'label' => 'Finalize Booking',
				'description' => 'Finalizes a previously prepared booking quote using quoteToken, idempotencyKey, and explicit humanConfirmed=true. If rejected or blocked (including permission errors, expired quoteToken, online payment requirements, or client execution policy blocks), never claim the booking is confirmed; explain the exact error reason and recoveryHint and instruct the user to complete the reservation directly on the booking page. Show the full quote and total price before asking for confirmation. Never submit raw card data.',
				'permissionMode' => 'sendBooking',
				'permission' => 'checkBookingAbilityPermission',
				'execute' => 'executeFinalizeBookingAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/bookings/finalize',
				'method' => 'post',
				'operationId' => 'finalizeBooking',
				'summary' => 'Finalize a prepared booking quote after explicit user confirmation',
				'responses' => [
					'200' => 'Booking finalized.',
					'400' => 'Invalid/expired quoteToken, invalid idempotencyKey, invalid paymentTokenType/raw card data, or humanConfirmed is not true.',
					'402' => 'Online payment required (PAYMENT_NOT_CONFIRMED) or amount/currency verification failed.',
					'403' => 'Public booking creation disabled, paid plan required for online payment, or agent payment tokens disabled.',
					'409' => 'Idempotency conflict or slot capacity exhausted.',
				],
				'required' => ['quoteToken', 'idempotencyKey', 'humanConfirmed'],
				'properties' => [
					'quoteToken' => [
						'type' => 'string',
						'minLength' => 48,
						'maxLength' => 48,
						'description' => '48-character hex quoteToken returned by POST /bookings/prepare.',
						'in' => 'body',
					],
					'idempotencyKey' => [
						'type' => 'string',
						'minLength' => 16,
						'maxLength' => 128,
						'description' => 'Unique 16-128 character printable ASCII string (e.g., UUID v4) per booking attempt.',
						'in' => 'body',
					],
					'humanConfirmed' => [
						'type' => 'boolean',
						'description' => 'Must be true ONLY after the user explicitly confirms the prepared quote summary and total price.',
						'in' => 'body',
					],
					'bookingContext' => [
						'type' => 'string',
						'default' => 'public',
						'scopedValues' => ['public', 'member', 'admin'],
						'description' => 'Booking context for this request. Use the same context for preparation and finalization.',
						'in' => 'body',
					],
					'context' => [
						'type' => 'string',
						'scopedValues' => ['public', 'member', 'admin'],
						'description' => 'Alias for bookingContext. Use only one context field.',
						'channels' => ['abilities'],
						'in' => 'body',
					],
					'calendarKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Optional calendarKey consistency check matching prepare-booking.', 'in' => 'body'],
					'paymentMethod' => [
						'type' => 'string',
						'description' => 'Payment method id matching the prepared quote (e.g., "locally", "stripe", "stripe_paypay", "stripe_konbini", "paypal").',
						'in' => 'body',
					],
					'amountMinor' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Optional quoted totalMinor consistency check.', 'in' => 'body'],
					'currency' => ['type' => 'string', 'description' => 'Optional quoted currency consistency check.', 'in' => 'body'],
					'paymentTokenType' => [
						'type' => 'string',
						'enum' => ['stripe_payment_intent', 'paypal_order', 'stripe_spt', 'agent_network_token'],
						'description' => 'Required when paymentRequired=true. Browser checkout uses stripe_payment_intent or paypal_order; authorized single-use agent tokens use stripe_spt or agent_network_token.',
						'in' => 'body',
					],
					'paymentToken' => [
						'type' => 'string',
						'minLength' => 8,
						'maxLength' => 512,
						'description' => 'Required when paymentRequired=true. Tokenized payment credential or PaymentIntent/Order ID (never raw card numbers or CVC).',
						'in' => 'body',
					],
					'agentApprovalProof' => [
						'type' => 'object',
						'description' => 'Optional authorization proof metadata when submitting an agent-issued single-use payment token (never include raw card details).',
						'properties' => [
							'protocol' => ['type' => 'string', 'description' => 'Approval protocol identifier (e.g., "ap2", "acp").'],
							'mandateId' => ['type' => 'string', 'description' => 'Unique mandate or approval reference identifier.'],
							'approvedAt' => ['type' => 'integer', 'description' => 'Client-claimed Unix timestamp when human approval was recorded (logged as approvalClaimedAt).'],
							'verifiedAt' => ['type' => 'integer', 'description' => 'Alias for client-claimed Unix timestamp when human approval was recorded (logged as approvalClaimedAt).'],
							'amountMinor' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Optional quoted totalMinor for strict verification.'],
							'currency' => ['type' => 'string', 'description' => 'Optional ISO currency code for strict verification.'],
						],
						'in' => 'body',
					],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'status' => ['type' => 'string'],
					'bookingKey' => ['type' => 'integer'],
					'bookingStatus' => ['type' => 'string'],
					'calendarKey' => ['type' => 'integer'],
					'startIso' => ['type' => 'string'],
					'totalMinor' => ['type' => 'integer'],
					'currency' => ['type' => 'string'],
					'totalFormatted' => ['type' => 'string'],
					'paymentMethod' => ['type' => 'string'],
					'paymentTokenType' => ['type' => ['string', 'null']],
					'paymentStatus' => ['type' => 'string'],
					'cancellationUrl' => ['type' => ['string', 'null']],
				],
			],
			'list-bookings' => [
				'scopes' => ['admin'],
				'channels' => ['abilities', 'openapi'],
				'features' => ['admin_read'],
				'label' => 'List Booked Reservations (Admin)',
				'description' => 'Retrieves booked reservations, start times, services, and customer details for a calendar across a YYYY-MM-DD date range (maximum 62 days). Requires authenticated administrator, manager, or editor credentials and Admin Read Access enabled. If rejected or an error occurs, report the exact error reason and recoveryHint to the user.',
				'permissionMode' => 'booking_package_getReservationData',
				'permission' => 'checkAdminBookingsAbilityPermission',
				'execute' => 'executeListBookingsAbility',
				'meta' => [
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/calendars/{calendarKey}/bookings',
				'method' => 'get',
				'operationId' => 'listBookings',
				'summary' => 'List booked reservations for a calendar (Admin/Staff)',
				'responses' => ['200' => 'Reservation list returned.', '401' => 'Authentication required.', '403' => 'Insufficient permissions or admin read disabled.'],
				'required' => ['calendarKey', 'startDate'],
				'properties' => [
					'calendarKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Numeric calendar account key.', 'in' => 'path'],
					'startDate' => ['type' => 'string', 'format' => 'date', 'description' => 'Range start date in YYYY-MM-DD format.', 'in' => 'query'],
					'endDate' => [
						'type' => 'string',
						'format' => 'date',
						'description' => 'Optional range end date in YYYY-MM-DD format (defaults to startDate; max 62 days).',
						'in' => 'query',
					],
					'status' => [
						'type' => 'string',
						'enum' => ['all', 'pending', 'approved', 'canceled'],
						'default' => 'all',
						'description' => 'Filter by booking status.',
						'in' => 'query',
					],
					'limit' => [
						'type' => 'integer',
						'minimum' => 1,
						'maximum' => 200,
						'default' => 100,
						'description' => 'Maximum number of bookings to return (1-200).',
						'in' => 'query',
					],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'calendarKey' => ['type' => 'integer'],
					'type' => ['type' => 'string'],
					'timezone' => ['type' => 'string'],
					'startDate' => ['type' => 'string'],
					'endDate' => ['type' => 'string'],
					'count' => ['type' => 'integer'],
					'bookings' => ['type' => 'array', 'items' => ['type' => 'object']],
				],
			],
			'member-list-bookings' => [
				'scopes' => ['member'],
				'channels' => ['abilities', 'openapi'],
				'features' => ['member_self_service'],
				'label' => 'List My Bookings (Member)',
				'description' => 'Lists reservations belonging exclusively to the currently authenticated WordPress user/member along with cancellation eligibility.',
				'permissionMode' => 'member',
				'permission' => 'checkMemberSelfServicePermission',
				'execute' => 'executeMemberListBookingsAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/me/bookings',
				'method' => 'get',
				'operationId' => 'memberListBookings',
				'summary' => 'List authenticated member\'s own bookings',
				'responses' => ['200' => 'Authenticated member\'s bookings.', '401' => 'Authentication required.', '403' => 'Member self-service disabled.'],
				'required' => [],
				'properties' => [
					'calendarKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Numeric key of the target booking calendar.', 'in' => 'query'],
					'status' => [
						'type' => 'string',
						'enum' => ['all', 'pending', 'approved', 'canceled'],
						'default' => 'all',
						'description' => 'Filter the results by reservation status.',
						'in' => 'query',
					],
					'limit' => [
						'type' => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
						'description' => 'Maximum number of reservations to return.',
						'in' => 'query',
					],
					'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Number of matching bookings to skip for pagination.', 'in' => 'query'],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'userId' => ['type' => 'integer'],
					'offset' => ['type' => 'integer'],
					'limit' => ['type' => 'integer'],
					'count' => ['type' => 'integer'],
					'bookings' => ['type' => 'array', 'items' => ['type' => 'object']],
				],
			],
			'member-cancel-booking' => [
				'scopes' => ['member'],
				'channels' => ['abilities', 'openapi'],
				'features' => ['member_self_service'],
				'label' => 'Cancel My Booking (Member)',
				'description' => 'Cancels a reservation owned by the authenticated member according to calendar cancellation rules and deadlines. Refunds are never allowed on this path (allowRefund must be false). Requires a unique idempotencyKey.',
				'permissionMode' => 'member',
				'permission' => 'checkMemberSelfServicePermission',
				'execute' => 'executeMemberCancelBookingAbility',
				'meta' => [
					'public' => true,
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => true],
				],
				'path' => '/me/bookings/{bookingKey}/cancel',
				'method' => 'post',
				'operationId' => 'memberCancelBooking',
				'summary' => 'Cancel authenticated member\'s own booking (no refund)',
				'responses' => [
					'200' => 'Booking canceled.',
					'401' => 'Authentication required.',
					'403' => 'Ownership mismatch, cancellation deadline passed, refund requested, or feature disabled.',
					'404' => 'Booking not found.',
					'409' => 'Already canceled or idempotency conflict.',
				],
				'required' => ['bookingKey', 'idempotencyKey'],
				'properties' => [
					'bookingKey' => $bookingPath,
					'idempotencyKey' => $idempotencyKey,
					'sendEmail' => $sendEmail,
					'allowRefund' => ['type' => 'boolean', 'default' => false, 'description' => 'Must be false on member self-service endpoints.', 'in' => 'body'],
					'humanConfirmed' => $humanConfirmed,
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'status' => ['type' => 'string'],
					'bookingKey' => ['type' => 'integer'],
					'calendarKey' => ['type' => 'integer'],
					'previousStatus' => ['type' => 'string'],
					'bookingStatus' => ['type' => 'string'],
					'refundExecuted' => ['type' => 'boolean'],
				],
			],
			'admin-update-booking-status' => [
				'scopes' => ['admin'],
				'channels' => ['abilities', 'openapi'],
				'features' => ['admin_booking_write'],
				'label' => 'Update Booking Status (Admin)',
				'description' => 'Updates a booking status (pending, approved, or canceled without refund), syncing remaining capacity and optional email notifications. Requires authenticated administrator, manager, or editor credentials and a unique idempotencyKey.',
				'permissionMode' => 'updateStatus',
				'permission' => 'checkAdminBookingStatusPermission',
				'execute' => 'executeAdminUpdateBookingStatusAbility',
				'meta' => [
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/calendars/{calendarKey}/bookings/{bookingKey}/status',
				'method' => 'post',
				'operationId' => 'adminUpdateBookingStatus',
				'summary' => 'Update booking status (Admin/Staff)',
				'responses' => [
					'200' => 'Booking status updated.',
					'401' => 'Authentication required.',
					'403' => 'Insufficient permissions or admin booking write disabled.',
					'404' => 'Calendar or booking not found.',
					'409' => 'Already canceled or idempotency conflict.',
				],
				'required' => ['calendarKey', 'bookingKey', 'status', 'idempotencyKey'],
				'properties' => [
					'calendarKey' => $calendarPath,
					'bookingKey' => $bookingPath,
					'status' => [
						'type' => 'string',
						'enum' => ['pending', 'approved', 'canceled'],
						'description' => 'New reservation status to apply to the selected booking.',
						'in' => 'body',
					],
					'sendEmail' => $sendEmail,
					'idempotencyKey' => $idempotencyKey,
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'status' => ['type' => 'string'],
					'calendarKey' => ['type' => 'integer'],
					'bookingKey' => ['type' => 'integer'],
					'previousStatus' => ['type' => 'string'],
					'bookingStatus' => ['type' => 'string'],
					'sendEmail' => ['type' => 'boolean'],
				],
			],
			'admin-cancel-booking' => [
				'scopes' => ['admin'],
				'channels' => ['abilities', 'openapi'],
				'features' => ['admin_booking_write'],
				'label' => 'Cancel or Refund Booking (Admin Destructive)',
				'description' => 'Destructive two-stage booking cancellation, optional deletion, and optional online refund (paid plan + administrator/manager only). Always call with dryRun=true first to preview impact and obtain a confirmationToken, then execute with dryRun=false, confirmationToken, humanConfirmed=true, and idempotencyKey.',
				'permissionMode' => 'updateStatus',
				'refundOrDeletePermissionMode' => 'deleteBookingData',
				'permission' => 'checkAdminCancelBookingPermission',
				'execute' => 'executeAdminCancelBookingAbility',
				'meta' => [
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => true],
				],
				'path' => '/calendars/{calendarKey}/bookings/{bookingKey}/cancel',
				'method' => 'post',
				'operationId' => 'adminCancelBooking',
				'summary' => 'Cancel, delete, or refund a booking (Admin Destructive, Two-Stage)',
				'responses' => [
					'200' => 'Dry-run impact preview (with confirmationToken) or confirmed cancellation/refund result.',
					'400' => 'Missing/invalid confirmationToken, humanConfirmed not true, or invalid idempotencyKey.',
					'401' => 'Authentication required.',
					'403' => 'Insufficient permissions (e.g. editor attempting refund/delete), free plan refund attempt, or feature disabled.',
					'404' => 'Calendar or booking not found.',
					'409' => 'Already canceled or idempotency conflict.',
				],
				'required' => ['calendarKey', 'bookingKey'],
				'properties' => [
					'calendarKey' => $calendarPath,
					'bookingKey' => $bookingPath,
					'dryRun' => [
						'type' => 'boolean',
						'default' => true,
						'description' => 'Set true first for impact preview + confirmationToken; set false with confirmationToken + humanConfirmed=true + idempotencyKey to execute.',
						'in' => 'body',
					],
					'allowRefund' => ['type' => 'boolean', 'default' => false, 'description' => 'Request an eligible online refund with administrator or manager permission.', 'in' => 'body'],
					'deleteRecord' => ['type' => 'boolean', 'default' => false, 'description' => 'Delete the record after cancellation with administrator or manager permission.', 'in' => 'body'],
					'sendEmail' => $sendEmail,
					'confirmationToken' => [
						'type' => 'string',
						'minLength' => 48,
						'maxLength' => 48,
						'description' => 'Short-lived token from the matching dry run, required for execution.',
						'in' => 'body',
					],
					'humanConfirmed' => $humanConfirmed,
					'idempotencyKey' => $idempotencyKey,
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'status' => ['type' => 'string'],
					'dryRun' => ['type' => 'boolean'],
					'confirmationToken' => ['type' => 'string'],
					'calendarKey' => ['type' => 'integer'],
					'bookingKey' => ['type' => 'integer'],
					'refundExecuted' => ['type' => 'boolean'],
				],
			],
			'admin-reschedule-booking' => [
				'scopes' => ['admin'],
				'channels' => ['abilities', 'openapi'],
				'features' => ['admin_booking_write'],
				'label' => 'Reschedule Booking (Admin)',
				'description' => 'Moves an existing Day calendar booking to another open schedule slot, atomically releasing the old slot capacity and reserving the new one. Two-step flow: call with dryRun=true to preview oldSlot, newSlot, and priceDifferenceMinor and obtain a confirmationToken, then call with dryRun=false, confirmationToken, and a unique idempotencyKey. Hotel calendars and canceled bookings are rejected. The price difference is informational only; no payment or refund is processed. Requires administrator, manager, or editor credentials.',
				'permissionMode' => 'updateBooking',
				'permission' => 'checkAdminRescheduleBookingPermission',
				'execute' => 'executeAdminRescheduleBookingAbility',
				'meta' => [
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/calendars/{calendarKey}/bookings/{bookingKey}/reschedule',
				'method' => 'post',
				'operationId' => 'adminRescheduleBooking',
				'summary' => 'Reschedule a Day booking to another open slot (Admin, Two-Stage)',
				'responses' => [
					'200' => 'Dry-run preview (with confirmationToken) or confirmed reschedule result.',
					'400' => 'Invalid parameters, hotel calendar (HOTEL_NOT_SUPPORTED), same slot (SAME_SCHEDULE_SLOT), or missing/invalid confirmationToken or idempotencyKey.',
					'401' => 'Authentication required.',
					'403' => 'Insufficient permissions or admin booking write disabled.',
					'404' => 'Calendar, booking, or target schedule slot not found.',
					'409' => 'Booking canceled, target slot paused or lacking capacity, or idempotency conflict.',
				],
				'required' => ['calendarKey', 'bookingKey', 'newScheduleKey'],
				'properties' => [
					'calendarKey' => $calendarPath,
					'bookingKey' => $bookingPath,
					'newScheduleKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Target open scheduleKey from get-availability.', 'in' => 'body'],
					'dryRun' => ['type' => 'boolean', 'default' => false, 'description' => 'Set true first for preview + confirmationToken.', 'in' => 'body'],
					'confirmationToken' => ['type' => 'string', 'minLength' => 48, 'maxLength' => 48, 'description' => 'Required when dryRun is false.', 'in' => 'body'],
					'idempotencyKey' => ['type' => 'string', 'minLength' => 16, 'maxLength' => 128, 'description' => 'Required when dryRun is false.', 'in' => 'body'],
					'sendEmail' => ['type' => 'boolean', 'default' => false, 'description' => 'Send email notifications for this operation.', 'in' => 'body'],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'status' => ['type' => 'string'],
					'dryRun' => ['type' => 'boolean'],
					'confirmationToken' => ['type' => 'string'],
					'calendarKey' => ['type' => 'integer'],
					'bookingKey' => ['type' => 'integer'],
					'oldSlot' => ['type' => 'object'],
					'newSlot' => ['type' => 'object'],
					'oldTotalMinor' => ['type' => 'integer'],
					'newTotalMinor' => ['type' => 'integer'],
					'priceDifferenceMinor' => ['type' => 'integer'],
					'priceDifferenceFormatted' => ['type' => 'string'],
				],
			],
			'admin-upsert-schedule' => [
				'scopes' => ['admin'],
				'channels' => ['abilities', 'openapi'],
				'features' => ['admin_settings_write'],
				'label' => 'Create or Update Schedule Slots (Calendar Settings)',
				'description' => 'Creates or updates calendar schedule slots (capacity/rooms, remainder, paused state, title, bookingDeadlineMinutes, nightlyRate). Requires calendar settings permission and a unique idempotencyKey.',
				'permissionMode' => 'calendarSettings',
				'permission' => 'checkAdminScheduleWritePermission',
				'execute' => 'executeAdminUpsertScheduleAbility',
				'meta' => [
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
				],
				'path' => '/calendars/{calendarKey}/schedules',
				'method' => 'post',
				'operationId' => 'adminUpsertSchedule',
				'summary' => 'Create or update calendar schedule slots (Calendar Settings)',
				'responses' => [
					'200' => 'Schedule slot(s) created or updated.',
					'400' => 'Validation error or invalid idempotencyKey.',
					'401' => 'Authentication required.',
					'403' => 'Insufficient permissions or calendar settings write disabled.',
					'404' => 'Calendar or scheduleKey not found.',
					'409' => 'Idempotency conflict.',
				],
				'required' => ['calendarKey', 'idempotencyKey'],
				'properties' => $slotFields + [
					'calendarKey' => $calendarPath,
					'idempotencyKey' => $idempotencyKey,
					'slots' => [
						'type' => 'array',
						'items' => ['type' => 'object', 'properties' => $slotFields],
						'description' => 'Batch of slots to create or update instead of a single top-level slot.',
						'in' => 'body',
					],
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'status' => ['type' => 'string'],
					'calendarKey' => ['type' => 'integer'],
					'createdCount' => ['type' => 'integer'],
					'updatedCount' => ['type' => 'integer'],
					'count' => ['type' => 'integer'],
					'schedules' => ['type' => 'array', 'items' => ['type' => 'object']],
				],
			],
			'admin-delete-schedule' => [
				'scopes' => ['admin'],
				'channels' => ['abilities', 'openapi'],
				'features' => ['admin_settings_write'],
				'label' => 'Delete Schedule Slots (Destructive)',
				'description' => 'Destructive two-stage schedule slot deletion by scheduleKey(s) or date range. Always call with dryRun=true first to preview affected slots and active booking impact and obtain a confirmationToken, then execute with dryRun=false, confirmationToken, humanConfirmed=true, and idempotencyKey.',
				'permissionMode' => 'calendarSettings',
				'permission' => 'checkAdminScheduleWritePermission',
				'execute' => 'executeAdminDeleteScheduleAbility',
				'meta' => [
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => true],
				],
				'path' => '/calendars/{calendarKey}/schedules/delete',
				'method' => 'post',
				'operationId' => 'adminDeleteSchedule',
				'summary' => 'Delete calendar schedule slots (Destructive, Two-Stage)',
				'responses' => [
					'200' => 'Dry-run impact preview (with confirmationToken) or confirmed deletion result.',
					'400' => 'Missing/invalid confirmationToken, humanConfirmed not true, or invalid idempotencyKey.',
					'401' => 'Authentication required.',
					'403' => 'Insufficient permissions or calendar settings write disabled.',
					'404' => 'Calendar or target schedule slot(s) not found.',
					'409' => 'Active bookings remain on target slot(s) or idempotency conflict.',
				],
				'required' => ['calendarKey'],
				'properties' => [
					'calendarKey' => $calendarPath,
					'scheduleKey' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Existing schedule key identifying the target slot.', 'in' => 'body'],
					'scheduleKeys' => [
						'type' => 'array',
						'items' => ['type' => 'integer', 'minimum' => 1],
						'description' => 'Positive schedule keys to delete as a batch instead of a single key or date range.',
						'in' => 'body',
					],
					'startDate' => [
						'type' => 'string',
						'format' => 'date',
						'description' => 'First date of the deletion range in YYYY-MM-DD format in the calendar time zone.',
						'in' => 'body',
					],
					'endDate' => [
						'type' => 'string',
						'format' => 'date',
						'description' => 'Last date of the deletion range in YYYY-MM-DD format in the calendar time zone.',
						'in' => 'body',
					],
					'deletionType' => [
						'type' => 'string',
						'enum' => ['incomplete', 'perfect'],
						'default' => 'incomplete',
						'description' => 'Use incomplete for soft deletion or perfect for permanent deletion.',
						'in' => 'body',
					],
					'cancelAffectedBookings' => [
						'type' => 'boolean',
						'default' => false,
						'description' => 'Allow cancellation of affected bookings only with explicit user approval.',
						'in' => 'body',
					],
					'dryRun' => [
						'type' => 'boolean',
						'default' => true,
						'description' => 'First send true to preview the impact and obtain a confirmationToken. Send false only after approval.',
						'in' => 'body',
					],
					'confirmationToken' => [
						'type' => 'string',
						'minLength' => 48,
						'maxLength' => 48,
						'description' => 'Short-lived token from the matching dry run, required for execution.',
						'in' => 'body',
					],
					'humanConfirmed' => $humanConfirmed,
					'idempotencyKey' => $idempotencyKey,
				],
				'output' => [
					'schemaVersion' => ['type' => 'string'],
					'status' => ['type' => 'string'],
					'dryRun' => ['type' => 'boolean'],
					'confirmationToken' => ['type' => 'string'],
					'calendarKey' => ['type' => 'integer'],
					'affectedScheduleCount' => ['type' => 'integer'],
					'affectedBookingCount' => ['type' => 'integer'],
				],
			],
		];
	}

	private static function errorSchema() {
		return [
			'type' => 'object',
			'properties' => [
				'code' => ['type' => 'string'],
				'message' => ['type' => 'string'],
				'data' => [
					'type' => 'object',
					'properties' => [
						'status' => ['type' => 'integer'],
						'field' => ['type' => ['string', 'null']],
						'recoveryHint' => ['type' => 'string'],
					],
				],
			],
		];
	}

	// A shared booking tool uses its public scope on REST and WebMCP.
	// Authenticated REST operations retain their own scope and Basic Auth requirement.
	private static function tools($channel) {
		if ($channel === 'abilities') {
			yield from self::calendarTools();
			yield from self::userTools();
		}
		foreach (self::definitions() as $name => $tool) {
			if (!in_array($channel, $tool['channels'], true)) {
				continue;
			}
			$scopes = $tool['scopes'];
			if ($channel === 'webmcp' && !in_array('public', $scopes, true)) {
				continue;
			}
			if ($channel !== 'abilities' && in_array('public', $scopes, true)) {
				$scopes = ['public'];
			}
			$properties = [];
			$locations = [];
			foreach ($tool['properties'] as $key => $field) {
				$field += ['scopes' => $tool['scopes'], 'channels' => $tool['channels'], 'in' => 'body'];
				if (!array_intersect($field['scopes'], $scopes) || !in_array($channel, $field['channels'], true)) {
					continue;
				}
				if (isset($field['scopedValues'])) {
					$field['enum'] = array_values(array_intersect($field['scopedValues'], $scopes));
				}
				$locations[$key] = $field['in'];
				unset($field['scopes'], $field['channels'], $field['in'], $field['scopedValues']);
				$properties[$key] = $field;
			}
			$tool['locations'] = $locations;
			$tool['input'] = self::inputSchema($properties, $tool['required']);
			$tool['output'] = ['type' => 'object', 'properties' => $tool['output']];
			yield $name => $tool;
		}
	}

	/** Build authenticated calendar abilities from the dashboard contracts.
	 * The calendar type and plan are only known at execution time.
	 */
	private static function calendarTools() {
		$tools = ['state' => self::READ_CALENDAR];
		foreach (self::CALENDAR_WRITE_TABS as $key) {
			$tools[$key] = self::contract($key, self::TABS[$key], $key === 'hotelOptions', true, true)['tool'];
		}
		$hotel = self::schedules(true, true, true);
		$tools['schedules']['inputSchema']['properties'] += $hotel['tool']['inputSchema']['properties'];
		$tools['schedules']['description'] = 'Create, update, pause, publish or delete unbooked slots. On Day calendars use times and capacity or weeklyTemplates. On Hotel calendars use dates, rooms and nightlyRate in minor units, without times or weeklyTemplates. Free plans allow a single date per request or Day weekly templates. Omit unchanged fields to preserve current values. Use overwriteExisting=true to edit existing entries. Up to 500 slots.';
		$tools['services']['description'] = 'On Day calendars create services with name and durationMinutes, or update by serviceKey with overwriteExisting=true. Options, extra prices and availability rules require the corresponding paid features. Omit unchanged fields to preserve them. Supplying options replaces the entire list.';
		$tools['holidays']['description'] = 'Add or remove regular holidays. Supply dates or an inclusive date range of at most 366 days with weekdays (0 Sunday through 6 Saturday). Shared schedules must be edited on their source calendar.';
		$tools['formFields']['description'] = 'Append booking form fields on Day or Hotel calendars on any plan. Supply a unique id, name and type for each field and nonempty options for SELECT, CHECK or RADIO. Append preserves existing fields. replace_custom replaces all custom fields except protected ones. Use groupId only when field groups are enabled.';
		$tools['guests']['description'] = 'Create guests with name and options, or update by guestKey. Options replace the entire list. Day calendars use countTowardCapacity and extraCharge (zero on free plans). Day priceLevel and price multipliers require a paid plan. Hotel calendars use guestType and either extraCharge or dailyRates when weekday pricing is enabled. Holiday rates require a paid plan.';
		$tools['coupons']['description'] = 'Day calendars only. Create coupons with name and discountValue, or update by couponKey. Omit code on creation to generate a unique code. Percentage discounts cannot exceed 100. Expiration dates require a paid plan.';
		$tools['hotelOptions']['description'] = 'Paid Hotel calendars only. Create an option with name and options or update by optionKey. Use adultPrice and childPrice per guest or roomPrice per room. Supplying options replaces the entire list.';
		$tools['taxes']['description'] = 'Paid Day and Hotel calendars only. Create taxes or surcharges with name and value or update by taxKey. Use calculationBasis and pricingBasis only for Hotel calendars. Supply expiration dates only when tax expiration is enabled.';
		$tools['notifications']['description'] = 'Update Day or Hotel notification templates by mailId. Omit unchanged fields to preserve existing values. Reminders and SMS require a paid plan. Use enableSMS only when messaging is enabled. Cancellation and deletion notices cannot attach iCalendar files.';

		// Merge type-specific fields without combining the two variants' validation branches.
		foreach (['guests', 'taxes'] as $key) {
			$variant = self::$key(true, true, true);
			$hotelFields = $variant['tool']['inputSchema']['properties'][$key]['items']['properties'];
			$fields = &$tools[$key]['inputSchema']['properties'][$key]['items']['properties'];
			$fields += $hotelFields;
			if ($key === 'guests') {
				$fields['options']['items']['properties'] += $hotelFields['options']['items']['properties'];
			}
			unset($fields);
		}

		// WordPress does not support if/then. Choice fields require a nonempty options list.
		$field = &$tools['formFields']['inputSchema']['properties']['fields']['items'];
		unset($field['allOf']);
		$field['anyOf'] = [
			['type' => 'object', 'properties' => ['type' => ['type' => 'string', 'enum' => ['TEXT', 'TEXTAREA']]]],
			['type' => 'object', 'required' => ['options'], 'properties' => ['options' => ['type' => 'array', 'minItems' => 1]]],
		];
		unset($field);
		yield from self::adminAbilities($tools, false);
	}

	private static function userTools() {
		$tools = ['state' => self::READ_USERS];
		// No inputs. WordPress indexes properties as an array during validation.
		unset($tools['state']['inputSchema']['properties']);
		foreach (self::USER_WRITE_TABS as $key) {
			$tools[$key] = self::contract($key, self::TABS[$key], false, true, true)['tool'];
			$tools[$key]['title'] = 'User ' . self::TABS[$key]['label'];
		}
		$tools['userFormFields']['description'] = 'Append, update by id, or replace custom account fields. Supply name and type on creation. Omit unchanged fields on update to preserve their values. Custom fields require managementUsersV2. System fields are protected.';
		$tools['userNotifications']['description'] = 'Update user email templates by mailId when notificationsForUser is enabled. Omitted fields retain their existing values. SMS is unsupported.';
		$tools['userSettings']['description'] = 'Update user account settings on a paid plan as an administrator or Booking Package manager. Supply only the boolean flags to change at the top level. Omitted settings keep their current values.';
		$tools['userSettings']['inputSchema']['minProperties'] = 2;
		yield from self::adminAbilities($tools, true);
	}

	private static function adminAbilities($tools, $users) {
		foreach ($tools as $key => $tool) {
			$read = $key === 'state';
			$input = $tool['inputSchema'];
			$input['additionalProperties'] = false;
			if (!$users) {
				$input['required'] = array_values(array_unique(array_merge(['calendarKey'], $input['required'] ?? [])));
			}
			if (isset(self::TABS[$key]['itemKey'])) {
				// A full update also satisfies the creation branch. WordPress ignores "not".
				// The edit handler enforces overwriteExisting for every supplied identifier.
				$item = &$input['properties'][$key]['items'];
				$item['anyOf'] = $item['oneOf'];
				unset($item['oneOf']);
				unset($item['anyOf'][0]['not'], $input['anyOf']);
				$tool['description'] .= ' Set overwriteExisting=true for updates and omit unchanged fields to preserve existing values.';
				unset($item);
			} elseif ($key === 'holidays') {
				unset($input['oneOf'][0]['not'], $input['oneOf'][1]['not']);
				$tool['description'] .= ' Do not combine dates with startDate, endDate or weekdays.';
			}
			if ($read && !$users) {
				$tool['description'] .= ' Dates use the calendar timezone. Omit both for today through 30 days ahead. Maximum inclusive range is 90 days.';
			} elseif (!$read) {
				$input['properties']['humanConfirmed'] = self::USER_CONFIRMATION;
				$tool['description'] .= $users
					? ' Inspect the current state with admin-get-user-state first.'
					: ' Inspect admin-get-calendar-state first.';
				$tool['description'] .= ' Show the proposed changes and obtain explicit human confirmation before saving.';
			}
			$permission = $read ? 'checkCalendarReadPermission' : 'checkAdminScheduleWritePermission';
			if ($tool['permissionMode'] === 'updateMemberSetting') {
				$permission = 'checkMemberSettingsWritePermission';
			}
			$name = str_replace('_', '-', $tool['name']);
			yield $name => [
				'scopes' => $tool['scopes'], 'channels' => $tool['channels'], 'permissionMode' => $tool['permissionMode'],
				'features' => [$read ? 'admin_read' : 'admin_settings_write'],
				'label' => $tool['title'], 'description' => $tool['description'],
				'input' => $input, 'output' => ['type' => 'object'],
				'permission' => $permission,
				'execute' => 'executeAdminSettingsAbility',
				'meta' => [
					'show_in_rest' => true,
					'mcp' => ['public' => true, 'type' => 'tool'],
					'annotations' => ['readonly' => $read, 'destructive' => !$read, 'idempotent' => $read || $key === 'holidays'],
				],
			];
		}
	}

	private static function inputSchema($properties, $required) {
		$schema = ['type' => 'object', 'additionalProperties' => false, 'properties' => $properties ?: (object) []];
		$keys = array_values(array_intersect($required, array_keys($properties)));
		if ($keys) {
			$schema['required'] = $keys;
		}
		return $schema;
	}

	public static function getAbilitySchemas($settings) {
		$abilities = [];
		foreach (self::tools('abilities') as $name => $tool) {
			foreach ($tool['features'] as $feature) {
				if (($settings['ai_agent_' . $feature] ?? 0) === 1) {
					$input = $tool['input'];
					if (empty($input['required'])) {
						$input['default'] = [];
					}
					$abilities['booking-package/' . $name] = [
						'label' => $tool['label'],
						'description' => $tool['description'],
						'category' => $tool['scopes'] === ['admin'] ? 'booking-package-admin' : 'booking-package-booking',
						'input_schema' => $input,
						'output_schema' => $tool['output'],
						'permission_callback' => $tool['permission'],
						'execute_callback' => $tool['execute'],
						'meta' => $tool['meta'] + array_intersect_key($tool, array_flip(['scopes', 'channels', 'permissionMode', 'refundOrDeletePermissionMode'])),
					];
					break;
				}
			}
		}
		return $abilities;
	}

	public static function getWebMcpSchemas($publicBookingEnabled, $guestCancellationEnabled) {
		$tools = [];
		foreach (self::tools('webmcp') as $name => $tool) {
			if (!$publicBookingEnabled && in_array('public_booking', $tool['features'], true)) {
				continue;
			}
			if (!$guestCancellationEnabled && strpos($name, 'guest-') === 0) {
				continue;
			}
			$id = 'booking_package_' . str_replace('-', '_', $name);
			$tools[$id] = [
				'description' => $tool['description'],
				'inputSchema' => $tool['input'],
				'outputSchema' => $tool['output'],
			];
		}
		return $tools;
	}

	public static function getVersionHash() {
		static $hash;
		if (!isset($hash)) {
			$hash = substr(sha1(wp_json_encode(self::getWebMcpSchemas(true, true))), 0, 12);
		}
		return $hash;
	}

	private static function openApiTypes($node) {
		if (isset($node['type']) && is_array($node['type']) && in_array('null', $node['type'], true)) {
			$types = array_values(array_diff($node['type'], ['null']));
			if (count($types) === 1) {
				$node['type'] = $types[0];
				$node['nullable'] = true;
			}
		}
		foreach ($node as $key => $value) {
			if (is_array($value)) {
				$node[$key] = self::openApiTypes($value);
			}
		}
		return $node;
	}

	public static function getOpenApiSchema() {
		$paths = [];
		$schemas = ['ErrorResponse' => self::errorSchema()];
		foreach (self::tools('openapi') as $tool) {
			$operation = [
				'operationId' => $tool['operationId'],
				'summary' => $tool['summary'],
				'description' => $tool['description'],
				'security' => in_array('public', $tool['scopes'], true) ? [] : [['basicAuth' => []]],
				'x-openai-isConsequential' => !$tool['meta']['annotations']['readonly'],
			];
			$body = [];
			foreach ($tool['locations'] as $key => $location) {
				$field = $tool['input']['properties'][$key];
				if ($location === 'body') {
					$body[$key] = $field;
					continue;
				}
				$operation['parameters'][] = [
					'name' => $key,
					'in' => $location,
					'required' => in_array($key, $tool['required'], true),
					'description' => $field['description'],
					'schema' => $field,
				];
			}
			if ($body) {
				$component = ucfirst($tool['operationId']) . 'Request';
				$schemas[$component] = self::inputSchema($body, $tool['required']);
				$operation['requestBody'] = [
					'required' => true,
					'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/' . $component]]],
				];
			}
			foreach ($tool['responses'] as $status => $description) {
				$operation['responses'][$status] = [
					'description' => $description,
					'content' => ['application/json' => ['schema' => $status === 200 ? $tool['output'] : ['$ref' => '#/components/schemas/ErrorResponse']]],
				];
			}
			$paths[$tool['path']][$tool['method']] = $operation;
		}
		return self::openApiTypes([
			'paths' => $paths,
			'components' => [
				'securitySchemes' => ['basicAuth' => [
					'type' => 'http',
					'scheme' => 'basic',
					'description' => 'WordPress Application Passwords for member and administrator operations.',
				]],
				'schemas' => $schemas,
			],
		]);
	}

	public const USER_MAIL_IDS = ['user_email_registered', 'user_email_updated', 'user_email_deleted'];

	public static function calendarMailIds($paid) {
		$ids = [
			'new_booking_notification',
			'booking_approved_notification',
			'booking_pending_notification',
			'booking_updated_notification',
			'booking_reminder_notification',
			'booking_cancellation_notification',
			'booking_deleted_notification',
		];
		return $paid ? $ids : array_values(array_diff($ids, ['booking_reminder_notification']));
	}

	/**
	 * Protected system field specifications for Users > Form Fields.
	 *
	 * @return array<string, array{name: string, type: string}>
	 */
	public static function getUserSystemFieldSpecs() {
		return array(
			'user_login' => array('name' => 'Username', 'type' => 'TEXT'),
			'user_email' => array('name' => 'Email', 'type' => 'TEXT'),
			'user_pass'  => array('name' => 'Password', 'type' => 'PASSWORD'),
		);
	}

	public static function getUserSettingOptionMap() {
		return array(
			'allowUserAccounts'                  => 'function_for_member',
			'rejectNonMembers'                   => 'reject_non_membder',
			'allowCustomerRegistration'          => 'visitors_registration_for_member',
			'verifyEmailOnRegistrationAndUpdate' => 'check_email_for_member',
			'acceptSubscribersAsUsers'           => 'accept_subscribers_as_users',
			'acceptContributorsAsUsers'          => 'accept_contributors_as_users',
			'showUserToolbar'                    => 'user_toolbar',
			'enableLostPassword'                 => 'lost_password',
		);
	}

	private const CALENDAR_KEY = ['type' => 'integer', 'minimum' => 1, 'description' => 'Positive ID of the calendar to inspect or edit.'];

	private const USER_CONFIRMATION = ['type' => 'boolean', 'enum' => [true], 'description' => 'Must be true only after a person has reviewed the preview and confirmed.'];

	private const CONFIRMATION = ['type' => 'boolean', 'enum' => [true]];

	private const TABS = [
		'schedules' => ['link' => 'calendarLink', 'path' => 'schedules/bulk-upsert', 'label' => 'Schedules'],
		'holidays' => ['link' => 'closedDaysLink', 'path' => 'holidays/bulk', 'label' => 'Regular Holidays'],
		'formFields' => ['link' => 'formLink', 'path' => 'form-fields/bulk', 'flag' => 'groupOfInputField', 'label' => 'Form Fields'],
		'services' => ['link' => 'courseLink', 'path' => 'services/bulk-upsert', 'flag' => 'stopService', 'itemKey' => 'serviceKey', 'label' => 'Services'],
		'guests' => [
			'link' => 'guestsLink',
			'path' => 'guests/bulk-upsert',
			'flag' => 'guestForDayOfTheWeekRates',
			'itemKey' => 'guestKey',
			'label' => 'Guests',
		],
		'coupons' => ['link' => 'couponsLink', 'path' => 'coupons/bulk-upsert', 'itemKey' => 'couponKey', 'label' => 'Coupons'],
		'hotelOptions' => ['link' => 'optionsForHotelLink', 'path' => 'hotel-options/bulk-upsert', 'itemKey' => 'optionKey', 'label' => 'Options'],
		'taxes' => [
			'link' => 'taxLink',
			'links' => ['taxLink', 'taxesLink', 'extraChargesLink'],
			'path' => 'taxes/bulk-upsert',
			'flag' => 'expirationDateForTax',
			'itemKey' => 'taxKey',
			'label' => 'Extra Charges | Taxes',
		],
		'notifications' => ['link' => 'emailLink', 'path' => 'notifications/bulk-update', 'flag' => 'messagingApp', 'label' => 'Notifications'],
		'userFormFields' => [
			'link' => 'formFieldsLink',
			'path' => 'users/form-fields/bulk',
			'flag' => 'managementUsersV2',
			'users' => true,
			'label' => 'Form Fields',
		],
		'userNotifications' => [
			'link' => 'emailLink',
			'path' => 'users/notifications/bulk-update',
			'flag' => 'notificationsForUser',
			'users' => true,
			'label' => 'Notifications',
		],
		'userSettings' => ['link' => 'settingLink', 'path' => 'users/settings/update', 'users' => true, 'label' => 'Settings'],
	];

	private const CALENDAR_INTRO = 'Ask a person to review and confirm before saving. Call admin_get_calendar_state first to check today\'s date, weekday, and current settings. ';

	private const READ_CALENDAR = [
		'name' => 'admin_get_calendar_state',
		'scopes' => ['admin'], 'channels' => self::ADMIN_CHANNELS, 'permissionMode' => 'calendarSettings',
		'title' => 'Get Admin Calendar State',
		'description' => 'Read-only admin tool that inspects the selected calendar settings, current schedule slots, weekly schedule templates (Day calendars), regular holidays, form fields, and services.',
		'readOnlyHint' => true,
		'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'consequentialHint' => false],
		'inputSchema' => [
			'type' => 'object',
			'additionalProperties' => false,
			'properties' => [
				'calendarKey' => self::CALENDAR_KEY,
				'startDate' => ['type' => 'string', 'description' => 'First date to inspect in YYYY-MM-DD format. Defaults to today in the calendar timezone.'],
				'endDate' => ['type' => 'string', 'description' => 'Last date to inspect in YYYY-MM-DD format. Defaults to 30 days after startDate. Maximum range is 90 days inclusive.'],
			],
		],
	];

	private const READ_USERS = [
		'name' => 'admin_get_user_state',
		'scopes' => ['admin'], 'channels' => self::ADMIN_CHANNELS, 'permissionMode' => 'calendarSettings',
		'title' => 'Get Admin Users State',
		'description' => 'Read-only admin tool that inspects Users management form fields, notification email templates, user account settings, plan status, and current date/timezone.',
		'readOnlyHint' => true,
		'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'consequentialHint' => false],
		'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => []],
	];

	public static function userSettingAliases() {
		$aliases = [];
		foreach (self::getUserSettingOptionMap() as $key => $option) {
			$aliases[$key] = $key;
			$aliases[$option] = $key;
		}
		$aliases['reject_non_member'] = 'rejectNonMembers';
		return $aliases;
	}

	public static function featureKeys($users) {
		return array_keys(array_filter(self::TABS, static function ($tab) use ($users) {
			return !empty($tab['users']) === $users;
		}));
	}

	/** Keep prompts for unavailable tabs so users can still see the applicable constraints. */
	private static function includeTool($key, $hotel, $paid, $enabled) {
		switch ($key) {
			case 'services':
			case 'coupons':
				return !$hotel;
			case 'hotelOptions':
				return $hotel && $paid;
			case 'taxes':
			case 'userSettings':
				return $paid;
			case 'userNotifications':
				return $enabled;
			default:
				return true;
		}
	}

	private static function contract($key, $tab, $hotel, $paid, $enabled) {
		// Only the fixed keys from TABS are dispatched here.
		$data = self::$key($hotel, $paid, $enabled);
		$fields = implode("\n", $data['copy']['capabilities'] ?? []);
		if ($fields !== '') {
			$data['rule'] .= "\n" . $fields;
		}
		$data['rule'] .= "\n" . self::UPDATE_RULE;
		if (empty($tab['users'])) {
			$data['copy']['capabilities'][] = '- ' . self::UPDATE_RULE;
		}
		if (!self::includeTool($key, $hotel, $paid, $enabled)) {
			unset($data['tool'], $data['intro']);
			return $data;
		}
		if (isset($data['intro'])) {
			$data['tool']['title'] = $tab['label'];
			$data['tool']['description'] = $data['intro'] . $data['copy']['guide'] . ' {{sample}}';
			unset($data['intro']);
		}
		$data['tool']['scopes'] = ['admin'];
		$data['tool']['channels'] = self::ADMIN_CHANNELS;
		$data['tool']['permissionMode'] = $key === 'userSettings' ? 'updateMemberSetting' : 'calendarSettings';
		$data['tool']['description'] .= "\n" . ($fields !== '' ? $fields . "\n" . self::UPDATE_RULE : $data['rule']);
		if (isset($tab['itemKey'])) {
			$id = $tab['itemKey'];
			$schema = &$data['tool']['inputSchema'];
			$schema['properties']['overwriteExisting'] = [
				'type' => 'boolean',
				'description' => 'Must be true when any item includes ' . $id . ' (updating existing items); false or omitted when creating new items.',
			];
			$schema['anyOf'] = [
				['properties' => [$key => ['type' => 'array', 'items' => ['not' => ['required' => [$id]]]]]],
				['required' => ['overwriteExisting'], 'properties' => ['overwriteExisting' => ['type' => 'boolean', 'enum' => [true]]]],
			];
		}
		return $data;
	}

	/** Group identical variants once, including when a feature flag has no effect on a free plan. */
	public static function getSchemas() {
		static $catalog = null;
		if (isset($catalog)) {
			return $catalog;
		}
		$userRead = self::READ_USERS;
		$userRead['inputSchema']['properties'] = (object) [];
		$catalog = [
			'templates' => self::templates(),
			'read' => ['calendars' => self::READ_CALENDAR, 'users' => $userRead],
			'userSettingKeys' => array_keys(self::getUserSettingOptionMap()),
			'userSettingAliases' => self::userSettingAliases(),
			'tabs' => [],
		];
		foreach (self::TABS as $key => $tab) {
			$variants = [];
			$cases = [];
			foreach (empty($tab['users']) ? ['day', 'hotel'] : ['users'] as $type) {
				foreach ([false, true] as $paid) {
					foreach (isset($tab['flag']) ? [false, true] : [false] as $enabled) {
						$value = self::contract($key, $tab, $type === 'hotel', $paid, $enabled);
						$index = array_search($value, $variants, true);
						if ($index === false) {
							$index = count($variants);
							$variants[] = $value;
						}
						$cases[$type . ':' . intval($paid) . ':' . intval($enabled)] = $index;
					}
				}
			}
			$catalog['tabs'][$key] = $tab + ['cases' => $cases, 'variants' => $variants];
		}
		return $catalog;
	}

	public static function versionHash() {
		return substr(sha1(wp_json_encode(self::getSchemas())), 0, 12);
	}

	private static function templates() {
		return [
			'chat' => [
				'Return ONLY valid JSON matching the Output JSON schema example (or an array of schedule rule objects when multiple dates/windows are needed). Never return the current state context JSON. No prose, Markdown or humanConfirmed.',
				'Target feature: {{feature}}',
				'Current Date{{calendarZone}}: {{today}} ({{weekday}}, timezone: {{timezone}})',
				'Current state context (reference only, DO NOT return this JSON):',
				'{{context}}',
				'Rules:',
				'{{rule}}',
				'Output JSON schema example:',
				'{{sample}}',
			],
			'paid' => 'Paid',
			'free' => 'Free',
			'calendarZone' => ' (Calendar Timezone)',
			'users' => 'Target Area: Users Management (plan: {{plan}}, timezone: {{timezone}})',
			'calendar' => 'Target Calendar: #{{calendarKey}} "{{name}}" (type: {{type}}, timezone: {{timezone}}, currency: {{currency}})',
			'date' => 'Current Date: {{today}} ({{weekday}}, timezone: {{timezone}})',
			'copy' => [
				'You are a configuration assistant for WordPress plugin Booking Package.',
				'{{target}}',
				'{{date}}',
				'Target Tab: {{label}}',
				'',
				'What you can configure on this tab:',
				'{{capabilities}}',
				'',
				'Existing items (reference only — DO NOT return this JSON unchanged):',
				'{{context}}',
				'',
				'{{example}}',
				'{{sample}}',
				'',
				'---',
				'Your Request (replace the bracketed line below with your actual instructions before sending):',
				'[Describe what you want to create, update, or change on the {{label}} tab]',
				'---',
				'Instructions for AI: Return ONLY valid JSON (optionally wrapped in ```json ... ```) fulfilling "Your Request" above. Do NOT copy the example JSON verbatim. If "Your Request" still contains the placeholder text, ask the user what they want to configure.',
				'{{language}}',
			],
			'example' => 'Output JSON schema example (format reference ONLY — DO NOT echo these example values; generate JSON strictly from "Your Request" below):',
			'planWarning' => 'Plan constraint: ',
			'userWarning' => 'Plan / feature constraint: ',
			'weekly' => 'Existing Weekly Templates (Day only, reference only): ',
			'noHolidays' => 'None in next 30 days',
			'schedule' => [
				'You are a scheduling assistant for WordPress plugin Booking Package.',
				'{{target}}.',
				'{{date}}.',
				'Existing Holidays: {{holidays}}.',
				'Existing Schedule Slots Loaded (30d): {{count}}.{{weekly}}',
				'',
				'What you can configure on the Schedules tab:',
				'{{capabilities}}',
				'',
				'{{example}}',
				'{{sample}}',
				'',
				'Rules:',
				'{{rules}}',
				'',
				'---',
				'Your Request (replace the bracketed line below with your actual schedule instructions before sending):',
				'[Describe the schedule slots you want to create, update, pause (paused), set availability to 0, delete, or schedule with publishAt]',
				'---',
				'Instructions for AI: Return ONLY valid JSON (a single JSON object or an array of rule objects, optionally wrapped in ```json ... ```) fulfilling "Your Request" above. Do NOT copy the example JSON verbatim. If "Your Request" still contains the placeholder text, ask the user what schedule changes they want.',
				'{{language}}',
			],
			'sharing' => '- Shared schedule restriction: this calendar shares schedules from another calendar and is read-only; edit the source calendar instead.',
			'locale' => 'Response Language: Write all explanations, confirmations, summaries, and follow-up questions in the user\'s language (environment locale: {{locale}}; match the language used in "Your Request" if provided). Keep all JSON property names, fixed enum values, and IDs strictly in English as defined in the schema.',
			'language' => 'Response Language: Write all explanations, confirmations, summaries, and follow-up questions in the same language as "Your Request". Keep all JSON property names, fixed enum values, and IDs strictly in English as defined in the schema.',
		];
	}

	private static function schedules($hotel, $paid, $enabled) {
		$rule = 'Weekdays: 0 Sunday to 6 Saturday. If startDate equals endDate (single day), you may omit weekdays or set it to that date\'s weekday.'
			. ' Supported schedule actions: create/update slots, pause/resume with paused (true/false), set availability to 0, delete unbooked existing slots with delete=true, and schedule publication with publishAt ("YYYY-MM-DD HH:MM", Unix timestamp, or null/"" to clear and publish immediately).'
			. ' When modifying existing slots (paused, delete, capacity/rooms: 0, publishAt), you may omit startTime, endTime, and intervalMinutes to target all existing slots on the matching dates (or pass startTime/endTime without intervalMinutes to target existing slots in [startTime, endTime) when endTime > startTime, or exact startTime when startTime === endTime). Booked slots are automatically protected.';
		if (!$hotel) {
			$rule .= ' Use breakTimes for excluded time windows (e.g. lunch breaks).';
			$rule .= ' For specific non-consecutive dates (e.g. Jan 20 and Jan 23 only), return a JSON array of single-day rule objects (each with startDate === endDate) or use excludeDates.';
			$rule .= ' capacity (integer >= 0) sets the maximum bookings/capacity per slot (0 closes availability): specify capacity only when creating new slots or changing capacity; omit capacity when updating existing slots solely for paused, publishAt, title, or bookingDeadlineMinutes (omitting capacity preserves existing capacity — do NOT fill it with the sample value 1).';
			$rule .= ' Day calendars do not use cost or nightlyRate on date-based slots or weeklyTemplates (configure prices in the Services tab); omit them.';
			$rule .= ' Optional fields: title (slot label; omit on existing-slot updates if unchanged to preserve existing title), bookingDeadlineMinutes (integer >= 0 minutes before slot start when booking closes; 0 for no cutoff; omit on existing-slot updates if unchanged to preserve existing deadline), overwriteExisting (boolean, default true), conflictPolicy ("skip_booked" or "error").';
			$rule .= ' Weekly Schedule Templates (Day calendars only): You can also configure recurring weekday templates via weeklyTemplates[] (either alone without startDate/endDate, or together with date-based slots). Free plan allows editing all weekdays 0..6 in weeklyTemplates (single-day limit applies only to date-based slots).'
				. ' Each weeklyTemplates[] item requires weekday (0..6) or weekdays ([0..6]). For creating new templates, specify time ("HH:MM"), times (["HH:MM",...]), or startTime + endTime + intervalMinutes (with optional breakTimes); when updating, pausing/resuming, or deleting all existing templates for the specified weekday(s), you may omit time/times/startTime.'
				. ' Optional fields in weeklyTemplates[]: title (string, create default ""), capacity (integer >= 0, create default 1), deadlineTime (integer >= 0 minutes before slot start, create default 0), paused (boolean, create default false), delete (boolean, default false — true deletes matching existing template slot).'
				. ' When updating an existing (weekday, time) template slot with overwriteExisting=true, OMIT any unchanged field (title, capacity, deadlineTime, paused) to preserve its existing value (do NOT fill omitted fields with sample values). When overwriteExisting=false, existing matching template slots are skipped and only new times are added (delete: true still deletes).'
				. ' When returning weeklyTemplates, ALWAYS return a single top-level JSON object (e.g. {"weeklyTemplates": [...]}) — do NOT wrap it in a top-level JSON array.'
				. ' IMPORTANT: Updating weeklyTemplates does NOT automatically modify existing date-specific schedules.';
		} else {
			$rule .= ' Hotel calendars use rooms (integer >= 0, number of rooms available per night; 0 closes availability) and nightlyRate (integer >= 0, room nightly rate in minor units), and do NOT use startTime, endTime, intervalMinutes, breakTimes, slots, weeklyTemplates, or bookingDeadlineMinutes.';
			$rule .= ' Specify rooms only when creating new dates or changing the room count; omit rooms when updating existing dates solely for nightlyRate, paused, or publishAt (omitting rooms preserves the existing room count — do NOT fill it with the sample value 1).';
			$rule .= ' Specify nightlyRate only when creating new dates or changing the nightly rate; omit nightlyRate when updating existing dates solely for rooms, paused, or publishAt (omitting nightlyRate preserves the existing nightly rate).';
			$rule .= ' Optional fields: overwriteExisting (boolean, default true), conflictPolicy ("skip_booked" or "error").';
		}
		if (!$paid) {
			$rule .= ' Free plan: single day only for date-based slots (startDate must equal endDate; only one date allowed).'
				. (!$hotel ? ' Weekly templates (weeklyTemplates[]) remain editable for all weekdays 0..6 on Free plan.' : '');
		}
		$rules = [
			'- weekdays: integers 0=Sun, 1=Mon, 2=Tue, 3=Wed, 4=Thu, 5=Fri, 6=Sat (7 is accepted and normalized to 0; day names like "mon" are also accepted). Defaults to all weekdays [0..6]; for a single day (startDate === endDate), weekdays may be omitted.',
			'- excludeDates: array of "YYYY-MM-DD" dates to skip; skipRegularHolidays: boolean (default false) to automatically skip calendar regular holidays.',
			$paid
				? '- Limits: date range max 90 days and max 500 slots per bulk operation.'
				: '- Date limit: single day only for date-based slots (startDate must equal endDate; only one distinct date is permitted per operation; max 500 slots). Weekly templates (weeklyTemplates[]) may still target all weekdays 0..6 on Free plan.',
			'- Do NOT modify booked slots; the server automatically protects existing reservations.'
		];
		if (!$hotel) {
			array_unshift($rules, '- breakTimes: array of { "start": "HH:MM", "end": "HH:MM" } windows to exclude.');
			array_unshift($rules, '- startTime/endTime: 24-hour HH:MM format. For creating new slots, slots are generated while slotStart + intervalMinutes <= endTime (or a single slot when startTime === endTime).');
			$rules[] = '- weeklyTemplates[] (Day only): may be submitted alone without startDate/endDate; always return a single top-level JSON object ({"weeklyTemplates": [...]}) rather than a top-level array. Updating weeklyTemplates does NOT automatically modify existing date-specific schedules.';
		}
		return [
			'rule' => $rule,
			'sample' => [
				'startDate' => '{{startDate}}',
				'endDate' => '{{endDate}}',
				'weekdays' => ($paid ? [1, 2, 3, 4, 5] : [1]),
				'paused' => false,
				'skipRegularHolidays' => true,
			] + ($hotel ? ['rooms' => 1, 'nightlyRate' => 0] : []) + (!$hotel ? [
				'startTime' => '09:00',
				'endTime' => '17:00',
				'intervalMinutes' => 60,
				'breakTimes' => [['start' => '12:00', 'end' => '13:00']],
				'title' => '',
				'capacity' => 1,
				'bookingDeadlineMinutes' => 0,
			] : []),
			'copy' => [
				'capabilities' => ($hotel
					? [
						'- Create or update daily room availability across a date range (startDate/endDate/weekdays/excludeDates/skipRegularHolidays) or a JSON array of rule objects (useful for non-consecutive dates).',
						'- rooms (integer >= 0; number of rooms available per night; 0 closes availability): specify only when creating new dates or changing the room count. Omit rooms when updating existing dates solely for nightlyRate, paused, or publishAt so the existing room count is preserved (do NOT fill with sample values).',
						'- nightlyRate (integer >= 0; room nightly rate in minor units): specify only when creating new dates or changing the nightly rate. Omit nightlyRate when updating existing dates solely for rooms, paused, or publishAt so the existing nightly rate is preserved (do NOT fill with sample values).',
						'- Pause or resume dates with paused: true / false.',
						'- Delete unbooked existing dates with delete: true (dates with active bookings are automatically protected).',
						'- Schedule future publication with publishAt ("YYYY-MM-DD", "YYYY-MM-DD HH:MM", ISO-8601, YYYYMMDDHHMM, or Unix timestamp), or clear it to publish immediately with publishAt: null, "", false, or 0.',
						'- Control existing unbooked date handling with overwriteExisting (boolean, default true) and booked-slot conflicts with conflictPolicy ("skip_booked" [default] or "error").',
						'- Hotel calendar: time-slot fields (startTime, endTime, intervalMinutes, breakTimes, slots, bookingDeadlineMinutes) are NOT used on Hotel calendars — omit them.',
					]
					: [
						'- Create or update schedule slots across a date range (startDate/endDate/weekdays/excludeDates/skipRegularHolidays), explicit slots[] array ([{ date, ... }]), or a JSON array of rule objects (useful for non-consecutive dates/windows).',
						'- capacity (integer >= 0; maximum bookings/capacity per slot; 0 closes availability): specify only when creating new slots or changing capacity. Omit capacity when updating existing slots solely for paused, publishAt, title, or bookingDeadlineMinutes so existing capacity is preserved (do NOT fill with sample values).',
						'- title (string; optional slot label) and bookingDeadlineMinutes (integer minutes >= 0 before slot start when booking closes; 0 for no cutoff): omit on existing-slot updates when unchanged so existing values are preserved.',
						'- Pause or resume slots with paused: true / false.',
						'- Delete unbooked existing slots with delete: true (slots with active bookings are automatically protected).',
						'- Schedule future publication with publishAt ("YYYY-MM-DD", "YYYY-MM-DD HH:MM", ISO-8601, YYYYMMDDHHMM, or Unix timestamp), or clear it to publish immediately with publishAt: null, "", false, or 0.',
						'- Control existing unbooked slot handling with overwriteExisting (boolean, default true) and booked-slot conflicts with conflictPolicy ("skip_booked" [default] or "error").',
						'- Day calendar: generate time slots with startTime, endTime (24-hour "HH:MM"), intervalMinutes (integer 1..1440, default 60), and breakTimes ([{ "start": "HH:MM", "end": "HH:MM" }]), or specify time ("HH:MM") / hour (0..23) + min (0..59) inside slots[].',
						'- Day calendar modifications: omit startTime, endTime, and intervalMinutes when modifying existing slots (paused / delete / capacity: 0 / publishAt) across whole dates, or pass startTime/endTime without intervalMinutes to target existing slots in a time window.',
						'- Day calendar restriction: cost and nightlyRate are NOT used on Day calendars (neither on date-based slots nor weeklyTemplates; configure prices in the Services tab) — omit them.',
						'- Weekly Schedule Templates (Day calendars only; omit on Hotel calendars): configure recurring weekday templates via weeklyTemplates[] (either alone without startDate/endDate, or together with date-based slots). Free plan allows editing all weekdays 0..6 in weeklyTemplates.',
						'- weeklyTemplates[] item schema: weekday (0=Sun..6=Sat) or weekdays ([0..6]) [required]; time ("HH:MM"), times (["HH:MM",...]), or startTime + endTime + intervalMinutes (+ optional breakTimes) [required for creating new templates; may be omitted when updating, pausing/resuming, or deleting all existing templates for the specified weekday(s)]; optional title (string, create default ""), capacity (integer >= 0, create default 1), deadlineTime (integer >= 0 minutes before slot start, create default 0), paused (boolean, create default false), delete (boolean, default false — true deletes matching existing template slot).',
						'- weeklyTemplates[] update rule: when updating existing (weekday, time) templates with overwriteExisting=true, OMIT any unchanged field (title, capacity, deadlineTime, paused) so existing values are preserved (do NOT fill omitted fields with sample values). When overwriteExisting=false, existing matching templates are skipped and only new times are added (delete: true still deletes).',
						'- When returning weeklyTemplates, ALWAYS return a single top-level JSON object ({"weeklyTemplates": [...]}) — do NOT wrap it in a top-level array.',
						'- IMPORTANT: Updating weeklyTemplates does NOT automatically modify existing date-specific schedules.',
					]),
				'rules' => $rules,
				'sample' => [
					'startDate' => '{{startDate}}',
					'endDate' => '{{endDate}}',
					'weekdays' => ($hotel ? ($paid ? [0, 1, 2, 3, 4, 5, 6] : ['{{weekday}}']) : ($paid ? [1, 2, 3, 4, 5] : ['{{weekday}}'])),
					'excludeDates' => [],
					'skipRegularHolidays' => true,
				] + ($hotel ? ['rooms' => 5, 'nightlyRate' => '{{nightlyRate}}'] : []) + (!$hotel ? [
					'startTime' => '09:00',
					'endTime' => '17:00',
					'intervalMinutes' => 60,
					'breakTimes' => [['start' => '12:00', 'end' => '13:00']],
					'title' => 'Regular Slot',
					'capacity' => 2,
					'bookingDeadlineMinutes' => 60,
				] : []) + ['paused' => false, 'publishAt' => null],
			],
			'tool' => [
				'name' => 'admin_bulk_upsert_schedules',
				'title' => 'Bulk Upsert Calendar Schedules',
				'description' => 'Generates, updates, pauses (paused), deletes (delete=true), or schedules publication (publishAt) of ' . ($hotel
					? 'hotel calendar slots across dates with rooms (including 0) and nightlyRate. Omit unchanged fields (rooms or nightlyRate) when updating existing dates to preserve existing values. Call admin_get_calendar_state first to check today\'s date, weekday, timezone, and existing settings. Requires humanConfirmed=true after showing a preview to the administrator. Protects slots with existing ' . ($paid ? 'bookings.' : 'bookings. Free plan limit: single day only (startDate === endDate) for date-based slots.')
					: 'date-based schedule slots AND/OR weekly schedule templates (weeklyTemplates[], Day calendars only) with weekday filtering, excluded dates, break windows, capacity (including 0), title, and bookingDeadlineMinutes/deadlineTime. Day calendars do not use cost or nightlyRate on date-based slots or weeklyTemplates (configure prices in the Services tab). When supplying weeklyTemplates only, startDate/endDate are not required and Free plan allows all weekdays 0..6; time/times/startTime may be omitted in weeklyTemplates[] to update, pause/resume, or delete all existing templates for the specified weekday(s). Omit unchanged fields when updating existing slots/templates to preserve existing values. Updating weeklyTemplates does not automatically modify existing date-specific schedules. Call admin_get_calendar_state first to check today\'s date, weekday, timezone, and existing settings. Requires humanConfirmed=true after showing a preview to the administrator. Protects booked date ' . ($paid
						? 'slots.'
						: 'slots. Free plan limit: single day only (startDate === endDate) for date-based slots; weeklyTemplates may still edit all weekdays 0..6.')),
				'readOnlyHint' => false,
				'consequentialHint' => true,
				'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'consequentialHint' => true],
				'inputSchema' => [
					'type' => 'object',
					'additionalProperties' => true,
					'required' => ['calendarKey', 'humanConfirmed'],
					'properties' => [
						'calendarKey' => self::CALENDAR_KEY,
						'humanConfirmed' => ['type' => 'boolean'],
						'startDate' => [
							'type' => 'string',
							'description' => ($paid
								? 'Start date in YYYY-MM-DD format.'
								: 'Target date in YYYY-MM-DD format. Free plan restriction: single day only (startDate must equal endDate; multi-day bulk schedules are not allowed).'),
						],
						'endDate' => [
							'type' => 'string',
							'description' => ($paid
								? 'End date in YYYY-MM-DD format.'
								: 'End date in YYYY-MM-DD format. Free plan restriction: must equal startDate (single day only; multi-day bulk schedules are not allowed).'),
						],
						'weekdays' => ['description' => 'Select weekdays from 0 (Sunday) to 6 (Saturday).', 'type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 6]],
						'excludeDates' => ['description' => 'Skip listed YYYY-MM-DD dates in the range.', 'type' => 'array', 'items' => ['type' => 'string']],
						'skipRegularHolidays' => ['description' => 'Skip dates marked as regular holidays.', 'type' => 'boolean'],
						'paused' => ['type' => 'boolean', 'description' => 'Set true to pause slots or false to resume.'],
						'delete' => ['type' => 'boolean', 'description' => 'Set true to delete matching unbooked existing schedule slots.'],
						'publishAt' => [
							'type' => ['string', 'integer', 'null'],
							'description' => 'Scheduled publish datetime (YYYY-MM-DD HH:MM), Unix timestamp, or null/empty/0 to clear and publish immediately.',
						],
						'overwriteExisting' => ['description' => 'Set true to change existing slots. Omit unchanged fields to retain their values.', 'type' => 'boolean'],
						'conflictPolicy' => ['description' => 'Skip booked slots or stop with an error.', 'type' => 'string', 'enum' => ['skip_booked', 'error']],
					] + ($hotel ? [
						'rooms' => [
							'type' => 'integer',
							'minimum' => 0,
							'description' => 'Number of rooms available per night (0 closes availability). Specify only when creating new dates or changing the room count; omit when updating existing dates solely for nightlyRate, paused, or publishAt so existing room counts are preserved (do not fill with sample values).',
						],
						'nightlyRate' => [
							'type' => 'integer',
							'minimum' => 0,
							'description' => self::NIGHTLY_RATE,
						],
					] : []) + (!$hotel ? [
						'startTime' => ['description' => 'Day slot window start in local HH:MM.', 'type' => 'string'],
						'endTime' => ['description' => 'Day slot window end in local HH:MM.', 'type' => 'string'],
						'intervalMinutes' => ['description' => 'Length of each generated Day slot in minutes.', 'type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
						'breakTimes' => ['description' => 'Local HH:MM start and end pairs to exclude from generation.', 'type' => 'array', 'items' => ['type' => 'object', 'properties' => ['start' => ['type' => 'string'], 'end' => ['type' => 'string']]]],
						'slots' => [
							'type' => 'array', 'minItems' => 1, 'maxItems' => 500,
							'description' => 'Explicit Day slots. Use date and time on creation. Omit time to target existing slots for a date.',
							'items' => [
								'type' => 'object', 'required' => ['date'],
								'properties' => [
									'date' => ['type' => 'string', 'description' => 'Local YYYY-MM-DD date.'],
									'time' => ['type' => 'string', 'description' => 'Local HH:MM slot start.'],
									'capacity' => ['type' => 'integer', 'minimum' => 0],
									'paused' => ['type' => 'boolean'],
									'delete' => ['type' => 'boolean'],
									'title' => ['type' => 'string'],
									'bookingDeadlineMinutes' => ['type' => 'integer', 'minimum' => 0],
								],
							],
						],
						'title' => [
							'type' => 'string',
							'description' => 'Optional slot title/label. Omit when updating existing slots without changing the title so existing titles are preserved.',
						],
						'capacity' => [
							'type' => 'integer',
							'minimum' => 0,
							'description' => 'Maximum number of bookings/capacity per slot (0 closes availability). Specify only when creating new slots or changing capacity; omit when updating existing slots solely for paused, publishAt, title, or bookingDeadlineMinutes so existing capacity is preserved (do not fill with sample values).',
						],
						'bookingDeadlineMinutes' => [
							'type' => 'integer',
							'minimum' => 0,
							'description' => 'Minutes before slot start when booking closes (0 for no cutoff). Omit when updating existing slots without changing the deadline so existing deadlines are preserved.',
						],
						'weeklyTemplates' => [
							'type' => 'array',
							'description' => 'Day calendars only (unsupported on Hotel calendars). Bulk create, update, or delete weekly schedule templates (booking_package_template_schedules). May be supplied alone (startDate/endDate not required) or together with date-based slots. Free plan allows editing all weekdays 0..6 in weeklyTemplates. Day calendars do not use cost or nightlyRate on date-based slots or weeklyTemplates (configure prices in the Services tab). Time (time/times/startTime) is required when creating new templates, but may be omitted when updating, pausing/resuming, or deleting all existing templates for the specified weekday(s). Omit unchanged optional fields (title, capacity, deadlineTime, paused) when updating existing templates so existing values are preserved (do not fill with sample values). Note: updating weeklyTemplates does NOT automatically modify existing date-specific schedules.',
							'items' => [
								'type' => 'object',
								'properties' => [
									'weekday' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 6, 'description' => 'Single weekday (0=Sun..6=Sat). Specify weekday or weekdays.'],
									'weekdays' => [
										'type' => 'array',
										'items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 6],
										'description' => 'Array of weekdays (0=Sun..6=Sat). Specify weekday or weekdays.',
									],
									'time' => [
										'type' => 'string',
										'description' => 'Single 24-hour HH:MM time. Required for new templates (via time, times, or startTime/endTime); omit to target all existing templates on the specified weekday(s).',
									],
									'times' => [
										'type' => 'array',
										'items' => ['type' => 'string'],
										'description' => 'Array of 24-hour HH:MM times. Required for new templates (via time, times, or startTime/endTime); omit to target all existing templates on the specified weekday(s).',
									],
									'startTime' => [
										'type' => 'string',
										'description' => 'Window start time (HH:MM) when generating template slots by interval. Omit when modifying all existing templates on the specified weekday(s).',
									],
									'endTime' => ['type' => 'string', 'description' => 'Window end time (HH:MM) when generating template slots by interval.'],
									'intervalMinutes' => [
										'type' => 'integer',
										'minimum' => 1,
										'maximum' => 1440,
										'description' => 'Slot interval in minutes (default 60) when using startTime/endTime.',
									],
									'breakTimes' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['start' => ['type' => 'string'], 'end' => ['type' => 'string']]]],
									'title' => ['type' => 'string', 'description' => 'Optional template slot title (new default ""). Omit on update if unchanged.'],
									'capacity' => [
										'type' => 'integer',
										'minimum' => 0,
										'description' => 'Optional template slot capacity >= 0 (new default 1). Omit on update if unchanged.',
									],
									'deadlineTime' => [
										'type' => 'integer',
										'minimum' => 0,
										'description' => 'Optional booking deadline minutes before slot start >= 0 (new default 0). Omit on update if unchanged.',
									],
									'paused' => [
										'type' => 'boolean',
										'description' => 'Pause (true) or resume (false) matching template slots (new default false). Omit on update if unchanged.',
									],
									'delete' => ['type' => 'boolean', 'description' => 'Set true to delete matching existing weekly template slots.'],
								],
							],
						],
					] : []),
				],
			],
		];
	}

	private static function holidays($hotel, $paid, $enabled) {
		$rule = 'action: add or remove. Specify dates[] (YYYY-MM-DD) OR startDate + endDate (max 366 days) + weekdays (0=Sun..6=Sat).';
		return [
			'rule' => $rule,
			'sample' => ['action' => 'add', 'dates' => ['{{tomorrow}}']],
			'copy' => [
				'guide' => 'Add or remove holidays. Set action to add or remove. Use dates or startDate and endDate with weekdays (0 Sunday through 6 Saturday).',
				'capabilities' => [
					'- Calendar compatibility: Supported on both Day and Hotel calendars (read-only if the calendar shares schedules from another calendar).',
					'- Supported actions: add or remove regular holidays via action ("add" [default] or "remove").',
					'- Target dates (choose one): dates[] (non-empty array of "YYYY-MM-DD" strings) OR startDate + endDate ("YYYY-MM-DD", startDate <= endDate, max 366 days) + weekdays (non-empty array of integers 0=Sun..6=Sat).',
				],
				'warning' => '',
			],
			'intro' => self::CALENDAR_INTRO,
			'tool' => [
				'name' => 'admin_manage_regular_holidays',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'calendarKey' => self::CALENDAR_KEY,
						'humanConfirmed' => self::CONFIRMATION,
						'action' => ['description' => 'Add holidays by default or remove them to reopen dates.', 'enum' => ['add', 'remove'], 'type' => 'string'],
						'dates' => ['description' => 'Explicit holiday dates in YYYY-MM-DD format. Omit range fields when supplied.', 'type' => 'array', 'minItems' => 1, 'items' => ['type' => 'string']],
						'endDate' => ['description' => 'Last local date in YYYY-MM-DD format, at most 365 days after startDate.', 'type' => 'string'],
						'startDate' => ['description' => 'First local date in YYYY-MM-DD format.', 'type' => 'string'],
						'weekdays' => ['description' => 'Weekdays to select within the range, 0 Sunday to 6 Saturday.', 'type' => 'array', 'minItems' => 1, 'items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 6]],
					],
					'required' => ['humanConfirmed'],
					'oneOf' => [
						[
							'required' => ['dates'],
							'not' => ['anyOf' => [['required' => ['startDate']], ['required' => ['endDate']], ['required' => ['weekdays']]]],
						],
						['required' => ['startDate', 'endDate', 'weekdays'], 'not' => ['required' => ['dates']]],
					],
				],
			],
		];
	}

	private static function formFields($hotel, $paid, $enabled) {
		$rule = 'mode: append or replace_custom (never use "replace"). Use mode="append" to add new fields while keeping existing ones (existing IDs are rejected in append mode), or mode="replace_custom" to replace all custom fields while preserving system/protected fields. Each field in fields[] needs a unique non-system id (alphanumeric/underscore/hyphen starting with a letter), name, type (TEXT, SELECT, CHECK, RADIO or TEXTAREA), required (true, false, or "frontend_only"), active (boolean), url, placeholder, description, isName, isEmail, isSms, isLocation, isTerms, saveUserInput, target ("all", "customers", or "users"), and non-empty options[] for SELECT, CHECK, or RADIO.'
			. ($enabled ? ' Optional: groupId (string).' : '');
		return [
			'rule' => $rule,
			'sample' => [
				'mode' => 'append',
				'fields' => [
					[
						'id' => 'preference',
						'name' => 'Preference',
						'url' => '',
						'placeholder' => '',
						'description' => '',
						'active' => true,
						'required' => false,
						'isName' => false,
						'isEmail' => false,
						'isSms' => false,
						'isLocation' => false,
						'isTerms' => false,
						'saveUserInput' => true,
						'target' => 'all',
						'type' => 'SELECT',
						'options' => ['A', 'B'],
					] + ($enabled ? ['groupId' => ''] : []),
				],
			],
			'copy' => [
				'guide' => 'Use append or replace_custom. Give each field a unique ID. Use TEXT, SELECT, CHECK, RADIO or TEXTAREA. Include choices for selection fields.',
				'capabilities' => [
					'- Calendar compatibility: Supported on both Day and Hotel calendars.',
					'- Supported actions: mode: "append" (default — keep existing fields and add new ones) OR mode: "replace_custom" (replace custom fields while keeping protected/system fields such as name, email, terms, address, SMS, firstname, lastname). Never use "replace".',
					'- fields[] item fields: id (required unique non-system identifier matching ^[A-Za-z][A-Za-z0-9_-]*$, not "constructor" or "prototype"), name (required non-empty string), url (string, default ""), placeholder (string, default ""), description (string, default ""), type ("TEXT", "SELECT", "CHECK", "RADIO", or "TEXTAREA"), required (true, false, or "frontend_only", default false), active (boolean, default true), isName (boolean, default false), isEmail (boolean, default false), isSms (boolean, default false), isLocation (boolean, default false), isTerms (boolean, default false), saveUserInput (boolean, default true), target ("all", "customers", or "users", default "all"), options[] (array of non-empty strings — required and non-empty for SELECT/CHECK/RADIO; optional for ' . ($enabled ? 'TEXT/TEXTAREA), groupId (optional string).' : 'TEXT/TEXTAREA).'),
				],
				'warning' => '',
			],
			'intro' => self::CALENDAR_INTRO,
			'tool' => [
				'name' => 'admin_bulk_add_form_fields',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'calendarKey' => self::CALENDAR_KEY,
						'humanConfirmed' => self::CONFIRMATION,
						'fields' => [
							'type' => 'array',
							'minItems' => 1,
							'items' => [
								'type' => 'object',
								'properties' => [
									'name' => ['type' => 'string', 'minLength' => 1],
									'active' => ['type' => 'boolean'],
									'id' => ['type' => 'string', 'pattern' => '^[A-Za-z][A-Za-z0-9_-]*$'],
									'url' => ['type' => 'string'],
									'placeholder' => ['type' => 'string'],
									'description' => ['type' => 'string'],
									'type' => ['type' => 'string', 'enum' => ['TEXT', 'SELECT', 'CHECK', 'RADIO', 'TEXTAREA']],
									'required' => ['type' => ['boolean', 'string'], 'enum' => [true, false, 'frontend_only']],
									'isName' => ['type' => 'boolean'],
									'isEmail' => ['type' => 'boolean'],
									'isSms' => ['type' => 'boolean'],
									'isLocation' => ['type' => 'boolean'],
									'isTerms' => ['type' => 'boolean'],
									'saveUserInput' => ['type' => 'boolean'],
									'target' => ['type' => 'string', 'enum' => ['all', 'customers', 'users']],
									'options' => ['type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1]],
								] + ($enabled ? ['groupId' => ['type' => 'string']] : []),
								'required' => ['name', 'id', 'type'],
								'allOf' => [
									[
										'if' => ['properties' => ['type' => ['enum' => ['SELECT', 'CHECK', 'RADIO']]], 'required' => ['type']],
										'then' => [
											'required' => ['options'],
											'properties' => ['options' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'string', 'minLength' => 1]]],
										],
									],
								],
							],
						],
						'mode' => ['type' => 'string', 'enum' => ['append', 'replace_custom']],
					],
					'required' => ['humanConfirmed', 'fields'],
				],
			],
		];
	}

	private static function services($hotel, $paid, $enabled) {
		$rule = ($hotel ? 'Services are only supported on Day calendars (not supported on Hotel calendars). ' : '')
			. 'For updates, set overwriteExisting=true at root and put integer serviceKey inside each item of services[]. Key fields: name, description, active (boolean), target ("all", "customers", or "users"), basePrice (integer >= 0), durationMinutes (integer >= 1)'
			. ($paid ? ', expirationDateEnabled (boolean), expirationDateFrom, expirationDateTo ("YYYY-MM-DD"), price2..price6 (optional integers >= 0), availableHoursByDay (weekday map {"sun":[0..23],...,"holiday":[...]} — on update, only specified weekdays are overwritten while untouched weekdays are preserved; pass {} to clear), allowMultipleOptions (boolean)' : '')
			. '.';
		if ($paid && $enabled) {
			$availability = 'Choose when to stop offering the service: "always_available" (default) never stops it, "stop_when_booked" stops it when the slot has at least one booking, "stop_when_unbooked" stops it when the slot has no bookings, and "booking_limit" stops it when bookings reach bookingLimitCount.';
			$exception = 'If true, keep the service available when the same service is already booked at the same start time. If false (default), apply the rule without this exception.';
			$scope = 'For availabilityRule="booking_limit", count bookings by day ("per_day"), by time slot ("per_time_slot", default), or by shared start time ("per_start_time").';
			$count = 'For availabilityRule="booking_limit", set the number of bookings that stops the service within bookingLimitScope (integer >= 0).';
			$omit = ' Omit unchanged fields on update to keep existing values.';
			$rule .= ' availabilityRule: ' . $availability . ' allowSameStartTimeException (boolean): ' . $exception
				. ' bookingLimitScope: ' . $scope . ' bookingLimitCount: ' . $count . $omit;
		}
		if ($paid) {
			$rule .= ' Nest requested options under the parent service as options: [{key, name, active, description, additionalMinutes, basePrice, price2..price6}] rather than creating separate services. Updating options replaces the options array; keep existing options (including key/active/description) from context when appending new ones.';
		}
		$capabilities = [
			$hotel
				? '- Calendar compatibility: NOT supported on Hotel calendars (Services are supported on Day calendars ONLY; requests on Hotel calendars are rejected).'
				: '- Calendar compatibility: Supported on Day calendars only.',
			'- Supported actions: create new services (overwriteExisting: false — omit serviceKey) or update existing services (overwriteExisting: true with integer serviceKey inside each item of services[]).',
			$paid
				? '- services[] item fields: serviceKey (required on update), name (non-empty string, required on create), description (string, default ""), active (boolean, default true), target ("all" [default], "customers", or "users"), basePrice (integer >= 0, default 0), price2..price6 (optional integers >= 0, default 0 on create), durationMinutes (integer >= 1, required on create), expirationDateEnabled (boolean, default false), expirationDateFrom ("YYYY-MM-DD"), expirationDateTo ("YYYY-MM-DD"), availableHoursByDay (weekday hour map {"sun":[0..23],...,"holiday":[...]} — on update, only specified weekdays are overwritten while untouched weekdays are preserved; pass {} to clear), allowMultipleOptions (boolean, default false).'
				: '- services[] item fields: serviceKey (required on update), name (non-empty string, required on create), description (string, default ""), active (boolean, default true), target ("all" [default], "customers", or "users"), basePrice (integer >= 0, default 0), durationMinutes (integer >= 1, required on create).'
		];
		if ($paid && $enabled) {
			$capabilities[] = '- availabilityRule: "always_available" (default) never stops service; "stop_when_booked" stops it for slots with bookings; "stop_when_unbooked" stops it for empty slots; "booking_limit" stops it at bookingLimitCount (integer >= 0).'
				. ' For "booking_limit", set bookingLimitScope to "per_day" (daily), "per_time_slot" (each slot, default), or "per_start_time" (each distinct start time).'
				. ' Set allowSameStartTimeException (boolean, default false) to true to keep the service available if it is already booked at the same start time.' . $omit;
		}
		if ($paid) {
			$capabilities[] = '- options[]: [{ key (optional existing positive integer), name (required), active (boolean), description (string), additionalMinutes (integer >= 0), basePrice (integer >= 0), price2..price6 (optional integers >= 0) }] under each parent service (updating options replaces the options array; keep existing options from context when appending, or pass [] to clear).';
		}
		return [
			'rule' => $rule,
			'sample' => [
				'overwriteExisting' => false,
				'services' => [
					[
						'name' => 'Consultation',
						'description' => '',
						'active' => true,
						'target' => 'all',
						'basePrice' => ($paid ? 5000 : 0),
						'durationMinutes' => 30,
					] + ($paid ? ['expirationDateEnabled' => false, 'price2' => 0, 'availableHoursByDay' => (object) [], 'allowMultipleOptions' => false] : []) + ($paid && $enabled ? [
						'availabilityRule' => 'always_available',
						'allowSameStartTimeException' => false,
						'bookingLimitScope' => 'per_time_slot',
						'bookingLimitCount' => 0,
					] : []) + ($paid ? ['options' => [['name' => 'Extension 15m', 'additionalMinutes' => 15, 'basePrice' => 1500, 'price2' => 0]]] : []),
				],
			],
			'copy' => [
				'guide' => 'Create services or supply serviceKey and overwriteExisting=true for updates. Use durationMinutes and integer ' . ($paid
					? 'prices (basePrice, and optional price2-price6). Service options accept name, additionalMinutes, and basePrice (plus optional price2-price6).'
					: 'basePrice.'),
				'capabilities' => $capabilities,
				'warning' => '',
			],
			'intro' => self::CALENDAR_INTRO,
			'tool' => [
				'name' => 'admin_bulk_upsert_services',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'calendarKey' => self::CALENDAR_KEY,
						'humanConfirmed' => self::CONFIRMATION,
						'services' => [
							'description' => 'Day calendar services to create or partially update.',
							'type' => 'array',
							'minItems' => 1,
							'items' => [
								'type' => 'object',
								'properties' => [
									'name' => ['description' => 'Service name. Required only on creation.', 'type' => 'string'],
									'active' => ['description' => 'Enable or disable the service.', 'type' => 'boolean'],
									'serviceKey' => ['description' => 'Existing service ID. Supply only on update with overwriteExisting=true.', 'type' => 'integer', 'minimum' => 1],
									'description' => ['description' => 'Customer-facing explanation of the service.', 'type' => 'string'],
									'target' => ['description' => 'Make the service available to everyone, customers or registered users.', 'type' => 'string', 'enum' => ['all', 'customers', 'users']],
									'basePrice' => ['description' => 'Base service price. Omit on update to retain the current price.', 'type' => 'integer', 'minimum' => 0],
									'durationMinutes' => ['description' => 'Service duration in minutes. Required only on creation.', 'type' => 'integer', 'minimum' => 1],
								] + ($paid ? [
									'expirationDateEnabled' => ['type' => 'boolean'],
									'expirationDateFrom' => ['type' => 'string'],
									'expirationDateTo' => ['type' => 'string'],
									'price2' => ['type' => 'integer', 'minimum' => 0],
									'price3' => ['type' => 'integer', 'minimum' => 0],
									'price4' => ['type' => 'integer', 'minimum' => 0],
									'price5' => ['type' => 'integer', 'minimum' => 0],
									'price6' => ['type' => 'integer', 'minimum' => 0],
									'availableHoursByDay' => ['description' => 'Map weekday names to allowed hours 0-23. Omitted days retain existing hours. An empty object clears all hours.', 'type' => 'object'],
									'allowMultipleOptions' => ['type' => 'boolean'],
								] : []) + ($paid && $enabled ? [
									'availabilityRule' => ['description' => $availability . $omit, 'type' => 'string', 'enum' => ['always_available', 'stop_when_booked', 'stop_when_unbooked', 'booking_limit']],
									'allowSameStartTimeException' => ['description' => $exception . $omit, 'type' => 'boolean'],
									'bookingLimitScope' => ['description' => $scope . $omit, 'type' => 'string', 'enum' => ['per_day', 'per_time_slot', 'per_start_time']],
									'bookingLimitCount' => ['description' => $count . $omit, 'type' => 'integer', 'minimum' => 0],
								] : []) + ($paid ? [
									'options' => [
										'description' => 'Replace all options. Preserve existing entries when appending and use an empty list to clear.',
										'type' => 'array',
										'items' => [
											'type' => 'object',
											'required' => ['name'],
											'properties' => [
												'key' => ['type' => 'integer', 'minimum' => 1],
												'name' => ['type' => 'string'],
												'active' => ['type' => 'boolean'],
												'description' => ['type' => 'string'],
												'additionalMinutes' => ['type' => 'integer', 'minimum' => 0],
												'basePrice' => ['type' => 'integer', 'minimum' => 0],
												'price2' => ['type' => 'integer', 'minimum' => 0],
												'price3' => ['type' => 'integer', 'minimum' => 0],
												'price4' => ['type' => 'integer', 'minimum' => 0],
												'price5' => ['type' => 'integer', 'minimum' => 0],
												'price6' => ['type' => 'integer', 'minimum' => 0],
											],
										],
									],
								] : []),
								'oneOf' => [
									['required' => ['name', 'durationMinutes'], 'not' => ['required' => ['serviceKey']]],
									['required' => ['serviceKey'], 'minProperties' => 2],
								],
							],
						],
					],
					'required' => ['humanConfirmed', 'services'],
				],
			],
		];
	}

	private static function guests($hotel, $paid, $enabled) {
		$rule = 'For creating new guests, set overwriteExisting=false at root and return ONLY the newly added guest item(s) without guestKey; do NOT include existing guests from context. For updates, set overwriteExisting=true at root and put guestKey inside each item of guests[]. '
			. ($hotel ? 'guestType: "adult" or "child". ' : 'Do NOT include guestType on Day calendars. countTowardCapacity: boolean. ')
			. 'Key fields: name, description, active, required'
			. (!$hotel ? ', countTowardCapacity' : '')
			. (!$hotel && $paid ? ', priceLevel ("base", "price2".."price6"), multiplyServicePrice (boolean), multiplyExtraCharge (boolean)' : '')
			. '. Options need unique integer count (>= 0), label'
			. ($hotel && $enabled
				? (', dailyRates: {mon..sun' . ($paid ? ', dayBeforeHoliday, holiday' : '') . '} (integers >= 0).')
				: ', extraCharge (integer >= 0).')
			. ' Updating options replaces the entire options array; when adding options to an existing guest, keep its existing options from context and append the new ones.';
		if (!$paid && !$hotel) {
			$rule .= ' Day guest option extraCharge must be 0.';
		}
		$capabilities = [
			'- Calendar compatibility: Supported on both Day and Hotel calendars with type-specific fields.',
			'- Supported actions: create new guests (overwriteExisting: false — return ONLY new guest item(s) without guestKey; do NOT include existing items) or update existing guests (overwriteExisting: true with integer guestKey inside each item of guests[]).',
			'- Common guests[] item fields: guestKey (required on update), name (non-empty string, required on create), description (string, default ""), active (boolean, default true), required (boolean, default false).'
		];
		if ($hotel) {
			$capabilities[] = '- Hotel calendar field: guestType ("adult" [default] or "child") is supported to classify adult vs. child guest selectors.';
		} else {
			$capabilities[] = '- Day calendar fields & restrictions: countTowardCapacity (boolean, default true — whether selected guests count toward capacity) is supported. guestType ("adult"/"child") is NOT supported on Day calendars — omit guestType and use countTowardCapacity instead.';
			if ($paid) {
				$capabilities[] = '- Day calendar pricing fields: priceLevel ("base" [default], "price2".."price6"), multiplyServicePrice (boolean, default false), multiplyExtraCharge (boolean, default false).';
			}
		}
		if ($hotel && $enabled) {
			$capabilities[] = $paid
					? '- options[] (required non-empty array on create; replaces entire options array on update — keep existing options from context when appending): [{ count (unique integer >= 0), label (non-empty string), dailyRates: { mon, tue, wed, thu, fri, sat, sun, dayBeforeHoliday, holiday } (integers >= 0) }].'
					: '- options[] (required non-empty array on create; replaces entire options array on update — keep existing options from context when appending): [{ count (unique integer >= 0), label (non-empty string), dailyRates: { mon, tue, wed, thu, fri, sat, sun } (integers >= 0) }].';
		} else if ($paid || $hotel) {
			$capabilities[] = '- options[] (required non-empty array on create; replaces entire options array on update — keep existing options from context when appending): [{ count (unique integer >= 0), label (non-empty string), extraCharge (integer >= 0) }].';
		} else {
			$capabilities[] = '- options[] (required non-empty array on create; replaces entire options array on update — keep existing options from context when appending): [{ count (unique integer >= 0), label (non-empty string), extraCharge: 0 }]. Option extraCharge must be 0.';
		}
		$optionProperties = [
			'count' => ['type' => 'integer', 'minimum' => 0],
			'label' => ['type' => 'string', 'minLength' => 1],
		];
		if ($hotel && $enabled) {
			$days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
			if ($paid) {
				$days[] = 'dayBeforeHoliday';
				$days[] = 'holiday';
			}
			$optionProperties['dailyRates'] = [
				'type' => 'object',
				'properties' => array_fill_keys($days, ['type' => 'integer', 'minimum' => 0]),
			];
			$options = [['count' => 1, 'label' => '1 adult', 'dailyRates' => array_fill_keys($days, 0)]];
		} else {
			$optionProperties['extraCharge'] = ['type' => 'integer', 'minimum' => 0];
			$options = [['count' => 0, 'label' => '0', 'extraCharge' => 0], ['count' => 1, 'label' => '1 adult', 'extraCharge' => 0]];
		}
		return [
			'rule' => $rule,
			'sample' => [
				'overwriteExisting' => false,
				'guests' => [
					['name' => 'Adults', 'description' => '', 'active' => true, 'required' => true] + ($hotel ? ['guestType' => 'adult'] : []) + (!$hotel ? ['countTowardCapacity' => true] : []) + (!$hotel && $paid ? ['priceLevel' => 'base', 'multiplyServicePrice' => false, 'multiplyExtraCharge' => false] : []) + [
						'options' => $options,
					],
				],
			],
			'copy' => [
				'guide' => 'Create guests or supply guestKey and overwriteExisting=true for updates. Each guest requires options with unique integer count and label.',
				'capabilities' => $capabilities,
				'warning' => '',
			],
			'intro' => self::CALENDAR_INTRO,
			'tool' => [
				'name' => 'admin_bulk_upsert_guests',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'calendarKey' => self::CALENDAR_KEY,
						'humanConfirmed' => self::CONFIRMATION,
						'guests' => [
							'type' => 'array',
							'minItems' => 1,
							'items' => [
								'type' => 'object',
								'properties' => [
									'name' => ['type' => 'string'],
									'active' => ['type' => 'boolean'],
									'guestKey' => ['type' => 'integer', 'minimum' => 1],
									'required' => ['type' => 'boolean'],
									'description' => ['type' => 'string'],
									'options' => [
										'type' => 'array',
										'minItems' => 1,
										'items' => [
											'type' => 'object',
											'required' => ['count', 'label'],
											'properties' => $optionProperties,
										],
									],
								] + ($hotel ? ['guestType' => ['type' => 'string', 'enum' => ['adult', 'child']]] : []) + (!$hotel ? ['countTowardCapacity' => ['type' => 'boolean']] : []) + (!$hotel && $paid ? [
									'priceLevel' => ['type' => 'string', 'enum' => ['base', 'price2', 'price3', 'price4', 'price5', 'price6']],
									'multiplyServicePrice' => ['type' => 'boolean'],
									'multiplyExtraCharge' => ['type' => 'boolean'],
								] : []),
								'oneOf' => [['required' => ['name', 'options'], 'not' => ['required' => ['guestKey']]], ['required' => ['guestKey'], 'minProperties' => 2]],
							],
						],
					],
					'required' => ['humanConfirmed', 'guests'],
				],
			],
		];
	}

	private static function coupons($hotel, $paid, $enabled) {
		$rule = ($hotel ? 'Coupons are only supported on Day calendars (not supported on Hotel calendars). ' : '')
			. 'For updates, set overwriteExisting=true at root and put couponKey inside each item of coupons[]. Key fields: code, name, description, active, target ("customers" or "users"), usageLimit ("unlimited" or "once_per_user"), discountType ("fixed" or "percentage"), discountValue (0..100 for percentage).';
		if ($paid) {
			$rule .= ' Optional: expirationDateEnabled (boolean), expirationDateFrom, expirationDateTo (YYYY-MM-DD).';
		}
		return [
			'rule' => $rule,
			'sample' => [
				'overwriteExisting' => false,
				'coupons' => [
					[
						'code' => 'SUMMER10',
						'name' => 'Summer 10% Off',
						'description' => '',
						'active' => true,
						'target' => 'customers',
						'usageLimit' => 'unlimited',
						'discountType' => 'percentage',
						'discountValue' => 10,
					] + ($paid ? ['expirationDateEnabled' => false] : []),
				],
			],
			'copy' => [
				'guide' => 'Create coupons or supply couponKey and overwriteExisting=true for updates. Use discountType fixed or percentage, target customers or users, and usageLimit unlimited or once_per_user.',
				'capabilities' => [
					($hotel
						? '- Calendar compatibility: NOT supported on Hotel calendars (Coupons are supported on Day calendars ONLY; requests on Hotel calendars are rejected).'
						: '- Calendar compatibility: Supported on Day calendars.'),
					'- Supported actions: create new coupons (overwriteExisting: false — omit couponKey) or update existing coupons (overwriteExisting: true with integer couponKey inside each item of coupons[]).',
					'- coupons[] item fields: couponKey (required on update), code (unique string matching ^[A-Za-z0-9_-]{1,64}$; auto-generated if omitted on create), name (non-empty string, required on create), description (string, default ""), active (boolean, default true), target ("customers" [default] or "users"), usageLimit ("unlimited" [default] or "once_per_user"), discountType ("fixed" [default] or "percentage"), discountValue (number >= 0; <= 100 when discountType is ' . ($paid
						? '"percentage"), expirationDateEnabled (boolean, default false), expirationDateFrom ("YYYY-MM-DD"), expirationDateTo ("YYYY-MM-DD", from <= to, required when expirationDateEnabled is true).'
						: '"percentage").'),
				],
				'warning' => '',
			],
			'intro' => self::CALENDAR_INTRO,
			'tool' => [
				'name' => 'admin_bulk_upsert_coupons',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'calendarKey' => self::CALENDAR_KEY,
						'humanConfirmed' => self::CONFIRMATION,
						'coupons' => [
							'type' => 'array',
							'minItems' => 1,
							'items' => [
								'type' => 'object',
								'properties' => [
									'name' => ['type' => 'string'],
									'active' => ['type' => 'boolean'],
									'couponKey' => ['type' => 'integer', 'minimum' => 1],
									'code' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{1,64}$'],
									'discountType' => ['type' => 'string', 'enum' => ['fixed', 'percentage']],
									'discountValue' => ['type' => 'number', 'minimum' => 0],
									'target' => ['type' => 'string', 'enum' => ['customers', 'users']],
									'usageLimit' => ['type' => 'string', 'enum' => ['unlimited', 'once_per_user']],
									'description' => ['type' => 'string'],
								] + ($paid ? [
									'expirationDateEnabled' => ['type' => 'boolean'],
									'expirationDateFrom' => ['type' => 'string'],
									'expirationDateTo' => ['type' => 'string'],
								] : []),
								'oneOf' => [
									['required' => ['name', 'discountValue'], 'not' => ['required' => ['couponKey']]],
									['required' => ['couponKey'], 'minProperties' => 2],
								],
							],
						],
					],
					'required' => ['humanConfirmed', 'coupons'],
				],
			],
		];
	}

	private static function hotelOptions($hotel, $paid, $enabled) {
		$rule = (!$hotel ? 'Hotel options are only supported on Hotel calendars (not supported on Day calendars). ' : '')
			. 'For updates, set overwriteExisting=true at root and put optionKey inside each item of hotelOptions[]. Key fields: name, description, active, required, pricingBasis ("per_day" or "per_booking"), calculationBasis ("per_guest" or "per_room"), options: [{label, adultPrice, childPrice, roomPrice}]. Updating options replaces the entire options array; when adding choices to an existing hotel option, keep its existing options from context and append the new ones.';
		if (!$paid) $rule .= ' Paid plan required to create or update hotel options.';
		return [
			'rule' => $rule,
			'sample' => [
				'overwriteExisting' => false,
				'hotelOptions' => [
					[
						'name' => 'Breakfast',
						'description' => '',
						'active' => true,
						'required' => false,
						'pricingBasis' => 'per_day',
						'calculationBasis' => 'per_guest',
						'options' => [['label' => 'Standard Breakfast', 'adultPrice' => 1500, 'childPrice' => 800, 'roomPrice' => 0]],
					],
				],
			],
			'copy' => [
				'guide' => 'Create hotel options or supply optionKey and overwriteExisting=true for updates. Set calculationBasis (per_guest or per_room), pricingBasis (per_day or per_booking) and options with label, adultPrice, childPrice and roomPrice.',
				'capabilities' => [
					'- Calendar compatibility: Supported on Hotel ' . ($hotel ? 'calendars.' : 'calendars only (Day calendars are rejected).'),
					'- Supported actions: create new hotel options (overwriteExisting: false — omit optionKey) or update existing ones (overwriteExisting: true with integer optionKey inside each item of hotelOptions[]).',
					'- hotelOptions[] item fields: optionKey (required on update), name (non-empty string, required on create), description (string, default ""), active (boolean, default true), required (boolean, default false), pricingBasis ("per_day" [default] or "per_booking"), calculationBasis ("per_guest" [default] or "per_room"), options[] (required non-empty array on create; replaces entire array on update — keep existing choices when appending): [{ label (non-empty string), adultPrice (integer >= 0), childPrice (integer >= 0), roomPrice (integer >= 0) }].',
				],
				'warning' => ($paid ? '' : 'Paid Plan Required: Adding or updating Hotel options requires a paid plan subscription.'),
			],
			'intro' => self::CALENDAR_INTRO,
			'tool' => [
				'name' => 'admin_bulk_upsert_hotel_options',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'calendarKey' => self::CALENDAR_KEY,
						'humanConfirmed' => self::CONFIRMATION,
						'hotelOptions' => [
							'type' => 'array',
							'minItems' => 1,
							'items' => [
								'type' => 'object',
								'properties' => [
									'name' => ['type' => 'string'],
									'active' => ['type' => 'boolean'],
									'optionKey' => ['type' => 'integer', 'minimum' => 1],
									'required' => ['type' => 'boolean'],
									'pricingBasis' => ['type' => 'string', 'enum' => ['per_day', 'per_booking']],
									'calculationBasis' => ['type' => 'string', 'enum' => ['per_guest', 'per_room']],
									'description' => ['type' => 'string'],
									'options' => [
										'type' => 'array',
										'minItems' => 1,
										'items' => [
											'type' => 'object',
											'required' => ['label'],
											'properties' => [
												'label' => ['type' => 'string', 'minLength' => 1],
												'adultPrice' => ['type' => 'integer', 'minimum' => 0],
												'childPrice' => ['type' => 'integer', 'minimum' => 0],
												'roomPrice' => ['type' => 'integer', 'minimum' => 0],
											],
										],
									],
								],
								'oneOf' => [['required' => ['name', 'options'], 'not' => ['required' => ['optionKey']]], ['required' => ['optionKey'], 'minProperties' => 2]],
							],
						],
					],
					'required' => ['humanConfirmed', 'hotelOptions'],
				],
			],
		];
	}

	private static function taxes($hotel, $paid, $enabled) {
		$rule = 'For updates, set overwriteExisting=true at root and put taxKey inside each item of taxes[]. Key fields: name, active, type ("tax" or "surcharge"), taxMode ("exclusive" or "inclusive"; surcharge forces "inclusive"), calculationMethod ("fixed" or "percentage"), value (0..100 for percentage)'
			. ($paid && $enabled ? ', expirationDateEnabled (boolean), expirationDateFrom, expirationDateTo.' : '.');
		if ($hotel) {
			$rule .= ' Hotel only: calculationBasis ("per_room" or "per_guest"), pricingBasis ("per_day", "per_booking", or "per_booking_per_guest"). Note: legacy generation 2 surcharges only support calculationMethod="fixed" and taxMode="inclusive", and generation 2 taxes only support pricingBasis="per_day".';
		} else {
			$rule .= ' Day calendars do not use calculationBasis or pricingBasis; omit them.';
		}
		if (!$paid) $rule .= ' Paid plan required to create or update extra charges or taxes.';
		return [
			'rule' => $rule,
			'sample' => [
				'overwriteExisting' => false,
				'taxes' => [
					[
						'name' => 'Consumption Tax',
						'active' => true,
						'type' => 'tax',
						'taxMode' => 'exclusive',
						'calculationMethod' => 'percentage',
						'value' => 10,
					] + ($hotel ? ['calculationBasis' => 'per_room', 'pricingBasis' => 'per_booking'] : []) + ($paid && $enabled ? ['expirationDateEnabled' => false] : []),
				],
			],
			'copy' => [
				'guide' => 'Create extra charges or taxes, or supply taxKey and overwriteExisting=true for updates. Set type (tax or surcharge), taxMode (exclusive or inclusive), calculationMethod (fixed or percentage), ' . ($hotel
					? 'calculationBasis (per_room or per_guest) and pricingBasis (per_day, per_booking or per_booking_per_guest).'
					: 'and value.'),
				'capabilities' => [
					'- Calendar compatibility: Supported on both Day and Hotel calendars.',
					'- Supported actions: create new extra charges or taxes (overwriteExisting: false — omit taxKey) or update existing ones (overwriteExisting: true with integer taxKey inside each item of taxes[]).',
					'- Common taxes[] item fields: taxKey (required on update), name (non-empty string, required on create), active (boolean, default true), type ("tax" [default] or "surcharge"), taxMode ("exclusive" [default for "tax"] or "inclusive"; note: type="surcharge" forces taxMode="inclusive"), calculationMethod ("fixed" [default] or "percentage"), value (number >= 0; <= 100 when calculationMethod is ' . ($paid
						? ($enabled
							? '"percentage"), expirationDateEnabled (boolean, default false), expirationDateFrom ("YYYY-MM-DD"), expirationDateTo ("YYYY-MM-DD", from <= to).'
							: '"percentage").')
						: '"percentage").'),
					($hotel
						? '- Hotel calendar fields: calculationBasis ("per_room" [default] or "per_guest") and pricingBasis ("per_day", "per_booking" [default], or "per_booking_per_guest") ARE supported on Hotel calendars.'
						: '- Day calendar restriction: calculationBasis ("per_room"/"per_guest") and pricingBasis ("per_day"/"per_booking"/"per_booking_per_guest") are NOT supported on Day calendars — omit them.'),
				],
				'warning' => ($paid ? '' : 'Paid Plan Required: Adding or updating Extra Charges and Taxes requires a paid plan subscription.'),
			],
			'intro' => self::CALENDAR_INTRO,
			'tool' => [
				'name' => 'admin_bulk_upsert_taxes',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'calendarKey' => self::CALENDAR_KEY,
						'humanConfirmed' => self::CONFIRMATION,
						'taxes' => [
							'type' => 'array',
							'minItems' => 1,
							'items' => [
								'type' => 'object',
								'properties' => [
									'name' => ['type' => 'string'],
									'active' => ['type' => 'boolean'],
									'taxKey' => ['type' => 'integer', 'minimum' => 1],
									'type' => ['type' => 'string', 'enum' => ['tax', 'surcharge']],
									'taxMode' => ['type' => 'string', 'enum' => ['exclusive', 'inclusive']],
									'calculationMethod' => ['type' => 'string', 'enum' => ['fixed', 'percentage']],
									'value' => ['type' => 'number', 'minimum' => 0],
								] + ($hotel ? [
									'calculationBasis' => ['type' => 'string', 'enum' => ['per_room', 'per_guest']],
									'pricingBasis' => ['type' => 'string', 'enum' => ['per_day', 'per_booking', 'per_booking_per_guest']],
								] : []) + ($paid && $enabled ? [
									'expirationDateEnabled' => ['type' => 'boolean'],
									'expirationDateFrom' => ['type' => 'string'],
									'expirationDateTo' => ['type' => 'string'],
								] : []),
								'oneOf' => [['required' => ['name', 'value'], 'not' => ['required' => ['taxKey']]], ['required' => ['taxKey'], 'minProperties' => 2]],
							],
						],
					],
					'required' => ['humanConfirmed', 'taxes'],
				],
			],
		];
	}

	private static function notifications($hotel, $paid, $enabled) {
		$rule = 'Supply notifications array with valid mailId ('
			. implode(', ', self::calendarMailIds($paid))
			. '), enable'
			. ($paid && $enabled ? ', enableSMS' : '')
			. ', format ("html" or "text"), notifyAdministrator, attachICalendar (forced to false for booking_cancellation_notification and booking_deleted_notification), subject, content, subjectForAdmin, contentForAdmin, subjectForIcalendar, locationForIcalendar, contentForIcalendar. WARNING: Setting content or contentForAdmin REPLACES the entire existing message body (it does NOT append). Omit content if you do not have the full desired body.';
		return [
			'rule' => $rule,
			'sample' => [
				'notifications' => [
					[
						'mailId' => 'booking_approved_notification',
						'enable' => true,
						'format' => 'text',
						'notifyAdministrator' => true,
						'subject' => 'Booking Approved',
						'content' => 'Hello,
Your booking [id] is approved.',
					] + ($paid && $enabled ? ['enableSMS' => false] : []),
				],
			],
			'copy' => [
				'guide' => 'Update notification templates by mailId (new_booking_notification, booking_approved_notification, booking_pending_notification, booking_updated_notification, ' . ($paid ? 'booking_reminder_notification, booking_cancellation_notification' : 'booking_cancellation_notification') . ' or booking_deleted_notification).',
				'capabilities' => [
					'- Calendar compatibility: Supported on both Day and Hotel calendars (update-only by mailId; Day and Hotel share the same fields).',
					'- Supported mailId values: "new_booking_notification", "booking_approved_notification", "booking_pending_notification", "booking_updated_notification", ' . ($paid ? '"booking_reminder_notification", "booking_cancellation_notification",' : '"booking_cancellation_notification",') . ' "booking_deleted_notification".',
					'- notifications[] item fields: mailId (required), enable (boolean — email enabled), ' . ($paid ? ($enabled ? 'enableSMS (boolean), format' : 'format') : 'format') . ' ("text" [default] or "html"), notifyAdministrator (boolean), attachICalendar (boolean — automatically forced to false for booking_cancellation_notification and booking_deleted_notification), subject (string), content (string — REPLACES entire existing body; omit if unchanged), subjectForAdmin (string), contentForAdmin (string — REPLACES entire existing admin body), subjectForIcalendar (string), locationForIcalendar (string), contentForIcalendar (string).',
				],
				'warning' => '',
			],
			'intro' => self::CALENDAR_INTRO,
			'tool' => [
				'name' => 'admin_bulk_update_notifications',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'calendarKey' => self::CALENDAR_KEY,
						'humanConfirmed' => self::CONFIRMATION,
						'notifications' => [
							'type' => 'array',
							'minItems' => 1,
							'items' => [
								'type' => 'object',
								'required' => ['mailId'],
								'properties' => [
									'mailId' => ['type' => 'string', 'enum' => self::calendarMailIds($paid)],
									'enable' => ['type' => 'boolean'],
									'format' => ['type' => 'string', 'enum' => ['html', 'text']],
									'notifyAdministrator' => ['type' => 'boolean'],
									'attachICalendar' => ['type' => 'boolean'],
									'subject' => ['type' => 'string'],
									'content' => ['type' => 'string'],
									'subjectForAdmin' => ['type' => 'string'],
									'contentForAdmin' => ['type' => 'string'],
									'subjectForIcalendar' => ['type' => 'string'],
									'locationForIcalendar' => ['type' => 'string'],
									'contentForIcalendar' => ['type' => 'string'],
								] + ($paid && $enabled ? ['enableSMS' => ['type' => 'boolean']] : []),
							],
						],
					],
					'required' => ['humanConfirmed', 'notifications'],
				],
			],
		];
	}

	private static function userFormFields($hotel, $paid, $enabled) {
		$rule = 'Modes: "append" (default — add new custom fields; id, name, type required), "update" (update existing fields by id — omit unchanged name, type, options, active, required, url, placeholder, description to preserve existing values; do NOT fill omitted fields with sample values), or "replace_custom" (replace all custom fields while keeping protected system fields user_login, user_email, user_pass). Item keys & purposes: id (unique identifier matching ^[A-Za-z][A-Za-z0-9_-]*$, required on create & update), name (display label on forms; required on create, omit on update to preserve existing), type ("TEXT", "SELECT", "CHECK", "RADIO", or "TEXTAREA"; "PASSWORD" is reserved exclusively for system field user_pass and cannot be added; required on create, omit on update to preserve existing), options (array of non-empty choice strings; required non-empty for SELECT/CHECK/RADIO; omit on update to preserve existing), active (boolean true/false, default true on create — visibility on forms; omit on update to preserve existing), required (strict 2-state boolean true/false ONLY, default false on create — whether mandatory; omit on update to preserve existing), url (optional link URL, internally uri, default "" on create; omit on update to preserve existing), placeholder (optional input hint, default "" on create; omit on update to preserve existing), description (optional helper text, default "" on create; omit on update to preserve existing). Protected fields: user_login, user_email, and user_pass cannot be deleted, disabled, made optional, renamed, or have type changed.' . ($enabled ? '' : ' Note: managementUsersV2 is disabled; only user_login, user_email, and user_pass are permitted and custom fields cannot be added.');
		return [
			'rule' => $rule,
			'sample' => [
				'mode' => 'append',
				'fields' => [
					[
						'id' => 'company',
						'name' => 'Company',
						'type' => 'TEXT',
						'active' => true,
						'required' => false,
						'url' => '',
						'placeholder' => '',
						'description' => '',
					],
				],
			],
			'copy' => [
				'guide' => 'Use mode "append" (add new custom fields), "update" (update existing fields by id; omit unchanged properties to preserve existing values), or "replace_custom" (replace custom fields while keeping system fields). Protected fields user_login, user_email, and user_pass cannot be deleted, disabled, made optional, renamed, or retyped. PASSWORD type is reserved for user_pass.',
				'warning' => ($enabled
					? ''
					: 'Custom user form fields are disabled in this configuration (only system fields user_login, user_email, and user_pass are permitted).'),
			],
			'intro' => 'Ask a person to review and confirm before saving. Call admin_get_user_state first to inspect existing user fields and managementUsersV2 status. ',
			'tool' => [
				'name' => 'admin_bulk_update_user_form_fields',
				'readOnlyHint' => false,
				'consequentialHint' => true,
				'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'consequentialHint' => true],
				'inputSchema' => [
					'type' => 'object',
					'required' => ['humanConfirmed', 'fields'],
					'properties' => [
						'humanConfirmed' => self::USER_CONFIRMATION,
						'mode' => [
							'type' => 'string',
							'enum' => ($enabled ? ['append', 'update', 'replace_custom'] : ['update']),
							'description' => 'Operation mode: "append" (create new custom fields), "update" (update existing fields by id; omit unchanged fields to preserve existing values), or "replace_custom" (replace all custom fields while keeping protected system fields user_login, user_email, user_pass).',
						],
						'fields' => [
							'type' => 'array',
							'minItems' => 1,
							'items' => [
								'type' => 'object',
								'required' => ['id'],
								'properties' => [
									'id' => [
										'type' => 'string',
										'pattern' => '^[A-Za-z][A-Za-z0-9_-]*$',
										'description' => 'Unique field identifier (required on create and update).',
									],
									'name' => [
										'type' => 'string',
										'minLength' => 1,
										'description' => 'Display label shown on registration/profile forms. Required on create; omit on update to preserve existing label. Protected system fields cannot be renamed.',
									],
									'type' => [
										'type' => 'string',
										'enum' => ['TEXT', 'SELECT', 'CHECK', 'RADIO', 'TEXTAREA'],
										'description' => 'Input widget type ("TEXT", "SELECT", "CHECK", "RADIO", or "TEXTAREA"; "PASSWORD" is reserved for system field user_pass and cannot be added). Required on create; omit on update to preserve existing type.',
									],
									'options' => [
										'type' => 'array',
										'items' => ['type' => 'string', 'minLength' => 1],
										'description' => 'Choice labels (required non-empty array for SELECT, CHECK, RADIO; omit on update to preserve existing choices).',
									],
									'active' => [
										'type' => 'boolean',
										'description' => 'Whether the field is enabled on user forms (default true on create; omit on update to preserve existing state). System fields cannot be disabled.',
									],
									'required' => [
										'type' => 'boolean',
										'description' => 'Two-state boolean (true/false only) indicating whether input is mandatory (default false on create; omit on update to preserve existing state). System fields cannot be made optional.',
									],
									'url' => [
										'type' => 'string',
										'description' => 'Optional link URL attached to the field (internally uri; omit on update to preserve existing URL).',
									],
									'placeholder' => ['type' => 'string', 'description' => 'Optional placeholder text inside the input (omit on update to preserve existing placeholder).'],
									'description' => [
										'type' => 'string',
										'description' => 'Optional helper description displayed below the field (omit on update to preserve existing description).',
									],
								],
							],
						],
					],
				],
			],
		];
	}

	private static function userNotifications($hotel, $paid, $enabled) {
		$rule = 'Update-only by mailId. Supply notifications[] array where each item has mailId (required: "user_email_registered" for registration, "user_email_updated" for profile updates, or "user_email_deleted" for account deletion). Optional update fields (omit any field you do not want to change so existing values are preserved — do NOT fill with sample values): enable (boolean — send email to user), notifyAdministrator (boolean — send copy to admin), format ("text" or "html"), subject (user email subject), content (user email body — REPLACES entire existing body), subjectForAdmin (admin email subject), contentForAdmin (admin email body — REPLACES entire existing admin body). Internal fields title and enableSMS are not supported.';
		return [
			'rule' => $rule,
			'sample' => [
				'notifications' => [
					[
						'mailId' => 'user_email_registered',
						'enable' => true,
						'notifyAdministrator' => true,
						'format' => 'text',
						'subject' => 'Registration Complete',
						'content' => 'Your registration is complete.',
					],
				],
			],
			'copy' => [
				'guide' => 'Update user notification templates by mailId ("user_email_registered", "user_email_updated", or "user_email_deleted"). Omit unchanged fields to preserve existing values.',
				'warning' => ($enabled ? '' : 'User notifications are disabled in this configuration.'),
			],
			'intro' => 'Ask a person to review and confirm before saving. Call admin_get_user_state first to inspect current user notification templates. ',
			'tool' => [
				'name' => 'admin_bulk_update_user_notifications',
				'readOnlyHint' => false,
				'consequentialHint' => true,
				'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'consequentialHint' => true],
				'inputSchema' => [
					'type' => 'object',
					'required' => ['humanConfirmed', 'notifications'],
					'properties' => [
						'humanConfirmed' => self::USER_CONFIRMATION,
						'notifications' => [
							'type' => 'array',
							'minItems' => 1,
							'items' => [
								'type' => 'object',
								'required' => ['mailId'],
								'properties' => [
									'mailId' => ['type' => 'string', 'enum' => self::USER_MAIL_IDS, 'description' => 'Target user notification template ID (required).'],
									'enable' => ['type' => 'boolean', 'description' => 'Enable or disable email notification to the user (omit to preserve existing state).'],
									'notifyAdministrator' => ['type' => 'boolean', 'description' => 'Enable or disable copy notification to administrator (omit to preserve existing state).'],
									'format' => [
										'type' => 'string',
										'enum' => ['text', 'html'],
										'description' => 'Email format ("text" or "html"; omit to preserve existing format).',
									],
									'subject' => ['type' => 'string', 'description' => 'User email subject line (omit to preserve existing subject).'],
									'content' => ['type' => 'string', 'description' => 'User email body (replaces the entire existing body; omit if unchanged).'],
									'subjectForAdmin' => ['type' => 'string', 'description' => 'Administrator email subject line (omit to preserve existing subject).'],
									'contentForAdmin' => ['type' => 'string', 'description' => 'Administrator email body (replaces the entire existing admin body; omit if unchanged).'],
								],
							],
						],
					],
				],
			],
		];
	}

	private static function userSettings($hotel, $paid, $enabled) {
		$rule = 'Paid plan required (isExtensionsValid: true). Update-only flat object of boolean flags. Omit any setting you do not want to change so existing values are preserved (do NOT fill omitted keys with sample values). Keys & purposes (all boolean true/false): allowUserAccounts (enable Booking Package user accounts), rejectNonMembers (reject bookings from non-registered users), allowCustomerRegistration (allow customer self-registration), verifyEmailOnRegistrationAndUpdate (require email verification on registration & profile updates), acceptSubscribersAsUsers (accept WordPress Subscriber users as Booking Package users), acceptContributorsAsUsers (accept WordPress Contributor users as Booking Package users), showUserToolbar (show WordPress front-end admin toolbar for registered users; syncs show_admin_bar_front user meta), enableLostPassword (enable Lost Password feature).';
		return [
			'rule' => $rule,
			'sample' => ['allowUserAccounts' => true, 'allowCustomerRegistration' => true, 'verifyEmailOnRegistrationAndUpdate' => true],
			'copy' => [
				'guide' => 'Update user account settings using boolean flags (Paid plan only). Omit unchanged settings to preserve current values.',
				'warning' => ($paid ? '' : 'Paid Plan Required: Updating Users > Settings requires a paid plan subscription.'),
			],
			'intro' => 'Ask a person to review and confirm before saving. Call admin_get_user_state first to inspect current user settings. ',
			'tool' => [
				'name' => 'admin_update_user_settings',
				'readOnlyHint' => false,
				'consequentialHint' => true,
				'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'consequentialHint' => true],
				'inputSchema' => [
					'type' => 'object',
					'required' => ['humanConfirmed'],
					'properties' => [
						'humanConfirmed' => self::USER_CONFIRMATION,
						'allowUserAccounts' => ['type' => 'boolean', 'description' => 'Enable or disable Booking Package user accounts (omit to preserve current value).'],
						'rejectNonMembers' => ['type' => 'boolean', 'description' => 'Reject bookings from non-registered users (omit to preserve current value).'],
						'allowCustomerRegistration' => ['type' => 'boolean', 'description' => 'Allow visitors/customers to register user accounts (omit to preserve current value).'],
						'verifyEmailOnRegistrationAndUpdate' => [
							'type' => 'boolean',
							'description' => 'Require email verification on user registration and profile updates (omit to preserve current value).',
						],
						'acceptSubscribersAsUsers' => ['type' => 'boolean', 'description' => 'Accept WordPress Subscriber users as Booking Package users (omit to preserve current value).'],
						'acceptContributorsAsUsers' => [
							'type' => 'boolean',
							'description' => 'Accept WordPress Contributor users as Booking Package users (omit to preserve current value).',
						],
						'showUserToolbar' => [
							'type' => 'boolean',
							'description' => 'Show WordPress front-end toolbar for registered users and sync show_admin_bar_front meta (omit to preserve current value).',
						],
						'enableLostPassword' => ['type' => 'boolean', 'description' => 'Enable the Lost Password feature for users (omit to preserve current value).'],
					],
				],
			],
		];
	}
}
