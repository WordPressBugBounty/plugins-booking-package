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
    if (documentObj != null && documentObj.modelContext != null) {
        modelContext = documentObj.modelContext;
    } else if (typeof navigator !== 'undefined' && navigator != null && navigator.modelContext != null) {
        modelContext = navigator.modelContext;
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
    var guestCancellationEnabled = (
        config.guestCancellationEnabled === true
        || config.guestCancellationEnabled === 1
        || config.guestCancellationEnabled === '1'
        || config.guestCancellationEnabled === 'true'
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

    var tools = [
        {
            name: 'booking_package_list_calendars',
            title: 'List Booking Calendars',
            readOnlyHint: true,
            consequentialHint: false,
            annotations: {
                readOnlyHint: true,
                destructiveHint: false,
                idempotentHint: true,
                consequentialHint: false
            },
            execute: async function () {
                return callAgentApi('/calendars', 'GET', null, null);
            }
        },
        {
            name: 'booking_package_get_calendar_context',
            title: 'Get Calendar Booking Context',
            readOnlyHint: true,
            consequentialHint: false,
            annotations: {
                readOnlyHint: true,
                destructiveHint: false,
                idempotentHint: true,
                consequentialHint: false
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
            readOnlyHint: true,
            consequentialHint: false,
            annotations: {
                readOnlyHint: true,
                destructiveHint: false,
                idempotentHint: true,
                consequentialHint: false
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
        },
        {
            name: 'booking_package_find_available_slots',
            title: 'Find Available Booking Slots',
            readOnlyHint: true,
            consequentialHint: false,
            annotations: {
                readOnlyHint: true,
                destructiveHint: false,
                idempotentHint: true,
                consequentialHint: false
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
                if (Array.isArray(safeArgs.weekdays) && safeArgs.weekdays.length > 0) {
                    query.weekdays = safeArgs.weekdays.join(',');
                }
                if (typeof safeArgs.timeFrom === 'string' && safeArgs.timeFrom !== '') {
                    query.timeFrom = safeArgs.timeFrom;
                }
                if (typeof safeArgs.timeTo === 'string' && safeArgs.timeTo !== '') {
                    query.timeTo = safeArgs.timeTo;
                }
                if (safeArgs.applicantCount != null) {
                    query.applicantCount = safeArgs.applicantCount;
                }
                if (safeArgs.nights != null) {
                    query.nights = safeArgs.nights;
                }
                if (Array.isArray(safeArgs.serviceKeys) && safeArgs.serviceKeys.length > 0) {
                    query.serviceKeys = safeArgs.serviceKeys.join(',');
                }
                if (safeArgs.limit != null) {
                    query.limit = safeArgs.limit;
                }
                return callAgentApi('/calendars/' + encodeURIComponent(String(calKey)) + '/available-slots', 'GET', query, null);
            }
        }
    ];

    if (publicBookingEnabled) {
        tools.push(
            {
                name: 'booking_package_prepare_booking',
                title: 'Prepare Booking Quote',
                readOnlyHint: true,
                consequentialHint: false,
                annotations: {
                    readOnlyHint: true,
                    destructiveHint: false,
                    idempotentHint: false,
                    consequentialHint: false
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
                readOnlyHint: false,
                consequentialHint: true,
                annotations: {
                    readOnlyHint: false,
                    destructiveHint: false,
                    idempotentHint: true,
                    consequentialHint: true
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

    if (guestCancellationEnabled) {
        tools.push(
            {
                name: 'booking_package_guest_get_booking',
                title: 'Lookup Guest Booking',
                readOnlyHint: true,
                consequentialHint: false,
                annotations: {
                    readOnlyHint: true,
                    destructiveHint: false,
                    idempotentHint: true,
                    consequentialHint: false
                },
                execute: async function (args) {
                    var safeArgs = (args != null && typeof args === 'object') ? args : {};
                    var bKey = safeArgs.bookingKey != null ? parseInt(safeArgs.bookingKey, 10) : 0;
                    if (isNaN(bKey) || bKey <= 0) {
                        return {
                            code: 'INVALID_BOOKING_KEY',
                            message: 'bookingKey must be a positive integer.',
                            data: {
                                status: 400,
                                field: 'bookingKey',
                                recoveryHint: 'Provide a valid numeric bookingKey.'
                            }
                        };
                    }
                    var tok = typeof safeArgs.cancellationToken === 'string' ? safeArgs.cancellationToken.trim() : '';
                    var em = typeof safeArgs.email === 'string' ? safeArgs.email.trim() : '';
                    if (tok === '' && em === '') {
                        return {
                            code: 'VERIFICATION_REQUIRED',
                            message: 'bookingKey must be paired with either cancellationToken or email.',
                            data: {
                                status: 400,
                                field: 'cancellationToken',
                                recoveryHint: 'Provide cancellationToken or the guest email address used for this booking.'
                            }
                        };
                    }
                    var payload = pickAllowedProps(safeArgs, ['bookingKey', 'cancellationToken', 'email']);
                    payload.bookingKey = bKey;
                    return callAgentApi('/guest-bookings/lookup', 'POST', null, payload);
                }
            }
        );

        if (publicBookingEnabled) {
            tools.push(
                {
                    name: 'booking_package_guest_cancel_booking',
                    title: 'Cancel Guest Booking',
                    readOnlyHint: false,
                    consequentialHint: true,
                    annotations: {
                        readOnlyHint: false,
                        destructiveHint: true,
                        idempotentHint: true,
                        consequentialHint: true
                    },
                    execute: async function (args) {
                        var safeArgs = (args != null && typeof args === 'object') ? args : {};
                        var bKey = safeArgs.bookingKey != null ? parseInt(safeArgs.bookingKey, 10) : 0;
                        if (isNaN(bKey) || bKey <= 0) {
                            return {
                                code: 'INVALID_BOOKING_KEY',
                                message: 'bookingKey must be a positive integer.',
                                data: {
                                    status: 400,
                                    field: 'bookingKey',
                                    recoveryHint: 'Provide a valid numeric bookingKey.'
                                }
                            };
                        }
                        var tok = typeof safeArgs.cancellationToken === 'string' ? safeArgs.cancellationToken.trim() : '';
                        var em = typeof safeArgs.email === 'string' ? safeArgs.email.trim() : '';
                        if (tok === '' && em === '') {
                            return {
                                code: 'VERIFICATION_REQUIRED',
                                message: 'bookingKey must be paired with either cancellationToken or email.',
                                data: {
                                    status: 400,
                                    field: 'cancellationToken',
                                    recoveryHint: 'Provide cancellationToken or the guest email address used for this booking.'
                                }
                            };
                        }
                        var payload = pickAllowedProps(safeArgs, ['bookingKey', 'cancellationToken', 'email', 'idempotencyKey', 'humanConfirmed', 'sendEmail']);
                        payload.bookingKey = bKey;
                        payload.bookingContext = 'public';
                        return callAgentApi('/guest-bookings/cancel', 'POST', null, payload);
                    }
                }
            );
        }
    }

    async function registerToolWithFallback(ctx, tool) {
        try {
            await ctx.registerTool(tool);
            return true;
        } catch (_fullErr) {
            // Fall back without outputSchema for Chrome < 159 compatibility.
        }
        var withoutOutputSchema = Object.assign({}, tool);
        delete withoutOutputSchema.outputSchema;
        try {
            await ctx.registerTool(withoutOutputSchema);
            return true;
        } catch (_noOutputErr) {
            // Fall back to minimal WebMCP tool definition.
        }
        var minimalTool = {
            name: tool.name,
            description: tool.description,
            inputSchema: tool.inputSchema,
            execute: tool.execute
        };
        try {
            await ctx.registerTool(minimalTool);
            return true;
        } catch (_minimalErr) {
            return false;
        }
    }

    async function registerTools() {
        if (typeof modelContext.registerTool === 'function') {
            var results = await Promise.allSettled(tools.map(function (tool) {
                return registerToolWithFallback(modelContext, tool);
            }));
            var succeeded = results.some(function (res) {
                return res.status === 'fulfilled' && res.value === true;
            });
            if (succeeded) {
                windowObj.__bookingPackageWebMcpRegistered = true;
            }
            return succeeded;
        }
        if (typeof modelContext.provideContext === 'function') {
            try {
                await modelContext.provideContext({ tools: tools });
                windowObj.__bookingPackageWebMcpRegistered = true;
                return true;
            } catch (_provErr) {
                return false;
            }
        }
        return false;
    }

    async function loadAndRegisterTools() {
        try {
            var schemas = null;
            if (config.tools != null && typeof config.tools === 'object' && !Array.isArray(config.tools)) {
                schemas = config.tools;
            } else {
                if (!config.schemaUrl) {
                    throw new Error('Missing schema URL');
                }
                var response = await windowObj.fetch(config.schemaUrl, { cache: 'no-store' });
                if (response.status !== 200) {
                    throw new Error('Schema request failed');
                }
                var payload = await response.json();
                schemas = (payload != null && typeof payload === 'object') ? payload.tools : null;
            }
            if (schemas == null || typeof schemas !== 'object') {
                throw new Error('Invalid schema payload');
            }
            tools = tools.filter(function (tool) {
                var schema = schemas[tool.name];
                if (!schema || !schema.inputSchema || !schema.outputSchema || !schema.description) {
                    return false;
                }
                tool.description = schema.description + calendarHint;
                tool.inputSchema = schema.inputSchema;
                tool.outputSchema = schema.outputSchema;
                return true;
            });
        } catch (_schemaError) {
            // Discovery is the only operation safe to advertise without a current contract.
            var discovery = tools[0];
            discovery.description = discovery.title + calendarHint;
            discovery.inputSchema = { type: 'object', properties: {}, additionalProperties: false };
            discovery.outputSchema = { type: 'object' };
            tools = [discovery];
        }
        return await registerTools();
    }

    var regPromise = loadAndRegisterTools();
    if (typeof modelContext.waitForToolsUntil === 'function') {
        try {
            modelContext.waitForToolsUntil(regPromise);
        } catch (_waitErr) {
            // Ignore host-specific waitForToolsUntil signature differences
        }
    }
}(typeof window !== 'undefined' ? window : null, typeof document !== 'undefined' ? document : null));
