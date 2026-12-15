/* global bookingPackageAiWebMcpConfig */
(function (windowObj, documentObj) {
    'use strict';

    if (windowObj == null || typeof windowObj !== 'object') {
        return;
    }

    var config = windowObj.bookingPackageAiWebMcpConfig;
    if (config == null || typeof config !== 'object' || typeof config.restBaseUrl !== 'string' || config.restBaseUrl === '') {
        return;
    }

    var modelContext = null;
    if (typeof navigator !== 'undefined' && navigator != null && navigator.modelContext != null) {
        modelContext = navigator.modelContext;
    } else if (documentObj != null && documentObj.modelContext != null) {
        modelContext = documentObj.modelContext;
    }

    if (modelContext == null) {
        return;
    }

    if (windowObj.__bookingPackageWebMcpRegistered === true) {
        return;
    }

    var restBaseUrl = config.restBaseUrl.replace(/\/+$/, '');
    var publicBookingEnabled = (
        config.publicBookingEnabled === true
        || config.publicBookingEnabled === 1
        || config.publicBookingEnabled === '1'
        || config.publicBookingEnabled === 'true'
    );
    var calendarKeys = Array.isArray(config.calendarKeys) ? config.calendarKeys : [];
    var calendarHint = (calendarKeys.length > 0)
        ? ' Calendars embedded on this page: ' + calendarKeys.join(', ') + '.'
        : '';

    var FORBIDDEN_CARD_KEYS = {
        cardnumber: true,
        card_number: true,
        pan: true,
        cvc: true,
        cvv: true,
        cvv2: true,
        securitycode: true,
        security_code: true,
        expmonth: true,
        exp_month: true,
        expyear: true,
        exp_year: true,
        expiry: true,
        track1: true,
        track2: true
    };

    function containsRawCardData(value, parentKey) {
        if (value == null || typeof value !== 'object') {
            return false;
        }
        var keys = Object.keys(value);
        for (var i = 0; i < keys.length; i++) {
            var key = keys[i];
            var lowerKey = String(key).toLowerCase();
            var val = value[key];

            if (FORBIDDEN_CARD_KEYS[lowerKey] === true) {
                return true;
            }
            if (lowerKey === 'number' && (parentKey === 'card' || parentKey === 'paymentdetails' || parentKey === 'payment_details')) {
                return true;
            }
            if ((lowerKey === 'paymenttoken' || lowerKey === 'payment_token' || lowerKey === 'token') && typeof val === 'string') {
                var stripped = val.replace(/[\s-]+/g, '').trim();
                if (/^\d{13,19}$/.test(stripped)) {
                    return true;
                }
            }
            if (val != null && typeof val === 'object' && containsRawCardData(val, lowerKey)) {
                return true;
            }
        }
        return false;
    }

    function rawCardRejectedError() {
        return {
            code: 'RAW_CARD_DATA_NOT_ALLOWED',
            message: 'Raw card numbers, expiry dates, and CVC/CVV codes are never accepted.',
            data: {
                status: 400,
                field: 'paymentToken',
                recoveryHint: 'Complete checkout in the browser or submit a tokenized payment credential (paymentTokenType + paymentToken).'
            }
        };
    }

    function pickAllowedProps(source, allowedKeys) {
        var out = {};
        if (source == null || typeof source !== 'object') {
            return out;
        }
        for (var i = 0; i < allowedKeys.length; i++) {
            var key = allowedKeys[i];
            if (Object.prototype.hasOwnProperty.call(source, key) && source[key] !== undefined) {
                out[key] = source[key];
            }
        }
        return out;
    }

    function buildQueryString(params) {
        if (params == null || typeof params !== 'object') {
            return '';
        }
        var search = new URLSearchParams();
        var keys = Object.keys(params);
        for (var i = 0; i < keys.length; i++) {
            var k = keys[i];
            var v = params[k];
            if (v !== undefined && v !== null && v !== '') {
                search.append(k, String(v));
            }
        }
        var qs = search.toString();
        return qs !== '' ? ('?' + qs) : '';
    }

    async function callAgentApi(path, method, queryParams, bodyPayload) {
        var url = restBaseUrl + path + buildQueryString(queryParams);
        var options = {
            method: method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json'
            }
        };
        if (method === 'POST') {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(bodyPayload != null ? bodyPayload : {});
        }

        try {
            var response = await fetch(url, options);
            var text = await response.text();
            if (text !== '') {
                try {
                    return JSON.parse(text);
                } catch (_parseErr) {
                    return {
                        code: 'INVALID_RESPONSE',
                        message: 'Booking API returned a non-JSON response.',
                        data: {
                            status: response.status || 502,
                            field: null,
                            recoveryHint: 'Retry the request or complete the booking directly on the page.'
                        }
                    };
                }
            }
            return {
                code: response.ok ? 'EMPTY_RESPONSE' : 'HTTP_ERROR',
                message: 'Booking API returned an empty response.',
                data: {
                    status: response.status || 0,
                    field: null,
                    recoveryHint: 'Retry the request or complete the booking directly on the page.'
                }
            };
        } catch (networkErr) {
            return {
                code: 'NETWORK_ERROR',
                message: (networkErr && networkErr.message) ? String(networkErr.message) : 'Network request failed.',
                data: {
                    status: 0,
                    field: null,
                    recoveryHint: 'Check network connectivity and retry.'
                }
            };
        }
    }

    function requirePositiveCalendarKey(args) {
        var calKey = (args != null && args.calendarKey != null) ? parseInt(args.calendarKey, 10) : 0;
        if (isNaN(calKey) || calKey <= 0) {
            if (calendarKeys.length === 1) {
                return parseInt(calendarKeys[0], 10);
            }
            return 0;
        }
        return calKey;
    }

    var errorOutputSchema = {
        type: 'object',
        properties: {
            code: { type: 'string' },
            message: { type: 'string' },
            data: {
                type: 'object',
                properties: {
                    status: { type: 'integer' },
                    field: { type: ['string', 'null'] },
                    recoveryHint: { type: 'string' }
                }
            }
        }
    };

    var tools = [
        {
            name: 'booking_package_list_calendars',
            title: 'List Booking Calendars',
            description: 'Lists open Booking Package calendars enabled for public AI Agent access (calendarKey, name, type, timezone, currency, status, aiAgentMode, aiAgentNotes).' + calendarHint + ' If multiple calendars exist, present them and ask the user which calendar to use.',
            readOnlyHint: true,
            consequentialHint: false,
            annotations: {
                readOnlyHint: true,
                destructiveHint: false,
                idempotentHint: true,
                consequentialHint: false
            },
            inputSchema: {
                type: 'object',
                additionalProperties: false,
                properties: {}
            },
            outputSchema: {
                type: 'object',
                properties: {
                    schemaVersion: { type: 'string' },
                    calendars: { type: 'array', items: { type: 'object' } }
                }
            },
            execute: async function () {
                return callAgentApi('/calendars', 'GET', null, null);
            }
        },
        {
            name: 'booking_package_get_calendar_context',
            title: 'Get Calendar Booking Context',
            description: 'Returns booking rules, services (including hasOptions and services[].options sub-options), guest types (minCount, maxCount, choices, prices, required flag), hotelOptions, paymentMethods, and required customerForm fields for a calendar.' + calendarHint,
            readOnlyHint: true,
            consequentialHint: false,
            annotations: {
                readOnlyHint: true,
                destructiveHint: false,
                idempotentHint: true,
                consequentialHint: false
            },
            inputSchema: {
                type: 'object',
                additionalProperties: false,
                required: ['calendarKey'],
                properties: {
                    calendarKey: {
                        type: 'integer',
                        minimum: 1,
                        description: 'Numeric calendarKey from booking_package_list_calendars.'
                    }
                }
            },
            outputSchema: {
                type: 'object',
                properties: {
                    schemaVersion: { type: 'string' },
                    calendar: { type: 'object' },
                    bookingRules: { type: 'object' },
                    payment: { type: 'object' },
                    services: { type: 'array', items: { type: 'object' } },
                    guests: { type: 'array', items: { type: 'object' } },
                    hotelOptions: { type: 'array', items: { type: 'object' } },
                    taxes: { type: 'array', items: { type: 'object' } },
                    formFields: { type: 'array', items: { type: 'object' } }
                }
            },
            execute: async function (args) {
                var calKey = requirePositiveCalendarKey(args);
                if (calKey <= 0) {
                    return {
                        code: 'INVALID_CALENDAR_KEY',
                        message: 'calendarKey must be a positive integer.',
                        data: {
                            status: 400,
                            field: 'calendarKey',
                            recoveryHint: 'Call booking_package_list_calendars first and pass a valid numeric calendarKey.'
                        }
                    };
                }
                return callAgentApi('/calendars/' + encodeURIComponent(String(calKey)) + '/context', 'GET', null, null);
            }
        },
        {
            name: 'booking_package_get_availability',
            title: 'Get Calendar Availability',
            description: 'Returns bookable dates, scheduleKey time slots (for day calendars) or hotel nights (for hotel calendars), and remaining capacity for up to 62 days.' + calendarHint,
            readOnlyHint: true,
            consequentialHint: false,
            annotations: {
                readOnlyHint: true,
                destructiveHint: false,
                idempotentHint: true,
                consequentialHint: false
            },
            inputSchema: {
                type: 'object',
                additionalProperties: false,
                required: ['calendarKey'],
                properties: {
                    calendarKey: {
                        type: 'integer',
                        minimum: 1,
                        description: 'Numeric calendarKey from booking_package_list_calendars.'
                    },
                    startDate: {
                        type: 'string',
                        description: 'Start date in YYYY-MM-DD format.'
                    },
                    endDate: {
                        type: 'string',
                        description: 'End date in YYYY-MM-DD format (max 62-day range).'
                    },
                    onlyAvailable: {
                        type: 'boolean',
                        default: true,
                        description: 'When true, returns only currently bookable slots/dates.'
                    }
                }
            },
            outputSchema: {
                type: 'object',
                properties: {
                    schemaVersion: { type: 'string' },
                    calendarKey: { type: 'integer' },
                    type: { type: 'string' },
                    timezone: { type: 'string' },
                    currency: { type: 'string' },
                    days: { type: 'array', items: { type: 'object' } },
                    dates: { type: 'array', items: { type: 'object' } }
                }
            },
            execute: async function (args) {
                var calKey = requirePositiveCalendarKey(args);
                if (calKey <= 0) {
                    return {
                        code: 'INVALID_CALENDAR_KEY',
                        message: 'calendarKey must be a positive integer.',
                        data: {
                            status: 400,
                            field: 'calendarKey',
                            recoveryHint: 'Call booking_package_list_calendars first and pass a valid numeric calendarKey.'
                        }
                    };
                }
                var safeArgs = (args != null && typeof args === 'object') ? args : {};
                var query = {};
                if (typeof safeArgs.startDate === 'string' && safeArgs.startDate !== '') {
                    query.startDate = safeArgs.startDate;
                }
                if (typeof safeArgs.endDate === 'string' && safeArgs.endDate !== '') {
                    query.endDate = safeArgs.endDate;
                }
                if (typeof safeArgs.onlyAvailable === 'boolean') {
                    query.onlyAvailable = safeArgs.onlyAvailable ? 'true' : 'false';
                }
                return callAgentApi('/calendars/' + encodeURIComponent(String(calKey)) + '/availability', 'GET', query, null);
            }
        }
    ];

    if (publicBookingEnabled) {
        tools.push(
            {
                name: 'booking_package_prepare_booking',
                title: 'Prepare Booking Quote',
                description: 'Validates booking inputs and returns authoritative pricing, quoteToken, paymentRequired, and paymentSession without locking inventory. MANDATORY RULES: Never auto-select, assume, or invent dummy values for services, service sub-options (services[].options), guest counts (always present each guest type minCount to maxCount selectable range and prices from get_calendar_context), hotel rooms/options (present all hotelOptions), paymentMethod, or customerForm fields. Always collect explicit user choices first.',
                readOnlyHint: true,
                consequentialHint: false,
                annotations: {
                    readOnlyHint: true,
                    destructiveHint: false,
                    idempotentHint: false,
                    consequentialHint: false
                },
                inputSchema: {
                    type: 'object',
                    additionalProperties: false,
                    required: ['calendarKey'],
                    properties: {
                        calendarKey: { type: 'integer', minimum: 1 },
                        bookingContext: { type: 'string', enum: ['public'], default: 'public' },
                        scheduleKey: { type: 'integer', minimum: 1 },
                        checkInDate: { type: 'string' },
                        checkOutDate: { type: 'string' },
                        checkInKey: { type: 'integer', minimum: 1 },
                        checkOutKey: { type: 'integer', minimum: 1 },
                        nights: { type: 'integer', minimum: 1 },
                        applicantCount: { type: 'integer', minimum: 1, default: 1 },
                        services: {
                            type: 'array',
                            items: {
                                type: 'object',
                                properties: {
                                    key: { type: 'integer', minimum: 1 },
                                    serviceKey: { type: 'integer', minimum: 1 },
                                    options: { type: 'array', items: { type: 'string' } }
                                }
                            }
                        },
                        guests: {
                            type: 'object',
                            additionalProperties: { type: 'integer', minimum: 0 }
                        },
                        rooms: {
                            type: 'array',
                            items: { type: 'object' }
                        },
                        customerForm: {
                            type: 'object',
                            additionalProperties: true
                        },
                        paymentMethod: { type: 'string' },
                        couponCode: { type: 'string' },
                        permalink: { type: 'string' }
                    }
                },
                outputSchema: {
                    type: 'object',
                    properties: {
                        schemaVersion: { type: 'string' },
                        status: { type: 'string' },
                        quoteToken: { type: 'string' },
                        expiresAtIso: { type: 'string' },
                        validationPassed: { type: 'boolean' },
                        calendarKey: { type: 'integer' },
                        scheduleKey: { type: 'integer' },
                        startIso: { type: 'string' },
                        pricing: { type: 'object' },
                        paymentRequired: { type: 'boolean' },
                        paymentSession: { type: ['object', 'null'] },
                        nextAction: { type: 'object' }
                    }
                },
                execute: async function (args) {
                    if (containsRawCardData(args, '')) {
                        return rawCardRejectedError();
                    }
                    var allowedPrepareKeys = [
                        'calendarKey', 'bookingContext', 'scheduleKey',
                        'checkInDate', 'checkOutDate', 'checkInKey', 'checkOutKey', 'nights',
                        'applicantCount', 'services', 'guests', 'rooms',
                        'customerForm', 'paymentMethod', 'couponCode', 'permalink'
                    ];
                    var payload = pickAllowedProps(args, allowedPrepareKeys);
                    if (payload.calendarKey == null && calendarKeys.length === 1) {
                        payload.calendarKey = parseInt(calendarKeys[0], 10);
                    }
                    payload.bookingContext = 'public';
                    if (typeof payload.permalink !== 'string' || payload.permalink === '') {
                        payload.permalink = windowObj.location ? String(windowObj.location.href) : '';
                    }
                    return callAgentApi('/bookings/prepare', 'POST', null, payload);
                }
            },
            {
                name: 'booking_package_finalize_booking',
                title: 'Finalize Booking',
                description: 'Creates a real reservation from a prepared quoteToken. Requires humanConfirmed=true ONLY after showing the full quote summary and total price to the user and receiving explicit confirmation, plus a unique idempotencyKey (16-128 chars). When paymentRequired=true, online payment must be completed first and paymentTokenType + paymentToken supplied (never raw card numbers or CVC). If any error occurs, report the exact error code, message, and recoveryHint.',
                readOnlyHint: false,
                consequentialHint: true,
                annotations: {
                    readOnlyHint: false,
                    destructiveHint: false,
                    idempotentHint: true,
                    consequentialHint: true
                },
                inputSchema: {
                    type: 'object',
                    additionalProperties: false,
                    required: ['quoteToken', 'idempotencyKey', 'humanConfirmed'],
                    properties: {
                        quoteToken: { type: 'string', minLength: 48, maxLength: 48 },
                        idempotencyKey: { type: 'string', minLength: 16, maxLength: 128 },
                        humanConfirmed: { type: 'boolean' },
                        bookingContext: { type: 'string', enum: ['public'], default: 'public' },
                        calendarKey: { type: 'integer', minimum: 1 },
                        paymentMethod: { type: 'string' },
                        amountMinor: { type: 'integer', minimum: 0 },
                        currency: { type: 'string' },
                        paymentTokenType: {
                            type: 'string',
                            enum: ['stripe_payment_intent', 'paypal_order', 'stripe_spt', 'agent_network_token']
                        },
                        paymentToken: { type: 'string', minLength: 8, maxLength: 512 },
                        agentApprovalProof: {
                            type: 'object',
                            additionalProperties: true,
                            properties: {
                                protocol: { type: 'string' },
                                mandateId: { type: 'string' },
                                approvedAt: { type: 'integer' },
                                verifiedAt: { type: 'integer' },
                                amountMinor: { type: 'integer', minimum: 0 },
                                currency: { type: 'string' }
                            }
                        }
                    }
                },
                outputSchema: {
                    type: 'object',
                    properties: {
                        schemaVersion: { type: 'string' },
                        status: { type: 'string' },
                        bookingKey: { type: 'integer' },
                        bookingStatus: { type: 'string' },
                        calendarKey: { type: 'integer' },
                        startIso: { type: 'string' },
                        totalMinor: { type: 'integer' },
                        currency: { type: 'string' },
                        totalFormatted: { type: 'string' },
                        paymentMethod: { type: 'string' },
                        paymentTokenType: { type: ['string', 'null'] },
                        paymentStatus: { type: 'string' },
                        cancellationUrl: { type: ['string', 'null'] },
                        error: errorOutputSchema
                    }
                },
                execute: async function (args) {
                    if (containsRawCardData(args, '')) {
                        return rawCardRejectedError();
                    }
                    var allowedFinalizeKeys = [
                        'quoteToken', 'idempotencyKey', 'humanConfirmed',
                        'bookingContext', 'calendarKey', 'paymentMethod',
                        'amountMinor', 'currency', 'paymentTokenType',
                        'paymentToken', 'agentApprovalProof'
                    ];
                    var payload = pickAllowedProps(args, allowedFinalizeKeys);
                    payload.bookingContext = 'public';
                    return callAgentApi('/bookings/finalize', 'POST', null, payload);
                }
            }
        );
    }

    function registerTools() {
        if (typeof modelContext.registerTool === 'function') {
            for (var i = 0; i < tools.length; i++) {
                try {
                    modelContext.registerTool(tools[i]);
                } catch (_regErr) {
                    // Ignore duplicate or unsupported tool registration errors safely
                }
            }
            windowObj.__bookingPackageWebMcpRegistered = true;
            return true;
        }
        if (typeof modelContext.provideContext === 'function') {
            try {
                modelContext.provideContext({ tools: tools });
                windowObj.__bookingPackageWebMcpRegistered = true;
                return true;
            } catch (_provErr) {
                return false;
            }
        }
        return false;
    }

    var regPromise = Promise.resolve(registerTools());
    if (typeof modelContext.waitForToolsUntil === 'function') {
        try {
            modelContext.waitForToolsUntil(regPromise);
        } catch (_waitErr) {
            // Ignore host-specific waitForToolsUntil signature differences
        }
    }
}(typeof window !== 'undefined' ? window : null, typeof document !== 'undefined' ? document : null));
