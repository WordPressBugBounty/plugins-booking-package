(function (windowObj, documentObj) {
    'use strict';

    if (windowObj == null || typeof windowObj !== 'object' || documentObj == null) {
        return;
    }

    var config = windowObj.bookingPackageAiAdminConfig;
    if (config == null || typeof config !== 'object' || typeof config.restBaseUrl !== 'string' || config.restBaseUrl === '') {
        return;
    }

    var isEnabled = (
        config.enabled === true
        || config.enabled === 1
        || config.enabled === '1'
        || config.enabled === 'true'
    );
    var restBaseUrl = config.restBaseUrl.replace(/\/+$/, '');
    var restNonce = (typeof config.restNonce === 'string') ? config.restNonce : '';
    var aiSettingsUrl = (typeof config.aiSettingsUrl === 'string') ? config.aiSettingsUrl : '';
    var pageContext = (
        config.pageContext === 'users'
        || (documentObj.getElementById('booking_pacage_users') != null && documentObj.getElementById('booking_package_calendar_accounts') == null)
    ) ? 'users' : 'calendars';
    function isUsersPage() {
        return pageContext === 'users';
    }
    function isUserFeatureKey(key) {
        return !!(features[key] && features[key].users);
    }
    var userId = (config.userId != null) ? String(config.userId) : '0';
    var localStorageKey = 'bp_ai_admin_onboarding_dismissed_u' + userId;
    var i18n = (config.i18n != null && typeof config.i18n === 'object') ? config.i18n : {};

    function t(key, fallback) {
        if (Object.prototype.hasOwnProperty.call(i18n, key) && typeof i18n[key] === 'string' && i18n[key] !== '') {
            return i18n[key];
        }
        return fallback;
    }

    var catalog = null;
    var schemaRequest = null;
    var features = {};

    function applyAdminSchemaPayload(payload) {
        if (!payload || typeof payload !== 'object' || !payload.tabs || !payload.templates || !payload.read || !payload.read[pageContext]) {
            return false;
        }
        var keys = Object.keys(payload.tabs);
        if (!Array.isArray(payload.userSettingKeys) || !payload.userSettingAliases) {
            return false;
        }
        if (!keys.length || !keys.every(function (key) {
            var tab = payload.tabs[key];
            return tab.cases && Array.isArray(tab.variants) && tab.variants.length && Object.values(tab.cases).every(function (index) {
                var data = tab.variants[index];
                return data && data.rule && data.copy && data.sample && (!data.tool || (data.tool.inputSchema && data.tool.description));
            });
        })) {
            return false;
        }
        features = payload.tabs;
        catalog = payload;
        return true;
    }

    if (config.schemas != null && typeof config.schemas === 'object') {
        applyAdminSchemaPayload(config.schemas);
    }

    function loadAdminSchemas() {
        if (catalog) return Promise.resolve(true);
        if (config.schemas != null && typeof config.schemas === 'object' && applyAdminSchemaPayload(config.schemas)) {
            return Promise.resolve(true);
        }
        if (schemaRequest) return schemaRequest;
        if (!config.schemaUrl || !restNonce) return Promise.resolve(false);
        schemaRequest = Promise.resolve().then(async function () {
            var response = await fetch(config.schemaUrl, {
                credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'application/json', 'X-WP-Nonce': restNonce }
            });
            if (!response.ok) return false;
            var payload = await response.json();
            return applyAdminSchemaPayload(payload);
        }).catch(function () { return false; }).finally(function () { schemaRequest = null; });
        return schemaRequest;
    }

    function contractFor(key, state, calType, isPaid) {
        var tab = features[key];
        var type = tab.users ? 'users' : ((calType || (state && state.calendar && state.calendar.type)) === 'hotel' ? 'hotel' : 'day');
        var paid = typeof isPaid === 'boolean' ? isPaid : isPaidPlan(state);
        var enabled = {
            groupOfInputField: isGroupOfInputFieldEnabled, stopService: isStopServiceEnabled,
            guestForDayOfTheWeekRates: isGuestDayOfTheWeekRatesEnabled, expirationDateForTax: isTaxExpirationEnabled,
            messagingApp: isMessagingAppEnabled, managementUsersV2: isManagementUsersV2Enabled,
            notificationsForUser: isNotificationsForUserEnabled
        };
        var flag = tab.flag && enabled[tab.flag](state);
        var variant = tab.cases[type + ':' + Number(paid) + ':' + Number(!!flag)];
        return tab.variants[variant];
    }

    function readLocalDismissed() {
        try {
            if (windowObj.localStorage != null) {
                return windowObj.localStorage.getItem(localStorageKey) === '1';
            }
        } catch (_err) {
            // Ignore storage access errors
        }
        return false;
    }

    function writeLocalDismissed(val) {
        try {
            if (windowObj.localStorage != null) {
                if (val) {
                    windowObj.localStorage.setItem(localStorageKey, '1');
                } else {
                    windowObj.localStorage.removeItem(localStorageKey);
                }
            }
        } catch (_err) {
            // Ignore storage access errors
        }
    }

    var onboardingDismissed = (config.onboardingDismissed === true || readLocalDismissed());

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

    async function callAdminApi(path, method, queryParams, bodyPayload, signal) {
        var url = restBaseUrl + path + buildQueryString(queryParams);
        var options = {
            method: method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-WP-Nonce': restNonce
            }
        };
        if (signal != null) {
            options.signal = signal;
        }
        if (method === 'POST') {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(bodyPayload != null ? bodyPayload : {});
        }
        try {
            var response = await fetch(url, options);
            var text = await response.text();
            if (text !== '') {
                try {
                    var parsed = JSON.parse(text);
                    if (!response.ok && (parsed == null || parsed.code == null)) {
                        return {
                            code: 'HTTP_ERROR',
                            message: 'Request failed with HTTP ' + response.status,
                            data: { status: response.status }
                        };
                    }
                    return parsed;
                } catch (_parseErr) {
                    return {
                        code: 'INVALID_RESPONSE',
                        message: 'Admin AI API returned a non-JSON response.',
                        data: { status: response.status || 502 }
                    };
                }
            }
            return {
                code: 'EMPTY_RESPONSE',
                message: 'Admin AI API returned an empty response.',
                data: { status: response.status || 502 }
            };
        } catch (netErr) {
            if (netErr && netErr.name === 'AbortError') {
                return {
                    code: 'ABORTED',
                    message: 'Request aborted.',
                    data: { status: 0 }
                };
            }
            return {
                code: 'NETWORK_ERROR',
                message: 'Failed to communicate with the WordPress Admin AI REST API.',
                data: { status: 0 }
            };
        }
    }

    function getSelectedCalendarFromScheduleJs() {
        if (windowObj.calendarSetting != null && typeof windowObj.calendarSetting.getCurrentAccount === 'function') {
            return windowObj.calendarSetting.getCurrentAccount();
        }
        return null;
    }

    function refreshCalendarScheduleUi() {
        if (windowObj.calendarSetting != null && typeof windowObj.calendarSetting.refreshCurrentSchedule === 'function') {
            try {
                windowObj.calendarSetting.refreshCurrentSchedule();
            } catch (_refErr) {
                // Ignore UI refresh errors
            }
        }
    }

    function isPaidPlan(state) {
        if (state && typeof state.isExtensionsValid === 'boolean') {
            return state.isExtensionsValid;
        }
        if (state && state.calendar && typeof state.calendar.isExtensionsValid === 'boolean') {
            return state.calendar.isExtensionsValid;
        }
        return toBool(config.isExtensionsValid);
    }

    function isManagementUsersV2Enabled(state) {
        if (state && typeof state.managementUsersV2 === 'boolean') {
            return state.managementUsersV2;
        }
        if (config.managementUsersV2 !== undefined) {
            return toBool(config.managementUsersV2);
        }
        return true;
    }

    function isNotificationsForUserEnabled(state) {
        if (state && typeof state.notificationsForUser === 'boolean') {
            return state.notificationsForUser;
        }
        if (config.notificationsForUser !== undefined) {
            return toBool(config.notificationsForUser);
        }
        return true;
    }

    function isTaxExpirationEnabled(state) {
        if (state && state.calendar && typeof state.calendar.expirationDateForTax === 'boolean') {
            return state.calendar.expirationDateForTax;
        }
        return toBool(config.expirationDateForTax);
    }

    function isGuestDayOfTheWeekRatesEnabled(state) {
        if (state && state.calendar && typeof state.calendar.guestForDayOfTheWeekRates === 'boolean') {
            return state.calendar.guestForDayOfTheWeekRates;
        }
        return toBool(config.guestForDayOfTheWeekRates);
    }

    function isGroupOfInputFieldEnabled(state) {
        if (state && state.calendar && typeof state.calendar.groupOfInputField === 'boolean') {
            return state.calendar.groupOfInputField;
        }
        return toBool(config.groupOfInputField);
    }

    function isStopServiceEnabled(state) {
        if (state && state.calendar && typeof state.calendar.stopService === 'boolean') {
            return state.calendar.stopService;
        }
        return toBool(config.stopService);
    }

    function isMessagingAppEnabled(state) {
        if (state && state.calendar && typeof state.calendar.messagingApp === 'boolean') {
            return state.calendar.messagingApp;
        }
        return toBool(config.messagingApp);
    }

    function pickProp(obj, keys) {
        if (obj == null || typeof obj !== 'object') {
            return undefined;
        }
        for (var i = 0; i < keys.length; i++) {
            if (Object.prototype.hasOwnProperty.call(obj, keys[i]) && obj[keys[i]] !== undefined) {
                return obj[keys[i]];
            }
        }
        return undefined;
    }

    function hasAnyProp(obj, keys) {
        if (obj == null || typeof obj !== 'object') {
            return false;
        }
        for (var i = 0; i < keys.length; i++) {
            if (Object.prototype.hasOwnProperty.call(obj, keys[i])) {
                return true;
            }
        }
        return false;
    }

    function resolveCalendarKeyArg(args) {
        if (args != null && args.calendarKey != null && parseInt(args.calendarKey, 10) > 0) {
            return parseInt(args.calendarKey, 10);
        }
        var current = getSelectedCalendarFromScheduleJs();
        if (current != null && current.key != null && parseInt(current.key, 10) > 0) {
            return parseInt(current.key, 10);
        }
        return 0;
    }

    function resolveActiveCalendarType(explicitType) {
        if (typeof explicitType === 'string' && explicitType !== '') {
            return explicitType;
        }
        if (uiState != null && uiState.calendarState != null && uiState.calendarState.calendar != null && uiState.calendarState.calendar.type) {
            return uiState.calendarState.calendar.type;
        }
        var current = getSelectedCalendarFromScheduleJs();
        if (current != null && typeof current.type === 'string' && current.type !== '') {
            return current.type;
        }
        return 'day';
    }

    function resolveCalendarTypeForKey(calKey) {
        var targetKey = parseInt(calKey, 10);
        if (targetKey > 0) {
            if (uiState != null && Array.isArray(uiState.calendars)) {
                for (var i = 0; i < uiState.calendars.length; i++) {
                    var c = uiState.calendars[i];
                    if (c && parseInt(c.calendarKey != null ? c.calendarKey : c.key, 10) === targetKey && typeof c.type === 'string' && c.type !== '') {
                        return c.type;
                    }
                }
            }
            if (uiState != null && uiState.calendarState != null && uiState.calendarState.calendar != null) {
                var stCal = uiState.calendarState.calendar;
                if (parseInt(stCal.calendarKey, 10) === targetKey && typeof stCal.type === 'string' && stCal.type !== '') {
                    return stCal.type;
                }
            }
            var current = getSelectedCalendarFromScheduleJs();
            if (current != null && parseInt(current.key, 10) === targetKey && typeof current.type === 'string' && current.type !== '') {
                return current.type;
            }
        }
        return null;
    }

    function stripScheduleCostForDay(payload) {
        if (payload == null || typeof payload !== 'object') {
            return payload;
        }
        var out = Object.assign({}, payload);
        delete out.cost;
        delete out.nightlyRate;
        if (Array.isArray(out.slots)) {
            out.slots = out.slots.map(function (sl) {
                if (sl == null || typeof sl !== 'object') {
                    return sl;
                }
                var copy = Object.assign({}, sl);
                delete copy.cost;
                delete copy.nightlyRate;
                return copy;
            });
        }
        return out;
    }

    // -------------------------------------------------------------------------
    // WebMCP Registration (only when ai_agent_admin_assistant_enabled === 1)
    // -------------------------------------------------------------------------
    function buildWebMcpTools(calType, isPaid) {
        var state = uiState && uiState.calendarState;
        var users = isUsersPage();
        var read = Object.assign({}, catalog.read[pageContext]);
        read.execute = users ? async function () {
            return callAdminApi('/users/state', 'GET', null, null);
        } : async function (args) {
            var calKey = resolveCalendarKeyArg(args);
            if (calKey <= 0) {
                return {
                    code: 'INVALID_CALENDAR_KEY',
                    message: 'Select a calendar or pass calendarKey >= 1.',
                    data: { status: 400, field: 'calendarKey' }
                };
            }
            var query = {};
            if (args != null && typeof args.startDate === 'string' && args.startDate !== '') {
                query.startDate = args.startDate;
            }
            if (args != null && typeof args.endDate === 'string' && args.endDate !== '') {
                query.endDate = args.endDate;
            }
            return callAdminApi('/calendars/' + calKey + '/state', 'GET', query, null);
        };
        var tools = [read];
        Object.keys(features).forEach(function (key) {
            if (!!features[key].users !== users) return;
            var data = contractFor(key, state, calType, isPaid);
            if (data.tool) tools.push(featureTool(key, data, state));
        });
        return tools;
    }

    function featureTool(key, data, state) {
        var spec = features[key];
        var tool = Object.assign({}, data.tool);
        if (tool.description.includes('{{sample}}')) {
            tool.description = renderTemplate(tool.description, {sample: JSON.stringify(featureSample(key, data, state, false))});
        }
        tool.execute = async function (args) {
            if (spec.users) {
                var response = await callAdminApi('/' + spec.path, 'POST', null, normalizeFeaturePayload(key, args));
                if (response && response.status === 'completed') {
                    var latest;
                    if (key === 'userSettings') {
                        var result = await callAdminApi('/users/state', 'GET', null, null);
                        if (result && result.code == null) {
                            latest = result;
                            uiState.calendarState = result;
                        }
                    }
                    refreshFeature(key, 0, latest);
                }
                return response;
            }
            if (key === 'schedules') {
                var calKey = resolveCalendarKeyArg(args);
                if (calKey <= 0) {
                    return {
                        code: 'INVALID_CALENDAR_KEY',
                        message: 'Select a calendar or pass calendarKey >= 1.',
                        data: { status: 400, field: 'calendarKey' }
                    };
                }
                var payload = (args != null && typeof args === 'object') ? Object.assign({}, args) : {};
                if (resolveCalendarTypeForKey(calKey) === 'day') {
                    payload = stripScheduleCostForDay(payload);
                }
                payload.calendarKey = calKey;
                var res = await callAdminApi('/calendars/' + calKey + '/' + spec.path, 'POST', null, payload);
                if (res != null && res.status === 'completed') {
                    refreshCalendarScheduleUi();
                }
                return res;
            }
            var id = resolveCalendarKeyArg(args);
            if (!id) return {code:'INVALID_CALENDAR_KEY', message:'Select a calendar first.'};
            var updated = await callAdminApi('/calendars/' + id + '/' + spec.path, 'POST', null, normalizeFeaturePayload(key, args));
            if (updated && updated.status === 'completed') refreshFeature(key, id);
            return updated;
        };
        return tool;
    }

    var contextAbortControllers = (typeof WeakMap === 'function') ? new WeakMap() : null;
    var fallbackAbortController = null;

    function getModelContext() {
        if (documentObj != null && documentObj.modelContext != null) {
            return documentObj.modelContext;
        }
        if (typeof navigator !== 'undefined' && navigator != null && navigator.modelContext != null) {
            return navigator.modelContext;
        }
        return null;
    }

    function getContextAbortController(ctx) {
        if (contextAbortControllers != null) {
            return contextAbortControllers.get(ctx) || null;
        }
        return fallbackAbortController;
    }

    function setContextAbortController(ctx, controller) {
        if (contextAbortControllers != null) {
            if (controller != null) {
                contextAbortControllers.set(ctx, controller);
            } else {
                contextAbortControllers.delete(ctx);
            }
            return;
        }
        fallbackAbortController = controller;
    }

    async function callAdminRegisterTool(ctx, toolDef, options) {
        if (options != null) {
            try {
                await ctx.registerTool(toolDef, options);
                return;
            } catch (_optErr) {
                await ctx.registerTool(toolDef);
                return;
            }
        }
        await ctx.registerTool(toolDef);
    }

    async function registerAdminToolWithFallback(ctx, tool, options) {
        try {
            await callAdminRegisterTool(ctx, tool, options);
            return true;
        } catch (_fullErr) {
            // Fall back without outputSchema for Chrome < 159 compatibility.
        }
        var withoutOutputSchema = Object.assign({}, tool);
        delete withoutOutputSchema.outputSchema;
        try {
            await callAdminRegisterTool(ctx, withoutOutputSchema, options);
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
            await callAdminRegisterTool(ctx, minimalTool, options);
            return true;
        } catch (_minimalErr) {
            return false;
        }
    }

    async function registerToolsOnContext(ctx, tools, replaceExisting, prevToolNames) {
        if (ctx == null) {
            return false;
        }
        var registered = false;
        if (typeof ctx.registerTool === 'function') {
            if (replaceExisting) {
                var prevController = getContextAbortController(ctx);
                if (prevController != null) {
                    try {
                        prevController.abort();
                    } catch (_abortErr) {
                        // Ignore abort errors
                    }
                    setContextAbortController(ctx, null);
                }
                if (typeof ctx.unregisterTool === 'function') {
                    var toUnregister = new Set(Array.isArray(prevToolNames) ? prevToolNames : []);
                    for (var u = 0; u < tools.length; u++) {
                        toUnregister.add(tools[u].name);
                    }
                    toUnregister.forEach(function (toolName) {
                        try {
                            ctx.unregisterTool(toolName);
                        } catch (_unregErr) {
                            // Ignore missing tool errors
                        }
                    });
                }
            }
            var controller = (typeof AbortController === 'function') ? new AbortController() : null;
            var registerOptions = (controller != null) ? { signal: controller.signal } : null;
            var results = await Promise.allSettled(tools.map(function (tool) {
                return registerAdminToolWithFallback(ctx, tool, registerOptions);
            }));
            registered = results.some(function (res) {
                return res.status === 'fulfilled' && res.value === true;
            });
            if (registered && controller != null) {
                setContextAbortController(ctx, controller);
            } else {
                setContextAbortController(ctx, null);
            }
        } else if (typeof ctx.provideContext === 'function') {
            try {
                await ctx.provideContext({ tools: tools });
                registered = true;
            } catch (_provErr) {
                registered = false;
            }
        }

        return registered;
    }


    var registrationId = 0;
    function registerAdminWebMcp(targetCalType, targetPaid) {
        if (!isEnabled) return;
        var ctx = getModelContext();
        if (ctx == null) return;
        var id = ++registrationId;
        var pending;
        if (catalog) {
            pending = registerLoadedTools(targetCalType, targetPaid);
        } else {
            pending = loadAdminSchemas().then(function (loaded) {
                if (loaded && id === registrationId) {
                    return registerLoadedTools(targetCalType, targetPaid);
                }
                return false;
            });
        }
        if (typeof ctx.waitForToolsUntil === 'function') {
            try {
                ctx.waitForToolsUntil(pending);
            } catch (_waitErr) {
                // Optional host API.
            }
        }
    }

    async function registerLoadedTools(targetCalType, targetPaid) {
        var currentState = uiState && uiState.calendarState;
        var resolvedPaid = (typeof targetPaid === 'boolean') ? targetPaid : isPaidPlan(currentState);
        var resolvedType = isUsersPage() ? 'users' : resolveActiveCalendarType(targetCalType);
        var planKey = isUsersPage()
            ? ((resolvedPaid ? 'paid' : 'free') + ':v2' + (isManagementUsersV2Enabled(currentState) ? '1' : '0') + ':nu' + (isNotificationsForUserEnabled(currentState) ? '1' : '0'))
            : ((resolvedPaid ? 'paid' : 'free')
                + ':tx' + (isTaxExpirationEnabled(currentState) ? '1' : '0')
                + ':gd' + (isGuestDayOfTheWeekRatesEnabled(currentState) ? '1' : '0')
                + ':gf' + (isGroupOfInputFieldEnabled(currentState) ? '1' : '0')
                + ':ss' + (isStopServiceEnabled(currentState) ? '1' : '0')
                + ':ms' + (isMessagingAppEnabled(currentState) ? '1' : '0'));
        var alreadyRegistered = (windowObj.__bookingPackageAiAdminWebMcpRegistered === true);
        if (alreadyRegistered && windowObj.__bookingPackageAiAdminWebMcpType === resolvedType && windowObj.__bookingPackageAiAdminWebMcpPlan === planKey) {
            return true;
        }
        var ctx = getModelContext();
        if (ctx == null) {
            return false;
        }
        var canReplace = (
            typeof ctx.unregisterTool === 'function'
            || typeof ctx.provideContext === 'function'
            || getContextAbortController(ctx) != null
        );
        if (alreadyRegistered && !canReplace) {
            return false;
        }
        var tools = buildWebMcpTools(resolvedType, resolvedPaid);
        var prevToolNames = Array.isArray(windowObj.__bookingPackageAiAdminWebMcpToolNames)
            ? windowObj.__bookingPackageAiAdminWebMcpToolNames
            : [];
        var ok = await registerToolsOnContext(ctx, tools, alreadyRegistered, prevToolNames);
        if (ok) {
            windowObj.__bookingPackageAiAdminWebMcpRegistered = true;
            windowObj.__bookingPackageAiAdminWebMcpType = resolvedType;
            windowObj.__bookingPackageAiAdminWebMcpPlan = planKey;
            windowObj.__bookingPackageAiAdminWebMcpToolNames = tools.map(function (toolObj) { return toolObj.name; });
        }
        return ok;
    }


    var feature = isUsersPage() ? 'userFormFields' : 'schedules';

    function resolveRefreshLinkId(key) {
        var spec = features[key];
        if (!spec) return null;
        if (Array.isArray(spec.links)) {
            for (var i = 0; i < spec.links.length; i++) {
                var elNode = documentObj.getElementById(spec.links[i]);
                if (elNode && elNode.classList.contains('active') && !elNode.classList.contains('hidden_panel')) {
                    return spec.links[i];
                }
            }
            for (var j = 0; j < spec.links.length; j++) {
                var cand = documentObj.getElementById(spec.links[j]);
                if (cand && !cand.classList.contains('hidden_panel')) {
                    return spec.links[j];
                }
            }
        }
        return spec.link;
    }

    function refreshFeature(key, calendarKey, latestState) {
        if (isUsersPage()) {
            var memberMgr = windowObj.memberManage;
            if (memberMgr && typeof memberMgr.refreshAiTab === 'function') {
                var userLinkId = resolveRefreshLinkId(key);
                if (userLinkId) {
                    memberMgr.refreshAiTab(userLinkId, latestState || uiState.calendarState);
                }
            }
            return;
        }
        var schedule = windowObj.calendarSetting;
        var account = getSelectedCalendarFromScheduleJs();
        if (account && Number(account.key) === Number(calendarKey)) {
            if (key === 'schedules') {
                refreshCalendarScheduleUi();
            } else if (schedule && typeof schedule.refreshAiTab === 'function') {
                var linkId = resolveRefreshLinkId(key);
                if (linkId) {
                    schedule.refreshAiTab(linkId);
                }
            }
        }
    }


    function getCloudProviderLabel(provider) {
        if (provider === 'gemini') return t('engineCloudGemini', 'Cloud AI: Google Gemini API');
        if (provider === 'openai') return t('engineCloudOpenai', 'Cloud AI: OpenAI API');
        if (provider === 'claude') return t('engineCloudClaude', 'Cloud AI: Anthropic Claude API');
        return 'Cloud AI';
    }

    function getCloudProviderShortName(provider) {
        if (provider === 'gemini') return 'Google Gemini API';
        if (provider === 'openai') return 'OpenAI API';
        if (provider === 'claude') return 'Anthropic Claude API';
        return provider;
    }

    async function detectAvailableEngines(env) {
        env = env || detectAiEnvironment();
        var engines = [];
        var cloud = (config.cloudProviders != null && typeof config.cloudProviders === 'object') ? config.cloudProviders : {};
        var providerOrder = ['gemini', 'openai', 'claude'];
        for (var i = 0; i < providerOrder.length; i++) {
            var pKey = providerOrder[i];
            var pCfg = cloud[pKey];
            if (pCfg != null && pCfg.configured === true) {
                var modelStr = (typeof pCfg.model === 'string') ? pCfg.model.trim() : '';
                var label = getCloudProviderLabel(pKey) + (modelStr !== '' ? ' (' + modelStr + ')' : '');
                engines.push({
                    id: 'cloud_' + pKey,
                    kind: 'cloud',
                    provider: pKey,
                    model: modelStr,
                    label: label
                });
            }
        }
        if (await canGenerateLocally(env)) {
            engines.push({
                id: 'local',
                kind: 'local',
                provider: 'local',
                model: '',
                label: t('engineLocal', 'Local Browser AI')
            });
        }
        return engines;
    }

    function resolveDefaultEngine(engines) {
        if (!Array.isArray(engines) || engines.length === 0) {
            return null;
        }
        var preferred = (typeof config.defaultEngine === 'string') ? config.defaultEngine : 'auto';
        if (preferred !== 'auto') {
            for (var i = 0; i < engines.length; i++) {
                if (engines[i].id === preferred) {
                    return engines[i];
                }
            }
        }
        return engines[0];
    }

    function isLocalEngineActive() {
        return uiState.activeEngine != null && uiState.activeEngine.kind === 'local';
    }

    async function supported(env) {
        env = env || detectAiEnvironment();
        var engines = await detectAvailableEngines(env);
        if (engines.length > 0) {
            return engines[0].kind === 'cloud' ? 'cloud' : 'builtin';
        }
        if (env.hasWebMcp) return 'webmcp';
        return false;
    }

    async function canGenerateLocally(env) {
        if (!env.hasLanguageModel) return false;
        try {
            var availability = await windowObj.LanguageModel.availability();
            return ['available', 'downloadable', 'downloading'].includes(availability);
        } catch (_error) {
            return false;
        }
    }

    var generation = null;
    var conversation = null;
    var statusTimer = null;
    var stageStart = 0;

    // Only substitute in trusted templates, never in user-provided state or generated JSON.
    function renderTemplate(template, values) {
        var text = Array.isArray(template) ? template.join('\n') : template;
        return text.replace(/\{\{(\w+)\}\}/g, function (_, key) { return String(values[key]); });
    }

    function featureSample(key, data, state, copy) {
        var sample = Object.assign({}, (copy && data.copy.sample) || data.sample);
        if (key !== 'holidays' && key !== 'schedules') return sample;
        var cal = state && state.calendar;
        var today = getCalendarTodayInfo(cal).today;
        if (key === 'holidays') {
            sample.dates = [addDaysToIso(today, 1)];
        } else if (copy) {
            sample.startDate = today;
            sample.endDate = addDaysToIso(today, isPaidPlan(state) ? 6 : 0);
            if (!isPaidPlan(state)) {
                var parts = parseStrictDateParts(today);
                sample.weekdays = [parts ? parts.weekday : (new Date()).getDay()];
            }
            if (cal.type === 'hotel') sample.nightlyRate = cal.cost || 10000;
        } else {
            Object.assign(sample, resolveNextScheduleSampleRange(today, isPaidPlan(state), state.regularHolidays));
        }
        return sample;
    }

    function addDaysToIso(isoDate, deltaDays) {
        var dp = parseStrictDateParts(isoDate);
        if (!dp) {
            var now = new Date();
            now.setDate(now.getDate() + (deltaDays || 0));
            return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        }
        var dt = new Date(dp.utcMs + ((deltaDays || 0) * 86400000));
        return dt.getUTCFullYear() + '-' + String(dt.getUTCMonth() + 1).padStart(2, '0') + '-' + String(dt.getUTCDate()).padStart(2, '0');
    }

    function resolveNextScheduleSampleRange(todayIso, paid, regularHolidays) {
        var tp = parseStrictDateParts(todayIso);
        var wd = tp ? tp.weekday : (new Date()).getDay();
        if (paid) {
            return {
                startDate: todayIso,
                endDate: addDaysToIso(todayIso, 6),
                weekdays: [1, 2, 3, 4, 5]
            };
        }
        var holidaySet = new Set(Array.isArray(regularHolidays) ? regularHolidays : []);
        var daysUntilMonday = (1 - wd + 7) % 7;
        var monIso = addDaysToIso(todayIso, daysUntilMonday);
        for (var attempt = 0; attempt < 8 && holidaySet.has(monIso); attempt++) {
            monIso = addDaysToIso(monIso, 7);
        }
        return {
            startDate: monIso,
            endDate: monIso,
            weekdays: [1]
        };
    }

    function getCalendarTodayInfo(cal) {
        var weekdays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        if (cal && typeof cal.today === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(cal.today)) {
            var wdName = (typeof cal.weekday === 'string' && cal.weekday !== '') ? cal.weekday : '';
            if (!wdName) {
                var dp = parseStrictDateParts(cal.today);
                wdName = dp ? weekdays[dp.weekday] : '';
            }
            return { today: cal.today, weekday: wdName };
        }
        var tz = (cal && typeof cal.timezone === 'string' && cal.timezone !== '' && cal.timezone !== 'none') ? cal.timezone : '';
        try {
            if (typeof Intl !== 'undefined' && typeof Intl.DateTimeFormat === 'function') {
                var opts = { year: 'numeric', month: '2-digit', day: '2-digit', weekday: 'long' };
                if (tz) opts.timeZone = tz;
                var parts = new Intl.DateTimeFormat('en-US', opts).formatToParts(new Date());
                var y = '', m = '', d = '', wd = '';
                for (var i = 0; i < parts.length; i++) {
                    if (parts[i].type === 'year') y = parts[i].value;
                    else if (parts[i].type === 'month') m = parts[i].value;
                    else if (parts[i].type === 'day') d = parts[i].value;
                    else if (parts[i].type === 'weekday') wd = parts[i].value;
                }
                if (y && m && d) {
                    return { today: y + '-' + m + '-' + d, weekday: wd };
                }
            }
        } catch (_tzErr) {
            // Fallback to local clock
        }
        var now = new Date();
        var iso = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        return { today: iso, weekday: weekdays[now.getDay()] };
    }

    function userContext(state) {
        if (feature === 'userFormFields') {
            return { managementUsersV2: isManagementUsersV2Enabled(state), formFields: Array.isArray(state.formFields) ? state.formFields : [] };
        }
        if (feature === 'userNotifications') {
            return { notificationsForUser: isNotificationsForUserEnabled(state), notifications: Array.isArray(state.notifications) ? state.notifications : [] };
        }
        return { isExtensionsValid: isPaidPlan(state), settings: state.settings && typeof state.settings === 'object' ? state.settings : {} };
    }

    function calendarContext(state) {
        var cal = state.calendar;
        var todayInfo = getCalendarTodayInfo(cal);
        var paid = isPaidPlan(state);
        var isHotel = (cal.type === 'hotel');
        var groupFieldOn = isGroupOfInputFieldEnabled(state);
        var stopServiceOn = isStopServiceEnabled(state);
        var guestDowEnabled = isGuestDayOfTheWeekRatesEnabled(state);
        var taxExpEnabled = isTaxExpirationEnabled(state);
        var messagingOn = isMessagingAppEnabled(state);
        var context;

        if (feature === 'schedules' || feature === 'holidays') {
            context = {
                calendarKey: cal.calendarKey,
                timezone: cal.timezone,
                today: todayInfo.today,
                weekday: todayInfo.weekday,
                regularHolidays: state.regularHolidays
            };
            if (feature === 'schedules') {
                context.type = cal.type;
                context.currency = cal.currency;
                context.isExtensionsValid = paid;
                if (!isHotel) {
                    context.weeklyTemplates = Array.isArray(state.weeklyTemplates) ? state.weeklyTemplates : [];
                }
            }
        } else if (feature === 'formFields') {
            context = {
                fields: (state.formFields || []).map(function (field) {
                    var item = {
                        id: field.id,
                        name: field.name,
                        type: field.type,
                        active: field.active !== false,
                        required: field.required,
                        target: field.target || 'all',
                        saveUserInput: field.saveUserInput !== false,
                        url: field.url || '',
                        placeholder: field.placeholder || '',
                        description: field.description || '',
                        isName: !!field.isName,
                        isEmail: !!field.isEmail,
                        isSms: !!field.isSms,
                        isLocation: !!field.isLocation,
                        isTerms: !!field.isTerms,
                        options: Array.isArray(field.options) ? field.options : []
                    };
                    if (groupFieldOn && field.groupId != null) item.groupId = field.groupId;
                    return item;
                })
            };

        } else if (feature === 'services') {
            context = {
                isExtensionsValid: paid,
                services: (state.services || []).map(function (service) {
                    var item = {
                        serviceKey: service.serviceKey,
                        name: service.name,
                        description: service.description || '',
                        active: service.active !== false,
                        target: service.target || 'all',
                        basePrice: service.basePrice != null ? service.basePrice : 0,
                        durationMinutes: service.durationMinutes
                    };
                    if (paid) {
                        item.expirationDateEnabled = !!service.expirationDateEnabled;
                        item.expirationDateFrom = service.expirationDateFrom || null;
                        item.expirationDateTo = service.expirationDateTo || null;
                        for (var ci = 2; ci <= 6; ci++) {
                            var pk = 'price' + ci;
                            if (service[pk] != null) item[pk] = service[pk];
                        }
                        if (service.availableHoursByDay != null) item.availableHoursByDay = service.availableHoursByDay;
                        if (service.allowMultipleOptions != null) item.allowMultipleOptions = !!service.allowMultipleOptions;
                        if (stopServiceOn) {
                            if (service.availabilityRule != null) item.availabilityRule = service.availabilityRule;
                            if (service.allowSameStartTimeException != null) item.allowSameStartTimeException = !!service.allowSameStartTimeException;
                            if (service.bookingLimitScope != null) item.bookingLimitScope = service.bookingLimitScope;
                            if (service.bookingLimitCount != null) item.bookingLimitCount = service.bookingLimitCount;
                        }
                        if (Array.isArray(service.options) && service.options.length > 0) {
                            item.options = service.options.map(function (opt) {
                                var optOut = {
                                    name: opt.name,
                                    additionalMinutes: opt.additionalMinutes != null ? opt.additionalMinutes : 0,
                                    basePrice: opt.basePrice != null ? opt.basePrice : 0
                                };
                                if (opt.key != null && Number(opt.key) > 0) optOut.key = Number(opt.key);
                                if (typeof opt.active === 'boolean') optOut.active = opt.active;
                                if (opt.description != null) optOut.description = opt.description;
                                for (var oci = 2; oci <= 6; oci++) {
                                    var opk = 'price' + oci;
                                    if (opt[opk] != null) optOut[opk] = opt[opk];
                                }
                                return optOut;
                            });
                        }
                    }
                    return item;
                })
            };

        } else if (feature === 'guests') {
            var guestWdKeys = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
            var guestHolKeys = ['dayBeforeHoliday', 'holiday'];
            context = {
                type: cal.type,
                isExtensionsValid: paid,
                guests: (state.guests || []).map(function (g) {
                    var item = { guestKey: g.guestKey, name: g.name, description: g.description || '', active: g.active !== false, required: !!g.required };
                    if (isHotel) {
                        if (g.guestType != null) item.guestType = g.guestType;
                    } else {
                        if (g.countTowardCapacity != null) item.countTowardCapacity = !!g.countTowardCapacity;
                        if (paid) {
                            if (g.priceLevel != null) item.priceLevel = g.priceLevel;
                            if (g.multiplyServicePrice != null) item.multiplyServicePrice = !!g.multiplyServicePrice;
                            if (g.multiplyExtraCharge != null) item.multiplyExtraCharge = !!g.multiplyExtraCharge;
                        }
                    }
                    if (Array.isArray(g.options) && g.options.length > 0) {
                        item.options = g.options.map(function (opt) {
                            var oItem = {
                                count: opt.count != null ? opt.count : opt.number,
                                label: opt.label != null ? opt.label : opt.name
                            };
                            if (isHotel && guestDowEnabled) {
                                var dr = {};
                                var srcDr = (opt.dailyRates && typeof opt.dailyRates === 'object') ? opt.dailyRates : {};
                                guestWdKeys.forEach(function (wk) {
                                    dr[wk] = srcDr[wk] != null ? Number(srcDr[wk]) : 0;
                                });
                                if (paid) {
                                    guestHolKeys.forEach(function (hk) {
                                        dr[hk] = srcDr[hk] != null ? Number(srcDr[hk]) : 0;
                                    });
                                }
                                oItem.dailyRates = dr;
                            } else {
                                oItem.extraCharge = opt.extraCharge != null ? opt.extraCharge : 0;
                            }
                            return oItem;
                        });
                    }
                    return item;
                })
            };

        } else if (feature === 'coupons') {
            context = {
                currency: cal.currency,
                isExtensionsValid: paid,
                coupons: (state.coupons || []).map(function (c) {
                    var cItem = {
                        couponKey: c.couponKey,
                        code: c.code,
                        name: c.name,
                        description: c.description || '',
                        active: c.active !== false,
                        target: c.target,
                        usageLimit: c.usageLimit,
                        discountType: c.discountType,
                        discountValue: c.discountValue
                    };
                    if (paid) {
                        cItem.expirationDateEnabled = !!c.expirationDateEnabled;
                        if (c.expirationDateFrom) cItem.expirationDateFrom = c.expirationDateFrom;
                        if (c.expirationDateTo) cItem.expirationDateTo = c.expirationDateTo;
                    }
                    return cItem;
                })
            };

        } else if (feature === 'hotelOptions') {
            context = {
                isExtensionsValid: paid,
                hotelOptions: (state.hotelOptions || []).map(function (o) {
                    var item = {
                        optionKey: o.optionKey,
                        name: o.name,
                        description: o.description || '',
                        active: o.active !== false,
                        required: !!o.required,
                        pricingBasis: o.pricingBasis,
                        calculationBasis: o.calculationBasis
                    };
                    if (Array.isArray(o.options) && o.options.length > 0) {
                        item.options = o.options.map(function (opt) {
                            return {
                                label: opt.label,
                                adultPrice: opt.adultPrice != null ? Number(opt.adultPrice) : 0,
                                childPrice: opt.childPrice != null ? Number(opt.childPrice) : 0,
                                roomPrice: opt.roomPrice != null ? Number(opt.roomPrice) : 0
                            };
                        });
                    }
                    return item;
                })
            };

        } else if (feature === 'taxes') {
            context = {
                currency: cal.currency,
                isExtensionsValid: paid,
                taxes: (state.taxes || []).map(function (tx) {
                    var txItem = {
                        taxKey: tx.taxKey,
                        name: tx.name,
                        active: tx.active !== false,
                        type: tx.type,
                        taxMode: tx.taxMode,
                        calculationMethod: tx.calculationMethod,
                        value: tx.value
                    };
                    if (tx.generation != null) {
                        txItem.generation = Number(tx.generation);
                    }
                    if (isHotel) {
                        if (tx.calculationBasis != null) txItem.calculationBasis = tx.calculationBasis;
                        if (tx.pricingBasis != null) txItem.pricingBasis = tx.pricingBasis;
                    }
                    if (paid && taxExpEnabled) {
                        txItem.expirationDateEnabled = !!tx.expirationDateEnabled;
                        if (tx.expirationDateFrom) txItem.expirationDateFrom = tx.expirationDateFrom;
                        if (tx.expirationDateTo) txItem.expirationDateTo = tx.expirationDateTo;
                    }
                    return txItem;
                })
            };

        } else if (feature === 'notifications') {
            context = {
                isExtensionsValid: paid,
                notifications: (state.notifications || []).filter(function (n) {
                    return paid || n.mailId !== 'booking_reminder_notification';
                }).map(function (n) {
                    var nItem = {
                        mailId: n.mailId,
                        enable: n.enable,
                        format: n.format,
                        notifyAdministrator: !!n.notifyAdministrator,
                        attachICalendar: !!n.attachICalendar,
                        subject: n.subject || ''
                    };
                    if (paid && messagingOn) {
                        nItem.enableSMS = n.enableSMS;
                    }
                    return nItem;
                })
            };

        }
        if (context && typeof context === 'object' && !Array.isArray(context)) {
            if (!Object.prototype.hasOwnProperty.call(context, 'today')) context.today = todayInfo.today;
            if (!Object.prototype.hasOwnProperty.call(context, 'weekday')) context.weekday = todayInfo.weekday;
        }
        return context;
    }

    function chatContext(state) {
        var users = isUserFeatureKey(feature);
        var cal = users ? state : state.calendar;
        var date = getCalendarTodayInfo(cal);
        var data = contractFor(feature, state);
        var context = users ? Object.assign({today: date.today, weekday: date.weekday}, userContext(state))
            : calendarContext(state);
        return renderTemplate(catalog.templates.chat, {
            feature: feature, calendarZone: users ? '' : catalog.templates.calendarZone,
            today: date.today, weekday: date.weekday, timezone: cal.timezone || 'UTC',
            context: JSON.stringify(context), rule: data.rule,
            sample: JSON.stringify(featureSample(feature, data, state, false))
        });
    }

    function generationStatus(key, error, percent) {
        var busy = ['preparing','downloading','generating'].includes(key);
        var status = domRefs.aiStatus;
        status.classList.toggle('is-error', !!error);
        status.classList.toggle('is-busy', busy);
        if (key === 'downloading' && status.dataset.stage === key) {
            status.dataset.percent = String(percent);
            return;
        }
        windowObj.clearInterval(statusTimer);
        status.dataset.percent = percent == null ? '' : String(percent);
        stageStart = Date.now();
        status.dataset.stage = key;
        var update = function () {
            var seconds = Math.floor((Date.now() - stageStart) / 1000);
            var elapsed = busy ? ' (' + t('elapsed').replace('%d', String(seconds)) + ')' : '';
            status.textContent = key ? t(key) + (status.dataset.percent ? ' ' + status.dataset.percent + '%' : '') + elapsed : '';
        };
        update();
        if (busy) statusTimer = windowObj.setInterval(update, 1000);
    }

    function setGenerating(busy) {
        domRefs.generate.disabled = !uiState.calendarState;
        domRefs.generate.textContent = t(busy ? 'stopGeneration' : 'generate');
        domRefs.generate.classList.toggle('is-stopping', busy);
        domRefs.instructions.readOnly = busy;
        domRefs.jsonTextarea.readOnly = busy;
        domRefs.previewBtn.disabled = busy;
        domRefs.overwriteCheck.disabled = busy;
    }

    function releaseModel(session) {
        if (session && typeof session.destroy === 'function') {
            try {
                session.destroy();
            } catch (_alreadyAborted) {
                // An aborted browser session may already be closed.
            }
        }
    }

    function discardConversation() {
        var old = conversation;
        conversation = null;
        if (!old) return;
        windowObj.clearTimeout(old.timer);
        if (old.session) releaseModel(old.session);
        else old.controller.abort();
    }

    function updateInstructionGuidance(state) {
        if (!domRefs.instructions) return;
        var calType = resolveActiveCalendarType(state && state.calendar ? state.calendar.type : null);
        var isHotel = (calType === 'hotel');
        var placeholderKey = feature + 'Example';
        if (feature === 'schedules' && isHotel) {
            placeholderKey = 'schedulesHotelExample';
        } else if (feature === 'taxes' && !isHotel) {
            placeholderKey = 'taxesDayExample';
        }
        domRefs.instructions.placeholder = t(placeholderKey, t(feature + 'Example', ''));
        if (domRefs.instructionsHint) {
            var hintKey = feature + 'Hint';
            if (feature === 'schedules') {
                hintKey = isHotel ? 'schedulesHintHotel' : 'schedulesHintDay';
            } else if (feature === 'services') {
                hintKey = isPaidPlan(state) ? 'servicesHintOptions' : 'servicesHint';
            } else if (feature === 'guests') {
                hintKey = isHotel ? 'guestsHintHotel' : 'guestsHintDay';
            } else if (feature === 'taxes') {
                hintKey = isHotel ? 'taxesHintHotel' : 'taxesHintDay';
            }
            domRefs.instructionsHint.textContent = t(hintKey, '');
        }
    }

    function getFieldRefMailLabel(mailId) {
        var map = {
            new_booking_notification: t('fieldRefMailNew', 'New Booking'),
            booking_approved_notification: t('fieldRefMailApproved', 'Approved'),
            booking_pending_notification: t('fieldRefMailPending', 'Pending'),
            booking_updated_notification: t('fieldRefMailUpdated', 'Updated'),
            booking_reminder_notification: t('fieldRefMailReminder', 'Reminder'),
            booking_cancellation_notification: t('fieldRefMailCancelled', 'Cancellation'),
            booking_deleted_notification: t('fieldRefMailDeleted', 'Deleted'),
            user_email_registered: t('fieldRefMailUserRegistered', 'Registration'),
            user_email_updated: t('fieldRefMailUserUpdated', 'Profile Updated'),
            user_email_deleted: t('fieldRefMailUserDeleted', 'Account Deleted')
        };
        return map[mailId] || String(mailId || '');
    }

    function buildFieldRefSpec(featureKey, state) {
        var calType = resolveActiveCalendarType(state && state.calendar ? state.calendar.type : null);
        var isHotel = (calType === 'hotel');
        var paid = isPaidPlan(state);
        var groupFieldOn = isGroupOfInputFieldEnabled(state);
        var stopServiceOn = isStopServiceEnabled(state);
        var guestDowEnabled = isGuestDayOfTheWeekRatesEnabled(state);
        var taxExpEnabled = isTaxExpirationEnabled(state);
        var messagingOn = isMessagingAppEnabled(state);
        var v2On = isManagementUsersV2Enabled(state);
        var notifOn = isNotificationsForUserEnabled(state);
        var rows = [];
        var notes = [];

        if (featureKey === 'schedules') {
            rows.push([
                t('fieldRefDatesLabel', 'Target Dates'),
                paid
                    ? t('fieldRefSchedulesDatesPaid', 'Date range (YYYY-MM-DD), weekdays (Sun-Sat), skip regular holidays')
                    : t('fieldRefSchedulesDatesFree', 'Single date only (Free plan), skip regular holidays')
            ]);
            if (isHotel) {
                rows.push([
                    t('fieldRefRoomsRateLabel', 'Rooms & Rate'),
                    t('fieldRefRoomsRateVal', 'Available rooms (0 = closed), nightly rate')
                ]);
                rows.push([
                    t('fieldRefActionsPublishLabel', 'Actions & Publish'),
                    t('fieldRefActionsPublishVal', 'Create / update / pause / resume / delete unbooked slots, scheduled publish date & time')
                ]);
                notes.push(t('fieldRefSchedulesNote', 'Booked slots cannot be deleted.'));
            } else {
                rows.push([
                    t('fieldRefTimeIntervalLabel', 'Time & Interval'),
                    t('fieldRefTimeIntervalVal', 'Start time, end time, interval (min), break times')
                ]);
                rows.push([
                    t('fieldRefSlotSettingsLabel', 'Slot Settings'),
                    t('fieldRefSlotSettingsVal', 'Title, capacity (0 = closed), booking deadline (min)')
                ]);
                rows.push([
                    t('fieldRefActionsPublishLabel', 'Actions & Publish'),
                    t('fieldRefActionsPublishVal', 'Create / update / pause / resume / delete unbooked slots, scheduled publish date & time')
                ]);
                rows.push([
                    t('fieldRefWeeklyTemplatesLabel', 'Weekly Templates'),
                    t('fieldRefWeeklyTemplatesVal', 'Weekdays (Sun-Sat), times or time window with break times, title, capacity, booking deadline (min), pause, delete')
                ]);
                notes.push(t('fieldRefSchedulesNote', 'Booked slots cannot be deleted.'));
                notes.push(t('fieldRefWeeklyTemplatesNote', 'Updating weekly schedule templates does not automatically modify existing date-specific schedules.'));
            }
        } else if (featureKey === 'holidays') {
            rows.push([
                t('fieldRefHolidayActionLabel', 'Action'),
                t('fieldRefHolidayActionVal', 'Add or remove regular holidays')
            ]);
            rows.push([
                t('fieldRefDatesLabel', 'Target Dates'),
                t('fieldRefHolidayDatesVal', 'Specific dates or date range (up to 366 days) with weekdays (Sun-Sat)')
            ]);
        } else if (featureKey === 'formFields') {
            rows.push([
                t('fieldRefModeLabel', 'Update Mode'),
                t('fieldRefFormModeVal', 'Add new custom fields / Replace all custom fields')
            ]);
            rows.push([
                t('fieldRefFieldSettingsLabel', 'Field Settings'),
                t('fieldRefFieldSettingsVal', 'Label, field type (Text / Select / Checkbox / Radio / Textarea), options list')
            ]);
            rows.push([
                t('fieldRefVisibilityLabel', 'Visibility & Rules'),
                t('fieldRefFormVisibilityVal', 'Active (On / Off), required (Yes / No / Front-end only), display target (All / Customers / Users), save user input')
            ]);
            rows.push([
                t('fieldRefExtraAttrLabel', 'Extra Attributes'),
                t('fieldRefExtraAttrVal', 'Placeholder, description, link URL, special roles (Name / Email / SMS / Location / Terms)')
            ]);
            if (groupFieldOn) {
                rows.push([
                    t('fieldRefFieldGroupLabel', 'Field Group'),
                    t('fieldRefFieldGroupVal', 'Optional group assignment')
                ]);
            }
            notes.push(t('fieldRefFormNote', 'System fields are preserved and cannot be deleted.'));
        } else if (featureKey === 'services') {
            rows.push([
                t('fieldRefBasicLabel', 'Basic Settings'),
                t('fieldRefServicesBasicVal', 'Name, description, active (On / Off), display target (All / Customers / Users), base price, duration (min)')
            ]);
            if (paid) {
                rows.push([
                    t('fieldRefPaidOptionsLabel', 'Paid Plan Options'),
                    t('fieldRefServicesPaidVal', 'Expiration period, price tiers (Price 2-6), available hours by weekday, allow multiple options, nested service options (name, extra minutes, price)')
                ]);
                if (stopServiceOn) {
                    rows.push([
                        t('fieldRefAvailabilityRuleLabel', 'Availability Rules'),
                        t('fieldRefAvailabilityRuleVal', 'Always available / Stop when booked / Stop when unbooked / Booking limit (per day, time slot, or start time)')
                    ]);
                }
            }
            if (isHotel) {
                notes.push(t('servicesDayOnlyError', 'Services are only supported on Day calendars.'));
            } else if (!paid) {
                notes.push(t('serviceWarning', 'Service options, expiration dates, and multiple service selection require a paid plan.'));
            }
        } else if (featureKey === 'guests') {
            rows.push([
                t('fieldRefBasicLabel', 'Basic Settings'),
                t('fieldRefGuestsBasicVal', 'Name, description, active (On / Off), required (Yes / No)')
            ]);
            if (isHotel) {
                rows.push([
                    t('fieldRefGuestTypeLabel', 'Guest Type'),
                    t('fieldRefGuestTypeVal', 'Adult / Child')
                ]);
                rows.push([
                    t('fieldRefOptionPricingLabel', 'Choices & Pricing'),
                    guestDowEnabled
                        ? (paid
                            ? t('fieldRefGuestsHotelDowPaidVal', 'Count, label, daily rates (Mon-Sun, day before holiday, holiday)')
                            : t('fieldRefGuestsHotelDowFreeVal', 'Count, label, daily rates (Mon-Sun)'))
                        : t('fieldRefGuestsHotelFlatVal', 'Count, label, extra charge')
                ]);
                if (!paid && guestDowEnabled) {
                    notes.push(t('guestsHotelHolidayFreeWarn', 'Free Plan Notice: Holiday guest rate surcharges require a paid plan.'));
                }
            } else {
                rows.push([
                    t('fieldRefOptionPricingLabel', 'Choices & Pricing'),
                    paid
                        ? t('fieldRefGuestsDayCapPaidVal', 'Count toward capacity (Yes / No), choices (count, label, extra charge)')
                        : t('fieldRefGuestsDayCapFreeVal', 'Count toward capacity (Yes / No), choices (count, label; extra charge is 0 on Free plan)')
                ]);
                if (paid) {
                    rows.push([
                        t('fieldRefPriceAdjustLabel', 'Price Adjustments'),
                        t('fieldRefPriceAdjustVal', 'Price tier (Base / Price 2-6), multiply service price, multiply extra charge')
                    ]);
                } else {
                    notes.push(t('guestsDayFreeWarn', 'Free Plan Notice: Paid extra guest charges, price levels (price2-price6), and quantity-based price adjustments require a paid plan.'));
                }
            }
        } else if (featureKey === 'coupons') {
            rows.push([
                t('fieldRefBasicLabel', 'Basic Settings'),
                t('fieldRefCouponsBasicVal', 'Coupon code, name, description, active (On / Off)')
            ]);
            rows.push([
                t('fieldRefTargetLimitLabel', 'Target & Limit'),
                t('fieldRefTargetLimitVal', 'Target (Customers / Users), usage limit (Unlimited / Once per user)')
            ]);
            rows.push([
                t('fieldRefDiscountLabel', 'Discount'),
                t('fieldRefDiscountVal', 'Discount type (Fixed amount / Percentage), discount value (0-100% for percentage)')
            ]);
            if (paid) {
                rows.push([
                    t('fieldRefExpirationLabel', 'Expiration Period'),
                    t('fieldRefExpirationVal', 'Enable expiration (On / Off), start date, end date')
                ]);
            }
            if (isHotel) {
                notes.push(t('couponsDayOnlyError', 'Coupons are only supported on Day calendars.'));
            } else if (!paid) {
                notes.push(t('couponsFreeWarn', 'Free Plan Notice: Coupon expiration date settings require a paid plan subscription.'));
            }
        } else if (featureKey === 'hotelOptions') {
            rows.push([
                t('fieldRefBasicLabel', 'Basic Settings'),
                t('fieldRefGuestsBasicVal', 'Name, description, active (On / Off), required (Yes / No)')
            ]);
            rows.push([
                t('fieldRefHotelOptPricingLabel', 'Pricing Rules'),
                t('fieldRefHotelOptPricingVal', 'Pricing basis (Per day / Per booking), calculation basis (Per guest / Per room)')
            ]);
            rows.push([
                t('fieldRefHotelOptChoicesLabel', 'Option Choices'),
                t('fieldRefHotelOptChoicesVal', 'Label, adult price, child price, room price')
            ]);
            if (!isHotel) {
                notes.push(t('hotelOptionsHotelOnlyError', 'Hotel options are only supported on Hotel calendars.'));
            } else if (!paid) {
                notes.push(t('hotelOptionsPaidWarn', 'Paid Plan Required: Adding or updating Hotel options requires a paid plan subscription.'));
            }
        } else if (featureKey === 'taxes') {
            rows.push([
                t('fieldRefBasicLabel', 'Basic Settings'),
                t('fieldRefTaxesBasicVal', 'Name, active (On / Off), category (Tax / Surcharge)')
            ]);
            rows.push([
                t('fieldRefCalculationLabel', 'Calculation'),
                t('fieldRefTaxesCalcVal', 'Tax mode (Exclusive / Inclusive; Surcharge is always Inclusive), calculation method (Fixed amount / Percentage), value')
            ]);
            if (isHotel) {
                rows.push([
                    t('fieldRefHotelScopeLabel', 'Hotel Scope'),
                    t('fieldRefHotelScopeVal', 'Calculation basis (Per room / Per guest), pricing basis (Per day / Per booking / Per booking per guest)')
                ]);
            }
            if (paid && taxExpEnabled) {
                rows.push([
                    t('fieldRefExpirationLabel', 'Expiration Period'),
                    t('fieldRefExpirationVal', 'Enable expiration (On / Off), start date, end date')
                ]);
            }
            if (!paid) {
                notes.push(t('taxesPaidWarn', 'Paid Plan Required: Adding or updating Extra Charges and Taxes requires a paid plan subscription.'));
            }
        } else if (featureKey === 'notifications') {
            rows.push([
                t('fieldRefTargetEmailsLabel', 'Target Emails'),
                paid
                    ? t('fieldRefNotifEmailsPaidVal', 'New booking, approved, pending, updated, reminder, cancellation, deleted')
                    : t('fieldRefNotifEmailsFreeVal', 'New booking, approved, pending, updated, cancellation, deleted')
            ]);
            rows.push([
                t('fieldRefDeliveryLabel', 'Delivery Settings'),
                t('fieldRefNotifDeliveryVal', 'Enable email (On / Off), format (HTML / Plain text), notify administrator, attach iCalendar (not available for cancellation/deleted)')
            ]);
            if (paid && messagingOn) {
                rows.push([
                    t('fieldRefSmsLabel', 'SMS Notification'),
                    t('fieldRefSmsVal', 'Enable SMS (On / Off)')
                ]);
            }
            rows.push([
                t('fieldRefMessageContentLabel', 'Message Content'),
                t('fieldRefNotifContentVal', 'User subject & body, admin subject & body, iCalendar subject, location & body')
            ]);
            notes.push(t('fieldRefNotifNote', 'Updating an email body replaces the entire existing message. Omit body to keep current text.'));
            if (!paid) {
                notes.push(messagingOn ? t('notificationsFreeWarn') : t('notificationsFreeWarnNoSms', t('notificationsFreeWarn')));
            }
        } else if (featureKey === 'userFormFields') {
            rows.push([
                t('fieldRefModeLabel', 'Update Mode'),
                t('fieldRefUserFormModeVal', 'Add new custom fields / Update existing fields / Replace all custom fields')
            ]);
            rows.push([
                t('fieldRefFieldSettingsLabel', 'Field Settings'),
                t('fieldRefFieldSettingsVal', 'Label, field type (Text / Select / Checkbox / Radio / Textarea), options list')
            ]);
            rows.push([
                t('fieldRefVisibilityLabel', 'Visibility & Rules'),
                t('fieldRefUserFormVisibilityVal', 'Active (On / Off), required (Yes / No), placeholder, description, link URL')
            ]);
            notes.push(t('fieldRefUserFormNote', 'System fields (username, email, password) cannot be deleted or disabled.'));
            if (!v2On) {
                notes.push(t('userFormFieldsDisabledWarn', 'Custom user form fields are disabled in this configuration (only system fields user_login, user_email, and user_pass are permitted).'));
            }
        } else if (featureKey === 'userNotifications') {
            rows.push([
                t('fieldRefTargetEmailsLabel', 'Target Emails'),
                t('fieldRefUserNotifEmailsVal', 'User registration, profile updated, account deleted')
            ]);
            rows.push([
                t('fieldRefDeliveryLabel', 'Delivery Settings'),
                t('fieldRefUserNotifDeliveryVal', 'Enable email (On / Off), notify administrator, format (HTML / Plain text)')
            ]);
            rows.push([
                t('fieldRefMessageContentLabel', 'Message Content'),
                t('fieldRefUserNotifContentVal', 'User subject & body, admin subject & body')
            ]);
            notes.push(t('fieldRefNotifNote', 'Updating an email body replaces the entire existing message. Omit body to keep current text.'));
            if (!notifOn) {
                notes.push(t('fieldRefUserNotifDisabledNote', 'User notifications are disabled in this configuration.'));
            }
        }

        return { rows: rows, notes: notes };
    }

    function buildFieldRefSummary(featureKey, state) {
        if (!state || typeof state !== 'object') {
            return null;
        }
        var maxChips = 6;
        var chips = [];
        var extraCount = 0;
        var paid = isPaidPlan(state);

        if (featureKey === 'schedules') {
            var slotCount = Array.isArray(state.schedules) ? state.schedules.length : 0;
            var holCount = Array.isArray(state.regularHolidays) ? state.regularHolidays.length : 0;
            var tplCount = Array.isArray(state.weeklyTemplates) ? state.weeklyTemplates.length : 0;
            var schedIsHotel = !!(state.calendar && state.calendar.type === 'hotel');
            var schedText = schedIsHotel
                ? t('fieldRefSchedulesSummary', 'Existing slots (30d): {slots} / Regular holidays: {holidays}')
                    .replace('{slots}', String(slotCount))
                    .replace('{holidays}', String(holCount))
                : t('fieldRefSchedulesDaySummary', 'Existing slots (30d): {slots} / Weekly templates: {templates} / Regular holidays: {holidays}')
                    .replace('{slots}', String(slotCount))
                    .replace('{templates}', String(tplCount))
                    .replace('{holidays}', String(holCount));
            chips.push({ text: schedText, status: '' });
            return { chips: chips, extraCount: 0 };
        }

        if (featureKey === 'notifications' || featureKey === 'userNotifications') {
            var notifList = Array.isArray(state.notifications) ? state.notifications : [];
            for (var ni = 0; ni < notifList.length; ni++) {
                var nItem = notifList[ni];
                if (!nItem || !nItem.mailId) continue;
                if (featureKey === 'notifications' && !paid && nItem.mailId === 'booking_reminder_notification') continue;
                var enabled = toBool(nItem.enable);
                chips.push({
                    text: getFieldRefMailLabel(nItem.mailId) + ': ' + (enabled ? t('fieldRefOn', 'ON') : t('fieldRefOff', 'OFF')),
                    status: enabled ? 'is-on' : 'is-off'
                });
            }
            return { chips: chips, extraCount: 0 };
        }

        var rawItems = null;
        if (featureKey === 'holidays') rawItems = state.regularHolidays;
        else if (featureKey === 'formFields' || featureKey === 'userFormFields') rawItems = state.formFields;
        else if (featureKey === 'services') rawItems = state.services;
        else if (featureKey === 'guests') rawItems = state.guests;
        else if (featureKey === 'coupons') rawItems = state.coupons;
        else if (featureKey === 'hotelOptions') rawItems = state.hotelOptions;
        else if (featureKey === 'taxes') rawItems = state.taxes;

        if (!Array.isArray(rawItems)) {
            return { chips: [], extraCount: 0 };
        }

        for (var i = 0; i < rawItems.length; i++) {
            var item = rawItems[i];
            var labelText = '';
            if (typeof item === 'string') {
                labelText = item;
            } else if (item && typeof item === 'object') {
                if (featureKey === 'coupons') {
                    labelText = item.code ? (item.name ? item.code + ' (' + item.name + ')' : item.code) : (item.name || '');
                } else {
                    labelText = item.name || item.date || item.id || '';
                }
            }
            if (!labelText) continue;
            if (chips.length < maxChips) {
                chips.push({ text: String(labelText), status: '' });
            } else {
                extraCount += 1;
            }
        }
        return { chips: chips, extraCount: extraCount };
    }

    function renderFieldReference(state) {
        if (!domRefs.fieldRef || !domRefs.fieldRefBody) {
            return;
        }
        if (feature === 'userSettings') {
            domRefs.fieldRef.hidden = true;
            domRefs.fieldRef.open = false;
            domRefs.fieldRefBody.replaceChildren();
            return;
        }
        var spec = buildFieldRefSpec(feature, state);
        if (!spec.rows.length) {
            domRefs.fieldRef.hidden = true;
            domRefs.fieldRef.open = false;
            domRefs.fieldRefBody.replaceChildren();
            return;
        }
        domRefs.fieldRef.hidden = false;
        domRefs.fieldRefBody.replaceChildren();

        var list = el('dl', 'bp-ai-field-ref-list');
        for (var i = 0; i < spec.rows.length; i++) {
            var item = el('div', 'bp-ai-field-ref-item');
            item.appendChild(el('dt', 'bp-ai-field-ref-label', spec.rows[i][0]));
            item.appendChild(el('dd', 'bp-ai-field-ref-value', spec.rows[i][1]));
            list.appendChild(item);
        }
        domRefs.fieldRefBody.appendChild(list);

        var summary = buildFieldRefSummary(feature, state);
        if (summary != null) {
            var sumBox = el('div', 'bp-ai-field-ref-summary-box');
            sumBox.appendChild(el('div', 'bp-ai-field-ref-summary-title', t('fieldRefCurrentLabel', 'Current settings')));
            var chipsWrap = el('div', 'bp-ai-field-ref-chips');
            if (summary.chips.length === 0) {
                chipsWrap.appendChild(el('span', 'bp-ai-field-ref-chip is-muted', t('fieldRefEmpty', 'None configured yet')));
            } else {
                for (var ci = 0; ci < summary.chips.length; ci++) {
                    var cls = 'bp-ai-field-ref-chip' + (summary.chips[ci].status ? ' ' + summary.chips[ci].status : '');
                    chipsWrap.appendChild(el('span', cls, summary.chips[ci].text));
                }
                if (summary.extraCount > 0) {
                    chipsWrap.appendChild(el(
                        'span',
                        'bp-ai-field-ref-chip is-muted',
                        t('fieldRefMore', '+{count} more').replace('{count}', String(summary.extraCount))
                    ));
                }
            }
            sumBox.appendChild(chipsWrap);
            domRefs.fieldRefBody.appendChild(sumBox);
        }

        if (spec.notes.length > 0) {
            for (var ni = 0; ni < spec.notes.length; ni++) {
                if (!spec.notes[ni]) continue;
                domRefs.fieldRefBody.appendChild(el(
                    'p',
                    'bp-ai-field-ref-note',
                    t('fieldRefNoteLabel', 'Note') + ': ' + spec.notes[ni]
                ));
            }
        }
    }

    function resetGeneration(options) {
        if (!domRefs.generate) return;
        var preserveInstructions = !!(options && options.preserveInstructions);
        if (generation) generation.abort();
        generation = null;
        discardConversation();
        setGenerating(false);
        generationStatus('');
        if (!preserveInstructions) {
            domRefs.history.replaceChildren();
            domRefs.instructions.value = '';
        }
        updateInstructionGuidance(uiState.calendarState);
    }

    function manualFallback(key) {
        domRefs.manual.open = true;
        generationStatus(key, true);
    }

    // A send during warm-up waits on the same promise. Closing or switching
    // invalidates the owner even if the browser ignores the abort signal.
    function warmModel() {
        if (!isLocalEngineActive()) return null;
        if (conversation) return conversation.ready;
        if (!uiState.calendarState || domRefs.direct.hidden || domRefs.modal.classList.contains('hidden_panel')) return null;
        var owner = {controller:new AbortController()};
        conversation = owner;
        generationStatus('preparing');
        var signal = owner.controller.signal;
        owner.timer = windowObj.setTimeout(function () { owner.controller.abort(); }, 300000);
        var aborted = new Promise(function (_, reject) {
            signal.addEventListener('abort', function () { reject(new Error('Abort')); }, {once:true});
        });
        var context = chatContext(uiState.calendarState);
        var create = async function () {
            var model = await windowObj.LanguageModel.create({
                signal:signal,
                initialPrompts:[{role:'system', content:context}],
                monitor:function (monitor) {
                    monitor.addEventListener('downloadprogress', function (event) {
                        if (conversation !== owner || owner.session || !Number.isFinite(event.loaded)) return;
                        var fraction = event.total > 0 ? event.loaded / event.total : event.loaded;
                        if (fraction >= 1) generationStatus('preparing');
                        else generationStatus('downloading', false, Math.round(100 * Math.max(0, fraction)));
                    });
                }
            });
            if (conversation !== owner || signal.aborted) {
                releaseModel(model);
                return null;
            }
            owner.session = model;
            generationStatus('modelReady');
            return model;
        };
        owner.ready = Promise.race([create(), aborted]).catch(function () {
            if (conversation === owner) {
                var reason = signal.aborted ? 'generationTimeout' : 'prepareFailed';
                discardConversation();
                manualFallback(reason);
            }
            return null;
        }).finally(function () { windowObj.clearTimeout(owner.timer); });
        return owner.ready;
    }

    function chatMessage(role, text) {
        var node = el('div', 'bp-ai-message is-' + role, text);
        node.setAttribute('aria-label', t(role === 'user' ? 'chatUser' : 'chatAssistant'));
        domRefs.history.appendChild(node);
        domRefs.history.scrollTop = domRefs.history.scrollHeight;
        return node;
    }

    // Summarize only the normalized preview. Never render model tokens as chat text.
    function summaryText(key, values) {
        return t(key).replace(/\{(\w+)\}/g, function (token, name) {
            return Object.prototype.hasOwnProperty.call(values, name) ? String(values[name]) : token;
        });
    }

    function summaryRange(values) {
        var sorted = values.slice().sort();
        var first = sorted[0];
        var last = sorted[sorted.length - 1];
        return first === last ? first : first + '–' + last;
    }

    function summaryList(items) {
        var text = items.slice(0, 5).join(', ');
        if (items.length > 5) text = summaryText('summaryMore', {items:text, count:items.length - 5});
        return text;
    }

    function detailPrice(val) {
        var digits = config.currencyDigits || 0;
        return config.currency + ' ' + (Number(val || 0) / Math.pow(10, digits)).toFixed(digits);
    }

    function findStateItem(listKey, idKey, idVal) {
        if (!uiState.calendarState || !Array.isArray(uiState.calendarState[listKey]) || idVal == null || idVal === '') {
            return null;
        }
        return uiState.calendarState[listKey].find(function (row) {
            return row && row[idKey] === idVal;
        }) || null;
    }

    function serviceDetail(service) {
        var current = service.serviceKey != null ? findStateItem('services', 'serviceKey', service.serviceKey) : null;
        var name = service.name != null ? service.name : (current ? current.name : ('#' + service.serviceKey));
        var mins = pickProp(service, ['durationMinutes', 'time']);
        var cost = pickProp(service, ['basePrice', 'cost', 'cost_1']);
        if (cost == null && !service.serviceKey) cost = 0;
        if (mins == null) {
            var parts = [];
            if (cost != null) parts.push(detailPrice(cost));
            if (service.active !== undefined) parts.push(service.active ? 'active' : 'inactive');
            return parts.length > 0 ? (name + ' (' + parts.join(', ') + ')') : name;
        }
        var details = { name: name, minutes: mins };
        if (cost == null) return summaryText('serviceUnpriced', details);
        details.price = detailPrice(cost);
        return summaryText('servicePriced', details);
    }

    function previewSummary(preview) {
        var rows = preview.rows;
        var data = preview.payload;
        var values = {count:rows.length};
        var suffix = rows.length === 1 ? 'One' : 'Many';
        if (feature === 'schedules') {
            var tplRows = rows.filter(function (row) { return !!row.isWeeklyTemplate; });
            var dateRows = rows.filter(function (row) { return !row.isWeeklyTemplate; });
            var parts = [];
            if (dateRows.length > 0) {
                values.count = dateRows.length;
                var dSuffix = dateRows.length === 1 ? 'One' : 'Many';
                values.dates = summaryRange(dateRows.map(function (row) { return row.date; }));
                var caps = dateRows.map(function (row) { return row.capacity; }).filter(function (c) { return typeof c === 'number' && !isNaN(c); });
                if (caps.length > 0) {
                    var low = Math.min.apply(null, caps);
                    var high = Math.max.apply(null, caps);
                    values.capacity = low === high ? low : low + '–' + high;
                } else {
                    values.capacity = '-';
                }
                var text = summaryText('slotDraft' + dSuffix, values);
                if (uiState.calendarState && uiState.calendarState.calendar && uiState.calendarState.calendar.type === 'hotel') return text;
                if (!Array.isArray(data.slots) && data.startTime && data.endTime && data.startTime !== data.endTime) {
                    text += ' ' + summaryText('slotWindow', {start:data.startTime, end:data.endTime});
                } else {
                    var times = summaryRange(dateRows.map(function (row) { return row.time; }));
                    text += ' ' + summaryText(times.includes('–') ? 'slotStarts' : 'slotStart', {times:times});
                }
                parts.push(text);
            }
            if (tplRows.length > 0) {
                var wSuffix = tplRows.length === 1 ? 'One' : 'Many';
                var wdSet = [];
                for (var wi = 0; wi < tplRows.length; wi++) {
                    if (wdSet.indexOf(tplRows[wi].weekdayLabel) === -1) wdSet.push(tplRows[wi].weekdayLabel);
                }
                var tTimes = summaryRange(tplRows.map(function (row) { return row.time; }));
                parts.push(summaryText('weeklyTemplateDraft' + wSuffix, {
                    count: tplRows.length,
                    weekdays: wdSet.join(', '),
                    times: tTimes
                }));
            }
            return parts.join(' ');
        }
        if (feature === 'holidays') {
            values.dates = summaryList(rows.map(function (row) { return row[0]; }));
            return summaryText((data.action === 'remove' ? 'holidayRemove' : 'holidayAdd') + suffix, values);
        }
        if (feature === 'formFields') {
            values.names = summaryList(data.fields.map(function (field) { return field.name; }));
            return summaryText((data.mode === 'replace_custom' ? 'fieldReplace' : 'fieldAdd') + suffix, values);
        }
        if (feature === 'services') {
            values.services = summaryList(data.services.map(serviceDetail));
            return summaryText('serviceDraft' + suffix, values);
        }
        if (feature === 'guests') {
            values.items = summaryList(data.guests.map(function (g) {
                var curG = g.guestKey != null ? findStateItem('guests', 'guestKey', g.guestKey) : null;
                return g.name != null ? g.name : (curG ? curG.name : ('#' + g.guestKey));
            }));
            return summaryText('guestDraft' + suffix, values);
        }
        if (feature === 'coupons') {
            values.items = summaryList(data.coupons.map(function (c) {
                var curC = c.couponKey != null ? findStateItem('coupons', 'couponKey', c.couponKey) : null;
                var cName = c.name != null ? c.name : (curC ? curC.name : ('#' + c.couponKey));
                var cVal = pickProp(c, ['discountValue', 'value']);
                if (cVal == null) return cName;
                var cMethod = pickProp(c, ['discountType', 'method']) || (curC ? curC.discountType : 'fixed');
                var isPct = (cMethod === 'percentage' || cMethod === 'multiplication');
                var valStr = isPct ? (cVal + '%') : detailPrice(cVal);
                return cName + ' (' + valStr + ')';
            }));
            return summaryText('couponDraft' + suffix, values);
        }
        if (feature === 'hotelOptions') {
            values.items = summaryList(data.hotelOptions.map(function (o) {
                var curO = o.optionKey != null ? findStateItem('hotelOptions', 'optionKey', o.optionKey) : null;
                return o.name != null ? o.name : (curO ? curO.name : ('#' + o.optionKey));
            }));
            return summaryText('hotelOptionDraft' + suffix, values);
        }
        if (feature === 'taxes') {
            values.items = summaryList(data.taxes.map(function (tx) {
                var curTx = tx.taxKey != null ? findStateItem('taxes', 'taxKey', tx.taxKey) : null;
                var txName = tx.name != null ? tx.name : (curTx ? curTx.name : ('#' + tx.taxKey));
                if (tx.value == null) return txName;
                var txMethod = pickProp(tx, ['calculationMethod', 'method']) || (curTx ? curTx.calculationMethod : 'fixed');
                var isPct = (txMethod === 'percentage' || txMethod === 'multiplication');
                var valStr = isPct ? (tx.value + '%') : detailPrice(tx.value);
                return txName + ' (' + valStr + ')';
            }));
            return summaryText('taxDraft' + suffix, values);
        }
        if (feature === 'userFormFields') {
            values.names = summaryList(data.fields.map(function (field) { return field.name || field.id; }));
            var uffKey = data.mode === 'replace_custom' ? 'fieldReplace' : (data.mode === 'update' ? 'fieldAdd' : 'fieldAdd');
            return summaryText(uffKey + suffix, values);
        }
        if (feature === 'userSettings') {
            var uKeys = Object.keys(data).filter(function (k) { return catalog.userSettingKeys.includes(k); });
            return t('userSettings', 'Settings') + ': ' + summaryList(uKeys);
        }
        values.items = summaryList(data.notifications.map(function (n) { return n.mailId; }));
        return summaryText('notificationDraft' + suffix, values);
    }

    async function readReply(session, instruction, job) {
        var options = {signal:job.signal};
        if (typeof session.promptStreaming !== 'function') return session.prompt(instruction, options);
        var stream = await session.promptStreaming(instruction, options);
        var output = '';
        for await (var chunk of stream) {
            if (job.signal.aborted) break;
            output += chunk;
        }
        return output;
    }

    async function generatePreview() {
        if (generation) {
            generation.abort();
            return;
        }
        var active = uiState.activeEngine;
        if (!active || !uiState.calendarState || domRefs.confirmCheck.disabled) return;
        var instruction = domRefs.instructions.value.trim();
        if (!instruction) {
            if (active.kind === 'cloud' || !conversation || conversation.session) generationStatus('instructionRequired', true);
            domRefs.instructions.focus();
            return;
        }
        resetPreviewUi();
        showModalError('');
        showModalResult('', false);
        domRefs.manual.open = false;
        domRefs.jsonTextarea.value = '';
        setGenerating(true);
        var requestStartMs = Date.now();
        var usedModel = active.model || '';
        chatMessage('user', instruction);
        var bubble = chatMessage('assistant', '');
        bubble.setAttribute('aria-label', t(active.kind === 'cloud' ? 'chatAssistantCloud' : 'chatAssistantLocal', active.kind === 'cloud' ? 'Cloud AI' : 'Local Browser AI'));
        var job = new AbortController();
        generation = job;
        var timer;
        var timedOut = false;
        var cancelled = new Promise(function (_, reject) {
            job.signal.addEventListener('abort', function () { reject(new Error('Abort')); }, {once:true});
        });
        var received = false;
        var parsedJson = false;
        try {
            var output;
            if (active.kind === 'cloud') {
                generationStatus('generating');
                timer = windowObj.setTimeout(function () {
                    timedOut = true;
                    job.abort();
                }, 65000);
                var aiGenPath = isUsersPage()
                    ? '/users/ai-generate'
                    : ('/calendars/' + uiState.activeCalendarKey + '/ai-generate');
                var cloudRes = await Promise.race([
                    callAdminApi(
                        aiGenPath,
                        'POST',
                        null,
                        {
                            provider: active.provider,
                            feature: feature,
                            systemPrompt: chatContext(uiState.calendarState),
                            userPrompt: instruction
                        },
                        job.signal
                    ),
                    cancelled
                ]);
                if (generation !== job || job.signal.aborted) return;
                if (cloudRes == null || cloudRes.code === 'ABORTED') {
                    throw new Error('Abort');
                }
                if (cloudRes.code != null || typeof cloudRes.rawText !== 'string') {
                    if (typeof cloudRes.message === 'string' && cloudRes.message !== '') {
                        showModalError(cloudRes.message);
                    }
                    throw new Error('CloudGenerationFailed');
                }
                output = cloudRes.rawText;
                if (typeof cloudRes.model === 'string' && cloudRes.model !== '') {
                    usedModel = cloudRes.model;
                }
            } else {
                var session = await Promise.race([warmModel(), cancelled]);
                if (generation !== job || !session) return;
                generationStatus('generating');
                timer = windowObj.setTimeout(function () {
                    timedOut = true;
                    job.abort();
                }, 300000);
                output = await Promise.race([readReply(session, instruction, job), cancelled]);
                if (generation !== job || job.signal.aborted) return;
            }
            received = true;
            var parsed = normalizeFeaturePayload(feature, extractAndParseScheduleJson(output));
            parsedJson = true;
            domRefs.jsonTextarea.value = JSON.stringify(parsed, function (key, value) {
                return key === 'humanConfirmed' ? undefined : value;
            }, 2);
            await handlePreviewClick(false);
            if (!uiState.lastPreview) throw new Error('Preview');
            var elapsedText = ((Date.now() - requestStartMs) / 1000).toFixed(1) + 's';
            var engineLabel = active.kind === 'cloud'
                ? ('Cloud AI' + (usedModel ? ' (' + usedModel + ')' : ''))
                : t('engineLocal', 'Local Browser AI');
            bubble.replaceChildren(
                el('div', 'bp-ai-bubble-body', previewSummary(uiState.lastPreview)),
                el('div', 'bp-ai-bubble-meta', engineLabel + ' \u00b7 ' + elapsedText)
            );
            domRefs.manual.open = false;
            domRefs.instructions.value = '';
            generationStatus('reviewDraft');
            domRefs.aiStatus.textContent = t('reviewDraft') + ' (' + elapsedText + ')';
        } catch (_error) {
            if (generation !== job) return;
            resetPreviewUi();
            if (job.signal.aborted && !timedOut) {
                bubble.textContent = t('stopped');
                if (active.kind === 'cloud' || !conversation || conversation.session) generationStatus('stopped');
            } else if (parsedJson) {
                var previewErr = (domRefs.errorBox && domRefs.errorBox.textContent)
                    ? domRefs.errorBox.textContent.trim()
                    : '';
                var previewNotice = t('invalidPreview', 'Check the JSON for the selected tab.');
                var previewMessage = previewErr ? (previewNotice + ' ' + previewErr) : previewNotice;
                bubble.textContent = previewMessage;
                domRefs.manual.open = true;
                generationStatus('', true);
                domRefs.aiStatus.textContent = previewMessage;
            } else {
                if (!received && active.kind === 'local') discardConversation();
                manualFallback(timedOut ? 'generationTimeout' : received ? 'invalidDraft' : 'generationFailed');
            }
        } finally {
            windowObj.clearTimeout(timer);
            if (!bubble.textContent || !bubble.textContent.trim()) bubble.remove();
            if (generation === job) {
                generation = null;
                domRefs.history.scrollTop = domRefs.history.scrollHeight;
                setGenerating(false);
                domRefs.instructions.focus({preventScroll:true});
            }
        }
    }

    function buildGenerationPanel(body) {
        var section = el('section', 'bp-ai-direct');
        section.id = 'bp_ai_admin_direct';
        var label = el('label', 'bp-ai-admin-label', t('instructions'));
        var input = el('textarea', 'bp-ai-admin-textarea');
        input.id = 'bp_ai_admin_instructions';
        input.rows = 2;
        var history = el('div', 'bp-ai-history');
        history.id = 'bp_ai_admin_history';
        history.setAttribute('role', 'log');
        history.setAttribute('aria-label', t('historyLabel'));
        history.tabIndex = 0;
        domRefs.history = history;
        label.htmlFor = input.id;
        input.addEventListener('input', function () {
            resetPreviewUi();
            if (!conversation || conversation.session) generationStatus('');
        });
        var button = el('button', 'button button-primary', t('generate'));
        button.id = 'bp_ai_admin_generate';
        button.type = 'button';
        button.disabled = true;
        button.addEventListener('click', generatePreview);
        var status = el('div', 'bp-ai-generation-status');
        status.id = 'bp_ai_admin_generation_status';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        var composer = el('div', 'bp-ai-composer');
        composer.append(input, button);
        var instructionsHint = el('p', 'bp-ai-admin-instructions-hint', '');
        instructionsHint.id = 'bp_ai_admin_instructions_hint';
        var fieldRef = el('details', 'bp-ai-field-ref');
        fieldRef.id = 'bp_ai_admin_field_ref';
        fieldRef.open = false;
        fieldRef.appendChild(el('summary', 'bp-ai-field-ref-summary', t('fieldRefToggle', 'Show configurable fields & values')));
        var fieldRefBody = el('div', 'bp-ai-field-ref-body');
        fieldRef.appendChild(fieldRefBody);
        section.append(history, label, instructionsHint, fieldRef, composer, status);
        var manual = el('details', 'bp-ai-manual');
        manual.id = 'bp_ai_admin_manual';
        manual.appendChild(el('summary', null, t('manualMode')));
        body.append(section, manual);
        domRefs.direct = section;
        domRefs.instructions = input;
        domRefs.instructionsHint = instructionsHint;
        domRefs.fieldRef = fieldRef;
        domRefs.fieldRefBody = fieldRefBody;
        domRefs.generate = button;
        domRefs.aiStatus = status;
        domRefs.manual = manual;
    }

    function selectFeature(key) {
        feature = key;
        resetGeneration();
        resetPreviewUi();
        showModalError('');
        showModalResult('', false);
        domRefs.jsonTextarea.value = '';
        domRefs.overwriteCheck.parentNode.classList.toggle('hidden_panel', key !== 'schedules');
        if (domRefs.fieldRef != null) {
            domRefs.fieldRef.open = false;
        }
        renderFieldReference(uiState.calendarState);
        domRefs.promptTextarea.value = buildPromptTemplate(uiState.calendarState);
        renderCalendarMeta(uiState.calendarState);
        if (!domRefs.modal.classList.contains('hidden_panel')) {
            domRefs.manual.open = domRefs.direct.hidden;
            if (isLocalEngineActive()) {
                warmModel();
            } else {
                domRefs.generate.disabled = !uiState.calendarState;
            }
        }
    }

    function hasPositiveNumber(val) {
        return val != null && val !== '' && !isNaN(Number(val)) && Number(val) > 0;
    }

    function toBool(value) {
        return value === true || value === 1 || value === '1'
            || (typeof value === 'string' && value.trim().toLowerCase() === 'true');
    }

    function validateFeatureFlagsPayload(featureKey, data, state) {
        if (!data || typeof data !== 'object') {
            return null;
        }
        if (featureKey === 'formFields' && !isGroupOfInputFieldEnabled(state) && Array.isArray(data.fields)) {
            for (var fi = 0; fi < data.fields.length; fi++) {
                if (data.fields[fi] && typeof data.fields[fi] === 'object' && Object.prototype.hasOwnProperty.call(data.fields[fi], 'groupId')) {
                    return 'Form field groupId is disabled by plugin configuration.';
                }
            }
        }
        if (featureKey === 'services' && !isStopServiceEnabled(state)) {
            var stopKeys = [
                'availabilityRule', 'allowSameStartTimeException', 'bookingLimitScope', 'bookingLimitCount',
                'stopServiceUnderFollowingConditions', 'doNotStopServiceAsException', 'stopServiceForDayOfTimes', 'stopServiceForSpecifiedNumberOfTimes'
            ];
            if (hasAnyProp(data, stopKeys) || hasAnyProp(data.settings, stopKeys)) {
                return 'Service availability rules are disabled by plugin configuration.';
            }
            if (Array.isArray(data.services)) {
                for (var si = 0; si < data.services.length; si++) {
                    if (hasAnyProp(data.services[si], stopKeys)) {
                        return 'Service availability rules are disabled by plugin configuration.';
                    }
                }
            }
        }
        if (featureKey === 'guests' && !isGuestDayOfTheWeekRatesEnabled(state) && Array.isArray(data.guests)) {
            var dowKeys = [
                'dailyRates', 'prices',
                'priceOnMonday', 'priceOnTuesday', 'priceOnWednesday', 'priceOnThursday',
                'priceOnFriday', 'priceOnSaturday', 'priceOnSunday',
                'priceOnDayBeforeNationalHoliday', 'priceOnNationalHoliday'
            ];
            for (var gi = 0; gi < data.guests.length; gi++) {
                var g = data.guests[gi];
                if (!g || typeof g !== 'object' || !Array.isArray(g.options)) continue;
                for (var oi = 0; oi < g.options.length; oi++) {
                    if (hasAnyProp(g.options[oi], dowKeys)) {
                        return 'Day-of-the-week guest rates are disabled by plugin configuration.';
                    }
                }
            }
        }
        if (featureKey === 'taxes' && !isTaxExpirationEnabled(state) && Array.isArray(data.taxes)) {
            var expKeys = ['expirationDateEnabled', 'expirationDateStatus', 'expirationDateFrom', 'expirationDateTo'];
            for (var ti = 0; ti < data.taxes.length; ti++) {
                if (hasAnyProp(data.taxes[ti], expKeys)) {
                    return 'Expiration date settings for taxes are disabled by plugin configuration.';
                }
            }
        }
        if (featureKey === 'notifications' && !isMessagingAppEnabled(state) && Array.isArray(data.notifications)) {
            for (var ni = 0; ni < data.notifications.length; ni++) {
                if (hasAnyProp(data.notifications[ni], ['enableSMS', 'enableSms'])) {
                    return 'SMS notifications are disabled by plugin configuration.';
                }
            }
        }
        if (featureKey === 'userFormFields' && !isManagementUsersV2Enabled(state)) {
            var uffMode = (data.mode === undefined || data.mode === null || data.mode === '') ? 'append' : data.mode;
            if (uffMode !== 'update') {
                return t('userFormFieldsDisabledWarn');
            }
            if (Array.isArray(data.fields)) {
                var sysUserIds = ['user_login', 'user_email', 'user_pass'];
                for (var ufi = 0; ufi < data.fields.length; ufi++) {
                    var uf = data.fields[ufi];
                    if (uf && typeof uf === 'object' && !sysUserIds.includes(String(uf.id || '').toLowerCase())) {
                        return t('userFormFieldsDisabledWarn');
                    }
                }
            }
        }
        if (featureKey === 'userNotifications' && !isNotificationsForUserEnabled(state)) {
            return 'User notifications are disabled by plugin configuration.';
        }
        return null;
    }

    function validateFreePlanPayload(featureKey, data, state) {
        if (isPaidPlan(state)) {
            return null;
        }
        var calType = (state && state.calendar && state.calendar.type) ? state.calendar.type : 'day';
        if (featureKey === 'services') {
            var paidSvcKeys = [
                'options', 'allowMultipleOptions', 'selectOptions', 'hasMultipleServices', 'multipleServices',
                'allowMultipleServices', 'multipleService', 'servicesFunction', 'availableHoursByDay', 'timeToProvide',
                'availabilityRule', 'allowSameStartTimeException', 'bookingLimitScope', 'bookingLimitCount',
                'stopServiceUnderFollowingConditions', 'doNotStopServiceAsException', 'stopServiceForDayOfTimes', 'stopServiceForSpecifiedNumberOfTimes',
                'price2', 'price3', 'price4', 'price5', 'price6',
                'cost_2', 'cost_3', 'cost_4', 'cost_5', 'cost_6'
            ];
            if (hasAnyProp(data, paidSvcKeys) || hasAnyProp(data.settings, paidSvcKeys)) {
                return t('serviceWarning');
            }
            if (Array.isArray(data.services)) {
                for (var s = 0; s < data.services.length; s++) {
                    var svcItem = data.services[s];
                    if (!svcItem || typeof svcItem !== 'object') continue;
                    if (hasAnyProp(svcItem, paidSvcKeys)) return t('serviceWarning');
                    var svcExpOn = toBool(pickProp(svcItem, ['expirationDateEnabled', 'expirationDateStatus']));
                    var svcHasExpRange = (svcItem.expirationDateFrom != null && svcItem.expirationDateFrom !== '' && svcItem.expirationDateFrom !== 0 && svcItem.expirationDateFrom !== '0')
                        || (svcItem.expirationDateTo != null && svcItem.expirationDateTo !== '' && svcItem.expirationDateTo !== 0 && svcItem.expirationDateTo !== '0');
                    if (svcExpOn || svcHasExpRange) return t('serviceExpirationPaidError', 'Service expiration date settings require a paid plan subscription.');
                }
            }
        } else if (featureKey === 'guests') {
            if (calType === 'day' && Array.isArray(data.guests)) {
                for (var gi = 0; gi < data.guests.length; gi++) {
                    var g = data.guests[gi];
                    if (!g || typeof g !== 'object') continue;
                    var pLevel = pickProp(g, ['priceLevel', 'costInServices']);
                    if (pLevel && pLevel !== 'base' && pLevel !== 'cost_1') return t('guestsPaidError');
                    if (toBool(pickProp(g, ['multiplyServicePrice', 'reflectService']))) return t('guestsPaidError');
                    if (toBool(pickProp(g, ['multiplyExtraCharge', 'reflectAdditional']))) return t('guestsPaidError');
                    if (Array.isArray(g.options)) {
                        for (var oi = 0; oi < g.options.length; oi++) {
                            var opt = g.options[oi];
                            if (!opt || typeof opt !== 'object') continue;
                            if (hasPositiveNumber(pickProp(opt, ['extraCharge', 'price', 'cost']))) {
                                return t('guestsPaidError');
                            }
                        }
                    }
                }
            } else if (calType === 'hotel' && isGuestDayOfTheWeekRatesEnabled(state) && Array.isArray(data.guests)) {
                for (var hgi = 0; hgi < data.guests.length; hgi++) {
                    var hg = data.guests[hgi];
                    if (!hg || typeof hg !== 'object' || !Array.isArray(hg.options)) continue;
                    for (var hoi = 0; hoi < hg.options.length; hoi++) {
                        var hopt = hg.options[hoi];
                        if (!hopt || typeof hopt !== 'object') continue;
                        var dr = (hopt.dailyRates && typeof hopt.dailyRates === 'object') ? hopt.dailyRates : (hopt.prices && typeof hopt.prices === 'object' ? hopt.prices : {});
                        if (hasPositiveNumber(dr.dayBeforeHoliday) || hasPositiveNumber(dr.holiday)
                            || hasPositiveNumber(dr.priceOnDayBeforeNationalHoliday) || hasPositiveNumber(dr.priceOnNationalHoliday)
                            || hasPositiveNumber(hopt.priceOnDayBeforeNationalHoliday) || hasPositiveNumber(hopt.priceOnNationalHoliday)) {
                            return t('guestsPaidError');
                        }
                    }
                }
            }
        } else if (featureKey === 'coupons') {
            if (Array.isArray(data.coupons)) {
                for (var ci = 0; ci < data.coupons.length; ci++) {
                    var cp = data.coupons[ci];
                    if (!cp || typeof cp !== 'object') continue;
                    var expOn = toBool(pickProp(cp, ['expirationDateEnabled', 'expirationDateStatus']));
                    var hasExpRange = (cp.expirationDateFrom != null && cp.expirationDateFrom !== '' && cp.expirationDateFrom !== 0 && cp.expirationDateFrom !== '0')
                        || (cp.expirationDateTo != null && cp.expirationDateTo !== '' && cp.expirationDateTo !== 0 && cp.expirationDateTo !== '0');
                    if (expOn || hasExpRange) return t('couponsPaidError');
                }
            }
        } else if (featureKey === 'hotelOptions') {
            return t('hotelOptionsPaidWarn');
        } else if (featureKey === 'taxes') {
            return t('taxesPaidWarn');
        } else if (featureKey === 'notifications') {
            if (Array.isArray(data.notifications)) {
                for (var ni = 0; ni < data.notifications.length; ni++) {
                    var nf = data.notifications[ni];
                    if (!nf || typeof nf !== 'object') continue;
                    if (nf.mailId === 'booking_reminder_notification') return t('notificationsPaidError');
                    if (toBool(nf.enableSMS) || toBool(nf.enableSms)) {
                        return t('notificationsPaidError');
                    }
                }
            }
        } else if (featureKey === 'userSettings') {
            return t('userSettingsPaidWarn');
        }
        return null;
    }


    function normalizeFeaturePayload(featureKey, data) {
        if (featureKey === 'userNotifications' && data && !Array.isArray(data) && typeof data === 'object' && Array.isArray(data.notifications)) {
            var normNotifs = data.notifications.map(function (item) {
                if (!item || Array.isArray(item) || typeof item !== 'object') {
                    return item;
                }
                var normItem = Object.assign({}, item);
                var hasEnable = Object.prototype.hasOwnProperty.call(normItem, 'enable');
                var hasEnableEmail = Object.prototype.hasOwnProperty.call(normItem, 'enableEmail');
                if (!hasEnable && hasEnableEmail) {
                    normItem.enable = normItem.enableEmail;
                }
                if (hasEnableEmail) {
                    delete normItem.enableEmail;
                }
                if (Object.prototype.hasOwnProperty.call(normItem, 'enable')) {
                    if (normItem.enable === 1 || normItem.enable === '1') {
                        normItem.enable = true;
                    } else if (normItem.enable === 0 || normItem.enable === '0') {
                        normItem.enable = false;
                    }
                }
                if (Object.prototype.hasOwnProperty.call(normItem, 'notifyAdministrator')) {
                    if (normItem.notifyAdministrator === 1 || normItem.notifyAdministrator === '1') {
                        normItem.notifyAdministrator = true;
                    } else if (normItem.notifyAdministrator === 0 || normItem.notifyAdministrator === '0') {
                        normItem.notifyAdministrator = false;
                    }
                }
                return normItem;
            });
            return Object.assign({}, data, { notifications: normNotifs });
        }
        if (featureKey === 'userSettings' && data && !Array.isArray(data) && typeof data === 'object') {
            var srcSettings = (data.settings && !Array.isArray(data.settings) && typeof data.settings === 'object') ? data.settings : data;
            var normSettings = {};
            if (Object.prototype.hasOwnProperty.call(data, 'humanConfirmed')) {
                normSettings.humanConfirmed = data.humanConfirmed;
            }
            Object.keys(srcSettings).forEach(function (rawK) {
                if (rawK === 'humanConfirmed' || rawK === 'calendarKey' || rawK === 'settings') {
                    return;
                }
                var canon = catalog.userSettingAliases[rawK] || rawK;
                normSettings[canon] = srcSettings[rawK];
            });
            return normSettings;
        }
        var idKey = features[featureKey] && features[featureKey].itemKey;
        if (!idKey || !data || Array.isArray(data) || typeof data !== 'object') {
            return data;
        }
        if (!Object.prototype.hasOwnProperty.call(data, idKey)) {
            return data;
        }
        var topKeyVal = data[idKey];
        if (topKeyVal == null || topKeyVal === '') {
            return data;
        }
        var items = data[featureKey];
        if (!Array.isArray(items) || items.length !== 1) {
            return data;
        }
        var firstItem = items[0];
        if (!firstItem || Array.isArray(firstItem) || typeof firstItem !== 'object') {
            return data;
        }
        if (firstItem[idKey] != null && firstItem[idKey] !== '') {
            return data;
        }
        var normalizedItem = Object.assign({}, firstItem);
        normalizedItem[idKey] = topKeyVal;
        var normalizedData = Object.assign({}, data);
        normalizedData[featureKey] = [normalizedItem];
        delete normalizedData[idKey];
        return normalizedData;
    }

    function isStrictIntMin(val, minVal) {
        return typeof val === 'number' && Number.isInteger(val) && val >= minVal;
    }

    function parseStrictExpirationYmdClient(rawDate) {
        var str;
        if (typeof rawDate === 'number' && Number.isInteger(rawDate)) {
            str = String(rawDate);
        } else if (typeof rawDate === 'string') {
            str = rawDate.trim();
        } else {
            return null;
        }
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(str) || /^(\d{4})(\d{2})(\d{2})$/.exec(str);
        if (!m) return null;
        var y = parseInt(m[1], 10);
        var mo = parseInt(m[2], 10);
        var d = parseInt(m[3], 10);
        var iso = m[1] + '-' + m[2] + '-' + m[3];
        if (!parseStrictDateParts(iso)) return null;
        return { iso: iso, ymd: (y * 10000) + (mo * 100) + d };
    }

    function resolveStrictBoolField(item, key, defaultVal, curVal, isUpd) {
        if (Object.prototype.hasOwnProperty.call(item, key)) {
            if (typeof item[key] !== 'boolean') {
                throw new Error(key + ' must be a boolean (true or false).');
            }
            return item[key];
        }
        return isUpd ? (typeof curVal === 'boolean' ? curVal : '') : defaultVal;
    }

    function validateUpsertKeyAndOverwrite(data, item, idKey, listKey) {
        if (Object.prototype.hasOwnProperty.call(data, 'overwriteExisting') && typeof data.overwriteExisting !== 'boolean') {
            throw new Error('overwriteExisting must be a boolean (true or false).');
        }
        var hasKey = Object.prototype.hasOwnProperty.call(item, idKey);
        if (!hasKey) {
            return { isUpd: false, cur: null };
        }
        if (!isStrictIntMin(item[idKey], 1)) {
            throw new Error(idKey + ' must be a positive integer.');
        }
        if (data.overwriteExisting !== true) {
            throw new Error('overwriteExisting must be true when ' + idKey + ' is specified.');
        }
        var cur = findStateItem(listKey, idKey, item[idKey]);
        if (!cur) {
            throw new Error(idKey + ' ' + item[idKey] + ' was not found in this calendar.');
        }
        return { isUpd: true, cur: cur };
    }

    function validateAndFormatExpirationCell(item, cur, isUpd, cal) {
        var hasExpEnabled = Object.prototype.hasOwnProperty.call(item, 'expirationDateEnabled');
        var hasExpStatus = Object.prototype.hasOwnProperty.call(item, 'expirationDateStatus');
        var hasExpFlag = hasExpEnabled || hasExpStatus;
        var flagBool = false;
        if (hasExpEnabled) {
            if (typeof item.expirationDateEnabled !== 'boolean') {
                throw new Error('expirationDateEnabled must be a boolean (true or false).');
            }
            flagBool = item.expirationDateEnabled;
        } else if (hasExpStatus) {
            var stRaw = item.expirationDateStatus;
            if (typeof stRaw !== 'boolean' && stRaw !== 0 && stRaw !== 1 && stRaw !== '0' && stRaw !== '1') {
                throw new Error('expirationDateStatus must be a boolean or 0/1.');
            }
            flagBool = toBool(stRaw);
        }
        var hasFromKey = Object.prototype.hasOwnProperty.call(item, 'expirationDateFrom');
        var hasToKey = Object.prototype.hasOwnProperty.call(item, 'expirationDateTo');
        var rawFrom = hasFromKey ? item.expirationDateFrom : null;
        var rawTo = hasToKey ? item.expirationDateTo : null;
        var fromEmpty = (rawFrom === null || rawFrom === undefined || (typeof rawFrom === 'string' && rawFrom.trim() === '') || rawFrom === 0 || rawFrom === '0');
        var toEmpty = (rawTo === null || rawTo === undefined || (typeof rawTo === 'string' && rawTo.trim() === '') || rawTo === 0 || rawTo === '0');
        var hasRange = (!fromEmpty || !toEmpty);

        var effectiveEnabled = false;
        if (hasExpFlag) {
            if (!flagBool) {
                if (hasRange) {
                    throw new Error('Cannot specify expirationDateFrom or expirationDateTo while expirationDateEnabled is false.');
                }
                return '-';
            }
            effectiveEnabled = true;
        } else if (hasRange) {
            if (!(isUpd && cur && cur.expirationDateEnabled === true)) {
                throw new Error('Set expirationDateEnabled to true when specifying expiration dates.');
            }
            effectiveEnabled = true;
        } else {
            if (isUpd && cur && cur.expirationDateEnabled === true) {
                if (cur.expirationDateFrom && cur.expirationDateTo) {
                    return String(cur.expirationDateFrom) + ' ~ ' + String(cur.expirationDateTo);
                }
                return 'Enabled';
            }
            return '-';
        }
        if (!effectiveEnabled) {
            return '-';
        }
        var parsedTo = null;
        if (!toEmpty) {
            parsedTo = parseStrictExpirationYmdClient(rawTo);
            if (!parsedTo) {
                throw new Error('expirationDateTo must be a valid YYYY-MM-DD or YYYYMMDD date.');
            }
        } else if (!hasToKey && isUpd && cur && cur.expirationDateTo) {
            parsedTo = parseStrictExpirationYmdClient(cur.expirationDateTo);
        }
        if (!parsedTo) {
            throw new Error('expirationDateTo is required when expirationDateEnabled is true.');
        }
        var parsedFrom = null;
        if (!fromEmpty) {
            parsedFrom = parseStrictExpirationYmdClient(rawFrom);
            if (!parsedFrom) {
                throw new Error('expirationDateFrom must be a valid YYYY-MM-DD or YYYYMMDD date.');
            }
        } else if (!hasFromKey && !hasExpFlag && isUpd && cur && cur.expirationDateFrom) {
            parsedFrom = parseStrictExpirationYmdClient(cur.expirationDateFrom);
        } else {
            parsedFrom = parseStrictExpirationYmdClient(getCalendarTodayInfo(cal).today);
        }
        if (!parsedFrom || parsedFrom.ymd > parsedTo.ymd) {
            throw new Error('expirationDateFrom and expirationDateTo must be valid dates with from <= to.');
        }
        return parsedFrom.iso + ' ~ ' + parsedTo.iso;
    }

    function mergeAndValidateAvailableHoursClient(rawHours, curHours) {
        var dayOrder = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'holiday'];
        var dayKeyMap = {
            '0': 'sun', sun: 'sun', sunday: 'sun',
            '1': 'mon', mon: 'mon', monday: 'mon',
            '2': 'tue', tue: 'tue', tuesday: 'tue',
            '3': 'wed', wed: 'wed', wednesday: 'wed',
            '4': 'thu', thu: 'thu', thursday: 'thu',
            '5': 'fri', fri: 'fri', friday: 'fri',
            '6': 'sat', sat: 'sat', saturday: 'sat',
            '7': 'holiday', holiday: 'holiday', publicholiday: 'holiday', public_holiday: 'holiday'
        };
        if (rawHours === null || rawHours === '' || (typeof rawHours === 'object' && !Array.isArray(rawHours) && Object.keys(rawHours).length === 0)) {
            return { cleared: true, merged: {}, text: 'All hours' };
        }
        if (!rawHours || typeof rawHours !== 'object' || Array.isArray(rawHours)) {
            throw new Error('availableHoursByDay must be an object mapping weekdays (sun..sat, holiday) to hour arrays (0..23).');
        }
        var merged = {};
        dayOrder.forEach(function (dk) {
            if (curHours && typeof curHours === 'object' && Array.isArray(curHours[dk]) && curHours[dk].length > 0) {
                merged[dk] = curHours[dk].slice();
            } else {
                merged[dk] = [];
            }
        });
        Object.keys(rawHours).forEach(function (rawDayKey) {
            var canonDay = dayKeyMap[String(rawDayKey).trim().toLowerCase()];
            if (!canonDay) {
                throw new Error('Invalid weekday key in availableHoursByDay: "' + rawDayKey + '".');
            }
            var dayVal = rawHours[rawDayKey];
            if (!dayVal || typeof dayVal !== 'object') {
                throw new Error('availableHoursByDay.' + rawDayKey + ' must be an array of hours (0..23).');
            }
            var hrs = [];
            if (Array.isArray(dayVal)) {
                for (var hi = 0; hi < dayVal.length; hi++) {
                    var entry = dayVal[hi];
                    var hr = -1;
                    if (typeof entry === 'number' && Number.isInteger(entry)) {
                        hr = entry;
                    } else if (typeof entry === 'string' && /^\d{1,2}$/.test(entry.trim())) {
                        hr = parseInt(entry.trim(), 10);
                    } else if (typeof entry === 'string' && /^(\d{1,2}):(\d{2})$/.test(entry.trim())) {
                        var hm = /^(\d{1,2}):(\d{2})$/.exec(entry.trim());
                        if (parseInt(hm[2], 10) !== 0) {
                            throw new Error('availableHoursByDay times must be whole hours (HH:00).');
                        }
                        hr = parseInt(hm[1], 10);
                    } else {
                        throw new Error('availableHoursByDay hour values must be integers 0..23.');
                    }
                    if (hr < 0 || hr > 23) {
                        throw new Error('availableHoursByDay hour values must be between 0 and 23.');
                    }
                    if (!hrs.includes(hr)) hrs.push(hr);
                }
            } else {
                Object.keys(dayVal).forEach(function (sk) {
                    var skStr = String(sk).trim();
                    var hNum = -1;
                    if (/^\d+$/.test(skStr)) {
                        var skInt = parseInt(skStr, 10);
                        if (skInt >= 60 && skInt <= 1380 && (skInt % 60) === 0) hNum = skInt / 60;
                        else if (skInt >= 0 && skInt <= 23) hNum = skInt;
                    } else if (/^(\d{1,2}):(\d{2})$/.test(skStr)) {
                        var sm = /^(\d{1,2}):(\d{2})$/.exec(skStr);
                        if (parseInt(sm[2], 10) === 0) hNum = parseInt(sm[1], 10);
                    }
                    if (hNum < 0 || hNum > 23) {
                        throw new Error('Invalid hour key in availableHoursByDay: "' + sk + '".');
                    }
                    if (toBool(dayVal[sk]) && !hrs.includes(hNum)) hrs.push(hNum);
                });
            }
            hrs.sort(function (a, b) { return a - b; });
            merged[canonDay] = hrs;
        });
        var parts = [];
        dayOrder.forEach(function (dk) {
            if (merged[dk].length > 0) {
                parts.push(dk + ':' + merged[dk].join(','));
            }
        });
        return { cleared: false, merged: merged, text: parts.length > 0 ? parts.join(' | ') : '-' };
    }

    function formatAvailableHoursSummary(hoursObj) {
        if (!hoursObj || typeof hoursObj !== 'object') return '-';
        var dayOrder = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'holiday'];
        var parts = [];
        dayOrder.forEach(function (dk) {
            if (Array.isArray(hoursObj[dk]) && hoursObj[dk].length > 0) {
                parts.push(dk + ':' + hoursObj[dk].join(','));
            }
        });
        return parts.length > 0 ? parts.join(' | ') : '-';
    }

    function truncatePreviewText(str, maxLen) {
        var clean = String(str == null ? '' : str).replace(/\s+/g, ' ').trim();
        if (clean.length <= maxLen) return clean;
        return clean.slice(0, maxLen) + '...';
    }

    function previewFeature(data) {
        data = normalizeFeaturePayload(feature, data);
        var flagErr = validateFeatureFlagsPayload(feature, data, uiState.calendarState);
        if (flagErr) {
            throw new Error(flagErr);
        }
        var freeErr = validateFreePlanPayload(feature, data, uiState.calendarState);
        if (freeErr) {
            throw new Error(freeErr);
        }
        var calObj = uiState.calendarState ? uiState.calendarState.calendar : null;
        var calType = (calObj && calObj.type) ? calObj.type : 'day';
        var paid = isPaidPlan(uiState.calendarState);
        var rows, headers, summary;
        var warnings = [];

        if (feature === 'holidays') {
            var hasAction = Object.prototype.hasOwnProperty.call(data, 'action') && data.action !== undefined;
            var holAction = hasAction ? data.action : 'add';
            if (holAction !== 'add' && holAction !== 'remove') {
                throw new Error(t('invalidHolidayAction', 'Invalid action: must be "add" or "remove" (omit action to default to "add").'));
            }
            var allowedHolidayKeys = ['action', 'dates', 'startDate', 'endDate', 'weekdays', 'calendarKey', 'humanConfirmed'];
            var unknownHolidayKeys = Object.keys(data).filter(function (k) { return !allowedHolidayKeys.includes(k); });
            if (unknownHolidayKeys.length > 0) {
                warnings.push('Ignored unsupported key(s): ' + unknownHolidayKeys.join(', ') + '. Regular holidays accept a single action ("add" or "remove") per request; split additions and removals into two separate operations.');
            }
            var hasDatesProp = Object.prototype.hasOwnProperty.call(data, 'dates');
            var hasRangeProps = hasAnyProp(data, ['startDate', 'endDate', 'weekdays']);
            var dates;
            if (hasDatesProp) {
                if (hasRangeProps) {
                    warnings.push('Both dates[] and range fields (startDate/endDate/weekdays) were provided; dates[] takes precedence and range fields are ignored.');
                }
                if (!Array.isArray(data.dates) || data.dates.length === 0 || !data.dates.every(parseStrictDateParts)) {
                    throw new Error('dates must be a non-empty array of valid YYYY-MM-DD dates.');
                }
                dates = data.dates;
            } else {
                if (!parseStrictDateParts(data.startDate) || !parseStrictDateParts(data.endDate)) {
                    throw new Error('Specify dates[] or valid startDate and endDate (YYYY-MM-DD) with weekdays.');
                }
                if (!Array.isArray(data.weekdays) || data.weekdays.length === 0) {
                    throw new Error('weekdays must be a non-empty array of integers from 0 (Sunday) to 6 (Saturday).');
                }
                for (var wi = 0; wi < data.weekdays.length; wi++) {
                    var wd = data.weekdays[wi];
                    if (typeof wd !== 'number' || !Number.isInteger(wd) || wd < 0 || wd > 6) {
                        throw new Error('weekdays must contain only integers from 0 (Sunday) to 6 (Saturday); found invalid value: ' + JSON.stringify(wd) + '.');
                    }
                }
                var startMs = Date.parse(data.startDate);
                var endMs = Date.parse(data.endDate);
                if (startMs > endMs || (endMs - startMs) > 365 * 86400000) {
                    throw new Error('Date range must have startDate <= endDate and span at most 366 days.');
                }
                dates = [];
                for (var ms = startMs; ms <= endMs; ms += 86400000) {
                    var dt = new Date(ms);
                    if (data.weekdays.includes(dt.getUTCDay())) dates.push(dt.toISOString().slice(0, 10));
                }
            }
            if (!Array.isArray(dates) || dates.length === 0) {
                throw new Error('No matching holiday dates were produced for the specified range and weekdays.');
            }
            headers = ['colDate', 'colStatus'];
            summary = holAction === 'remove' ? t('removeHoliday', 'Remove') : t('addHoliday', 'Add');
            rows = Array.from(new Set(dates), function (date) { return [date, holAction === 'remove' ? t('removeHoliday') : t('addHoliday')]; });
        } else if (feature === 'formFields') {
            var mode = (data.mode === undefined || data.mode === null || data.mode === '') ? 'append' : data.mode;
            if (mode !== 'append' && mode !== 'replace_custom') {
                throw new Error(t('invalidFormMode', 'Invalid mode: must be "append" or "replace_custom".'));
            }
            data = Object.assign({}, data, { mode: mode });
            if (!Array.isArray(data.fields) || data.fields.length === 0) {
                throw new Error('fields must be a non-empty array.');
            }
            var systemFormIds = ['first_name', 'last_name', 'email', 'phone', 'zip', 'address', 'terms', 'firstname', 'lastname'];
            var existingFields = (uiState.calendarState && Array.isArray(uiState.calendarState.formFields)) ? uiState.calendarState.formFields : [];
            var existingById = {};
            var protectedIds = new Set(systemFormIds);
            var nonProtectedExisting = [];
            existingFields.forEach(function (ef) {
                if (!ef || typeof ef !== 'object') return;
                var efIdLower = String(ef.id || '').toLowerCase();
                var isProt = efIdLower === '' || systemFormIds.includes(efIdLower) || !!ef.isName || !!ef.isEmail || !!ef.isTerms || !!ef.isLocation || !!ef.isSms;
                if (efIdLower) existingById[efIdLower] = ef;
                if (isProt && efIdLower) {
                    protectedIds.add(efIdLower);
                } else if (efIdLower) {
                    nonProtectedExisting.push(ef);
                }
            });
            var seenFieldIds = new Set();
            var incomingIdSet = new Set();
            var attrResetNotes = [];
            var validFieldTypes = ['TEXT', 'SELECT', 'CHECK', 'RADIO', 'TEXTAREA'];
            var validTargets = { all: 'all', customersAndUsers: 'all', customers: 'customers', visitors: 'customers', users: 'users' };
            headers = ['fieldId', 'itemName', 'itemType', 'required', 'active', 'colTarget', 'colSaveUserInput', 'choices'];
            summary = mode === 'replace_custom' ? t('replaceWarning') : t('appendFields');
            rows = data.fields.map(function (f) {
                if (!f || typeof f !== 'object') {
                    throw new Error(t('invalidPreview'));
                }
                if (typeof f.id !== 'string' || !/^[A-Za-z][A-Za-z0-9_-]*$/.test(f.id)) {
                    throw new Error('Invalid field id: must start with a letter and contain only letters, digits, underscore, or hyphen.');
                }
                var idLower = f.id.toLowerCase();
                if (idLower === 'constructor' || idLower === 'prototype') {
                    throw new Error('Field id "' + f.id + '" is reserved.');
                }
                if (seenFieldIds.has(idLower)) {
                    throw new Error('Duplicate field id "' + f.id + '" (case-insensitive) in the same request.');
                }
                seenFieldIds.add(idLower);
                incomingIdSet.add(idLower);
                if (protectedIds.has(idLower)) {
                    throw new Error('Field id "' + f.id + '" is a protected/system field and cannot be overwritten.');
                }
                if (mode === 'append' && existingById[idLower]) {
                    throw new Error('Field id "' + f.id + '" already exists. mode="append" only adds new fields. To modify an existing field or its options, edit it in the Form tab or use mode="replace_custom" (including all custom fields to keep).');
                }
                if (typeof f.name !== 'string' || f.name.trim() === '') {
                    throw new Error('Field "' + f.id + '" requires a non-empty name.');
                }
                if (!validFieldTypes.includes(f.type)) {
                    throw new Error('Field "' + f.id + '" has invalid type "' + String(f.type) + '". Use TEXT, SELECT, CHECK, RADIO, or TEXTAREA.');
                }
                var needsOptions = (f.type === 'SELECT' || f.type === 'CHECK' || f.type === 'RADIO');
                var opts = f.options;
                if (needsOptions) {
                    if (!Array.isArray(opts) || opts.length === 0) {
                        throw new Error('Field "' + f.id + '" (' + f.type + ') requires a non-empty options array.');
                    }
                } else if (opts !== undefined && !Array.isArray(opts)) {
                    throw new Error('Field "' + f.id + '" options must be an array of strings.');
                }
                var cleanOpts = [];
                if (Array.isArray(opts)) {
                    for (var oi = 0; oi < opts.length; oi++) {
                        if (typeof opts[oi] !== 'string' || opts[oi].trim() === '') {
                            throw new Error('Field "' + f.id + '" options must contain only non-empty strings.');
                        }
                        cleanOpts.push(opts[oi].trim());
                    }
                }
                var reqRaw = Object.prototype.hasOwnProperty.call(f, 'required') ? f.required : false;
                var reqDisplay;
                if (reqRaw === true || reqRaw === 'true') reqDisplay = true;
                else if (reqRaw === 'frontend_only' || reqRaw === 'true_frontEnd') reqDisplay = 'frontend_only';
                else if (reqRaw === false || reqRaw === 'false') reqDisplay = false;
                else throw new Error('Field "' + f.id + '" has invalid required value.');

                var actRaw = Object.prototype.hasOwnProperty.call(f, 'active') ? f.active : true;
                var actDisplay;
                if (actRaw === true || actRaw === 'true') actDisplay = true;
                else if (actRaw === false || actRaw === 'false') actDisplay = false;
                else throw new Error('Field "' + f.id + '" active must be a boolean.');

                var hasTarget = hasAnyProp(f, ['target', 'targetCustomers']);
                var rawTarget = hasTarget ? pickProp(f, ['target', 'targetCustomers']) : 'all';
                if (!validTargets[rawTarget]) {
                    throw new Error('Field "' + f.id + '" has invalid target: must be "all", "customers", or "users".');
                }
                var targetDisplay = validTargets[rawTarget];

                var hasSave = hasAnyProp(f, ['saveUserInput', 'isAutocomplete']);
                var rawSave = hasSave ? pickProp(f, ['saveUserInput', 'isAutocomplete']) : true;
                var saveDisplay;
                if (rawSave === true || rawSave === 'true') saveDisplay = true;
                else if (rawSave === false || rawSave === 'false') saveDisplay = false;
                else throw new Error('Field "' + f.id + '" saveUserInput must be a boolean.');

                var boolFlags = [['isName'], ['isEmail'], ['isTerms'], ['isSms', 'isSMS'], ['isLocation', 'isAddress']];
                boolFlags.forEach(function (keys) {
                    if (hasAnyProp(f, keys)) {
                        var fv = pickProp(f, keys);
                        if (fv !== true && fv !== false && fv !== 'true' && fv !== 'false') {
                            throw new Error('Field "' + f.id + '" ' + keys[0] + ' must be a boolean.');
                        }
                    }
                });

                if (mode === 'replace_custom' && existingById[idLower]) {
                    var prevF = existingById[idLower];
                    var diffs = [];
                    if (Boolean(prevF.saveUserInput !== false) !== saveDisplay) {
                        diffs.push('saveUserInput: ' + (prevF.saveUserInput !== false) + ' -> ' + saveDisplay);
                    }
                    if ((prevF.target || 'all') !== targetDisplay) {
                        diffs.push('target: ' + (prevF.target || 'all') + ' -> ' + targetDisplay);
                    }
                    if (prevF.placeholder && !Object.prototype.hasOwnProperty.call(f, 'placeholder')) {
                        diffs.push('placeholder will reset to empty');
                    }
                    if (prevF.description && !Object.prototype.hasOwnProperty.call(f, 'description')) {
                        diffs.push('description will reset to empty');
                    }
                    if (prevF.url && !hasAnyProp(f, ['url', 'uri'])) {
                        diffs.push('url will reset to empty');
                    }
                    if (diffs.length > 0) {
                        attrResetNotes.push(f.id + ' (' + diffs.join(', ') + ')');
                    }
                }
                return [f.id, f.name, f.type, reqDisplay, actDisplay, targetDisplay, saveDisplay, cleanOpts.join(', ')];
            });
            if (mode === 'replace_custom') {
                var removedFields = nonProtectedExisting.filter(function (ef) {
                    return !incomingIdSet.has(String(ef.id || '').toLowerCase());
                });
                if (removedFields.length > 0) {
                    warnings.push('Removed custom fields (' + removedFields.length + '): ' + removedFields.map(function (ef) {
                        return (ef.name || ef.id) + ' (' + ef.id + ')';
                    }).join(', '));
                }
                if (attrResetNotes.length > 0) {
                    warnings.push('Rebuilt field attribute changes: ' + attrResetNotes.join('; '));
                }
            }
        } else if (feature === 'services') {
            if (calType !== 'day') {
                throw new Error(t('servicesDayOnlyError', 'Services are only supported on Day calendars.'));
            }
            if (!Array.isArray(data.services) || data.services.length === 0) {
                throw new Error('services must be a non-empty array.');
            }
            var svcCreateCount = 0;
            var svcUpdateCount = 0;
            var validSvcTargets = ['all', 'customers', 'users', 'visitors_users', 'visitors'];
            headers = paid
                ? ['serviceKey', 'itemName', 'minutes', 'colCost', 'active', 'colExpiration', 'colAvailableHours', 'description', 'choices']
                : ['serviceKey', 'itemName', 'minutes', 'colCost', 'active', 'description'];
            rows = data.services.map(function (s) {
                if (!s || typeof s !== 'object') throw new Error(t('invalidPreview'));
                var keyInfo = validateUpsertKeyAndOverwrite(data, s, 'serviceKey', 'services');
                var isUpd = keyInfo.isUpd;
                var cur = keyInfo.cur;
                if (isUpd) svcUpdateCount++;
                else svcCreateCount++;

                if (!isUpd || Object.prototype.hasOwnProperty.call(s, 'name')) {
                    if (typeof s.name !== 'string' || s.name.trim() === '') {
                        throw new Error('Service name must be a non-empty string.');
                    }
                }
                var hasMins = hasAnyProp(s, ['durationMinutes', 'time']);
                var mins = hasMins ? pickProp(s, ['durationMinutes', 'time']) : undefined;
                if (!isUpd || hasMins) {
                    if (!isStrictIntMin(mins, 1)) {
                        throw new Error('durationMinutes must be an integer >= 1.');
                    }
                }
                var hasBaseCost = hasAnyProp(s, ['basePrice', 'cost', 'cost_1']);
                var baseCost = hasBaseCost ? pickProp(s, ['basePrice', 'cost', 'cost_1']) : undefined;
                if (hasBaseCost && !isStrictIntMin(baseCost, 0)) {
                    throw new Error('basePrice must be a non-negative integer.');
                }
                for (var ci = 2; ci <= 6; ci++) {
                    var ck = 'price' + ci;
                    if (hasAnyProp(s, [ck, 'cost_' + ci])) {
                        var tv = pickProp(s, [ck, 'cost_' + ci]);
                        if (!isStrictIntMin(tv, 0)) {
                            throw new Error(ck + ' must be a non-negative integer.');
                        }
                    }
                }
                if (Object.prototype.hasOwnProperty.call(s, 'target') && !validSvcTargets.includes(s.target)) {
                    throw new Error('Service target must be "all", "customers", or "users".');
                }
                var activeCell = resolveStrictBoolField(s, 'active', true, cur ? cur.active : undefined, isUpd);
                var expCell = paid ? validateAndFormatExpirationCell(s, cur, isUpd, calObj) : '-';

                var hoursCell = '-';
                if (paid) {
                    var hasHours = hasAnyProp(s, ['availableHoursByDay', 'timeToProvide']);
                    if (hasHours) {
                        var rawHrs = pickProp(s, ['availableHoursByDay', 'timeToProvide']);
                        var mergedHrs = mergeAndValidateAvailableHoursClient(rawHrs, isUpd && cur ? cur.availableHoursByDay : null);
                        hoursCell = mergedHrs.text;
                    } else if (isUpd && cur && cur.availableHoursByDay) {
                        hoursCell = formatAvailableHoursSummary(cur.availableHoursByDay);
                    }
                }

                var optDisplay = '';
                if (Object.prototype.hasOwnProperty.call(s, 'options')) {
                    if (!Array.isArray(s.options)) {
                        throw new Error('Service options must be an array.');
                    }
                    var prevOpts = (isUpd && cur && Array.isArray(cur.options)) ? cur.options : [];
                    var matchedKeysOrNames = new Set();
                    optDisplay = s.options.map(function (opt) {
                        if (!opt || typeof opt !== 'object') {
                            throw new Error('Each service option must be an object.');
                        }
                        if (Object.prototype.hasOwnProperty.call(opt, 'key') && !isStrictIntMin(opt.key, 1)) {
                            throw new Error('Service option key must be a positive integer.');
                        }
                        if (Object.prototype.hasOwnProperty.call(opt, 'active') && typeof opt.active !== 'boolean') {
                            throw new Error('Service option active must be a boolean.');
                        }
                        if (Object.prototype.hasOwnProperty.call(opt, 'description') && typeof opt.description !== 'string') {
                            throw new Error('Service option description must be a string.');
                        }
                        var matchedPrev = null;
                        if (opt.key != null) {
                            matchedPrev = prevOpts.find(function (po) { return Number(po.key) === Number(opt.key); }) || null;
                        } else if (typeof opt.name === 'string' && opt.name.trim() !== '') {
                            matchedPrev = prevOpts.find(function (po) { return po.name === opt.name.trim() && !matchedKeysOrNames.has(po); }) || null;
                        }
                        if (matchedPrev) matchedKeysOrNames.add(matchedPrev);
                        var optName = Object.prototype.hasOwnProperty.call(opt, 'name') ? opt.name : (matchedPrev ? matchedPrev.name : '');
                        if (typeof optName !== 'string' || optName.trim() === '') {
                            throw new Error('Each service option requires a non-empty name.');
                        }
                        var hasAddMin = hasAnyProp(opt, ['additionalMinutes', 'durationMinutes', 'time']);
                        var addMin = hasAddMin ? pickProp(opt, ['additionalMinutes', 'durationMinutes', 'time']) : (matchedPrev ? matchedPrev.additionalMinutes : 0);
                        if (hasAddMin && !isStrictIntMin(addMin, 0)) {
                            throw new Error('Service option additionalMinutes must be a non-negative integer.');
                        }
                        var hasOptPrice = hasAnyProp(opt, ['basePrice', 'cost', 'cost_1']);
                        var optPrice = hasOptPrice ? pickProp(opt, ['basePrice', 'cost', 'cost_1']) : (matchedPrev ? matchedPrev.basePrice : 0);
                        if (hasOptPrice && !isStrictIntMin(optPrice, 0)) {
                            throw new Error('Service option basePrice must be a non-negative integer.');
                        }
                        for (var oci = 2; oci <= 6; oci++) {
                            var ock = 'price' + oci;
                            if (hasAnyProp(opt, [ock, 'cost_' + oci])) {
                                var otv = pickProp(opt, [ock, 'cost_' + oci]);
                                if (!isStrictIntMin(otv, 0)) {
                                    throw new Error('Service option ' + ock + ' must be a non-negative integer.');
                                }
                            }
                        }
                        var optAct = Object.prototype.hasOwnProperty.call(opt, 'active')
                            ? opt.active
                            : (matchedPrev && typeof matchedPrev.active === 'boolean' ? matchedPrev.active : true);
                        return optName.trim() + ' (+' + addMin + 'm, ' + optPrice + (optAct === false ? ', inactive' : '') + ')';
                    }).join(', ');
                    if (isUpd && prevOpts.length > 0) {
                        var removedOpts = prevOpts.filter(function (po) { return !matchedKeysOrNames.has(po); });
                        if (removedOpts.length > 0) {
                            warnings.push('Service #' + s.serviceKey + ' options replaced; removed: ' + removedOpts.map(function (po) { return po.name; }).join(', '));
                        }
                    }
                }

                var costParts = [];
                var effBaseCost = hasBaseCost ? baseCost : (isUpd && cur ? cur.basePrice : 0);
                if (effBaseCost != null) {
                    costParts.push(String(effBaseCost));
                }
                for (var pci = 2; pci <= 6; pci++) {
                    var pck = 'price' + pci;
                    var tierVal = pickProp(s, [pck, 'cost_' + pci]);
                    if (tierVal != null && tierVal !== '') {
                        costParts.push(pck + ': ' + tierVal);
                    }
                }
                var effMins = hasMins ? mins : (isUpd && cur ? cur.durationMinutes : '');
                if (paid) {
                    return [
                        isUpd ? s.serviceKey : t('newLabel'),
                        s.name != null ? s.name : (cur ? cur.name : ''),
                        effMins,
                        costParts.join(', '),
                        activeCell,
                        expCell,
                        hoursCell,
                        s.description != null ? s.description : '',
                        optDisplay
                    ];
                }
                return [
                    isUpd ? s.serviceKey : t('newLabel'),
                    s.name != null ? s.name : (cur ? cur.name : ''),
                    effMins,
                    costParts.join(', '),
                    activeCell,
                    s.description != null ? s.description : ''
                ];
            });
            summary = [
                svcCreateCount > 0 ? (t('newLabel') + ': ' + svcCreateCount) : '',
                svcUpdateCount > 0 ? (t('updateLabel') + ': ' + svcUpdateCount) : ''
            ].filter(Boolean).join(' / ');
            if (data.overwriteExisting === true && svcCreateCount > 0) {
                warnings.push('overwriteExisting is true, but ' + svcCreateCount + ' item(s) omit serviceKey and will be created as NEW services.');
            }
        } else if (feature === 'guests') {
            var isHotelGuest = (calType === 'hotel');
            var guestDowEnabled = isGuestDayOfTheWeekRatesEnabled(uiState.calendarState);
            if (!Array.isArray(data.guests) || data.guests.length === 0) {
                throw new Error('guests must be a non-empty array.');
            }
            var gCreateCount = 0;
            var gUpdateCount = 0;
            var guestWdKeys = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
            var guestWdLegacyMap = {
                mon: 'priceOnMonday', tue: 'priceOnTuesday', wed: 'priceOnWednesday',
                thu: 'priceOnThursday', fri: 'priceOnFriday', sat: 'priceOnSaturday', sun: 'priceOnSunday'
            };
            var guestHolLegacyMap = {
                dayBeforeHoliday: 'priceOnDayBeforeNationalHoliday',
                holiday: 'priceOnNationalHoliday'
            };
            var validPriceLevels = { base: 'base', cost_1: 'base', price2: 'price2', cost_2: 'price2', price3: 'price3', cost_3: 'price3', price4: 'price4', cost_4: 'price4', price5: 'price5', cost_5: 'price5', price6: 'price6', cost_6: 'price6' };
            headers = isHotelGuest
                ? ['colKey', 'itemName', 'colTarget', 'required', 'active', 'choices']
                : ['colKey', 'itemName', 'required', 'active', 'colCountCapacity', 'colPriceLevel', 'colMultiplyPrices', 'choices'];
            rows = data.guests.map(function (g) {
                if (!g || typeof g !== 'object') throw new Error(t('invalidPreview'));
                var keyInfo = validateUpsertKeyAndOverwrite(data, g, 'guestKey', 'guests');
                var isUpd = keyInfo.isUpd;
                var cur = keyInfo.cur;
                if (isUpd) gUpdateCount++;
                else gCreateCount++;

                if (!isUpd || Object.prototype.hasOwnProperty.call(g, 'name')) {
                    if (typeof g.name !== 'string' || g.name.trim() === '') {
                        throw new Error('Guest name must be a non-empty string.');
                    }
                }
                var reqCell = resolveStrictBoolField(g, 'required', false, cur ? cur.required : undefined, isUpd);
                var actCell = resolveStrictBoolField(g, 'active', true, cur ? cur.active : undefined, isUpd);

                if (!isUpd && (!Array.isArray(g.options) || g.options.length === 0)) {
                    throw new Error('New guests require a non-empty options array.');
                }
                if (isUpd && Object.prototype.hasOwnProperty.call(g, 'options') && (!Array.isArray(g.options) || g.options.length === 0)) {
                    throw new Error('Guest options must be a non-empty array when specified.');
                }
                var optLabels = '';
                if (Array.isArray(g.options)) {
                    var seenCounts = new Set();
                    optLabels = g.options.map(function (o) {
                        if (!o || typeof o !== 'object') {
                            throw new Error('Each guest option must be an object.');
                        }
                        var hasCnt = hasAnyProp(o, ['count', 'number']);
                        var cnt = hasCnt ? pickProp(o, ['count', 'number']) : undefined;
                        if (!hasCnt || !isStrictIntMin(cnt, 0)) {
                            throw new Error('Each guest option requires a non-negative integer count.');
                        }
                        if (seenCounts.has(cnt)) {
                            throw new Error('Duplicate guest option count (' + cnt + ') within the same guest.');
                        }
                        seenCounts.add(cnt);
                        var lbl = pickProp(o, ['label', 'name']);
                        if (typeof lbl !== 'string' || lbl.trim() === '') {
                            throw new Error('Each guest option requires a non-empty label.');
                        }
                        var hasP = hasAnyProp(o, ['extraCharge', 'price', 'cost']);
                        var parsedP = hasP ? parseStrictNonNegIntClient(pickProp(o, ['extraCharge', 'price', 'cost']), 'extraCharge') : 0;

                        if (isHotelGuest && guestDowEnabled) {
                            var ratesSrc = {};
                            if (Object.prototype.hasOwnProperty.call(o, 'dailyRates')) {
                                if (!o.dailyRates || typeof o.dailyRates !== 'object' || Array.isArray(o.dailyRates)) {
                                    throw new Error('dailyRates must be an object.');
                                }
                                ratesSrc = o.dailyRates;
                            } else if (Object.prototype.hasOwnProperty.call(o, 'prices')) {
                                if (!o.prices || typeof o.prices !== 'object' || Array.isArray(o.prices)) {
                                    throw new Error('prices must be an object.');
                                }
                                ratesSrc = o.prices;
                            }
                            var rateParts = [];
                            guestWdKeys.forEach(function (wk) {
                                var leg = guestWdLegacyMap[wk];
                                var rv;
                                if (Object.prototype.hasOwnProperty.call(ratesSrc, wk)) rv = ratesSrc[wk];
                                else if (Object.prototype.hasOwnProperty.call(ratesSrc, leg)) rv = ratesSrc[leg];
                                else if (Object.prototype.hasOwnProperty.call(o, leg)) rv = o[leg];
                                if (rv !== undefined) {
                                    var parsedWk = parseStrictNonNegIntClient(rv, 'dailyRates.' + wk);
                                    rateParts.push(wk + ':' + parsedWk);
                                }
                            });
                            Object.keys(guestHolLegacyMap).forEach(function (hk) {
                                var leg = guestHolLegacyMap[hk];
                                var hv;
                                if (Object.prototype.hasOwnProperty.call(ratesSrc, hk)) hv = ratesSrc[hk];
                                else if (Object.prototype.hasOwnProperty.call(ratesSrc, leg)) hv = ratesSrc[leg];
                                else if (Object.prototype.hasOwnProperty.call(o, leg)) hv = o[leg];
                                if (hv !== undefined) {
                                    var parsedHk = parseStrictNonNegIntClient(hv, 'dailyRates.' + hk);
                                    rateParts.push(hk + ':' + parsedHk);
                                }
                            });
                            if (rateParts.length > 0) {
                                return cnt + ':' + lbl.trim() + ' (' + rateParts.join(', ') + ')';
                            }
                        }
                        return cnt + ':' + lbl.trim() + ' (' + parsedP + ')';
                    }).join(', ');
                    if (isUpd && cur && Array.isArray(cur.options) && cur.options.length > 0) {
                        var removedGuestOpts = cur.options.filter(function (co) {
                            return !seenCounts.has(Number(co.count));
                        });
                        if (removedGuestOpts.length > 0) {
                            warnings.push('Guest #' + g.guestKey + ' options will be fully replaced; removed: ' + removedGuestOpts.map(function (co) {
                                return co.count + ':' + co.label;
                            }).join(', '));
                        }
                    }
                }

                if (isHotelGuest) {
                    var hasGType = hasAnyProp(g, ['guestType', 'target']);
                    var gType = hasGType ? pickProp(g, ['guestType', 'target']) : undefined;
                    if (hasGType) {
                        if (Object.prototype.hasOwnProperty.call(g, 'guestType')) {
                            if (g.guestType !== 'adult' && g.guestType !== 'child') {
                                throw new Error('guestType must be "adult" or "child".');
                            }
                            gType = g.guestType;
                        } else {
                            if (gType !== 'adult' && gType !== 'child' && gType !== 'children') {
                                throw new Error('target must be "adult", "child", or "children".');
                            }
                            if (gType === 'children') gType = 'child';
                        }
                    }
                    return [
                        isUpd ? g.guestKey : t('newLabel'),
                        g.name != null ? g.name : (cur ? cur.name : ''),
                        hasGType ? gType : (isUpd ? (cur ? cur.guestType : '') : 'adult'),
                        reqCell,
                        actCell,
                        optLabels
                    ];
                }

                var hasCap = hasAnyProp(g, ['countTowardCapacity', 'guestsInCapacity']);
                var capCell;
                if (hasCap) {
                    var rawCap = pickProp(g, ['countTowardCapacity', 'guestsInCapacity']);
                    if (typeof rawCap === 'boolean') capCell = rawCap;
                    else if (rawCap === 'included') capCell = true;
                    else if (rawCap === 'excluded') capCell = false;
                    else throw new Error('countTowardCapacity must be a boolean.');
                } else {
                    capCell = isUpd && cur && typeof cur.countTowardCapacity === 'boolean' ? cur.countTowardCapacity : true;
                }

                var hasPl = hasAnyProp(g, ['priceLevel', 'costInServices']);
                var plCell;
                if (hasPl) {
                    var rawPl = pickProp(g, ['priceLevel', 'costInServices']);
                    if (!validPriceLevels[rawPl]) {
                        throw new Error('priceLevel must be "base" or "price2".."price6".');
                    }
                    plCell = validPriceLevels[rawPl];
                } else {
                    plCell = isUpd && cur && cur.priceLevel ? cur.priceLevel : 'base';
                }

                var hasMultS = hasAnyProp(g, ['multiplyServicePrice', 'reflectService']);
                var multS;
                if (hasMultS) {
                    var rawMs = pickProp(g, ['multiplyServicePrice', 'reflectService']);
                    if (typeof rawMs !== 'boolean' && rawMs !== 0 && rawMs !== 1 && rawMs !== '0' && rawMs !== '1') {
                        throw new Error('multiplyServicePrice must be a boolean.');
                    }
                    multS = toBool(rawMs);
                } else {
                    multS = isUpd && cur && typeof cur.multiplyServicePrice === 'boolean' ? cur.multiplyServicePrice : false;
                }

                var hasMultE = hasAnyProp(g, ['multiplyExtraCharge', 'reflectAdditional']);
                var multE;
                if (hasMultE) {
                    var rawMe = pickProp(g, ['multiplyExtraCharge', 'reflectAdditional']);
                    if (typeof rawMe !== 'boolean' && rawMe !== 0 && rawMe !== 1 && rawMe !== '0' && rawMe !== '1') {
                        throw new Error('multiplyExtraCharge must be a boolean.');
                    }
                    multE = toBool(rawMe);
                } else {
                    multE = isUpd && cur && typeof cur.multiplyExtraCharge === 'boolean' ? cur.multiplyExtraCharge : false;
                }

                var multDisplay = paid ? ('Svc:' + multS + ', Ext:' + multE) : '-';
                return [
                    isUpd ? g.guestKey : t('newLabel'),
                    g.name != null ? g.name : (cur ? cur.name : ''),
                    reqCell,
                    actCell,
                    capCell,
                    paid ? plCell : 'base',
                    multDisplay,
                    optLabels
                ];
            });
            summary = [
                gCreateCount > 0 ? (t('newLabel') + ': ' + gCreateCount) : '',
                gUpdateCount > 0 ? (t('updateLabel') + ': ' + gUpdateCount) : ''
            ].filter(Boolean).join(' / ');
            if (data.overwriteExisting === true && gCreateCount > 0) {
                warnings.push('overwriteExisting is true, but ' + gCreateCount + ' item(s) omit guestKey and will be created as NEW guests.');
            }
        } else if (feature === 'coupons') {
            if (calType !== 'day') {
                throw new Error(t('couponsDayOnlyError', 'Coupons are only supported on Day calendars.'));
            }
            if (!Array.isArray(data.coupons) || data.coupons.length === 0) {
                throw new Error('coupons must be a non-empty array.');
            }
            var cCreateCount = 0;
            var cUpdateCount = 0;
            var existingCouponCodeMap = {};
            ((uiState.calendarState && Array.isArray(uiState.calendarState.coupons)) ? uiState.calendarState.coupons : []).forEach(function (ec) {
                if (ec && ec.code) {
                    existingCouponCodeMap[String(ec.code)] = Number(ec.couponKey);
                }
            });
            var seenBatchCodes = new Set();
            headers = ['colKey', 'colCode', 'itemName', 'colMethod', 'colValue', 'colTarget', 'colLimited', 'colExpiration', 'active'];
            rows = data.coupons.map(function (c) {
                if (!c || typeof c !== 'object') throw new Error(t('invalidPreview'));
                var keyInfo = validateUpsertKeyAndOverwrite(data, c, 'couponKey', 'coupons');
                var isUpd = keyInfo.isUpd;
                var cur = keyInfo.cur;
                if (isUpd) cUpdateCount++;
                else cCreateCount++;

                if (!isUpd || Object.prototype.hasOwnProperty.call(c, 'name')) {
                    if (typeof c.name !== 'string' || c.name.trim() === '') {
                        throw new Error('Coupon name must be a non-empty string.');
                    }
                }
                var actCell = resolveStrictBoolField(c, 'active', true, cur ? cur.active : undefined, isUpd);

                var hasCode = hasAnyProp(c, ['code', 'id']);
                var rawCode = hasCode ? pickProp(c, ['code', 'id']) : undefined;
                var codeCell;
                if (hasCode && rawCode !== null && rawCode !== '') {
                    if (typeof rawCode !== 'string' || !/^[A-Za-z0-9_-]{1,64}$/.test(rawCode.trim())) {
                        throw new Error('Coupon code must match ^[A-Za-z0-9_-]{1,64}$ (letters, numbers, underscore, or hyphen only).');
                    }
                    var trimmedCode = rawCode.trim();
                    if (seenBatchCodes.has(trimmedCode)) {
                        throw new Error('Duplicate coupon code "' + trimmedCode + '" within the same batch.');
                    }
                    var ownerKey = existingCouponCodeMap[trimmedCode];
                    if (ownerKey != null && (!isUpd || ownerKey !== Number(c.couponKey))) {
                        throw new Error('Coupon code "' + trimmedCode + '" already exists in this calendar.');
                    }
                    seenBatchCodes.add(trimmedCode);
                    codeCell = trimmedCode;
                } else {
                    codeCell = isUpd ? (cur ? cur.code : '') : '(auto)';
                }

                var hasDType = hasAnyProp(c, ['discountType', 'method']);
                var dType = hasDType ? pickProp(c, ['discountType', 'method']) : undefined;
                if (hasDType) {
                    if (dType === 'subtraction') dType = 'fixed';
                    else if (dType === 'multiplication') dType = 'percentage';
                    else if (dType !== 'fixed' && dType !== 'percentage') {
                        throw new Error('discountType must be "fixed" or "percentage".');
                    }
                }
                var effDType = hasDType ? dType : (isUpd && cur ? cur.discountType : 'fixed');

                var hasCVal = hasAnyProp(c, ['discountValue', 'value']);
                var cVal = hasCVal ? pickProp(c, ['discountValue', 'value']) : undefined;
                if (!isUpd && (!hasCVal || cVal === null || cVal === '' || typeof cVal === 'boolean' || isNaN(Number(cVal)) || Number(cVal) < 0)) {
                    throw new Error('discountValue must be a non-negative number.');
                }
                if (isUpd && hasCVal && (cVal === null || cVal === '' || typeof cVal === 'boolean' || isNaN(Number(cVal)) || Number(cVal) < 0)) {
                    throw new Error('discountValue must be a non-negative number.');
                }
                var effCVal = hasCVal ? Number(cVal) : (isUpd && cur && cur.discountValue != null ? Number(cur.discountValue) : 0);
                if (effDType === 'percentage' && effCVal > 100) {
                    throw new Error('Percentage discountValue cannot exceed 100 (effective value: ' + effCVal + ').');
                }

                var cTarget;
                if (Object.prototype.hasOwnProperty.call(c, 'target')) {
                    if (c.target === 'visitors' || c.target === 'customers') cTarget = 'customers';
                    else if (c.target === 'users') cTarget = 'users';
                    else throw new Error('Coupon target must be "customers" or "users".');
                } else {
                    cTarget = isUpd ? (cur ? cur.target : '') : 'customers';
                }

                var hasULimit = hasAnyProp(c, ['usageLimit', 'limited']);
                var uLimit;
                if (hasULimit) {
                    var rawLim = pickProp(c, ['usageLimit', 'limited']);
                    if (rawLim === 'unlimited') uLimit = 'unlimited';
                    else if (rawLim === 'once_per_user' || rawLim === 'limited') uLimit = 'once_per_user';
                    else throw new Error('usageLimit must be "unlimited" or "once_per_user".');
                } else {
                    uLimit = isUpd ? (cur ? cur.usageLimit : '') : 'unlimited';
                }

                var expCell = validateAndFormatExpirationCell(c, cur, isUpd, calObj);
                return [
                    isUpd ? c.couponKey : t('newLabel'),
                    codeCell,
                    c.name != null ? c.name : (cur ? cur.name : ''),
                    effDType,
                    effCVal,
                    cTarget,
                    uLimit,
                    expCell,
                    actCell
                ];
            });
            summary = [
                cCreateCount > 0 ? (t('newLabel') + ': ' + cCreateCount) : '',
                cUpdateCount > 0 ? (t('updateLabel') + ': ' + cUpdateCount) : ''
            ].filter(Boolean).join(' / ');
            if (data.overwriteExisting === true && cCreateCount > 0) {
                warnings.push('overwriteExisting is true, but ' + cCreateCount + ' item(s) omit couponKey and will be created as NEW coupons.');
            }
        } else if (feature === 'hotelOptions') {
            if (calType !== 'hotel') {
                throw new Error(t('hotelOptionsHotelOnlyError', 'Hotel options are only supported on Hotel calendars.'));
            }
            if (!Array.isArray(data.hotelOptions) || data.hotelOptions.length === 0) {
                throw new Error('hotelOptions must be a non-empty array.');
            }
            var hoCreateCount = 0;
            var hoUpdateCount = 0;
            headers = ['colKey', 'itemName', 'colTarget', 'colRange', 'required', 'active', 'choices'];
            rows = data.hotelOptions.map(function (o) {
                if (!o || typeof o !== 'object') throw new Error(t('invalidPreview'));
                var keyInfo = validateUpsertKeyAndOverwrite(data, o, 'optionKey', 'hotelOptions');
                var isUpd = keyInfo.isUpd;
                var cur = keyInfo.cur;
                if (isUpd) hoUpdateCount++;
                else hoCreateCount++;

                if (!isUpd || Object.prototype.hasOwnProperty.call(o, 'name')) {
                    if (typeof o.name !== 'string' || o.name.trim() === '') {
                        throw new Error('Hotel option name must be a non-empty string.');
                    }
                }
                var reqCell = resolveStrictBoolField(o, 'required', false, cur ? cur.required : undefined, isUpd);
                var actCell = resolveStrictBoolField(o, 'active', true, cur ? cur.active : undefined, isUpd);

                var hasCBasis = hasAnyProp(o, ['calculationBasis', 'target']);
                var cBasis = hasCBasis ? pickProp(o, ['calculationBasis', 'target']) : undefined;
                if (hasCBasis) {
                    if (cBasis === 'guests') cBasis = 'per_guest';
                    else if (cBasis === 'room') cBasis = 'per_room';
                    else if (cBasis !== 'per_guest' && cBasis !== 'per_room') {
                        throw new Error('calculationBasis must be "per_guest" or "per_room".');
                    }
                }
                var effCBasis = hasCBasis ? cBasis : (isUpd && cur ? cur.calculationBasis : 'per_guest');

                var hasPBasis = hasAnyProp(o, ['pricingBasis', 'range']);
                var pBasis = hasPBasis ? pickProp(o, ['pricingBasis', 'range']) : undefined;
                if (hasPBasis) {
                    if (pBasis === 'allDays') pBasis = 'per_day';
                    else if (pBasis === 'oneBooking') pBasis = 'per_booking';
                    else if (pBasis !== 'per_day' && pBasis !== 'per_booking') {
                        throw new Error('pricingBasis must be "per_day" or "per_booking".');
                    }
                }
                var effPBasis = hasPBasis ? pBasis : (isUpd && cur ? cur.pricingBasis : 'per_day');

                if (!isUpd && (!Array.isArray(o.options) || o.options.length === 0)) {
                    throw new Error('New hotel options require a non-empty options array.');
                }
                if (isUpd && Object.prototype.hasOwnProperty.call(o, 'options') && (!Array.isArray(o.options) || o.options.length === 0)) {
                    throw new Error('Hotel option choices must be a non-empty array when specified.');
                }

                var optDisplayName = o.name != null ? o.name : (cur ? cur.name : ('#' + o.optionKey));
                var optStr = '';
                if (Array.isArray(o.options)) {
                    var incomingLabels = new Set();
                    optStr = o.options.map(function (ch) {
                        if (!ch || typeof ch !== 'object') {
                            throw new Error('Each hotel option choice must be an object.');
                        }
                        var chLbl = pickProp(ch, ['label', 'name']);
                        if (typeof chLbl !== 'string' || chLbl.trim() === '') {
                            throw new Error('Each hotel option choice requires a non-empty label.');
                        }
                        var cleanLbl = chLbl.trim();
                        incomingLabels.add(cleanLbl);
                        var hasAd = hasAnyProp(ch, ['adultPrice', 'adult']);
                        var hasCh = hasAnyProp(ch, ['childPrice', 'child']);
                        var hasRm = hasAnyProp(ch, ['roomPrice', 'room']);
                        var aP = hasAd ? parseStrictNonNegIntClient(pickProp(ch, ['adultPrice', 'adult']), 'adultPrice') : 0;
                        var cP = hasCh ? parseStrictNonNegIntClient(pickProp(ch, ['childPrice', 'child']), 'childPrice') : 0;
                        var rP = hasRm ? parseStrictNonNegIntClient(pickProp(ch, ['roomPrice', 'room']), 'roomPrice') : 0;
                        if (effCBasis === 'per_room' && !hasRm && (aP > 0 || cP > 0)) {
                            warnings.push('Price target mismatch on "' + optDisplayName + '" / "' + cleanLbl + '": calculationBasis is "per_room", but roomPrice was omitted while adultPrice/childPrice is set (roomPrice will be saved as 0).');
                        } else if (effCBasis === 'per_guest' && !hasAd && !hasCh && rP > 0) {
                            warnings.push('Price target mismatch on "' + optDisplayName + '" / "' + cleanLbl + '": calculationBasis is "per_guest", but adultPrice/childPrice were omitted while roomPrice is set (adult/child prices will be saved as 0).');
                        }
                        return cleanLbl + ' (A:' + aP + '/C:' + cP + '/R:' + rP + ')';
                    }).join(', ');
                    if (isUpd && cur && Array.isArray(cur.options) && cur.options.length > 0) {
                        var removedHoChoices = cur.options.filter(function (co) { return !incomingLabels.has(String(co.label || '').trim()); });
                        if (removedHoChoices.length > 0) {
                            warnings.push('Hotel option #' + o.optionKey + ' choices will be fully replaced (standalone legacy charges reset to 0); removed: ' + removedHoChoices.map(function (co) { return co.label; }).join(', '));
                        }
                    }
                }
                return [
                    isUpd ? o.optionKey : t('newLabel'),
                    o.name != null ? o.name : (cur ? cur.name : ''),
                    effCBasis,
                    effPBasis,
                    reqCell,
                    actCell,
                    optStr
                ];
            });
            summary = [
                hoCreateCount > 0 ? (t('newLabel') + ': ' + hoCreateCount) : '',
                hoUpdateCount > 0 ? (t('updateLabel') + ': ' + hoUpdateCount) : ''
            ].filter(Boolean).join(' / ');
            if (data.overwriteExisting === true && hoCreateCount > 0) {
                warnings.push('overwriteExisting is true, but ' + hoCreateCount + ' item(s) omit optionKey and will be created as NEW hotel options.');
            }
        } else if (feature === 'taxes') {
            var isHotelTax = (calType === 'hotel');
            if (!Array.isArray(data.taxes) || data.taxes.length === 0) {
                throw new Error('taxes must be a non-empty array.');
            }
            var txCreateCount = 0;
            var txUpdateCount = 0;
            headers = isHotelTax
                ? ['colKey', 'itemName', 'itemType', 'colTaxMode', 'colMethod', 'colTarget', 'colScope', 'colValue', 'colExpiration', 'active']
                : ['colKey', 'itemName', 'itemType', 'colTaxMode', 'colMethod', 'colValue', 'colExpiration', 'active'];
            rows = data.taxes.map(function (tx) {
                if (!tx || typeof tx !== 'object') throw new Error(t('invalidPreview'));
                var keyInfo = validateUpsertKeyAndOverwrite(data, tx, 'taxKey', 'taxes');
                var isUpd = keyInfo.isUpd;
                var cur = keyInfo.cur;
                if (isUpd) txUpdateCount++;
                else txCreateCount++;

                if (!isUpd || Object.prototype.hasOwnProperty.call(tx, 'name')) {
                    if (typeof tx.name !== 'string' || tx.name.trim() === '') {
                        throw new Error('Tax/surcharge name must be a non-empty string.');
                    }
                }
                var actCell = resolveStrictBoolField(tx, 'active', true, cur ? cur.active : undefined, isUpd);

                if (Object.prototype.hasOwnProperty.call(tx, 'type') && tx.type !== 'tax' && tx.type !== 'surcharge') {
                    throw new Error('Tax type must be "tax" or "surcharge".');
                }
                var txType = tx.type != null ? tx.type : (isUpd && cur ? cur.type : 'tax');

                var hasTaxMode = hasAnyProp(tx, ['taxMode', 'tax']);
                var rawTaxMode = hasTaxMode ? pickProp(tx, ['taxMode', 'tax']) : undefined;
                if (hasTaxMode) {
                    if (rawTaxMode === 'tax_exclusive') rawTaxMode = 'exclusive';
                    else if (rawTaxMode === 'tax_inclusive') rawTaxMode = 'inclusive';
                    else if (rawTaxMode !== 'exclusive' && rawTaxMode !== 'inclusive') {
                        throw new Error('taxMode must be "exclusive" or "inclusive".');
                    }
                }
                var isGen2 = isUpd && cur && Number(cur.generation) === 2;
                if (isGen2 && txType === 'surcharge' && hasTaxMode && rawTaxMode !== 'inclusive') {
                    throw new Error('Generation 2 surcharges only support taxMode="inclusive".');
                }
                var taxMode = txType === 'surcharge' ? 'inclusive' : (hasTaxMode ? rawTaxMode : (isUpd && cur ? cur.taxMode : 'exclusive'));

                var hasCMethod = hasAnyProp(tx, ['calculationMethod', 'method']);
                var cMethod = hasCMethod ? pickProp(tx, ['calculationMethod', 'method']) : undefined;
                if (hasCMethod) {
                    if (cMethod === 'addition') cMethod = 'fixed';
                    else if (cMethod === 'multiplication') cMethod = 'percentage';
                    else if (cMethod !== 'fixed' && cMethod !== 'percentage') {
                        throw new Error('calculationMethod must be "fixed" or "percentage".');
                    }
                }
                var effCMethod = hasCMethod ? cMethod : (isUpd && cur ? cur.calculationMethod : 'fixed');

                var hasVal = Object.prototype.hasOwnProperty.call(tx, 'value');
                if (!isUpd && (!hasVal || tx.value === null || tx.value === '' || typeof tx.value === 'boolean' || isNaN(Number(tx.value)) || Number(tx.value) < 0)) {
                    throw new Error('Tax/surcharge value must be a non-negative number.');
                }
                if (isUpd && hasVal && (tx.value === null || tx.value === '' || typeof tx.value === 'boolean' || isNaN(Number(tx.value)) || Number(tx.value) < 0)) {
                    throw new Error('Tax/surcharge value must be a non-negative number.');
                }
                var effVal = hasVal ? Number(tx.value) : (isUpd && cur && cur.value != null ? Number(cur.value) : 0);
                if (effCMethod === 'percentage' && effVal > 100) {
                    throw new Error('Percentage value cannot exceed 100 (effective value: ' + effVal + ').');
                }

                var hasCBasis = hasAnyProp(tx, ['calculationBasis', 'target']);
                var hasPBasis = hasAnyProp(tx, ['pricingBasis', 'scope']);
                if (!isHotelTax && (hasCBasis || hasPBasis)) {
                    throw new Error('calculationBasis and pricingBasis are only supported on Hotel calendars.');
                }

                var cBasis, pBasis;
                if (isHotelTax) {
                    if (hasCBasis) {
                        cBasis = pickProp(tx, ['calculationBasis', 'target']);
                        if (cBasis === 'room') cBasis = 'per_room';
                        else if (cBasis === 'guest') cBasis = 'per_guest';
                        else if (cBasis !== 'per_room' && cBasis !== 'per_guest') {
                            throw new Error('calculationBasis must be "per_room" or "per_guest".');
                        }
                    } else {
                        cBasis = isUpd && cur ? cur.calculationBasis : 'per_room';
                    }
                    if (hasPBasis) {
                        pBasis = pickProp(tx, ['pricingBasis', 'scope']);
                        if (pBasis === 'day') pBasis = 'per_day';
                        else if (pBasis === 'booking') pBasis = 'per_booking';
                        else if (pBasis === 'bookingEachGuests') pBasis = 'per_booking_per_guest';
                        else if (pBasis !== 'per_day' && pBasis !== 'per_booking' && pBasis !== 'per_booking_per_guest') {
                            throw new Error('pricingBasis must be "per_day", "per_booking", or "per_booking_per_guest".');
                        }
                    } else {
                        pBasis = isUpd && cur ? cur.pricingBasis : 'per_booking';
                    }
                }

                if (isGen2) {
                    if (txType === 'surcharge' && effCMethod !== 'fixed') {
                        throw new Error('Generation 2 surcharges only support calculationMethod="fixed".');
                    }
                    if (txType === 'tax' && hasPBasis && pBasis !== 'per_day') {
                        throw new Error('Generation 2 taxes only support pricingBasis="per_day".');
                    }
                    if (txType === 'tax' && Object.prototype.hasOwnProperty.call(tx, 'type') && !hasPBasis) {
                        pBasis = 'per_day';
                    }
                }

                var expCell = validateAndFormatExpirationCell(tx, cur, isUpd, calObj);
                if (isHotelTax) {
                    return [
                        isUpd ? tx.taxKey : t('newLabel'),
                        tx.name != null ? tx.name : (cur ? cur.name : ''),
                        txType,
                        taxMode,
                        effCMethod,
                        cBasis,
                        pBasis,
                        effVal,
                        expCell,
                        actCell
                    ];
                }
                return [
                    isUpd ? tx.taxKey : t('newLabel'),
                    tx.name != null ? tx.name : (cur ? cur.name : ''),
                    txType,
                    taxMode,
                    effCMethod,
                    effVal,
                    expCell,
                    actCell
                ];
            });
            summary = [
                txCreateCount > 0 ? (t('newLabel') + ': ' + txCreateCount) : '',
                txUpdateCount > 0 ? (t('updateLabel') + ': ' + txUpdateCount) : ''
            ].filter(Boolean).join(' / ');
            if (data.overwriteExisting === true && txCreateCount > 0) {
                warnings.push('overwriteExisting is true, but ' + txCreateCount + ' item(s) omit taxKey and will be created as NEW taxes/surcharges.');
            }
        } else if (feature === 'notifications') {
            var validMailIds = [
                'new_booking_notification', 'booking_approved_notification', 'booking_pending_notification',
                'booking_updated_notification', 'booking_reminder_notification', 'booking_cancellation_notification',
                'booking_deleted_notification'
            ];
            var icalDisabledIds = ['booking_cancellation_notification', 'booking_deleted_notification'];
            if (!Array.isArray(data.notifications) || data.notifications.length === 0) {
                throw new Error('notifications must be a non-empty array.');
            }
            var showSmsCol = isMessagingAppEnabled(uiState.calendarState);
            headers = showSmsCol
                ? ['colMailId', 'colEnableEmail', 'colEnableSms', 'colFormat', 'colNotifyAdmin', 'colAttachIcal', 'colSubject', 'colContent']
                : ['colMailId', 'colEnableEmail', 'colFormat', 'colNotifyAdmin', 'colAttachIcal', 'colSubject', 'colContent'];

            var origNotifs = (uiState.calendarState && Array.isArray(uiState.calendarState.notifications)) ? uiState.calendarState.notifications : [];
            var origByMailId = {};
            origNotifs.forEach(function (row) {
                if (row && row.mailId) origByMailId[row.mailId] = row;
            });
            var runningByMailId = {};
            var touchedOrder = [];
            var touchCounts = {};
            var contentMetaByMailId = {};
            var forcedIcalByMailId = {};

            data.notifications.forEach(function (n) {
                if (!n || typeof n !== 'object' || typeof n.mailId !== 'string' || !validMailIds.includes(n.mailId.trim())) {
                    throw new Error('Invalid notification mailId. Use one of: ' + validMailIds.join(', ') + '.');
                }
                var mId = n.mailId.trim();
                if (Object.prototype.hasOwnProperty.call(n, 'format') && n.format !== undefined) {
                    if (n.format !== 'text' && n.format !== 'html') {
                        throw new Error('Invalid notification format "' + String(n.format) + '": must be "text" or "html".');
                    }
                }
                if (!runningByMailId[mId]) {
                    runningByMailId[mId] = Object.assign({}, origByMailId[mId] || { mailId: mId, format: 'text' });
                    touchedOrder.push(mId);
                    touchCounts[mId] = 0;
                    contentMetaByMailId[mId] = { touched: false, cleared: false, newContent: null, adminTouched: false, adminCleared: false };
                }
                touchCounts[mId]++;
                var st = runningByMailId[mId];
                if (Object.prototype.hasOwnProperty.call(n, 'enable')) st.enable = toBool(n.enable);
                if (Object.prototype.hasOwnProperty.call(n, 'enableSMS')) st.enableSMS = toBool(n.enableSMS);
                else if (Object.prototype.hasOwnProperty.call(n, 'enableSms')) st.enableSMS = toBool(n.enableSms);
                if (Object.prototype.hasOwnProperty.call(n, 'format') && n.format !== undefined) st.format = n.format;
                if (Object.prototype.hasOwnProperty.call(n, 'notifyAdministrator')) st.notifyAdministrator = toBool(n.notifyAdministrator);
                if (Object.prototype.hasOwnProperty.call(n, 'attachICalendar')) {
                    var reqIcal = toBool(n.attachICalendar);
                    if (icalDisabledIds.includes(mId) && reqIcal) {
                        forcedIcalByMailId[mId] = true;
                        st.attachICalendar = false;
                    } else {
                        st.attachICalendar = icalDisabledIds.includes(mId) ? false : reqIcal;
                    }
                } else if (icalDisabledIds.includes(mId)) {
                    st.attachICalendar = false;
                }
                if (Object.prototype.hasOwnProperty.call(n, 'subject')) st.subject = n.subject == null ? '' : String(n.subject);
                if (Object.prototype.hasOwnProperty.call(n, 'content')) {
                    contentMetaByMailId[mId].touched = true;
                    var nextContent = n.content == null ? '' : String(n.content);
                    contentMetaByMailId[mId].newContent = nextContent;
                    contentMetaByMailId[mId].cleared = (nextContent.trim() === '');
                    st.content = nextContent;
                }
                if (Object.prototype.hasOwnProperty.call(n, 'contentForAdmin')) {
                    contentMetaByMailId[mId].adminTouched = true;
                    var nextAdminContent = n.contentForAdmin == null ? '' : String(n.contentForAdmin);
                    contentMetaByMailId[mId].adminCleared = (nextAdminContent.trim() === '');
                    st.contentForAdmin = nextAdminContent;
                }
            });

            var mergedDupIds = touchedOrder.filter(function (mId) { return touchCounts[mId] > 1; });
            if (mergedDupIds.length > 0) {
                warnings.push('Sequential entries for the same mailId were merged into final state: ' + mergedDupIds.map(function (mId) {
                    return mId + ' (' + touchCounts[mId] + ' entries)';
                }).join(', '));
            }
            rows = touchedOrder.map(function (mId) {
                var st = runningByMailId[mId];
                var orig = origByMailId[mId] || {};
                var cMeta = contentMetaByMailId[mId];
                var icalCell = st.attachICalendar === undefined ? '' : Boolean(st.attachICalendar);
                if (forcedIcalByMailId[mId]) {
                    icalCell = 'false (forced 0)';
                    warnings.push('attachICalendar is forced to false (0) for ' + mId + ' (cancellation/deletion emails cannot attach iCalendar).');
                }
                var contentCell = '(unchanged)';
                if (cMeta.touched) {
                    var oldBody = orig.content != null ? String(orig.content) : '';
                    var newBody = cMeta.newContent != null ? cMeta.newContent : '';
                    if (cMeta.cleared) {
                        contentCell = 'CLEARED (was ' + oldBody.length + ' chars)';
                        warnings.push('Warning: ' + mId + ' sets content to empty/null, which will ERASE the existing email body (' + oldBody.length + ' chars).');
                    } else {
                        contentCell = 'Replace (' + oldBody.length + ' -> ' + newBody.length + ' chars): "' + truncatePreviewText(newBody, 40) + '"';
                        warnings.push('Full body replacement on ' + mId + ': content replaces the entire existing body (does NOT append). Old (' + oldBody.length + ' chars): "' + truncatePreviewText(oldBody, 50) + '" -> New (' + newBody.length + ' chars): "' + truncatePreviewText(newBody, 50) + '".');
                    }
                } else if (cMeta.adminTouched) {
                    contentCell = cMeta.adminCleared ? 'Admin body CLEARED' : 'Admin body replaced';
                    warnings.push((cMeta.adminCleared ? 'Warning: ' + mId + ' erases contentForAdmin.' : 'Full admin body replacement on ' + mId + ' (replaces entire contentForAdmin).'));
                }
                if (showSmsCol) {
                    return [
                        mId,
                        st.enable === undefined ? '' : Boolean(st.enable),
                        st.enableSMS === undefined ? '' : Boolean(st.enableSMS),
                        st.format || 'text',
                        st.notifyAdministrator === undefined ? '' : Boolean(st.notifyAdministrator),
                        icalCell,
                        st.subject || '',
                        contentCell
                    ];
                }
                return [
                    mId,
                    st.enable === undefined ? '' : Boolean(st.enable),
                    st.format || 'text',
                    st.notifyAdministrator === undefined ? '' : Boolean(st.notifyAdministrator),
                    icalCell,
                    st.subject || '',
                    contentCell
                ];
            });
            summary = t('updateLabel') + ': ' + rows.length;
        } else if (feature === 'userFormFields') {
            var uffMode = (data.mode === undefined || data.mode === null || data.mode === '') ? 'append' : data.mode;
            if (!['append', 'replace_custom', 'update'].includes(uffMode)) {
                throw new Error('Invalid mode: must be "append", "update", or "replace_custom".');
            }
            data = Object.assign({}, data, { mode: uffMode });
            if (!Array.isArray(data.fields) || data.fields.length === 0) {
                throw new Error('fields must be a non-empty array.');
            }
            var userSystemSpecs = {
                user_login: { name: 'Username', type: 'TEXT' },
                user_email: { name: 'Email', type: 'TEXT' },
                user_pass: { name: 'Password', type: 'PASSWORD' }
            };
            var existingUserFields = (uiState.calendarState && Array.isArray(uiState.calendarState.formFields)) ? uiState.calendarState.formFields : [];
            var existingUserById = {};
            var nonSysExisting = [];
            existingUserFields.forEach(function (ef) {
                if (!ef || typeof ef !== 'object' || !ef.id) return;
                var eidLower = String(ef.id).toLowerCase();
                existingUserById[eidLower] = ef;
                if (!Object.prototype.hasOwnProperty.call(userSystemSpecs, eidLower)) {
                    nonSysExisting.push(ef);
                }
            });
            var seenUffIds = new Set();
            var incomingUffSet = new Set();
            var validUffTypes = ['TEXT', 'SELECT', 'CHECK', 'RADIO', 'TEXTAREA'];
            headers = ['fieldId', 'itemName', 'itemType', 'required', 'active', 'choices'];
            summary = uffMode === 'replace_custom'
                ? t('replaceWarning')
                : (uffMode === 'update' ? t('userFormFieldsUpdate', 'Update fields') : t('appendFields'));
            rows = data.fields.map(function (f) {
                if (!f || typeof f !== 'object') throw new Error(t('invalidPreview'));
                if (typeof f.id !== 'string' || !/^[A-Za-z][A-Za-z0-9_-]*$/.test(f.id) || ['constructor', 'prototype'].includes(f.id.toLowerCase())) {
                    throw new Error('Invalid field id: "' + String(f.id || '') + '".');
                }
                var fidLower = f.id.toLowerCase();
                if (seenUffIds.has(fidLower)) {
                    throw new Error('Duplicate field id "' + f.id + '" within the same request.');
                }
                seenUffIds.add(fidLower);
                incomingUffSet.add(fidLower);
                var isSys = Object.prototype.hasOwnProperty.call(userSystemSpecs, fidLower);
                var curF = existingUserById[fidLower] || null;
                if (isSys) {
                    var sysSpec = userSystemSpecs[fidLower];
                    if (Object.prototype.hasOwnProperty.call(f, 'active') && f.active !== true) {
                        throw new Error('System field "' + fidLower + '" cannot be disabled.');
                    }
                    if (Object.prototype.hasOwnProperty.call(f, 'required') && f.required !== true) {
                        throw new Error('System field "' + fidLower + '" cannot be made optional.');
                    }
                    if (Object.prototype.hasOwnProperty.call(f, 'type') && f.type !== sysSpec.type) {
                        throw new Error('System field "' + fidLower + '" type cannot be changed.');
                    }
                    if (Object.prototype.hasOwnProperty.call(f, 'name') && (typeof f.name !== 'string' || f.name.trim() !== sysSpec.name)) {
                        throw new Error('System field "' + fidLower + '" cannot be renamed.');
                    }
                    if (uffMode === 'append') {
                        throw new Error('System field "' + fidLower + '" already exists. Use mode "update" to modify placeholder, description, or url.');
                    }
                    if (Object.prototype.hasOwnProperty.call(f, 'options') && (!Array.isArray(f.options) || f.options.length > 0)) {
                        throw new Error('System field "' + fidLower + '" does not accept options.');
                    }
                    return [fidLower, sysSpec.name, sysSpec.type, true, true, ''];
                }
                if (uffMode === 'append' && curF) {
                    throw new Error('Field id "' + f.id + '" already exists. Use mode "update" or a unique id.');
                }
                if (uffMode === 'update' && !curF) {
                    throw new Error('Field id "' + f.id + '" was not found for update.');
                }
                var isUpdF = (uffMode === 'update' && curF != null);
                var fName;
                if (!isUpdF || Object.prototype.hasOwnProperty.call(f, 'name')) {
                    if (typeof f.name !== 'string' || f.name.trim() === '') {
                        throw new Error('Field "' + f.id + '" requires a non-empty name.');
                    }
                    fName = f.name.trim();
                } else {
                    fName = curF.name;
                }
                var fType;
                if (!isUpdF || Object.prototype.hasOwnProperty.call(f, 'type')) {
                    if (!validUffTypes.includes(f.type)) {
                        throw new Error('Invalid type "' + String(f.type) + '" for field "' + f.id + '": must be TEXT, SELECT, CHECK, RADIO, or TEXTAREA (PASSWORD is reserved for user_pass).');
                    }
                    fType = f.type;
                } else {
                    fType = curF.type;
                }
                var fAct = resolveStrictBoolField(f, 'active', true, curF ? curF.active : undefined, isUpdF);
                var fReq = resolveStrictBoolField(f, 'required', false, curF ? curF.required : undefined, isUpdF);
                var fOpts;
                if (Object.prototype.hasOwnProperty.call(f, 'options')) {
                    if (!Array.isArray(f.options) || !f.options.every(function (o) { return typeof o === 'string' && o.trim() !== ''; })) {
                        throw new Error('Field "' + f.id + '" options must be an array of non-empty strings.');
                    }
                    fOpts = f.options.map(function (o) { return o.trim(); });
                } else {
                    fOpts = (isUpdF && Array.isArray(curF.options)) ? curF.options : [];
                }
                if (['SELECT', 'CHECK', 'RADIO'].includes(fType) && fOpts.length === 0) {
                    throw new Error('Field "' + f.id + '" (' + fType + ') requires a non-empty options array.');
                }
                return [f.id, fName, fType, fReq, fAct, fOpts.join(', ')];
            });
            if (uffMode === 'replace_custom') {
                var removedUff = nonSysExisting.filter(function (ef) { return !incomingUffSet.has(String(ef.id || '').toLowerCase()); });
                if (removedUff.length > 0) {
                    warnings.push('Removed custom fields (' + removedUff.length + '): ' + removedUff.map(function (ef) {
                        return (ef.name || ef.id) + ' (' + ef.id + ')';
                    }).join(', '));
                }
            }
        } else if (feature === 'userNotifications') {
            var validUserMailIds = ['user_email_registered', 'user_email_updated', 'user_email_deleted'];
            if (!Array.isArray(data.notifications) || data.notifications.length === 0) {
                throw new Error('notifications must be a non-empty array.');
            }
            headers = ['colMailId', 'colEnableEmail', 'colFormat', 'colNotifyAdmin', 'colSubject', 'colContent'];
            var origUserNotifs = (uiState.calendarState && Array.isArray(uiState.calendarState.notifications)) ? uiState.calendarState.notifications : [];
            var origUserById = {};
            origUserNotifs.forEach(function (row) {
                if (row && row.mailId) origUserById[row.mailId] = row;
            });
            var runningUserNotifs = {};
            var uTouchedOrder = [];
            var uTouchCounts = {};
            var uContentMeta = {};
            data.notifications.forEach(function (n) {
                if (!n || typeof n !== 'object' || typeof n.mailId !== 'string') {
                    throw new Error('Each user notification must include a valid mailId.');
                }
                if (Object.prototype.hasOwnProperty.call(n, 'enableSMS') || Object.prototype.hasOwnProperty.call(n, 'enableSms')) {
                    throw new Error('enableSMS is not supported for user notifications.');
                }
                var mId = n.mailId.trim();
                if (!validUserMailIds.includes(mId)) {
                    throw new Error('Invalid user notification mailId "' + mId + '". Use: ' + validUserMailIds.join(', ') + '.');
                }
                if (Object.prototype.hasOwnProperty.call(n, 'format') && n.format !== 'text' && n.format !== 'html') {
                    throw new Error('Invalid notification format "' + String(n.format) + '": must be "text" or "html".');
                }
                if (Object.prototype.hasOwnProperty.call(n, 'enable') && typeof n.enable !== 'boolean') {
                    throw new Error('enable must be a boolean.');
                }
                if (Object.prototype.hasOwnProperty.call(n, 'notifyAdministrator') && typeof n.notifyAdministrator !== 'boolean') {
                    throw new Error('notifyAdministrator must be a boolean.');
                }
                if (!runningUserNotifs[mId]) {
                    runningUserNotifs[mId] = Object.assign({}, origUserById[mId] || { mailId: mId, format: 'text' });
                    uTouchedOrder.push(mId);
                    uTouchCounts[mId] = 0;
                    uContentMeta[mId] = { touched: false, cleared: false, newContent: null, adminTouched: false, adminCleared: false };
                }
                uTouchCounts[mId]++;
                var ust = runningUserNotifs[mId];
                if (Object.prototype.hasOwnProperty.call(n, 'enable')) ust.enable = n.enable;
                if (Object.prototype.hasOwnProperty.call(n, 'notifyAdministrator')) ust.notifyAdministrator = n.notifyAdministrator;
                if (Object.prototype.hasOwnProperty.call(n, 'format')) ust.format = n.format;
                if (Object.prototype.hasOwnProperty.call(n, 'subject')) ust.subject = n.subject == null ? '' : String(n.subject);
                if (Object.prototype.hasOwnProperty.call(n, 'content')) {
                    uContentMeta[mId].touched = true;
                    var uNext = n.content == null ? '' : String(n.content);
                    uContentMeta[mId].newContent = uNext;
                    uContentMeta[mId].cleared = (uNext.trim() === '');
                    ust.content = uNext;
                }
                if (Object.prototype.hasOwnProperty.call(n, 'contentForAdmin')) {
                    uContentMeta[mId].adminTouched = true;
                    var uAdmNext = n.contentForAdmin == null ? '' : String(n.contentForAdmin);
                    uContentMeta[mId].adminCleared = (uAdmNext.trim() === '');
                    ust.contentForAdmin = uAdmNext;
                }
            });
            var uMergedDupIds = uTouchedOrder.filter(function (mId) { return uTouchCounts[mId] > 1; });
            if (uMergedDupIds.length > 0) {
                warnings.push('Sequential entries for the same mailId were merged into final state: ' + uMergedDupIds.map(function (mId) {
                    return mId + ' (' + uTouchCounts[mId] + ' entries)';
                }).join(', '));
            }
            rows = uTouchedOrder.map(function (mId) {
                var ust = runningUserNotifs[mId];
                var uOrig = origUserById[mId] || {};
                var uMeta = uContentMeta[mId];
                var cCell = '(unchanged)';
                if (uMeta.touched) {
                    var uOld = uOrig.content != null ? String(uOrig.content) : '';
                    var uNew = uMeta.newContent != null ? uMeta.newContent : '';
                    cCell = uMeta.cleared
                        ? ('CLEARED (was ' + uOld.length + ' chars)')
                        : ('Replace (' + uOld.length + ' -> ' + uNew.length + ' chars): "' + truncatePreviewText(uNew, 40) + '"');
                    warnings.push('Full body replacement on ' + mId + ': content replaces the entire existing body.');
                } else if (uMeta.adminTouched) {
                    cCell = uMeta.adminCleared ? 'Admin body CLEARED' : 'Admin body replaced';
                    warnings.push('Full admin body replacement on ' + mId + '.');
                }
                return [
                    mId,
                    ust.enable === undefined ? '' : Boolean(ust.enable),
                    ust.format || 'text',
                    ust.notifyAdministrator === undefined ? '' : Boolean(ust.notifyAdministrator),
                    ust.subject || '',
                    cCell
                ];
            });
            summary = t('updateLabel') + ': ' + rows.length;
        } else if (feature === 'userSettings') {
            var curSettings = (uiState.calendarState && uiState.calendarState.settings) ? uiState.calendarState.settings : {};
            var providedKeys = [];
            Object.keys(data).forEach(function (k) {
                if (k === 'humanConfirmed' || k === 'calendarKey') return;
                if (!catalog.userSettingKeys.includes(k)) {
                    throw new Error('Unsupported user setting key: "' + k + '".');
                }
                if (typeof data[k] !== 'boolean') {
                    throw new Error('User setting "' + k + '" must be a boolean (true or false).');
                }
                providedKeys.push(k);
            });
            if (providedKeys.length === 0) {
                throw new Error('Provide at least one boolean user setting key to update.');
            }
            headers = ['colSettingKey', 'colCurrentValue', 'colNewValue'];
            rows = providedKeys.map(function (k) {
                var curBool = Object.prototype.hasOwnProperty.call(curSettings, k) ? Boolean(curSettings[k]) : false;
                return [k, curBool, data[k]];
            });
            summary = t('updateLabel') + ': ' + rows.length;
        }
        if (!rows || !rows.length) throw new Error(t('invalidPreview'));
        domRefs.head.textContent = '';
        headers.forEach(function (h) { domRefs.head.appendChild(el('th', null, t(h))); });
        domRefs.previewSummary.textContent = '';
        if (summary) {
            domRefs.previewSummary.appendChild(el('span', 'bp-ai-admin-summary-pill is-total', summary));
        }
        warnings.forEach(function (wMsg) {
            var wEl = el('div', 'bp-ai-admin-inline-warn', wMsg);
            wEl.style.flex = '1 0 100%';
            wEl.style.boxSizing = 'border-box';
            domRefs.previewSummary.appendChild(wEl);
        });
        rows.forEach(function (cells) {
            var tr = el('tr');
            cells.forEach(function (v) { tr.appendChild(el('td', null, v == null ? '' : String(v))); });
            domRefs.previewTbody.appendChild(tr);
        });
        uiState.lastPreview = { payload: data, rows: rows };
        domRefs.previewSection.classList.remove('hidden_panel');
    }

    // -------------------------------------------------------------------------
    // JSON Sanitizer & Client-side Slot Preview Expander
    // -------------------------------------------------------------------------
    function extractBalancedJsonSubstring(text) {
        var length = text.length;
        for (var start = 0; start < length; start++) {
            var ch = text.charAt(start);
            if (ch !== '{' && ch !== '[') {
                continue;
            }
            var stack = [ch === '{' ? '}' : ']'];
            var inString = false;
            var escaped = false;
            for (var i = start + 1; i < length; i++) {
                var c = text.charAt(i);
                if (inString) {
                    if (escaped) {
                        escaped = false;
                    } else if (c === '\\') {
                        escaped = true;
                    } else if (c === '"') {
                        inString = false;
                    }
                    continue;
                }
                if (c === '"') {
                    inString = true;
                    continue;
                }
                if (c === '{') {
                    stack.push('}');
                } else if (c === '[') {
                    stack.push(']');
                } else if (c === '}' || c === ']') {
                    if (stack.length > 0 && stack[stack.length - 1] === c) {
                        stack.pop();
                        if (stack.length === 0) {
                            var candidate = text.slice(start, i + 1);
                            try {
                                return JSON.parse(candidate);
                            } catch (_err) {
                                break;
                            }
                        }
                    } else {
                        break;
                    }
                }
            }
        }
        return null;
    }

    function extractAndParseScheduleJson(rawText) {
        if (typeof rawText !== 'string' || rawText.trim() === '') {
            throw new Error('Input is empty.');
        }
        var trimmed = rawText.trim();

        // 1. Direct JSON parse
        if (trimmed.charAt(0) === '{' || trimmed.charAt(0) === '[') {
            try {
                return JSON.parse(trimmed);
            } catch (_directErr) {
                // Fall through to fence/balanced extraction
            }
        }

        // 2. Markdown code fence extraction (```json ... ``` or ``` ... ```)
        var fenceRegex = /```(?:json)?\s*([\s\S]*?)```/gi;
        var match;
        while ((match = fenceRegex.exec(trimmed)) !== null) {
            var block = match[1].trim();
            if (block === '') {
                continue;
            }
            try {
                return JSON.parse(block);
            } catch (_fenceErr) {
                var balancedInFence = extractBalancedJsonSubstring(block);
                if (balancedInFence != null) {
                    return balancedInFence;
                }
            }
        }

        // 3. Balanced JSON scan across mixed prose
        var balanced = extractBalancedJsonSubstring(trimmed);
        if (balanced != null) {
            return balanced;
        }

        throw new Error('No valid JSON object or array found in pasted text.');
    }

    function parseStrictDateParts(dateStr) {
        if (typeof dateStr !== 'string') {
            return null;
        }
        var m = /^\s*(\d{4})-(\d{2})-(\d{2})\s*$/.exec(dateStr);
        if (!m) {
            return null;
        }
        var y = parseInt(m[1], 10);
        var mo = parseInt(m[2], 10);
        var d = parseInt(m[3], 10);
        var dt = new Date(Date.UTC(y, mo - 1, d));
        if (dt.getUTCFullYear() !== y || (dt.getUTCMonth() + 1) !== mo || dt.getUTCDate() !== d) {
            return null;
        }
        return {
            year: y,
            month: mo,
            day: d,
            iso: m[1] + '-' + m[2] + '-' + m[3],
            weekday: dt.getUTCDay(),
            utcMs: dt.getTime()
        };
    }

    function parseTimeMinutesClient(timeStr) {
        if (typeof timeStr !== 'string') {
            return null;
        }
        var m = /^\s*(\d{1,2}):(\d{2})\s*$/.exec(timeStr);
        if (!m) {
            return null;
        }
        var h = parseInt(m[1], 10);
        var min = parseInt(m[2], 10);
        if (h < 0 || h > 23 || min < 0 || min > 59) {
            return null;
        }
        return (h * 60) + min;
    }

    function formatMinutesHHMM(mins) {
        var h = Math.floor(mins / 60);
        var m = mins % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
    }

    function normalizeWeekdaysClient(raw) {
        if (raw == null || raw === '') {
            return [0, 1, 2, 3, 4, 5, 6];
        }
        if (!Array.isArray(raw)) {
            throw new Error('weekdays must be an array (0=Sun..6=Sat).');
        }
        var nameMap = {
            sun: 0, sunday: 0,
            mon: 1, monday: 1,
            tue: 2, tuesday: 2,
            wed: 3, wednesday: 3,
            thu: 4, thursday: 4,
            fri: 5, friday: 5,
            sat: 6, saturday: 6
        };
        var out = [];
        for (var i = 0; i < raw.length; i++) {
            var item = raw[i];
            var wd = -1;
            if (typeof item === 'number' && Number.isInteger(item)) {
                wd = item;
            } else if (typeof item === 'string' && /^\d+$/.test(item.trim())) {
                wd = parseInt(item.trim(), 10);
            } else if (typeof item === 'string' && Object.prototype.hasOwnProperty.call(nameMap, item.trim().toLowerCase())) {
                wd = nameMap[item.trim().toLowerCase()];
            }
            if (wd === 7) {
                wd = 0;
            }
            if (wd < 0 || wd > 6 || isNaN(wd)) {
                throw new Error('Invalid weekday value: ' + String(item));
            }
            if (out.indexOf(wd) === -1) {
                out.push(wd);
            }
        }
        if (out.length === 0) {
            throw new Error('At least one weekday must be included.');
        }
        return out;
    }

    function parsePublishingDateClient(raw) {
        if (raw === null || raw === '' || raw === false || raw === 0 || raw === '0') {
            return { cleared: true, label: t('publishClear', 'Immediate (Clear)') };
        }
        if (typeof raw === 'number' || (typeof raw === 'string' && /^\s*\d+\s*$/.test(raw))) {
            var digits = String(raw).trim();
            if (digits.length === 12) {
                var m12 = /^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})$/.exec(digits);
                if (m12) {
                    var yr12 = parseInt(m12[1], 10);
                    var dp12 = parseStrictDateParts(m12[1] + '-' + m12[2] + '-' + m12[3]);
                    var h12 = parseInt(m12[4], 10);
                    var min12 = parseInt(m12[5], 10);
                    if (yr12 >= 1970 && yr12 <= 2100 && dp12 && h12 >= 0 && h12 <= 23 && min12 >= 0 && min12 <= 59) {
                        return { cleared: false, label: dp12.iso + ' ' + m12[4] + ':' + m12[5] };
                    }
                }
                throw new Error('Invalid 12-digit publishingDate (YYYYMMDDHHMM): ' + digits);
            }
            var ts = parseInt(digits, 10);
            if (!isNaN(ts) && ts > 0) {
                var dObj = new Date(ts * 1000);
                if (!isNaN(dObj.getTime())) {
                    return { cleared: false, label: dObj.toISOString().slice(0, 16).replace('T', ' ') + ' UTC' };
                }
            }
            throw new Error('Invalid publishingDate timestamp.');
        }
        if (typeof raw !== 'string') {
            throw new Error('publishingDate must be YYYY-MM-DD HH:MM, a Unix timestamp, or null/empty to clear.');
        }
        var trimmed = raw.trim();
        if (trimmed === '' || trimmed === '0') {
            return { cleared: true, label: t('publishClear', 'Immediate (Clear)') };
        }
        var dateOnly = parseStrictDateParts(trimmed);
        if (dateOnly) {
            return { cleared: false, label: dateOnly.iso + ' 00:00' };
        }
        var mDt = /^(\d{4}-\d{2}-\d{2})[T ](\d{1,2}):(\d{2})(?::(\d{2}))?$/.exec(trimmed);
        if (mDt) {
            var dpDt = parseStrictDateParts(mDt[1]);
            var hrDt = parseInt(mDt[2], 10);
            var mnDt = parseInt(mDt[3], 10);
            var scDt = mDt[4] != null ? parseInt(mDt[4], 10) : 0;
            if (dpDt && hrDt >= 0 && hrDt <= 23 && mnDt >= 0 && mnDt <= 59 && scDt >= 0 && scDt <= 59) {
                return { cleared: false, label: dpDt.iso + ' ' + String(hrDt).padStart(2, '0') + ':' + mDt[3] };
            }
            throw new Error('Invalid publishingDate date/time: ' + trimmed);
        }
        if (/^(\d{4})-(\d{2})-(\d{2})[T ](\d{1,2}):(\d{2})(?::(\d{2}))?(?:Z|[+-]\d{2}:?\d{2})$/i.test(trimmed)) {
            var parsedMs = Date.parse(trimmed);
            if (!isNaN(parsedMs)) {
                return { cleared: false, label: trimmed };
            }
        }
        throw new Error('publishingDate must be YYYY-MM-DD, YYYY-MM-DD HH:MM, a Unix timestamp, or null/empty to clear.');
    }

    function parseStrictNonNegIntClient(val, fieldName) {
        if (typeof val === 'number') {
            if (Number.isInteger(val) && val >= 0 && Number.isSafeInteger(val)) {
                return val;
            }
            throw new Error(fieldName + ' must be a non-negative integer without commas or decimals.');
        }
        if (typeof val === 'string' && /^\s*\d+\s*$/.test(val)) {
            var parsed = parseInt(val.trim(), 10);
            if (!isNaN(parsed) && parsed >= 0 && Number.isSafeInteger(parsed)) {
                return parsed;
            }
        }
        throw new Error(fieldName + ' must be a non-negative integer without commas or decimals.');
    }

    function upsertSlotInStore(slotStore, slotObj) {
        var slotKey = slotObj.date + ' ' + slotObj.time;
        if (Object.prototype.hasOwnProperty.call(slotStore.indexByKey, slotKey)) {
            var idx = slotStore.indexByKey[slotKey];
            var prev = slotStore.list[idx];
            if (slotObj.hasDelete) {
                prev.delete = !!slotObj.delete;
                prev.hasDelete = true;
            }
            if (slotObj.hasCapacity) {
                prev.capacity = slotObj.capacity;
                prev.hasCapacity = true;
            }
            if (slotObj.hasTitle) {
                prev.title = slotObj.title;
                prev.hasTitle = true;
            }
            if (slotObj.hasDeadlineTime) {
                prev.deadlineTime = slotObj.deadlineTime;
                prev.hasDeadlineTime = true;
            }
            if (slotObj.hasStop) {
                prev.stop = slotObj.stop;
                prev.hasStop = true;
            }
            if (slotObj.hasCost) {
                prev.cost = slotObj.cost;
                prev.hasCost = true;
            }
            if (slotObj.hasPublishingDate) {
                prev.hasPublishingDate = true;
                prev.publishingDateLabel = slotObj.publishingDateLabel;
                prev.publishingDateRaw = slotObj.publishingDateRaw;
            }
            if (slotObj.skipRegularHolidays) {
                prev.skipRegularHolidays = true;
            }
            return;
        }
        slotStore.indexByKey[slotKey] = slotStore.list.length;
        slotStore.list.push(slotObj);
        if (slotStore.list.length > 500) {
            throw new Error('Total generated slots cannot exceed 500.');
        }
    }

    function expandScheduleRuleToRawSlots(rulePayload, calType, holidayMap, existingList, slotStore) {
        var isHotel = (calType === 'hotel');
        var hasOwn = Object.prototype.hasOwnProperty;
        var hasDefaultDelete = hasOwn.call(rulePayload, 'delete') && rulePayload.delete != null && rulePayload.delete !== '';
        var defaultDelete = hasDefaultDelete ? toBool(rulePayload.delete) : false;
        var hasDefaultTitle = hasOwn.call(rulePayload, 'title') && rulePayload.title != null;
        var defaultTitle = hasDefaultTitle ? String(rulePayload.title).trim() : '';
        var rawDefDeadline = pickProp(rulePayload, ['bookingDeadlineMinutes', 'deadlineTime']);
        var hasDefaultDeadline = rawDefDeadline !== undefined && rawDefDeadline != null && rawDefDeadline !== '';
        var defaultDeadline = hasDefaultDeadline
            ? parseStrictNonNegIntClient(rawDefDeadline, 'bookingDeadlineMinutes')
            : 0;
        var rawDefStop = pickProp(rulePayload, ['paused', 'stop']);
        var hasDefaultStop = rawDefStop !== undefined && rawDefStop != null && rawDefStop !== '';
        var defaultStop = hasDefaultStop ? toBool(rawDefStop) : false;
        var rawDefCost = pickProp(rulePayload, ['nightlyRate', 'cost']);
        var hasDefaultCost = false;
        var defaultCost = null;
        if (isHotel && rawDefCost !== undefined && rawDefCost != null && rawDefCost !== '') {
            defaultCost = parseStrictNonNegIntClient(rawDefCost, 'nightlyRate');
            hasDefaultCost = true;
        }

        var rawDefCap = isHotel ? pickProp(rulePayload, ['rooms', 'capacity']) : pickProp(rulePayload, ['capacity']);
        var hasDefaultCap = rawDefCap !== undefined && rawDefCap != null && rawDefCap !== '';
        var defaultCap = null;
        if (hasDefaultCap) {
            defaultCap = parseStrictNonNegIntClient(rawDefCap, isHotel ? 'rooms' : 'capacity');
        }

        var hasDefaultPub = hasAnyProp(rulePayload, ['publishAt', 'publishingDate']);
        var rawDefPub = pickProp(rulePayload, ['publishAt', 'publishingDate']);
        var defaultPubInfo = hasDefaultPub ? parsePublishingDateClient(rawDefPub) : null;
        var ruleSkipHolidays = toBool(rulePayload.skipRegularHolidays);

        var existingByDate = {};
        var existingByDateKeySet = {};
        if (Array.isArray(existingList)) {
            for (var exIdx = 0; exIdx < existingList.length; exIdx++) {
                var exSlot = existingList[exIdx];
                if (!exSlot || !exSlot.date) continue;
                var exNormTime = (typeof exSlot.time === 'string' && exSlot.time.trim() !== '') ? exSlot.time.trim() : '00:00';
                var exKey = exSlot.date + ' ' + exNormTime;
                if (existingByDateKeySet[exKey] === true) continue;
                existingByDateKeySet[exKey] = true;
                if (!existingByDate[exSlot.date]) existingByDate[exSlot.date] = [];
                existingByDate[exSlot.date].push(Object.assign({}, exSlot, { time: exNormTime }));
            }
        }
        if (slotStore && Array.isArray(slotStore.list)) {
            for (var priorIdx = 0; priorIdx < slotStore.list.length; priorIdx++) {
                var priorSlot = slotStore.list[priorIdx];
                if (!priorSlot || !priorSlot.date || priorSlot.delete === true) continue;
                var pNormTime = (typeof priorSlot.time === 'string' && priorSlot.time.trim() !== '') ? priorSlot.time.trim() : '00:00';
                var pKey = priorSlot.date + ' ' + pNormTime;
                if (existingByDateKeySet[pKey] === true) continue;
                existingByDateKeySet[pKey] = true;
                if (!existingByDate[priorSlot.date]) existingByDate[priorSlot.date] = [];
                existingByDate[priorSlot.date].push({ date: priorSlot.date, time: pNormTime });
            }
        }

        if (Array.isArray(rulePayload.slots)) {
            if (rulePayload.slots.length === 0) {
                throw new Error('slots array cannot be empty.');
            }
            for (var i = 0; i < rulePayload.slots.length; i++) {
                var sl = rulePayload.slots[i];
                if (sl == null || typeof sl !== 'object') {
                    throw new Error('Each slot entry must be an object.');
                }
                var dp = parseStrictDateParts(sl.date);
                if (dp == null) {
                    throw new Error('Invalid slot date (expected YYYY-MM-DD): ' + String(sl.date));
                }
                var slSkipHol = hasOwn.call(sl, 'skipRegularHolidays') ? toBool(sl.skipRegularHolidays) : ruleSkipHolidays;
                if (slSkipHol && holidayMap[dp.iso] === true) {
                    continue;
                }
                var slHasDelete = (hasOwn.call(sl, 'delete') && sl.delete != null && sl.delete !== '') || hasDefaultDelete;
                var slDelete = (hasOwn.call(sl, 'delete') && sl.delete != null && sl.delete !== '') ? toBool(sl.delete) : defaultDelete;
                var slHasTitle = (hasOwn.call(sl, 'title') && sl.title != null) || hasDefaultTitle;
                var slTitle = (hasOwn.call(sl, 'title') && sl.title != null) ? String(sl.title).trim() : defaultTitle;
                var slRawDeadline = pickProp(sl, ['bookingDeadlineMinutes', 'deadlineTime']);
                var slHasDeadline = false;
                var slDeadline = defaultDeadline;
                if (slRawDeadline !== undefined && slRawDeadline != null && slRawDeadline !== '') {
                    slDeadline = parseStrictNonNegIntClient(slRawDeadline, 'bookingDeadlineMinutes');
                    slHasDeadline = true;
                } else if (hasDefaultDeadline) {
                    slHasDeadline = true;
                }
                var slRawStop = pickProp(sl, ['paused', 'stop']);
                var slHasStop = (slRawStop !== undefined && slRawStop != null && slRawStop !== '') || hasDefaultStop;
                var slStop = (slRawStop !== undefined && slRawStop != null && slRawStop !== '') ? toBool(slRawStop) : defaultStop;
                var slHasCost = false;
                var slCost = null;
                if (isHotel) {
                    var slRawCost = pickProp(sl, ['nightlyRate', 'cost']);
                    if (slRawCost !== undefined && slRawCost != null && slRawCost !== '') {
                        slCost = parseStrictNonNegIntClient(slRawCost, 'nightlyRate');
                        slHasCost = true;
                    } else if (hasDefaultCost) {
                        slHasCost = true;
                        slCost = defaultCost;
                    }
                }
                var slHasCap = false;
                var slCap = null;
                var slRawCap = isHotel ? pickProp(sl, ['rooms', 'capacity']) : pickProp(sl, ['capacity']);
                if (slRawCap !== undefined && slRawCap != null && slRawCap !== '') {
                    slCap = parseStrictNonNegIntClient(slRawCap, isHotel ? 'rooms' : 'capacity');
                    slHasCap = true;
                } else if (hasDefaultCap) {
                    slHasCap = true;
                    slCap = defaultCap;
                }
                var slHasPub = false;
                var slPubInfo = null;
                var slPubRaw = undefined;
                if (hasAnyProp(sl, ['publishAt', 'publishingDate'])) {
                    slPubRaw = pickProp(sl, ['publishAt', 'publishingDate']);
                    slPubInfo = parsePublishingDateClient(slPubRaw);
                    slHasPub = true;
                } else if (hasDefaultPub) {
                    slPubInfo = defaultPubInfo;
                    slPubRaw = rawDefPub;
                    slHasPub = true;
                }

                var slotTimes = [];
                if (isHotel) {
                    slotTimes.push('00:00');
                } else {
                    var hasTimeVal = (typeof sl.time === 'string' && sl.time.trim() !== '');
                    var hasHourVal = (sl.hour != null && sl.hour !== '');
                    if (!hasTimeVal && !hasHourVal) {
                        if (slDelete || slHasStop || slHasCap || slHasPub || slHasTitle || slHasDeadline) {
                            var exDayList = existingByDate[dp.iso] || [];
                            for (var exD = 0; exD < exDayList.length; exD++) {
                                slotTimes.push(exDayList[exD].time);
                            }
                            if (slotTimes.length === 0) {
                                continue;
                            }
                        } else {
                            throw new Error('Each slot must include time (HH:MM) or hour.');
                        }
                    } else if (hasTimeVal) {
                        var mins = parseTimeMinutesClient(sl.time);
                        if (mins == null) {
                            throw new Error('Invalid slot time (expected HH:MM): ' + sl.time);
                        }
                        slotTimes.push(formatMinutesHHMM(mins));
                    } else {
                        var hr = parseInt(sl.hour, 10);
                        var mn = parseInt(sl.min != null ? sl.min : (sl.minute != null ? sl.minute : 0), 10);
                        if (isNaN(hr) || hr < 0 || hr > 23 || isNaN(mn) || mn < 0 || mn > 59) {
                            throw new Error('Invalid slot hour/min.');
                        }
                        slotTimes.push(formatMinutesHHMM((hr * 60) + mn));
                    }
                }

                if (!slDelete && !slHasCap && !slHasStop && !slHasPub && !slHasTitle && !slHasDeadline && !slHasCost) {
                    throw new Error('Each slot requires capacity >= 0 or a field to update.');
                }

                for (var stI = 0; stI < slotTimes.length; stI++) {
                    var pushedTime = slotTimes[stI];
                    upsertSlotInStore(slotStore, {
                        date: dp.iso,
                        time: pushedTime,
                        title: slTitle,
                        hasTitle: slHasTitle,
                        capacity: slCap,
                        hasCapacity: slHasCap,
                        cost: slCost,
                        hasCost: slHasCost,
                        deadlineTime: slDeadline,
                        hasDeadlineTime: slHasDeadline,
                        stop: slStop,
                        hasStop: slHasStop,
                        delete: slDelete,
                        hasDelete: slHasDelete,
                        hasPublishingDate: slHasPub,
                        publishingDateLabel: slHasPub ? slPubInfo.label : null,
                        publishingDateRaw: slPubRaw,
                        skipRegularHolidays: slSkipHol
                    });
                    if (!slDelete) {
                        var addedKey = dp.iso + ' ' + pushedTime;
                        if (existingByDateKeySet[addedKey] !== true) {
                            existingByDateKeySet[addedKey] = true;
                            if (!existingByDate[dp.iso]) existingByDate[dp.iso] = [];
                            existingByDate[dp.iso].push({ date: dp.iso, time: pushedTime });
                        }
                    }
                }
            }
            return;
        }

        var startDp = parseStrictDateParts(rulePayload.startDate);
        var endDp = parseStrictDateParts(rulePayload.endDate != null ? rulePayload.endDate : rulePayload.startDate);
        if (startDp == null || endDp == null) {
            throw new Error('startDate and endDate must be valid YYYY-MM-DD dates.');
        }
        if (endDp.utcMs < startDp.utcMs) {
            throw new Error('endDate must be on or after startDate.');
        }
        var daySpan = Math.round((endDp.utcMs - startDp.utcMs) / 86400000) + 1;
        if (daySpan > 90) {
            throw new Error('Date range cannot exceed 90 days.');
        }

        var weekdays;
        if (startDp.iso === endDp.iso) {
            if (
                rulePayload.weekdays == null
                || rulePayload.weekdays === ''
                || (Array.isArray(rulePayload.weekdays) && rulePayload.weekdays.length === 0)
            ) {
                weekdays = [startDp.weekday];
            } else {
                weekdays = normalizeWeekdaysClient(rulePayload.weekdays);
                if (weekdays.indexOf(startDp.weekday) === -1) {
                    weekdays = [startDp.weekday];
                }
            }
        } else {
            weekdays = normalizeWeekdaysClient(rulePayload.weekdays);
        }
        var excludeSet = {};
        if (Array.isArray(rulePayload.excludeDates)) {
            for (var eIdx = 0; eIdx < rulePayload.excludeDates.length; eIdx++) {
                var exDp = parseStrictDateParts(rulePayload.excludeDates[eIdx]);
                if (exDp == null) {
                    throw new Error('Invalid excludeDates entry: ' + String(rulePayload.excludeDates[eIdx]));
                }
                excludeSet[exDp.iso] = true;
            }
        }
        if (ruleSkipHolidays) {
            var holKeys = Object.keys(holidayMap);
            for (var hk = 0; hk < holKeys.length; hk++) {
                excludeSet[holKeys[hk]] = true;
            }
        }

        var targetDateIsos = [];
        for (var dOff = 0; dOff < daySpan; dOff++) {
            var curD = new Date(startDp.utcMs + (dOff * 86400000));
            var cIso = curD.getUTCFullYear()
                + '-' + String(curD.getUTCMonth() + 1).padStart(2, '0')
                + '-' + String(curD.getUTCDate()).padStart(2, '0');
            if (weekdays.indexOf(curD.getUTCDay()) !== -1 && excludeSet[cIso] !== true) {
                targetDateIsos.push(cIso);
            }
        }
        if (targetDateIsos.length === 0) {
            throw new Error('No schedule slots matched the given dates, weekdays, and exclusions.');
        }

        var breaks = [];
        if (Array.isArray(rulePayload.breakTimes)) {
            for (var bIdx = 0; bIdx < rulePayload.breakTimes.length; bIdx++) {
                var br = rulePayload.breakTimes[bIdx];
                if (br == null || typeof br !== 'object') {
                    continue;
                }
                var bs = parseTimeMinutesClient(br.start != null ? br.start : br.startTime);
                var be = parseTimeMinutesClient(br.end != null ? br.end : br.endTime);
                if (bs == null || be == null || be <= bs) {
                    throw new Error('Invalid breakTimes window.');
                }
                breaks.push({ start: bs, end: be });
            }
        }

        var hasAnyMutation = (defaultDelete || hasDefaultStop || hasDefaultCap || hasDefaultPub || hasDefaultTitle || hasDefaultDeadline || hasDefaultCost);

        function emitMatchingExisting(minMins, maxMins, maxExclusive) {
            var added = 0;
            for (var ti = 0; ti < targetDateIsos.length; ti++) {
                var tIso = targetDateIsos[ti];
                var dayExisting = existingByDate[tIso] || [];
                for (var ei = 0; ei < dayExisting.length; ei++) {
                    var exS = dayExisting[ei];
                    var exTimeNorm = (typeof exS.time === 'string' && exS.time.trim() !== '') ? exS.time.trim() : '00:00';
                    var sMin = parseTimeMinutesClient(exTimeNorm);
                    if (sMin == null) continue;
                    if (minMins != null && sMin < minMins) continue;
                    if (maxMins != null && (maxExclusive ? (sMin >= maxMins) : (sMin > maxMins))) continue;
                    var inBrk = false;
                    for (var bi = 0; bi < breaks.length; bi++) {
                        if (sMin >= breaks[bi].start && sMin < breaks[bi].end) {
                            inBrk = true;
                            break;
                        }
                    }
                    if (inBrk) continue;
                    upsertSlotInStore(slotStore, {
                        date: tIso,
                        time: exTimeNorm,
                        title: defaultTitle,
                        hasTitle: hasDefaultTitle,
                        capacity: defaultCap,
                        hasCapacity: hasDefaultCap,
                        cost: defaultCost,
                        hasCost: hasDefaultCost,
                        deadlineTime: defaultDeadline,
                        hasDeadlineTime: hasDefaultDeadline,
                        stop: defaultStop,
                        hasStop: hasDefaultStop,
                        delete: defaultDelete,
                        hasDelete: hasDefaultDelete,
                        hasPublishingDate: hasDefaultPub,
                        publishingDateLabel: hasDefaultPub ? defaultPubInfo.label : null,
                        publishingDateRaw: hasDefaultPub ? rawDefPub : undefined,
                        skipRegularHolidays: ruleSkipHolidays
                    });
                    added++;
                }
            }
            return added;
        }

        var times = [];
        if (isHotel) {
            if (defaultDelete || !hasDefaultCap) {
                if (!hasAnyMutation) {
                    throw new Error('capacity (>= 0) is required.');
                }
                if (emitMatchingExisting(null, null, false) === 0) {
                    throw new Error('No existing schedule slots matched the given dates.');
                }
                return;
            }
            times.push('00:00');
        } else {
            var startTimeStr = (typeof rulePayload.startTime === 'string') ? rulePayload.startTime.trim() : '';
            var endTimeStr = (typeof rulePayload.endTime === 'string') ? rulePayload.endTime.trim() : '';
            var hasTimeRange = (startTimeStr !== '' || endTimeStr !== '');
            var hasInterval = (
                (hasOwn.call(rulePayload, 'intervalMinutes') && rulePayload.intervalMinutes != null && rulePayload.intervalMinutes !== '')
                || (hasOwn.call(rulePayload, 'slotIntervalMinutes') && rulePayload.slotIntervalMinutes != null && rulePayload.slotIntervalMinutes !== '')
            );

            if (!hasTimeRange) {
                if (!hasAnyMutation) {
                    throw new Error('startTime and endTime must be valid HH:MM strings with endTime >= startTime.');
                }
                if (emitMatchingExisting(null, null, false) === 0) {
                    throw new Error('No existing schedule slots matched the given dates.');
                }
                return;
            }

            var stMin = parseTimeMinutesClient(startTimeStr);
            var enMin = parseTimeMinutesClient(endTimeStr !== '' ? endTimeStr : startTimeStr);
            if (stMin == null || enMin == null || enMin < stMin) {
                throw new Error('startTime and endTime must be valid HH:MM strings with endTime >= startTime.');
            }

            var isModifyOnly = (defaultDelete || !hasDefaultCap);
            var preferExisting = !hasInterval && (isModifyOnly || (hasDefaultCap && defaultCap === 0) || (hasDefaultStop && defaultStop === true));
            if (preferExisting) {
                var matchedCount = emitMatchingExisting(stMin, enMin, enMin > stMin);
                if (matchedCount > 0) {
                    return;
                }
                if (isModifyOnly) {
                    throw new Error('No existing schedule slots matched the specified date and time range.');
                }
            }

            if (!hasDefaultCap) {
                throw new Error('capacity (>= 0) is required.');
            }

            var rawInterval = rulePayload.intervalMinutes != null
                ? rulePayload.intervalMinutes
                : (rulePayload.slotIntervalMinutes != null ? rulePayload.slotIntervalMinutes : 60);
            var interval = parseStrictNonNegIntClient(rawInterval, 'intervalMinutes');
            if (interval < 1 || interval > 1440) {
                throw new Error('intervalMinutes must be between 1 and 1440.');
            }
            var candidates = [];
            if (stMin === enMin) {
                candidates.push(stMin);
            } else {
                for (var tMin = stMin; (tMin + interval) <= enMin; tMin += interval) {
                    candidates.push(tMin);
                }
                if (candidates.length === 0) {
                    candidates.push(stMin);
                }
            }
            for (var cIdx = 0; cIdx < candidates.length; cIdx++) {
                var cand = candidates[cIdx];
                var slotEnd = cand + interval;
                var isBreak = false;
                for (var kIdx = 0; kIdx < breaks.length; kIdx++) {
                    if (cand < breaks[kIdx].end && slotEnd > breaks[kIdx].start) {
                        isBreak = true;
                        break;
                    }
                }
                if (!isBreak) {
                    times.push(formatMinutesHHMM(cand));
                }
            }
        }

        if (times.length === 0) {
            throw new Error('No time slots remain after breakTimes filtering.');
        }

        for (var dIdx = 0; dIdx < targetDateIsos.length; dIdx++) {
            var curIso = targetDateIsos[dIdx];
            for (var tmIdx = 0; tmIdx < times.length; tmIdx++) {
                upsertSlotInStore(slotStore, {
                    date: curIso,
                    time: times[tmIdx],
                    title: defaultTitle,
                    hasTitle: hasDefaultTitle,
                    capacity: defaultCap,
                    hasCapacity: hasDefaultCap,
                    cost: defaultCost,
                    hasCost: hasDefaultCost,
                    deadlineTime: defaultDeadline,
                    hasDeadlineTime: hasDefaultDeadline,
                    stop: defaultStop,
                    hasStop: hasDefaultStop,
                    delete: defaultDelete,
                    hasDelete: hasDefaultDelete,
                    hasPublishingDate: hasDefaultPub,
                    publishingDateLabel: hasDefaultPub ? defaultPubInfo.label : null,
                    publishingDateRaw: hasDefaultPub ? rawDefPub : undefined,
                    skipRegularHolidays: ruleSkipHolidays
                });
            }
        }
    }

    function resolveScheduleConflictPolicy(parsedData) {
        var resolved = null;
        var items = Array.isArray(parsedData) ? parsedData : [parsedData];
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            if (!item || typeof item !== 'object' || Array.isArray(item)) continue;
            if (!Object.prototype.hasOwnProperty.call(item, 'conflictPolicy') || item.conflictPolicy == null || item.conflictPolicy === '') {
                continue;
            }
            var cp = String(item.conflictPolicy).trim().toLowerCase();
            if (cp !== 'skip_booked' && cp !== 'error') {
                throw new Error('Invalid conflictPolicy: must be "skip_booked" or "error".');
            }
            if (resolved !== null && resolved !== cp) {
                throw new Error('Conflicting conflictPolicy values in schedule rules.');
            }
            resolved = cp;
        }
        return resolved || 'skip_booked';
    }

    function resolveExplicitOverwriteExisting(parsedData) {
        var resolved = null;
        var items = Array.isArray(parsedData) ? parsedData : [parsedData];
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            if (!item || typeof item !== 'object' || Array.isArray(item)) continue;
            if (!Object.prototype.hasOwnProperty.call(item, 'overwriteExisting') || item.overwriteExisting === undefined || item.overwriteExisting === null || item.overwriteExisting === '') {
                continue;
            }
            var val = toBool(item.overwriteExisting);
            if (resolved !== null && resolved !== val) {
                throw new Error('Conflicting overwriteExisting values in schedule rules.');
            }
            resolved = val;
        }
        return resolved;
    }

    function getWeekdayShortLabel(wd) {
        var keys = [
            ['weekdaySun', 'Sun'],
            ['weekdayMon', 'Mon'],
            ['weekdayTue', 'Tue'],
            ['weekdayWed', 'Wed'],
            ['weekdayThu', 'Thu'],
            ['weekdayFri', 'Fri'],
            ['weekdaySat', 'Sat']
        ];
        var idx = parseInt(wd, 10);
        if (idx >= 0 && idx <= 6) {
            return t(keys[idx][0], keys[idx][1]);
        }
        return String(wd);
    }

    function expandWeeklyTemplatesClient(rawTemplates, calType, existingTplList) {
        if (calType !== 'day') {
            throw new Error('Weekly schedule templates are only supported on Day calendars.');
        }
        if (!Array.isArray(rawTemplates) || rawTemplates.length === 0) {
            throw new Error('weeklyTemplates must be a non-empty array.');
        }
        var hasOwn = Object.prototype.hasOwnProperty;
        var list = [];
        var indexByKey = {};
        var existingByWeekday = {};
        var existingSeenByWeekday = {};
        if (Array.isArray(existingTplList)) {
            for (var exIdx = 0; exIdx < existingTplList.length; exIdx++) {
                var exTpl = existingTplList[exIdx];
                if (!exTpl || exTpl.weekday == null) continue;
                var exWk = parseInt(exTpl.weekday, 10);
                var exHr = exTpl.hour != null ? parseInt(exTpl.hour, 10) : parseInt(String(exTpl.time || '0:0').split(':')[0], 10);
                var exMn = exTpl.min != null ? parseInt(exTpl.min, 10) : parseInt(String(exTpl.time || '0:0').split(':')[1], 10);
                if (isNaN(exWk) || isNaN(exHr) || isNaN(exMn)) continue;
                var exKey = exWk + '|' + exHr + '|' + exMn;
                if (existingSeenByWeekday[exKey]) continue;
                existingSeenByWeekday[exKey] = true;
                if (!existingByWeekday[exWk]) existingByWeekday[exWk] = [];
                existingByWeekday[exWk].push({
                    hour: exHr,
                    min: exMn,
                    time: String(exHr).padStart(2, '0') + ':' + String(exMn).padStart(2, '0')
                });
            }
        }

        for (var i = 0; i < rawTemplates.length; i++) {
            var tpl = rawTemplates[i];
            if (tpl == null || typeof tpl !== 'object' || Array.isArray(tpl)) {
                throw new Error('Each weeklyTemplates entry must be an object.');
            }

            var weekdays;
            if (hasOwn.call(tpl, 'weekdays') && tpl.weekdays != null && tpl.weekdays !== '') {
                weekdays = normalizeWeekdaysClient(tpl.weekdays);
            } else if (hasOwn.call(tpl, 'weekday') && tpl.weekday != null && tpl.weekday !== '') {
                weekdays = normalizeWeekdaysClient([tpl.weekday]);
            } else {
                throw new Error('Each weeklyTemplates entry must specify weekday (0-6) or weekdays ([0-6]).');
            }

            var hasTitle = hasOwn.call(tpl, 'title') && tpl.title != null;
            var title = hasTitle ? String(tpl.title).trim() : '';
            var hasCapacity = hasOwn.call(tpl, 'capacity') && tpl.capacity != null && tpl.capacity !== '';
            var capacity = hasCapacity ? parseStrictNonNegIntClient(tpl.capacity, 'capacity') : 1;
            var rawDead = pickProp(tpl, ['deadlineTime', 'bookingDeadlineMinutes']);
            var hasDeadlineTime = rawDead !== undefined && rawDead != null && rawDead !== '';
            var deadlineTime = hasDeadlineTime ? parseStrictNonNegIntClient(rawDead, 'deadlineTime') : 0;
            var rawStop = pickProp(tpl, ['paused', 'stop']);
            var hasStop = rawStop !== undefined && rawStop != null && rawStop !== '';
            var stop = hasStop ? toBool(rawStop) : false;
            var hasDelete = hasOwn.call(tpl, 'delete') && tpl.delete != null && tpl.delete !== '';
            var isDelete = hasDelete ? toBool(tpl.delete) : false;

            var timePairs = [];
            var seenTime = {};
            var addTimePair = function (hr, mn) {
                var tStr = String(hr).padStart(2, '0') + ':' + String(mn).padStart(2, '0');
                if (!seenTime[tStr]) {
                    seenTime[tStr] = true;
                    timePairs.push({ hour: hr, min: mn, time: tStr });
                }
            };
            var targetSlots = [];

            if (hasOwn.call(tpl, 'times') && tpl.times != null) {
                if (!Array.isArray(tpl.times) || tpl.times.length === 0) {
                    throw new Error('weeklyTemplates[].times must be a non-empty array of HH:MM strings.');
                }
                for (var ti = 0; ti < tpl.times.length; ti++) {
                    var tMins = parseTimeMinutesClient(tpl.times[ti]);
                    if (tMins == null) {
                        throw new Error('Invalid time in weeklyTemplates[].times: ' + String(tpl.times[ti]));
                    }
                    addTimePair(Math.floor(tMins / 60), tMins % 60);
                }
            } else if (hasOwn.call(tpl, 'time') && tpl.time != null && tpl.time !== '') {
                var oneMins = parseTimeMinutesClient(tpl.time);
                if (oneMins == null) {
                    throw new Error('Invalid time in weeklyTemplates[].time: ' + String(tpl.time));
                }
                addTimePair(Math.floor(oneMins / 60), oneMins % 60);
            } else if (typeof tpl.startTime === 'string' && tpl.startTime.trim() !== '') {
                var stMin = parseTimeMinutesClient(tpl.startTime);
                var endStr = (typeof tpl.endTime === 'string' && tpl.endTime.trim() !== '') ? tpl.endTime.trim() : tpl.startTime.trim();
                var enMin = parseTimeMinutesClient(endStr);
                if (stMin == null || enMin == null) {
                    throw new Error('Invalid startTime/endTime in weeklyTemplates[].');
                }
                if (enMin < stMin) {
                    throw new Error('weeklyTemplates[].endTime must be on or after startTime.');
                }
                var rawInt = pickProp(tpl, ['intervalMinutes', 'slotIntervalMinutes']);
                var interval = (rawInt !== undefined && rawInt != null && rawInt !== '')
                    ? parseStrictNonNegIntClient(rawInt, 'intervalMinutes')
                    : 60;
                if (interval < 1 || interval > 1440) {
                    throw new Error('intervalMinutes must be between 1 and 1440.');
                }
                var breaks = [];
                if (Array.isArray(tpl.breakTimes)) {
                    for (var bi = 0; bi < tpl.breakTimes.length; bi++) {
                        var br = tpl.breakTimes[bi];
                        if (!br || typeof br !== 'object') continue;
                        var bs = parseTimeMinutesClient(br.start != null ? br.start : br.startTime);
                        var be = parseTimeMinutesClient(br.end != null ? br.end : br.endTime);
                        if (bs == null || be == null || be <= bs) {
                            throw new Error('Invalid breakTimes entry in weeklyTemplates[].');
                        }
                        breaks.push({ start: bs, end: be });
                    }
                }
                var candidates = [];
                if (stMin === enMin) {
                    candidates.push(stMin);
                } else {
                    for (var cMin = stMin; (cMin + interval) <= enMin; cMin += interval) {
                        candidates.push(cMin);
                    }
                    if (candidates.length === 0) candidates.push(stMin);
                }
                for (var ci = 0; ci < candidates.length; ci++) {
                    var cand = candidates[ci];
                    var slotEnd = cand + interval;
                    var inBreak = false;
                    for (var bChk = 0; bChk < breaks.length; bChk++) {
                        if (cand < breaks[bChk].end && slotEnd > breaks[bChk].start) {
                            inBreak = true;
                            break;
                        }
                    }
                    if (!inBreak) {
                        addTimePair(Math.floor(cand / 60), cand % 60);
                    }
                }
            } else if (hasOwn.call(tpl, 'hour') && tpl.hour != null && tpl.hour !== '') {
                var hr = parseStrictNonNegIntClient(tpl.hour, 'hour');
                var rawMn = hasOwn.call(tpl, 'min') ? tpl.min : (hasOwn.call(tpl, 'minute') ? tpl.minute : 0);
                var mn = (rawMn != null && rawMn !== '') ? parseStrictNonNegIntClient(rawMn, 'min') : 0;
                if (hr > 23 || mn > 59) {
                    throw new Error('hour (0-23) and min (0-59) must be valid integers.');
                }
                addTimePair(hr, mn);
            } else {
                var hasModProp = hasTitle || hasCapacity || hasDeadlineTime || hasStop || hasDelete;
                if (!hasModProp) {
                    throw new Error('Each weeklyTemplates entry must specify time, times, or startTime.');
                }
                for (var exWi = 0; exWi < weekdays.length; exWi++) {
                    var exWkTarget = weekdays[exWi];
                    var exListForWk = existingByWeekday[exWkTarget];
                    if (Array.isArray(exListForWk) && exListForWk.length > 0) {
                        for (var exPi = 0; exPi < exListForWk.length; exPi++) {
                            targetSlots.push({
                                weekday: exWkTarget,
                                hour: exListForWk[exPi].hour,
                                min: exListForWk[exPi].min,
                                time: exListForWk[exPi].time
                            });
                        }
                    }
                }
                if (targetSlots.length === 0) {
                    throw new Error('No existing weekly templates matched the specified weekday(s).');
                }
            }

            if (targetSlots.length === 0) {
                if (timePairs.length === 0) {
                    throw new Error('No weekly template times matched the specified range and breakTimes.');
                }
                for (var wi = 0; wi < weekdays.length; wi++) {
                    var wk = weekdays[wi];
                    for (var pi = 0; pi < timePairs.length; pi++) {
                        targetSlots.push({
                            weekday: wk,
                            hour: timePairs[pi].hour,
                            min: timePairs[pi].min,
                            time: timePairs[pi].time
                        });
                    }
                }
            }

            for (var tsIdx = 0; tsIdx < targetSlots.length; tsIdx++) {
                var ts = targetSlots[tsIdx];
                var key = ts.weekday + '|' + ts.hour + '|' + ts.min;
                if (Object.prototype.hasOwnProperty.call(indexByKey, key)) {
                    var existIdx = indexByKey[key];
                    var cur = list[existIdx];
                    if (hasDelete) { cur.delete = isDelete; cur.hasDelete = true; }
                    if (hasTitle) { cur.title = title; cur.hasTitle = true; }
                    if (hasCapacity) { cur.capacity = capacity; cur.hasCapacity = true; }
                    if (hasDeadlineTime) { cur.deadlineTime = deadlineTime; cur.hasDeadlineTime = true; }
                    if (hasStop) { cur.stop = stop; cur.hasStop = true; }
                } else {
                    indexByKey[key] = list.length;
                    list.push({
                        weekday: ts.weekday,
                        hour: ts.hour,
                        min: ts.min,
                        time: ts.time,
                        title: title,
                        hasTitle: hasTitle,
                        capacity: capacity,
                        hasCapacity: hasCapacity,
                        deadlineTime: deadlineTime,
                        hasDeadlineTime: hasDeadlineTime,
                        stop: stop,
                        hasStop: hasStop,
                        delete: isDelete,
                        hasDelete: hasDelete
                    });
                    if (list.length > 500) {
                        throw new Error('Total weekly template slots cannot exceed 500.');
                    }
                }
            }
        }
        return list;
    }

    function buildPreviewRows(parsedData, calState, overwriteExisting) {
        if (parsedData == null || typeof parsedData !== 'object') {
            throw new Error('JSON must be an object or an array of slots.');
        }

        var calType = (calState != null && calState.calendar != null && calState.calendar.type)
            ? calState.calendar.type
            : 'day';
        var isHotel = (calType === 'hotel');
        var existingList = (calState != null && Array.isArray(calState.schedules)) ? calState.schedules : [];
        var existingMap = {};
        for (var sIdx = 0; sIdx < existingList.length; sIdx++) {
            var ex = existingList[sIdx];
            var exTime = (typeof ex.time === 'string' && ex.time.trim() !== '') ? ex.time.trim() : '00:00';
            existingMap[ex.date + ' ' + exTime] = ex;
        }
        var existingTplMap = {};
        var existingTplList = (calState != null && Array.isArray(calState.weeklyTemplates)) ? calState.weeklyTemplates : [];
        for (var tIdx = 0; tIdx < existingTplList.length; tIdx++) {
            var exTpl = existingTplList[tIdx];
            if (!exTpl || exTpl.weekday == null) continue;
            var tHr = exTpl.hour != null ? parseInt(exTpl.hour, 10) : parseInt(String(exTpl.time || '0:0').split(':')[0], 10);
            var tMn = exTpl.min != null ? parseInt(exTpl.min, 10) : parseInt(String(exTpl.time || '0:0').split(':')[1], 10);
            existingTplMap[parseInt(exTpl.weekday, 10) + '|' + tHr + '|' + tMn] = exTpl;
        }
        var holidayMap = {};
        if (calState != null && Array.isArray(calState.regularHolidays)) {
            for (var hIdx = 0; hIdx < calState.regularHolidays.length; hIdx++) {
                holidayMap[calState.regularHolidays[hIdx]] = true;
            }
        }

        if (typeof overwriteExisting !== 'boolean') {
            var resolvedOverwrite = resolveExplicitOverwriteExisting(parsedData);
            overwriteExisting = (resolvedOverwrite !== null) ? resolvedOverwrite : true;
        }
        var conflictPolicy = resolveScheduleConflictPolicy(parsedData);
        var isRuleArray = false;
        var payload = null;
        var slotStore = { list: [], indexByKey: {} };
        var hasOwn = Object.prototype.hasOwnProperty;
        var hasWeeklyTemplatesInput = false;
        var hasDateScheduleInput = false;
        var expandedTemplates = [];
        var rawWeeklyTemplates = [];

        if (Array.isArray(parsedData)) {
            if (parsedData.length === 0) {
                throw new Error('slots array cannot be empty.');
            }
            var hasRuleEntry = false;
            var hasWeeklyEntry = false;
            var dateRuleEntries = [];
            var rawSlotEntries = [];
            for (var chkIdx = 0; chkIdx < parsedData.length; chkIdx++) {
                var entry = parsedData[chkIdx];
                if (entry == null || typeof entry !== 'object' || Array.isArray(entry)) {
                    throw new Error('Each schedule rule entry must be an object.');
                }
                var entryHasWeekly = hasOwn.call(entry, 'weeklyTemplates') && entry.weeklyTemplates != null;
                var entryHasDateRule = (
                    (hasOwn.call(entry, 'slots') && entry.slots != null)
                    || (hasOwn.call(entry, 'startDate') && entry.startDate != null && String(entry.startDate).trim() !== '')
                    || (hasOwn.call(entry, 'endDate') && entry.endDate != null && String(entry.endDate).trim() !== '')
                );
                if (entryHasWeekly) {
                    hasWeeklyEntry = true;
                    if (!Array.isArray(entry.weeklyTemplates) || entry.weeklyTemplates.length === 0) {
                        throw new Error('weeklyTemplates must be a non-empty array.');
                    }
                    for (var wtArrIdx = 0; wtArrIdx < entry.weeklyTemplates.length; wtArrIdx++) {
                        rawWeeklyTemplates.push(entry.weeklyTemplates[wtArrIdx]);
                    }
                }
                if (entryHasDateRule) {
                    hasRuleEntry = true;
                    dateRuleEntries.push(entry);
                } else if (!entryHasWeekly) {
                    rawSlotEntries.push(entry);
                }
            }
            if (hasWeeklyEntry) {
                hasWeeklyTemplatesInput = true;
                expandedTemplates = expandWeeklyTemplatesClient(rawWeeklyTemplates, calType, existingTplList);
            }
            if (hasRuleEntry || rawSlotEntries.length > 0 || !hasWeeklyEntry) {
                hasDateScheduleInput = true;
                isRuleArray = hasRuleEntry || hasWeeklyEntry;
                if (hasRuleEntry) {
                    for (var ruleIdx = 0; ruleIdx < dateRuleEntries.length; ruleIdx++) {
                        expandScheduleRuleToRawSlots(dateRuleEntries[ruleIdx], calType, holidayMap, existingList, slotStore);
                    }
                    if (rawSlotEntries.length > 0) {
                        expandScheduleRuleToRawSlots({ slots: rawSlotEntries }, calType, holidayMap, existingList, slotStore);
                    }
                } else if (hasWeeklyEntry) {
                    expandScheduleRuleToRawSlots({ slots: rawSlotEntries }, calType, holidayMap, existingList, slotStore);
                } else {
                    payload = { slots: rawSlotEntries };
                    expandScheduleRuleToRawSlots(payload, calType, holidayMap, existingList, slotStore);
                }
            } else {
                isRuleArray = true;
            }
        } else {
            hasWeeklyTemplatesInput = hasOwn.call(parsedData, 'weeklyTemplates') && parsedData.weeklyTemplates != null;
            hasDateScheduleInput = (
                Array.isArray(parsedData.slots)
                || (typeof parsedData.startDate === 'string' && parsedData.startDate.trim() !== '')
                || (typeof parsedData.endDate === 'string' && parsedData.endDate.trim() !== '')
            );
            if (hasWeeklyTemplatesInput) {
                expandedTemplates = expandWeeklyTemplatesClient(parsedData.weeklyTemplates, calType, existingTplList);
                if (Array.isArray(parsedData.weeklyTemplates)) {
                    rawWeeklyTemplates = parsedData.weeklyTemplates.slice();
                }
            }
            if (hasDateScheduleInput || !hasWeeklyTemplatesInput) {
                payload = Object.assign({}, parsedData);
                expandScheduleRuleToRawSlots(payload, calType, holidayMap, existingList, slotStore);
            } else {
                payload = Object.assign({}, parsedData);
            }
        }

        var rawSlots = slotStore.list;
        if (rawSlots.length === 0 && expandedTemplates.length === 0) {
            throw new Error('No slots matched the specified schedule rules.');
        }

        var normalizedSlots = [];
        var rows = [];
        var counts = { total: 0, create: 0, update: 0, delete: 0, protectedBooked: 0, skip: 0 };
        var distinctDates = {};

        for (var wtIdx = 0; wtIdx < expandedTemplates.length; wtIdx++) {
            var tplItem = expandedTemplates[wtIdx];
            var tplMapKey = tplItem.weekday + '|' + tplItem.hour + '|' + tplItem.min;
            var existingTpl = Object.prototype.hasOwnProperty.call(existingTplMap, tplMapKey) ? existingTplMap[tplMapKey] : null;
            var tplActionStatus = 'create';
            if (existingTpl != null) {
                if (tplItem.delete === true) {
                    tplActionStatus = 'delete';
                    counts.delete++;
                } else if (overwriteExisting) {
                    tplActionStatus = 'update';
                    counts.update++;
                } else {
                    tplActionStatus = 'skip';
                    counts.skip++;
                }
            } else {
                if (tplItem.delete === true) {
                    tplActionStatus = 'skip';
                    counts.skip++;
                } else {
                    counts.create++;
                }
            }
            counts.total++;
            var tplWdLabel = getWeekdayShortLabel(tplItem.weekday);
            var tplDispTitle = tplItem.hasTitle ? tplItem.title : (existingTpl ? (existingTpl.title || '') : '');
            var tplDispCap = tplItem.hasCapacity ? tplItem.capacity : (existingTpl && existingTpl.capacity != null ? existingTpl.capacity : 1);
            var tplDispDeadline = tplItem.hasDeadlineTime ? tplItem.deadlineTime : (existingTpl && existingTpl.deadlineTime != null ? existingTpl.deadlineTime : 0);
            var tplDispStop = tplItem.hasStop ? tplItem.stop : (existingTpl ? Boolean(existingTpl.paused || existingTpl.stop === true || existingTpl.stop === 'true') : false);
            rows.push({
                isWeeklyTemplate: true,
                weekday: tplItem.weekday,
                weekdayLabel: tplWdLabel,
                date: tplWdLabel,
                time: tplItem.time,
                title: tplDispTitle,
                capacity: tplDispCap,
                cost: null,
                deadlineTime: tplDispDeadline,
                stop: tplDispStop,
                publishingDateDisplay: '-',
                actionStatus: tplActionStatus,
                bookedCount: 0
            });
        }

        for (var rIdx = 0; rIdx < rawSlots.length; rIdx++) {
            var slot = rawSlots[rIdx];
            var slotKey = slot.date + ' ' + slot.time;
            distinctDates[slot.date] = true;

            var wireSlot = { date: slot.date };
            if (isHotel) {
                if (slot.hasCapacity) wireSlot.rooms = slot.capacity;
                if (slot.hasCost) wireSlot.nightlyRate = slot.cost;
            } else {
                wireSlot.time = slot.time;
                if (slot.hasCapacity) wireSlot.capacity = slot.capacity;
                if (slot.hasTitle) wireSlot.title = slot.title;
                if (slot.hasDeadlineTime) wireSlot.bookingDeadlineMinutes = slot.deadlineTime;
            }
            if (slot.hasStop) wireSlot.paused = slot.stop;
            if (slot.delete) wireSlot.delete = true;
            if (slot.hasPublishingDate) wireSlot.publishAt = slot.publishingDateRaw;
            if (slot.skipRegularHolidays) wireSlot.skipRegularHolidays = true;
            normalizedSlots.push(wireSlot);

            var existing = Object.prototype.hasOwnProperty.call(existingMap, slotKey) ? existingMap[slotKey] : null;
            var actionStatus = 'create';
            var bookedCount = 0;
            if (existing != null) {
                bookedCount = parseInt(existing.bookedCount, 10) || 0;
                if (bookedCount > 0) {
                    actionStatus = 'protected';
                    counts.protectedBooked++;
                } else if (slot.delete === true) {
                    actionStatus = 'delete';
                    counts.delete++;
                } else if (overwriteExisting) {
                    actionStatus = 'update';
                    counts.update++;
                } else {
                    actionStatus = 'skip';
                    counts.skip++;
                }
            } else {
                if (slot.delete === true) {
                    actionStatus = 'skip';
                    counts.skip++;
                } else if (!slot.hasCapacity) {
                    throw new Error((isHotel ? 'rooms' : 'capacity') + ' (>= 0) is required when creating new schedule slots.');
                } else {
                    counts.create++;
                }
            }
            counts.total++;
            var existingCap = isHotel ? (existing ? (existing.rooms != null ? existing.rooms : existing.capacity) : '') : (existing ? existing.capacity : '');
            var existingCost = isHotel ? (existing ? (existing.nightlyRate != null ? existing.nightlyRate : existing.cost) : 0) : 0;
            var existingDeadline = existing ? (existing.bookingDeadlineMinutes != null ? existing.bookingDeadlineMinutes : existing.deadlineTime) : 0;
            var existingPaused = existing ? (existing.paused !== undefined ? !!existing.paused : !!existing.stop) : false;
            var existingPub = existing ? (existing.publishAt != null ? existing.publishAt : existing.publishingDate) : null;
            var displayTitle = slot.hasTitle ? slot.title : (existing ? (existing.title || '') : '');
            var displayCap = slot.hasCapacity ? slot.capacity : existingCap;
            var displayCost = isHotel
                ? (slot.hasCost ? slot.cost : (existingCost != null ? existingCost : 0))
                : null;
            var displayDeadline = slot.hasDeadlineTime ? slot.deadlineTime : (existingDeadline != null ? existingDeadline : 0);
            var displayStop = slot.hasStop ? slot.stop : existingPaused;
            var displayPub = slot.hasPublishingDate
                ? slot.publishingDateLabel
                : (existingPub ? existingPub : '-');
            rows.push({
                isWeeklyTemplate: false,
                date: slot.date,
                time: slot.time,
                title: displayTitle,
                capacity: displayCap,
                cost: displayCost,
                deadlineTime: displayDeadline,
                stop: displayStop,
                publishingDateDisplay: displayPub,
                actionStatus: actionStatus,
                bookedCount: bookedCount
            });
        }

        var distinctDateCount = Object.keys(distinctDates).length;
        if (!isPaidPlan(calState) && distinctDateCount > 1) {
            throw new Error(t('freePlanSingleDayError', 'Free plan allows single-day schedule generation only. Limit dates to one day or upgrade to a paid plan.'));
        }

        if (isRuleArray) {
            payload = {
                overwriteExisting: overwriteExisting,
                conflictPolicy: conflictPolicy
            };
            if (normalizedSlots.length > 0) {
                payload.slots = normalizedSlots;
            }
            if (hasWeeklyTemplatesInput) {
                payload.weeklyTemplates = rawWeeklyTemplates;
            }
        } else {
            if (!isHotel) {
                payload = stripScheduleCostForDay(payload);
            }
            payload.overwriteExisting = overwriteExisting;
            payload.conflictPolicy = conflictPolicy;
        }
        return {
            payload: payload,
            rows: rows,
            counts: counts,
            calType: calType,
            distinctDateCount: distinctDateCount,
            hasDateSlots: rawSlots.length > 0,
            hasWeeklyTemplates: expandedTemplates.length > 0,
            conflictPolicy: conflictPolicy
        };
    }

    // -------------------------------------------------------------------------
    // Dashboard UI: Launch Buttons, Onboarding Tooltip, Disabled Popover & Modal
    // -------------------------------------------------------------------------
    var uiState = {
        mounted: false,
        calendars: [],
        activeCalendarKey: 0,
        calendarState: null,
        lastPreview: null,
        lastTriggeredBtn: null,
        availableEngines: [],
        activeEngine: null,
        hasWebMcp: false
    };

    var domRefs = {
        toolbarBtn: null,
        onboardingTip: null,
        disabledPopover: null,
        modalBackdrop: null,
        modal: null,
        modalHelpPopover: null,
        engineBar: null,
        engineSelect: null,
        calMeta: null,
        envBanner: null,
        promptTextarea: null,
        copyBtn: null,
        jsonTextarea: null,
        overwriteCheck: null,
        previewBtn: null,
        errorBox: null,
        previewSection: null,
        previewSummary: null,
        weeklyNote: null,
        previewTbody: null,
        confirmCheck: null,
        applyBtn: null,
        resultBox: null
    };

    function el(tag, className, text) {
        var node = documentObj.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text != null) {
            node.textContent = text;
        }
        return node;
    }

    function createLaunchButton(id, featureKey) {
        var btn = el('button', 'bp-ai-admin-launch-btn' + (isEnabled ? '' : ' is-disabled'), null);
        btn.type = 'button';
        btn.id = id;
        if (featureKey) {
            btn.dataset.feature = featureKey;
        }
        if (!isEnabled) {
            btn.setAttribute('aria-label', t('buttonLabel', 'AI Assistant') + ' (' + t('offBadge', 'OFF') + ')');
        }
        var icon = el('span', 'material-icons bp-ai-admin-btn-icon', 'auto_awesome');
        icon.setAttribute('aria-hidden', 'true');
        var label = el('span', 'bp-ai-admin-btn-label', t('buttonLabel', 'AI Assistant'));
        btn.appendChild(icon);
        btn.appendChild(label);
        if (!isEnabled) {
            btn.appendChild(el('span', 'bp-ai-admin-off-badge', t('offBadge', 'OFF')));
        }
        btn.addEventListener('click', function (ev) {
            ev.preventDefault();
            onLaunchButtonClick(btn);
        });
        return btn;
    }

    function getVisibleTabLaunchBtn() {
        var tabFrame = documentObj.getElementById('tabFrame');
        if (tabFrame == null || tabFrame.classList.contains('hidden_panel')) {
            return null;
        }
        var btns = tabFrame.querySelectorAll('button.bp-ai-admin-launch-btn');
        for (var i = 0; i < btns.length; i++) {
            var b = btns[i];
            var panel = b.closest('#contentPanel > div');
            if (panel && panel.classList.contains('hidden_panel')) {
                continue;
            }
            var rect = b.getBoundingClientRect();
            if (rect.width > 0 && rect.height > 0) {
                return b;
            }
        }
        return null;
    }

    function detectActiveFeature() {
        var matched = Object.keys(features).find(function (key) {
            if (isUsersPage() && !isUserFeatureKey(key)) {
                return false;
            }
            if (!isUsersPage() && isUserFeatureKey(key)) {
                return false;
            }
            var spec = features[key];
            if (Array.isArray(spec.links)) {
                return spec.links.some(function (lid) {
                    return documentObj.querySelector('#' + lid + '.active') != null;
                });
            }
            return documentObj.querySelector('#' + spec.link + '.active') != null;
        });
        return matched || (isUsersPage() ? 'userFormFields' : 'schedules');
    }

    function persistOnboardingDismissed() {
        onboardingDismissed = true;
        config.onboardingDismissed = true;
        writeLocalDismissed(true);
        callAdminApi('/onboarding', 'POST', null, { dismissed: true });
    }

    function hideOnboardingTooltip(saveFlag) {
        if (domRefs.onboardingTip != null) {
            domRefs.onboardingTip.classList.add('hidden_panel');
        }
        if (saveFlag === true) {
            persistOnboardingDismissed();
        }
    }

    function positionFloatingNearButton(floatingEl, anchorBtn) {
        if (floatingEl == null || anchorBtn == null) {
            return;
        }
        var vw = windowObj.innerWidth || documentObj.documentElement.clientWidth || 1024;
        if (vw <= 640) {
            floatingEl.style.top = '';
            floatingEl.style.left = '';
            floatingEl.style.right = '';
            floatingEl.classList.add('is-mobile-centered');
            return;
        }
        floatingEl.classList.remove('is-mobile-centered');
        var rect = anchorBtn.getBoundingClientRect();
        var boxWidth = Math.min(340, vw - 24);
        var topPos = Math.round(rect.bottom + windowObj.scrollY + 10);
        var leftPos = Math.round(rect.left + windowObj.scrollX);
        if ((leftPos + boxWidth) > (windowObj.scrollX + vw - 12)) {
            leftPos = Math.max(12, Math.round(rect.right + windowObj.scrollX - boxWidth));
        }
        if (leftPos < 12) {
            leftPos = 12;
        }
        floatingEl.style.top = topPos + 'px';
        floatingEl.style.left = leftPos + 'px';
        floatingEl.style.right = 'auto';
        var arrow = floatingEl.querySelector('.bp-ai-admin-tooltip-arrow');
        if (arrow != null) {
            var btnCenterX = rect.left + (rect.width / 2) + windowObj.scrollX;
            var arrowLeft = Math.max(16, Math.min(boxWidth - 28, Math.round(btnCenterX - leftPos - 6)));
            arrow.style.left = arrowLeft + 'px';
            arrow.style.right = 'auto';
        }
    }

    function showOnboardingTooltip(anchorBtn) {
        if (!isEnabled || domRefs.onboardingTip == null) {
            return;
        }
        var target = anchorBtn || getVisibleTabLaunchBtn() || domRefs.toolbarBtn;
        if (target == null) {
            return;
        }
        uiState.lastTriggeredBtn = target;
        domRefs.onboardingTip.classList.remove('hidden_panel');
        positionFloatingNearButton(domRefs.onboardingTip, target);
    }

    function hideDisabledPopover() {
        if (domRefs.disabledPopover != null) {
            domRefs.disabledPopover.classList.add('hidden_panel');
        }
    }

    function showDisabledPopover(anchorBtn) {
        if (domRefs.disabledPopover == null) {
            return;
        }
        var target = anchorBtn || uiState.lastTriggeredBtn || getVisibleTabLaunchBtn();
        domRefs.disabledPopover.classList.remove('hidden_panel');
        if (target != null) {
            positionFloatingNearButton(domRefs.disabledPopover, target);
        }
    }

    async function onLaunchButtonClick(btn) {
        var targetBtn = btn || getVisibleTabLaunchBtn() || domRefs.toolbarBtn;
        uiState.lastTriggeredBtn = targetBtn;
        var env = detectAiEnvironment();
        var engines = isEnabled ? await detectAvailableEngines(env) : [];
        var canOpen = isEnabled && (engines.length > 0 || env.hasWebMcp);
        if (!canOpen) {
            showDisabledPopover(targetBtn);
            return;
        }
        if (!await loadAdminSchemas()) {
            windowObj.alert(t('schemaLoadError', 'Unable to load AI schemas. Reload the dashboard and try again.'));
            return;
        }
        registerAdminWebMcp();
        if (domRefs.onboardingTip != null && !domRefs.onboardingTip.classList.contains('hidden_panel')) {
            hideOnboardingTooltip(true);
        } else if (!onboardingDismissed) {
            persistOnboardingDismissed();
        }
        var targetFeature = (targetBtn && targetBtn.dataset && targetBtn.dataset.feature)
            ? targetBtn.dataset.feature
            : detectActiveFeature();
        var initialEngine = resolveDefaultEngine(engines);
        openBulkModal(env, engines, initialEngine, targetFeature);
    }

    function buildOnboardingTooltip() {
        var tip = el('div', 'bp-ai-admin-tooltip hidden_panel', null);
        tip.id = 'bp_ai_admin_onboarding_tooltip';
        tip.setAttribute('role', 'dialog');
        tip.setAttribute('aria-labelledby', 'bp_ai_admin_onboarding_title');

        var arrow = el('div', 'bp-ai-admin-tooltip-arrow', null);
        tip.appendChild(arrow);

        var title = el('div', 'bp-ai-admin-tooltip-title', isUsersPage() ? t('usersOnboardingTitle', 'AI Users Assistant') : t('onboardingTitle', 'AI Calendar Assistant'));
        title.id = 'bp_ai_admin_onboarding_title';
        tip.appendChild(title);

        tip.appendChild(el('p', 'bp-ai-admin-tooltip-body', isUsersPage()
            ? t('usersOnboardingBody', 'Set up user registration form fields and user notification emails using Cloud AI (Gemini, OpenAI, Claude) or browser AI.')
            : t('onboardingBody', 'Set up schedules, holidays, form fields, services, guests, coupons, options, taxes and notifications using browser AI or WebMCP.')));

        var actions = el('div', 'bp-ai-admin-tooltip-actions', null);
        var tryBtn = el('button', 'button button-primary bp-ai-admin-tooltip-try', t('tryItNow', 'Try It Now'));
        tryBtn.type = 'button';
        tryBtn.id = 'bp_ai_admin_onboarding_try';
        tryBtn.addEventListener('click', function () {
            onLaunchButtonClick(getVisibleTabLaunchBtn() || uiState.lastTriggeredBtn || domRefs.toolbarBtn);
        });

        var closeBtn = el('button', 'button button-secondary bp-ai-admin-tooltip-close', t('close', 'Close'));
        closeBtn.type = 'button';
        closeBtn.id = 'bp_ai_admin_onboarding_close';
        closeBtn.addEventListener('click', function () {
            hideOnboardingTooltip(true);
        });

        actions.appendChild(tryBtn);
        actions.appendChild(closeBtn);
        tip.appendChild(actions);
        documentObj.body.appendChild(tip);
        domRefs.onboardingTip = tip;
    }

    function buildDisabledPopover() {
        var pop = el('div', 'bp-ai-admin-disabled-popover hidden_panel', null);
        pop.id = 'bp_ai_admin_disabled_popover';
        pop.setAttribute('role', 'dialog');
        pop.setAttribute('aria-labelledby', 'bp_ai_admin_disabled_title');

        var title = el('div', 'bp-ai-admin-tooltip-title', t('disabledTitle', 'Dashboard AI Assistant is Disabled'));
        title.id = 'bp_ai_admin_disabled_title';
        pop.appendChild(title);

        pop.appendChild(el('p', 'bp-ai-admin-tooltip-body', t('disabledMessage', 'Enable Dashboard AI Assistant in General Settings > AI Agent to use AI-assisted configuration.')));

        var actions = el('div', 'bp-ai-admin-tooltip-actions', null);
        var link = el('a', 'button button-primary', t('openSettingsLink', 'Open General Settings > AI Agent'));
        link.id = 'bp_ai_admin_open_settings_link';
        link.href = aiSettingsUrl || '#';

        var closeBtn = el('button', 'button button-secondary', t('close', 'Close'));
        closeBtn.type = 'button';
        closeBtn.id = 'bp_ai_admin_disabled_close';
        closeBtn.addEventListener('click', hideDisabledPopover);

        if (isEnabled) {
            title.textContent = t('unsupportedTitle');
            pop.querySelector('p').textContent = t('unsupportedMessage');
        }
        if (aiSettingsUrl) {
            actions.appendChild(link);
        }
        actions.appendChild(closeBtn);
        pop.appendChild(actions);
        documentObj.body.appendChild(pop);
        domRefs.disabledPopover = pop;
    }

    function detectAiEnvironment() {
        var hasWebMcp = (
            (typeof navigator !== 'undefined' && navigator != null && navigator.modelContext != null)
            || (documentObj != null && documentObj.modelContext != null)
        );
        var model = windowObj.LanguageModel;
        var hasLanguageModel = model != null && typeof model.availability === 'function' && typeof model.create === 'function';
        return {
            hasWebMcp: hasWebMcp,
            hasLanguageModel: hasLanguageModel
        };
    }

    function renderEnvBanner() {
        if (domRefs.envBanner == null) {
            return;
        }
        domRefs.envBanner.textContent = '';
        var badgeText;
        var badgeClass;
        var descText;
        var active = uiState.activeEngine;

        if (active != null && active.kind === 'cloud') {
            var providerDisplay = getCloudProviderShortName(active.provider) + (active.model ? ' (' + active.model + ')' : '');
            badgeText = t('envCloudBadge', 'Cloud AI: {provider}').replace('{provider}', providerDisplay);
            badgeClass = 'bp-ai-admin-env-badge is-cloud';
            descText = t('envCloudDesc', 'Generates structured JSON drafts via your configured Cloud AI API key on the server. Review the preview before saving.');
        } else if (active != null && active.kind === 'local') {
            badgeText = t('envBuiltInBadge', 'Local Browser AI');
            badgeClass = 'bp-ai-admin-env-badge is-builtin';
            descText = t('envBuiltInDesc', 'Browser AI runs locally on your computer and may fail on complex or nested JSON settings, or take a while depending on your device and workload. If generation fails, use Cloud AI or the external AI assistant section below.');
        } else {
            badgeText = t('envStandardBadge', 'Copy & Paste AI Workflow');
            badgeClass = 'bp-ai-admin-env-badge is-standard';
            descText = t('envStandardDesc', 'Step 1: Copy the prompt -> Step 2: Send it to your external AI -> Step 3: Paste the returned JSON below.');
        }

        domRefs.envBanner.appendChild(el('span', badgeClass, badgeText));
        domRefs.envBanner.appendChild(el('p', 'bp-ai-admin-env-desc', descText));

        if (uiState.hasWebMcp) {
            var webMcpNote = el('div', 'bp-ai-admin-webmcp-note', null);
            webMcpNote.appendChild(el('span', 'bp-ai-admin-env-badge is-webmcp', t('envWebMcpBadge', 'WebMCP Tools Registered (Experimental)')));
            webMcpNote.appendChild(el('span', 'bp-ai-admin-webmcp-desc', t('envWebMcpDesc', 'Supported external browser extensions can invoke registered tools, while standard browser sidebars may not trigger them automatically.')));
            domRefs.envBanner.appendChild(webMcpNote);
        }
    }

    function populateEngineSelector(engines, activeEngine) {
        if (domRefs.engineBar == null || domRefs.engineSelect == null) {
            return;
        }
        domRefs.engineSelect.textContent = '';
        if (!Array.isArray(engines) || engines.length === 0) {
            domRefs.engineBar.hidden = true;
            domRefs.engineSelect.disabled = true;
            return;
        }
        for (var i = 0; i < engines.length; i++) {
            var opt = documentObj.createElement('option');
            opt.value = engines[i].id;
            opt.textContent = engines[i].label;
            domRefs.engineSelect.appendChild(opt);
        }
        domRefs.engineSelect.disabled = false;
        domRefs.engineSelect.value = (activeEngine != null) ? activeEngine.id : engines[0].id;
        domRefs.engineBar.hidden = false;
    }

    function syncOverwriteRowPlacement(directAvailable) {
        if (domRefs.fieldRef != null) {
            if (directAvailable && domRefs.instructionsHint != null) {
                domRefs.instructionsHint.after(domRefs.fieldRef);
            } else if (domRefs.manual != null) {
                domRefs.manual.before(domRefs.fieldRef);
            }
        }
        if (domRefs.overwriteCheck == null || domRefs.overwriteCheck.parentNode == null) {
            return;
        }
        var overwriteRow = domRefs.overwriteCheck.parentNode;
        if (directAvailable) {
            domRefs.aiStatus.before(overwriteRow);
        } else {
            domRefs.jsonTextarea.after(overwriteRow);
        }
    }

    function switchEngine(newEngineId) {
        if (!Array.isArray(uiState.availableEngines)) {
            return;
        }
        var nextEngine = null;
        for (var i = 0; i < uiState.availableEngines.length; i++) {
            if (uiState.availableEngines[i].id === newEngineId) {
                nextEngine = uiState.availableEngines[i];
                break;
            }
        }
        if (nextEngine == null || (uiState.activeEngine != null && uiState.activeEngine.id === nextEngine.id)) {
            return;
        }
        resetGeneration({ preserveInstructions: true });
        showModalError('');
        uiState.activeEngine = nextEngine;
        var directAvailable = (uiState.activeEngine != null);
        domRefs.direct.hidden = !directAvailable;
        domRefs.manual.open = !directAvailable;
        syncOverwriteRowPlacement(directAvailable);
        renderEnvBanner();
        if (isLocalEngineActive() && uiState.calendarState != null && !domRefs.modal.classList.contains('hidden_panel')) {
            warmModel();
        } else {
            generationStatus('');
            if (domRefs.generate != null) {
                domRefs.generate.disabled = !uiState.calendarState;
            }
        }
    }

    function resolveResponseLocale() {
        if (typeof config.locale === 'string' && config.locale.trim() !== '') {
            return config.locale.trim();
        }
        if (documentObj && documentObj.documentElement && typeof documentObj.documentElement.lang === 'string' && documentObj.documentElement.lang.trim() !== '') {
            return documentObj.documentElement.lang.trim();
        }
        if (windowObj && windowObj.navigator && typeof windowObj.navigator.language === 'string' && windowObj.navigator.language.trim() !== '') {
            return windowObj.navigator.language.trim();
        }
        return '';
    }

    function copyContext(state) {
        var cal = state.calendar;
        var paid = isPaidPlan(state);
        var isHotel = (cal.type === 'hotel');

        var groupFieldOn = isGroupOfInputFieldEnabled(state);
        var stopServiceOn = isStopServiceEnabled(state);
        var messagingOn = isMessagingAppEnabled(state);

        if (feature !== 'schedules') {
            var servicesContext = Array.isArray(state.services)
                ? state.services.map(function (svc) {
                    var item = Object.assign({}, svc);
                    if (!paid) {
                        delete item.expirationDateEnabled;
                        delete item.expirationDateStatus;
                        delete item.expirationDateFrom;
                        delete item.expirationDateTo;
                        delete item.options;
                        delete item.availableHoursByDay;
                        delete item.allowMultipleOptions;
                        delete item.availabilityRule;
                        delete item.allowSameStartTimeException;
                        delete item.bookingLimitScope;
                        delete item.bookingLimitCount;
                        for (var ci = 2; ci <= 6; ci++) {
                            delete item['price' + ci];
                            delete item['cost_' + ci];
                        }
                    } else if (!stopServiceOn) {
                        delete item.availabilityRule;
                        delete item.allowSameStartTimeException;
                        delete item.bookingLimitScope;
                        delete item.bookingLimitCount;
                    }
                    if (Array.isArray(item.options)) {
                        item.options = item.options.map(function (opt) {
                            var oOut = {
                                name: opt.name,
                                additionalMinutes: opt.additionalMinutes != null ? opt.additionalMinutes : (opt.durationMinutes != null ? opt.durationMinutes : 0),
                                basePrice: opt.basePrice != null ? opt.basePrice : (opt.cost != null ? opt.cost : 0)
                            };
                            if (opt.key != null && Number(opt.key) > 0) oOut.key = Number(opt.key);
                            if (typeof opt.active === 'boolean') oOut.active = opt.active;
                            if (opt.description != null) oOut.description = opt.description;
                            for (var oci = 2; oci <= 6; oci++) {
                                var opk = 'price' + oci;
                                if (opt[opk] != null) oOut[opk] = opt[opk];
                            }
                            return oOut;
                        });
                    }
                    return item;
                })
                : [];
            var formFieldsContext = Array.isArray(state.formFields)
                ? state.formFields.map(function (f) {
                    var fItem = Object.assign({}, f);
                    if (!groupFieldOn) {
                        delete fItem.groupId;
                    }
                    return fItem;
                })
                : [];
            var taxExpEnabled = isTaxExpirationEnabled(state);
            var guestDowEnabled = isGuestDayOfTheWeekRatesEnabled(state);
            var guestWdKeys = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
            var guestHolKeys = ['dayBeforeHoliday', 'holiday'];
            var guestsContext = Array.isArray(state.guests)
                ? state.guests.map(function (g) {
                    var item = Object.assign({}, g);
                    if (isHotel) {
                        delete item.countTowardCapacity;
                        delete item.guestsInCapacity;
                        delete item.priceLevel;
                        delete item.costInServices;
                        delete item.multiplyServicePrice;
                        delete item.reflectService;
                        delete item.multiplyExtraCharge;
                        delete item.reflectAdditional;
                    } else {
                        delete item.guestType;
                        delete item.target;
                        if (!paid) {
                            delete item.priceLevel;
                            delete item.costInServices;
                            delete item.multiplyServicePrice;
                            delete item.reflectService;
                            delete item.multiplyExtraCharge;
                            delete item.reflectAdditional;
                        }
                    }
                    if (Array.isArray(item.options)) {
                        item.options = item.options.map(function (opt) {
                            var oItem = {
                                count: opt.count != null ? opt.count : opt.number,
                                label: opt.label != null ? opt.label : opt.name
                            };
                            if (isHotel && guestDowEnabled) {
                                var dr = {};
                                var srcDr = (opt.dailyRates && typeof opt.dailyRates === 'object') ? opt.dailyRates : {};
                                guestWdKeys.forEach(function (wk) {
                                    dr[wk] = srcDr[wk] != null ? Number(srcDr[wk]) : 0;
                                });
                                if (paid) {
                                    guestHolKeys.forEach(function (hk) {
                                        dr[hk] = srcDr[hk] != null ? Number(srcDr[hk]) : 0;
                                    });
                                }
                                oItem.dailyRates = dr;
                            } else {
                                oItem.extraCharge = opt.extraCharge != null ? opt.extraCharge : (opt.price != null ? opt.price : 0);
                            }
                            return oItem;
                        });
                    }
                    return item;
                })
                : [];
            var couponsContext = Array.isArray(state.coupons)
                ? state.coupons.map(function (c) {
                    var item = Object.assign({}, c);
                    if (!paid) {
                        delete item.expirationDateEnabled;
                        delete item.expirationDateStatus;
                        delete item.expirationDateFrom;
                        delete item.expirationDateTo;
                    }
                    return item;
                })
                : [];
            var taxesContext = Array.isArray(state.taxes)
                ? state.taxes.map(function (tx) {
                    var item = {
                        taxKey: tx.taxKey,
                        name: tx.name,
                        active: tx.active,
                        type: tx.type,
                        taxMode: tx.taxMode,
                        calculationMethod: tx.calculationMethod,
                        value: tx.value
                    };
                    if (tx.generation != null) {
                        item.generation = Number(tx.generation);
                    }
                    if (isHotel) {
                        if (tx.calculationBasis != null) item.calculationBasis = tx.calculationBasis;
                        if (tx.pricingBasis != null) item.pricingBasis = tx.pricingBasis;
                    }
                    if (paid && taxExpEnabled) {
                        if (tx.expirationDateEnabled != null) item.expirationDateEnabled = tx.expirationDateEnabled;
                        if (tx.expirationDateFrom !== undefined) item.expirationDateFrom = tx.expirationDateFrom;
                        if (tx.expirationDateTo !== undefined) item.expirationDateTo = tx.expirationDateTo;
                    }
                    return item;
                })
                : [];
            var notificationsContext = Array.isArray(state.notifications)
                ? state.notifications.filter(function (n) {
                    return paid || n.mailId !== 'booking_reminder_notification';
                }).map(function (n) {
                    var item = Object.assign({}, n);
                    if (!paid || !messagingOn) {
                        delete item.enableSMS;
                    }
                    return item;
                })
                : [];
            var contextMap = {
                holidays: state.regularHolidays,
                formFields: formFieldsContext,
                services: servicesContext,
                guests: guestsContext,
                coupons: couponsContext,
                hotelOptions: state.hotelOptions,
                taxes: taxesContext,
                notifications: notificationsContext
            };
            return contextMap[feature] || [];
        }
        return [];
    }

    function buildPromptTemplate(state) {
        if (!catalog || !state || (!isUserFeatureKey(feature) && !state.calendar)) return '';
        var users = isUserFeatureKey(feature);
        var cal = users ? state : state.calendar;
        var today = getCalendarTodayInfo(cal);
        var paid = isPaidPlan(state);
        var data = contractFor(feature, state);
        var templates = catalog.templates;
        var locale = resolveResponseLocale();
        var values = {
            feature: feature, label: features[feature].label,
            plan: paid ? templates.paid : templates.free, calendarKey: cal.calendarKey, name: cal.name || '',
            type: cal.type, timezone: cal.timezone || 'UTC', currency: cal.currency,
            today: today.today, weekday: today.weekday, example: templates.example,
            language: locale ? renderTemplate(templates.locale, {locale: locale}) : templates.language
        };
        values.target = renderTemplate(users ? templates.users : templates.calendar, values);
        values.date = renderTemplate(templates.date, values);
        values.sample = JSON.stringify(featureSample(feature, data, state, true), null, 2);
        var copy = data.copy;
        var capabilities = (copy.capabilities || []).slice();
        if (feature === 'schedules') {
            if (cal.schedulesSharing === 1) capabilities.push(templates.sharing);
            values.holidays = Array.isArray(state.regularHolidays) && state.regularHolidays.length
                ? state.regularHolidays.slice(0, 10).join(', ') : templates.noHolidays;
            values.count = Array.isArray(state.schedules) ? state.schedules.length : 0;
            values.weekly = cal.type === 'hotel' ? '' : '\n' + templates.weekly
                + JSON.stringify(Array.isArray(state.weeklyTemplates) ? state.weeklyTemplates : []);
            values.rules = copy.rules.join('\n');
        } else {
            values.context = JSON.stringify(users ? userContext(state) : copyContext(state));
            capabilities.unshift(copy.guide);
            if (users) capabilities.push('- ' + data.rule);
            if (copy.warning) capabilities.push((users ? templates.userWarning : templates.planWarning) + copy.warning);
        }
        values.capabilities = capabilities.join('\n');
        return renderTemplate(feature === 'schedules' ? templates.schedule : templates.copy, values);
    }

    function showModalError(msg) {
        if (domRefs.errorBox == null) {
            return;
        }
        if (!msg) {
            domRefs.errorBox.textContent = '';
            domRefs.errorBox.classList.add('hidden_panel');
            return;
        }
        domRefs.errorBox.textContent = msg;
        domRefs.errorBox.classList.remove('hidden_panel');
    }

    function showModalResult(msg, isError) {
        if (domRefs.resultBox == null) {
            return;
        }
        if (!msg) {
            domRefs.resultBox.textContent = '';
            domRefs.resultBox.classList.add('hidden_panel');
            domRefs.resultBox.classList.remove('is-error');
            return;
        }
        domRefs.resultBox.textContent = msg;
        domRefs.resultBox.classList.remove('hidden_panel');
        if (isError) {
            domRefs.resultBox.classList.add('is-error');
        } else {
            domRefs.resultBox.classList.remove('is-error');
        }
    }

    function resetPreviewUi() {
        uiState.lastPreview = null;
        if (domRefs.previewSection != null) {
            domRefs.previewSection.classList.add('hidden_panel');
        }
        if (domRefs.previewSummary != null) {
            domRefs.previewSummary.textContent = '';
        }
        if (domRefs.previewTbody != null) {
            domRefs.previewTbody.textContent = '';
        }
        if (domRefs.weeklyNote != null) {
            domRefs.weeklyNote.classList.add('hidden_panel');
        }
        if (domRefs.confirmCheck != null) {
            domRefs.confirmCheck.checked = false;
        }
        if (domRefs.applyBtn != null) {
            domRefs.applyBtn.disabled = true;
        }
    }

    function renderCalendarMeta(state) {
        if (domRefs.calMeta == null) {
            return;
        }
        domRefs.calMeta.textContent = '';
        if (isUsersPage()) {
            var uPaid = isPaidPlan(state);
            var uPills = el('div', 'bp-ai-admin-cal-meta-pills', null);
            uPills.appendChild(el('span', 'bp-ai-admin-meta-pill', t('userTargetLabel', 'Users Management')));
            uPills.appendChild(el('span', 'bp-ai-admin-meta-pill is-tab', t('metaTabLabel', 'Tab') + ': ' + t(feature, feature)));
            if (state != null) {
                uPills.appendChild(el('span', 'bp-ai-admin-meta-pill', t('metaPlanLabel', 'Plan') + ': ' + t(uPaid ? 'metaPlanPaid' : 'metaPlanFree', uPaid ? 'Paid' : 'Free')));
            }
            domRefs.calMeta.appendChild(uPills);
            if (state != null) {
                var uFieldCount = Array.isArray(state.formFields) ? state.formFields.length : 0;
                var uNotifCount = Array.isArray(state.notifications) ? state.notifications.length : 0;
                domRefs.calMeta.appendChild(el(
                    'div',
                    'bp-ai-admin-cal-meta-line',
                    (state.timezone || 'UTC') + ' | Form Fields: ' + uFieldCount + ' | Notifications: ' + uNotifCount
                ));
                if (feature === 'userSettings' && !uPaid) {
                    domRefs.calMeta.appendChild(el('div', 'bp-ai-admin-inline-warn', t('userSettingsPaidWarn')));
                } else if (feature === 'userFormFields' && !isManagementUsersV2Enabled(state)) {
                    domRefs.calMeta.appendChild(el('div', 'bp-ai-admin-inline-warn', t('userFormFieldsDisabledWarn')));
                }
            }
            return;
        }
        var currentAcc = getSelectedCalendarFromScheduleJs();
        if (state == null || state.calendar == null) {
            if (currentAcc != null) {
                var fallbackType = (currentAcc.type || 'day').toUpperCase();
                var fallbackRow = el('div', 'bp-ai-admin-cal-meta-pills', null);
                fallbackRow.appendChild(el('span', 'bp-ai-admin-meta-pill', t('metaCalendarLabel', 'Calendar') + ': #' + currentAcc.key + ' ' + (currentAcc.name || '')));
                fallbackRow.appendChild(el('span', 'bp-ai-admin-meta-pill', t('metaTypeLabel', 'Type') + ': ' + fallbackType));
                fallbackRow.appendChild(el('span', 'bp-ai-admin-meta-pill is-tab', t('metaTabLabel', 'Tab') + ': ' + t(feature, feature)));
                domRefs.calMeta.appendChild(fallbackRow);
            }
            return;
        }
        var cal = state.calendar;
        var paid = isPaidPlan(state);
        var metaPills = el('div', 'bp-ai-admin-cal-meta-pills', null);
        metaPills.appendChild(el('span', 'bp-ai-admin-meta-pill', t('metaCalendarLabel', 'Calendar') + ': #' + cal.calendarKey + ' ' + (cal.name || '')));
        metaPills.appendChild(el('span', 'bp-ai-admin-meta-pill', t('metaTypeLabel', 'Type') + ': ' + String(cal.type || 'day').toUpperCase()));
        metaPills.appendChild(el('span', 'bp-ai-admin-meta-pill is-tab', t('metaTabLabel', 'Tab') + ': ' + t(feature, feature)));
        metaPills.appendChild(el('span', 'bp-ai-admin-meta-pill', t('metaPlanLabel', 'Plan') + ': ' + t(paid ? 'metaPlanPaid' : 'metaPlanFree', paid ? 'Paid' : 'Free')));
        domRefs.calMeta.appendChild(metaPills);

        var slotCount = Array.isArray(state.schedules) ? state.schedules.length : 0;
        var holCount = Array.isArray(state.regularHolidays) ? state.regularHolidays.length : 0;
        var infoLine = el(
            'div',
            'bp-ai-admin-cal-meta-line',
            cal.timezone + ' | ' + cal.currency
            + ' | Existing slots (30d): ' + slotCount + ' | Holidays: ' + holCount
        );
        domRefs.calMeta.appendChild(infoLine);

        if ((feature === 'schedules' || feature === 'holidays') && Number(cal.schedulesSharing) === 1) {
            var srcSuffix = (cal.targetSchedules && Number(cal.targetSchedules) > 0)
                ? (' (Source Calendar #' + Number(cal.targetSchedules) + ')')
                : '';
            domRefs.calMeta.appendChild(el('div', 'bp-ai-admin-inline-warn', t('sharedCalendarWarn', 'This calendar shares schedules from another calendar and cannot be edited directly.') + srcSuffix));
        } else if (!paid) {
            var warnMsg = '';
            if (feature === 'schedules') warnMsg = t('freePlanWarn');
            else if (feature === 'services') warnMsg = t('serviceWarning');
            else if (feature === 'guests') {
                if (cal.type !== 'hotel') warnMsg = t('guestsDayFreeWarn');
                else if (isGuestDayOfTheWeekRatesEnabled(state)) warnMsg = t('guestsHotelHolidayFreeWarn');
            }
            else if (feature === 'coupons') warnMsg = t('couponsFreeWarn');
            else if (feature === 'hotelOptions') warnMsg = t('hotelOptionsPaidWarn');
            else if (feature === 'taxes') warnMsg = t('taxesPaidWarn');
            else if (feature === 'notifications') warnMsg = isMessagingAppEnabled(state) ? t('notificationsFreeWarn') : t('notificationsFreeWarnNoSms', t('notificationsFreeWarn'));
            if (warnMsg) {
                domRefs.calMeta.appendChild(el('div', 'bp-ai-admin-inline-warn', warnMsg));
            }
        }
    }

    async function loadSelectedCalendarState(calKey) {
        domRefs.promptTextarea.value = '';
        domRefs.jsonTextarea.value = '';
        if (domRefs.overwriteCheck != null) {
            domRefs.overwriteCheck.checked = true;
        }
        uiState.activeCalendarKey = calKey;
        uiState.calendarState = null;
        resetGeneration();
        resetPreviewUi();
        showModalError('');
        showModalResult('', false);

        if (isUsersPage()) {
            if (domRefs.calMeta != null) {
                renderCalendarMeta(null);
                domRefs.calMeta.appendChild(el('div', 'bp-ai-admin-cal-meta-line', t('loadingUsersState', 'Loading user settings...')));
            }
            var userRes = await callAdminApi('/users/state', 'GET', null, null);
            if (userRes == null || userRes.code != null) {
                showModalError((userRes && userRes.message) ? userRes.message : 'Failed to load user settings.');
                if (domRefs.calMeta != null) {
                    renderCalendarMeta(null);
                }
                return;
            }
            uiState.calendarState = userRes;
            registerAdminWebMcp('users', isPaidPlan(userRes));
            domRefs.manual.open = domRefs.direct.hidden;
            if (isLocalEngineActive()) {
                warmModel();
            }
            domRefs.generate.disabled = false;
            renderCalendarMeta(userRes);
            updateInstructionGuidance(userRes);
            renderFieldReference(userRes);
            if (domRefs.promptTextarea != null) {
                domRefs.promptTextarea.value = buildPromptTemplate(userRes);
            }
            return;
        }

        if (calKey <= 0) {
            showModalError(t('noCalendarSelected', 'Please select a calendar first.'));
            return;
        }
        if (domRefs.calMeta != null) {
            renderCalendarMeta(null);
            domRefs.calMeta.appendChild(el('div', 'bp-ai-admin-cal-meta-line', t('loadingState', 'Loading calendar state...')));
        }
        var res = await callAdminApi('/calendars/' + calKey + '/state', 'GET', null, null);
        if (uiState.activeCalendarKey !== calKey) return;
        if (res == null || res.code != null) {
            showModalError((res && res.message) ? res.message : 'Failed to load calendar state.');
            if (domRefs.calMeta != null) {
                renderCalendarMeta(null);
            }
            return;
        }
        uiState.calendarState = res;
        if (res.calendar && res.calendar.type) {
            registerAdminWebMcp(res.calendar.type, isPaidPlan(res));
        }
        domRefs.manual.open = domRefs.direct.hidden;
        if (isLocalEngineActive()) {
            warmModel();
        }
        var isSharedReadonly = (feature === 'schedules' || feature === 'holidays') && res.calendar && Number(res.calendar.schedulesSharing) === 1;
        domRefs.generate.disabled = isSharedReadonly;
        renderCalendarMeta(res);
        updateInstructionGuidance(res);
        renderFieldReference(res);
        if (domRefs.promptTextarea != null) {
            domRefs.promptTextarea.value = buildPromptTemplate(res);
        }
    }

    function getSchedulePreviewHeaders(calType, hasDateSlots, hasWeeklyTemplates) {
        if (calType === 'hotel') {
            return [
                t('colDate', 'Date'),
                t('colRooms', 'Rooms'),
                t('colNightlyRate', 'Nightly Rate'),
                t('colPaused', 'Paused'),
                t('colPublishAt', 'Publish At'),
                t('colStatus', 'Action')
            ];
        }
        if (hasWeeklyTemplates && !hasDateSlots) {
            return [
                t('colWeekday', 'Weekday'),
                t('colTime', 'Time'),
                t('colTitle', 'Title'),
                t('colCapacity', 'Capacity'),
                t('colDeadline', 'Deadline (min)'),
                t('colPaused', 'Paused'),
                t('colStatus', 'Action')
            ];
        }
        if (hasWeeklyTemplates && hasDateSlots) {
            return [
                t('colDateWeekday', 'Date / Weekday'),
                t('colTime', 'Time'),
                t('colTitle', 'Title'),
                t('colCapacity', 'Capacity'),
                t('colDeadline', 'Deadline (min)'),
                t('colPaused', 'Paused'),
                t('colPublishAt', 'Publish At'),
                t('colStatus', 'Action')
            ];
        }
        return [
            t('colDate', 'Date'),
            t('colTime', 'Time'),
            t('colTitle', 'Title'),
            t('colCapacity', 'Capacity'),
            t('colDeadline', 'Deadline (min)'),
            t('colPaused', 'Paused'),
            t('colPublishAt', 'Publish At'),
            t('colStatus', 'Action')
        ];
    }

    function renderPreviewTable(preview) {
        if (domRefs.previewSection == null || domRefs.previewSummary == null || domRefs.previewTbody == null) {
            return;
        }
        var isHotel = (preview.calType === 'hotel');
        var hasWeekly = !!preview.hasWeeklyTemplates;
        var hasDates = !!preview.hasDateSlots;
        if (domRefs.head != null) {
            var schedHeaders = getSchedulePreviewHeaders(preview.calType, hasDates, hasWeekly);
            domRefs.head.replaceChildren(...schedHeaders.map(function (title) { return el('th', null, title); }));
        }
        domRefs.previewSummary.textContent = '';
        var summaryItems = [
            { label: t('totalLabel', 'Total'), val: preview.counts.total, cls: 'is-total' },
            { label: t('newLabel', 'New'), val: preview.counts.create, cls: 'is-create' },
            { label: t('updateLabel', 'Update'), val: preview.counts.update, cls: 'is-update' }
        ];
        if (preview.counts.delete > 0) {
            summaryItems.push({ label: t('deleteLabel', 'Delete'), val: preview.counts.delete, cls: 'is-delete' });
        }
        summaryItems.push(
            { label: t('protectedLabel', 'Protected (Booked)'), val: preview.counts.protectedBooked, cls: 'is-protected' },
            { label: t('skippedLabel', 'Skipped'), val: preview.counts.skip, cls: 'is-skip' }
        );
        for (var i = 0; i < summaryItems.length; i++) {
            var pill = el('span', 'bp-ai-admin-summary-pill ' + summaryItems[i].cls, summaryItems[i].label + ': ' + summaryItems[i].val);
            domRefs.previewSummary.appendChild(pill);
        }
        if (domRefs.weeklyNote != null) {
            domRefs.weeklyNote.classList.toggle('hidden_panel', !hasWeekly);
        }

        domRefs.previewTbody.textContent = '';
        for (var r = 0; r < preview.rows.length; r++) {
            var row = preview.rows[r];
            var tr = documentObj.createElement('tr');
            tr.appendChild(el('td', null, row.date));
            if (isHotel) {
                tr.appendChild(el('td', null, row.capacity !== '' && row.capacity != null ? String(row.capacity) : '-'));
                tr.appendChild(el('td', null, row.cost != null ? String(row.cost) : '0'));
                tr.appendChild(el('td', null, row.stop ? t('stopYes', 'Yes') : '-'));
                tr.appendChild(el('td', null, row.publishingDateDisplay || '-'));
            } else {
                tr.appendChild(el('td', null, row.time));
                tr.appendChild(el('td', null, row.title || '-'));
                tr.appendChild(el('td', null, row.capacity !== '' && row.capacity != null ? String(row.capacity) : '-'));
                tr.appendChild(el('td', null, String(row.deadlineTime != null ? row.deadlineTime : 0)));
                tr.appendChild(el('td', null, row.stop ? t('stopYes', 'Yes') : '-'));
                if (!hasWeekly || hasDates) {
                    tr.appendChild(el('td', null, row.publishingDateDisplay || '-'));
                }
            }

            var statusTd = documentObj.createElement('td');
            var badgeText = t('statusNew', 'Create');
            var badgeCls = 'bp-ai-admin-status-badge is-create';
            if (row.actionStatus === 'update') {
                badgeText = t('statusUpdate', 'Update');
                badgeCls = 'bp-ai-admin-status-badge is-update';
            } else if (row.actionStatus === 'delete') {
                badgeText = t('statusDelete', 'Delete');
                badgeCls = 'bp-ai-admin-status-badge is-delete';
            } else if (row.actionStatus === 'protected') {
                badgeText = t('statusProtected', 'Protected (Booked)') + ' (' + row.bookedCount + ')';
                badgeCls = 'bp-ai-admin-status-badge is-protected';
            } else if (row.actionStatus === 'skip') {
                badgeText = t('statusSkip', 'Skip (Existing)');
                badgeCls = 'bp-ai-admin-status-badge is-skip';
            }
            statusTd.appendChild(el('span', badgeCls, badgeText));
            tr.appendChild(statusTd);
            domRefs.previewTbody.appendChild(tr);
        }

        domRefs.previewSection.classList.remove('hidden_panel');
        if (domRefs.confirmCheck != null) {
            domRefs.confirmCheck.checked = false;
        }
        if (domRefs.applyBtn != null) {
            domRefs.applyBtn.disabled = true;
        }
        if (preview.conflictPolicy === 'error' && preview.counts.protectedBooked > 0) {
            showModalError(t('conflictPolicyErrorWarn', 'conflictPolicy is set to "error": applying will be rejected (409) because one or more target slots have active bookings.'));
        }
    }

    function extractScheduleDateBounds(parsedData) {
        var minIso = null;
        var maxIso = null;
        function considerIso(rawDate) {
            var dp = parseStrictDateParts(rawDate);
            if (!dp) return;
            if (minIso === null || dp.iso < minIso) minIso = dp.iso;
            if (maxIso === null || dp.iso > maxIso) maxIso = dp.iso;
        }
        var items = Array.isArray(parsedData) ? parsedData : [parsedData];
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            if (!item || typeof item !== 'object' || Array.isArray(item)) continue;
            if (Array.isArray(item.slots)) {
                for (var s = 0; s < item.slots.length; s++) {
                    if (item.slots[s] && typeof item.slots[s] === 'object') {
                        considerIso(item.slots[s].date);
                    }
                }
            }
            if (item.date) considerIso(item.date);
            if (item.startDate) considerIso(item.startDate);
            if (item.endDate) considerIso(item.endDate);
        }
        if (minIso === null || maxIso === null) return null;
        return { minDate: minIso, maxDate: maxIso };
    }

    async function ensureScheduleStateCoversBounds(calKey, baseState, bounds) {
        if (!bounds || !baseState || !baseState.dateRange) {
            return baseState;
        }
        var curStart = baseState.dateRange.startDate || '';
        var curEnd = baseState.dateRange.endDate || '';
        if (curStart && curEnd && bounds.minDate >= curStart && bounds.maxDate <= curEnd) {
            return baseState;
        }
        var minDp = parseStrictDateParts(bounds.minDate);
        var maxDp = parseStrictDateParts(bounds.maxDate);
        if (!minDp || !maxDp || maxDp.utcMs < minDp.utcMs) {
            return baseState;
        }
        var mergedSchedulesMap = {};
        var mergedSchedules = [];
        var mergedHolidaySet = {};
        var mergedHolidays = [];
        function addStateData(st) {
            if (!st) return;
            if (Array.isArray(st.schedules)) {
                for (var i = 0; i < st.schedules.length; i++) {
                    var sl = st.schedules[i];
                    if (!sl || !sl.date) continue;
                    var slTime = (typeof sl.time === 'string' && sl.time.trim() !== '') ? sl.time.trim() : '00:00';
                    var k = sl.date + ' ' + slTime;
                    if (!mergedSchedulesMap[k]) {
                        mergedSchedulesMap[k] = true;
                        mergedSchedules.push(Object.assign({}, sl, { time: slTime }));
                    }
                }
            }
            if (Array.isArray(st.regularHolidays)) {
                for (var h = 0; h < st.regularHolidays.length; h++) {
                    var hd = st.regularHolidays[h];
                    if (hd && !mergedHolidaySet[hd]) {
                        mergedHolidaySet[hd] = true;
                        mergedHolidays.push(hd);
                    }
                }
            }
        }
        addStateData(baseState);

        var chunkStartMs = minDp.utcMs;
        var maxChunks = 6;
        var chunkCount = 0;
        while (chunkStartMs <= maxDp.utcMs && chunkCount < maxChunks) {
            var chunkEndMs = Math.min(maxDp.utcMs, chunkStartMs + (89 * 86400000));
            var csD = new Date(chunkStartMs);
            var ceD = new Date(chunkEndMs);
            var csIso = csD.getUTCFullYear() + '-' + String(csD.getUTCMonth() + 1).padStart(2, '0') + '-' + String(csD.getUTCDate()).padStart(2, '0');
            var ceIso = ceD.getUTCFullYear() + '-' + String(ceD.getUTCMonth() + 1).padStart(2, '0') + '-' + String(ceD.getUTCDate()).padStart(2, '0');
            var chunkRes = await callAdminApi(
                '/calendars/' + calKey + '/state',
                'GET',
                { startDate: csIso, endDate: ceIso },
                null
            );
            if (chunkRes != null && chunkRes.code == null) {
                addStateData(chunkRes);
            }
            chunkStartMs = chunkEndMs + 86400000;
            chunkCount++;
        }

        return Object.assign({}, baseState, {
            schedules: mergedSchedules,
            regularHolidays: mergedHolidays,
            dateRange: {
                startDate: curStart && curStart < bounds.minDate ? curStart : bounds.minDate,
                endDate: curEnd && curEnd > bounds.maxDate ? curEnd : bounds.maxDate
            }
        });
    }

    async function handlePreviewClick(fromCheckboxToggle) {
        showModalError('');
        showModalResult('', false);
        resetPreviewUi();

        if (isUsersPage()) {
            if (uiState.calendarState == null) {
                showModalError(t('loadingUsersState', 'Loading user settings...'));
                return;
            }
        } else if (uiState.activeCalendarKey <= 0 || uiState.calendarState == null) {
            showModalError(t('noCalendarSelected', 'Please select a calendar first.'));
            return;
        }
        var activeCal = uiState.calendarState.calendar || null;
        if ((feature === 'schedules' || feature === 'holidays') && activeCal && Number(activeCal.schedulesSharing) === 1) {
            var srcInfo = (activeCal.targetSchedules && Number(activeCal.targetSchedules) > 0)
                ? (' (Source Calendar #' + Number(activeCal.targetSchedules) + ')')
                : '';
            showModalError(t('sharedCalendarWarn', 'This calendar shares schedules from another calendar and cannot be edited directly.') + srcInfo);
            return;
        }
        try {
            var parsed = extractAndParseScheduleJson(domRefs.jsonTextarea != null ? domRefs.jsonTextarea.value : '');
            if (feature !== 'schedules') {
                if (!parsed || Array.isArray(parsed) || typeof parsed !== 'object') throw new Error(t('invalidPreview'));
                previewFeature(normalizeFeaturePayload(feature, parsed));
                return;
            }

            var explicitOverwrite = resolveExplicitOverwriteExisting(parsed);
            var overwrite;
            if (fromCheckboxToggle === true) {
                overwrite = (domRefs.overwriteCheck == null || domRefs.overwriteCheck.checked === true);
            } else if (explicitOverwrite !== null) {
                overwrite = explicitOverwrite;
                if (domRefs.overwriteCheck != null) {
                    domRefs.overwriteCheck.checked = overwrite;
                }
            } else {
                overwrite = (domRefs.overwriteCheck == null || domRefs.overwriteCheck.checked === true);
            }

            var previewCalKey = uiState.activeCalendarKey;
            var previewState = uiState.calendarState;
            var bounds = extractScheduleDateBounds(parsed);
            if (bounds) {
                previewState = await ensureScheduleStateCoversBounds(previewCalKey, previewState, bounds);
                if (uiState.activeCalendarKey !== previewCalKey) return;
            }

            var preview = buildPreviewRows(parsed, previewState, overwrite);
            uiState.lastPreview = preview;
            renderPreviewTable(preview);
        } catch (err) {
            if (feature === 'schedules') {
                showModalError(t('parseErrorPrefix') + ' ' + err.message);
            } else {
                showModalError((err && err.message) ? err.message : t('invalidPreview'));
            }
        }
    }

    async function handleApplyClick() {
        showModalError('');
        showModalResult('', false);

        if ((!isUsersPage() && uiState.activeCalendarKey <= 0) || uiState.lastPreview == null) {
            showModalError(t('noCalendarSelected', 'Please select a calendar and preview changes first.'));
            return;
        }
        if (domRefs.confirmCheck == null || domRefs.confirmCheck.checked !== true) {
            showModalError(t('confirmRequired', 'Please check the confirmation box before applying.'));
            return;
        }

        var appliedFeature = feature;
        var preview = uiState.lastPreview;
        var payload = normalizeFeaturePayload(appliedFeature, Object.assign({}, preview.payload));
        if (!isUsersPage()) {
            payload.calendarKey = uiState.activeCalendarKey;
        }
        payload.humanConfirmed = true;

        if (domRefs.applyBtn != null) {
            domRefs.applyBtn.disabled = true;
            domRefs.applyBtn.textContent = t('applyingButton', 'Applying...');
        }

        domRefs.generate.disabled = true;
        domRefs.confirmCheck.disabled = true;
        var applyPath = isUsersPage()
            ? ('/' + features[appliedFeature].path)
            : ('/calendars/' + payload.calendarKey + '/' + features[appliedFeature].path);
        var res = await callAdminApi(applyPath, 'POST', null, payload);

        if (domRefs.applyBtn != null) {
            domRefs.applyBtn.textContent = t('applyButton', 'Confirm & Apply Schedules');
            domRefs.confirmCheck.disabled = false;
            domRefs.generate.disabled = !uiState.calendarState;
            if (preview !== uiState.lastPreview) return;
            domRefs.applyBtn.disabled = (domRefs.confirmCheck == null || domRefs.confirmCheck.checked !== true);
        }

        if (res == null || res.status !== 'completed') {
            var errMsg = (res && res.message) ? res.message : t('saveError');
            showModalResult(errMsg, true);
            return;
        }

        var summaryMsg = t('applySuccess', 'Bulk update completed.')
            + ' Created: ' + (res.createdCount || 0)
            + ', Updated: ' + (res.updatedCount || 0)
            + ((res.deletedCount || 0) > 0 ? ', Deleted: ' + (res.deletedCount || 0) : '')
            + ', Protected (Booked): ' + (res.skippedBookedCount || 0)
            + ', Skipped: ' + (res.skippedExistingCount || 0);
        if (feature !== 'schedules') summaryMsg = t('saved') + ' ' + res.totalProcessed;
        showModalResult(summaryMsg, false);
        resetPreviewUi();
        if (!conversation || conversation.session) generationStatus('');

        // Reload state so preview and admin UI reflect latest DB state
        var statePath = isUsersPage() ? '/users/state' : ('/calendars/' + uiState.activeCalendarKey + '/state');
        var refreshed = await callAdminApi(statePath, 'GET', null, null);
        if ((isUsersPage() || payload.calendarKey === uiState.activeCalendarKey) && refreshed != null && refreshed.code == null) {
            uiState.calendarState = refreshed;
            renderCalendarMeta(refreshed);
            renderFieldReference(refreshed);
            domRefs.promptTextarea.value = buildPromptTemplate(refreshed);
            refreshFeature(appliedFeature, payload.calendarKey, refreshed);
        } else if (res && res.status === 'completed') {
            refreshFeature(appliedFeature, payload.calendarKey);
        }
    }

    function fallbackCopyPrompt() {
        try {
            if (domRefs.promptTextarea != null) {
                domRefs.promptTextarea.focus();
                domRefs.promptTextarea.select();
                return documentObj.execCommand('copy') === true;
            }
        } catch (_err) {
            // Ignore copy fallback errors
        }
        return false;
    }

    function copyTextToClipboard(text) {
        if (navigator != null && navigator.clipboard != null && typeof navigator.clipboard.writeText === 'function') {
            return navigator.clipboard.writeText(text).then(function () {
                return true;
            }).catch(function () {
                return fallbackCopyPrompt();
            });
        }
        return Promise.resolve(fallbackCopyPrompt());
    }

    function closeBulkModal() {
        resetGeneration();
        if (domRefs.modalBackdrop != null) {
            domRefs.modalBackdrop.classList.add('hidden_panel');
        }
        if (domRefs.modal != null) {
            domRefs.modal.classList.add('hidden_panel');
        }
        if (domRefs.modalHelpPopover != null) {
            domRefs.modalHelpPopover.classList.add('hidden_panel');
        }
        documentObj.body.classList.remove('modal-open');
    }

    function openBulkModal(env, engines, initialEngine, targetFeature) {
        if (!isEnabled || domRefs.modal == null || domRefs.modalBackdrop == null) {
            return;
        }
        hideDisabledPopover();
        uiState.calendarState = null;
        uiState.hasWebMcp = !!(env && env.hasWebMcp);
        uiState.availableEngines = Array.isArray(engines) ? engines : [];
        uiState.activeEngine = initialEngine || null;
        var activeKey = 0;
        var current = getSelectedCalendarFromScheduleJs();
        if (current != null && current.key != null) {
            activeKey = parseInt(current.key, 10);
        }
        populateEngineSelector(uiState.availableEngines, uiState.activeEngine);
        var directAvailable = (uiState.activeEngine != null);
        domRefs.direct.hidden = !directAvailable;
        selectFeature(targetFeature || detectActiveFeature());
        if (domRefs.fieldRef != null) {
            domRefs.fieldRef.open = false;
        }
        renderEnvBanner();
        syncOverwriteRowPlacement(directAvailable);
        domRefs.manual.open = !directAvailable;
        domRefs.modalBackdrop.classList.remove('hidden_panel');
        domRefs.modal.classList.remove('hidden_panel');
        domRefs.modal.querySelector('.bp-ai-admin-modal-body').scrollTop = 0;
        documentObj.body.classList.add('modal-open');
        loadSelectedCalendarState(activeKey);
    }

    function buildBulkModal() {
        var backdrop = el('div', 'bp-ai-admin-modal-backdrop hidden_panel', null);
        backdrop.id = 'bp_ai_admin_modal_backdrop';
        backdrop.addEventListener('click', closeBulkModal);

        var modal = el('div', 'bp-ai-admin-modal hidden_panel', null);
        modal.id = 'bp_ai_admin_modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'bp_ai_admin_modal_title');

        // Header
        var header = el('div', 'bp-ai-admin-modal-header', null);
        var titleWrap = el('div', 'bp-ai-admin-modal-title-wrap', null);
        var icon = el('span', 'material-icons bp-ai-admin-modal-icon', 'auto_awesome');
        icon.setAttribute('aria-hidden', 'true');
        var titleEl = el('h2', 'bp-ai-admin-modal-title', t('modalTitle', 'AI Bulk Assistant'));
        titleEl.id = 'bp_ai_admin_modal_title';
        titleWrap.appendChild(icon);
        titleWrap.appendChild(titleEl);

        var headerActions = el('div', 'bp-ai-admin-modal-header-actions', null);
        var modalHelpBtn = el('button', 'bp-ai-admin-help-btn', '?');
        modalHelpBtn.type = 'button';
        modalHelpBtn.id = 'bp_ai_admin_modal_help_btn';
        modalHelpBtn.setAttribute('title', t('helpButtonTitle', 'Show AI Assistant guide'));
        modalHelpBtn.setAttribute('aria-label', t('helpButtonTitle', 'Show AI Assistant guide'));
        modalHelpBtn.addEventListener('click', function () {
            if (domRefs.modalHelpPopover != null) {
                domRefs.modalHelpPopover.classList.toggle('hidden_panel');
            }
        });

        var closeBtn = el('button', 'bp-ai-admin-modal-close', null);
        closeBtn.type = 'button';
        closeBtn.id = 'bp_ai_admin_modal_close';
        closeBtn.setAttribute('aria-label', t('close', 'Close'));
        closeBtn.appendChild(el('span', 'material-icons', 'close'));
        closeBtn.addEventListener('click', closeBulkModal);

        headerActions.appendChild(modalHelpBtn);
        headerActions.appendChild(closeBtn);
        header.appendChild(titleWrap);
        header.appendChild(headerActions);
        modal.appendChild(header);

        // Modal Help Popover (re-display guide via "?" icon)
        var helpPopover = el('div', 'bp-ai-admin-modal-help-popover hidden_panel', null);
        helpPopover.id = 'bp_ai_admin_modal_help_popover';
        helpPopover.appendChild(el('strong', null, t('modalHelpTitle', 'How the AI Assistant Works')));
        helpPopover.appendChild(el('p', null, isUsersPage()
            ? t('userModalHelpBody', 'Review the active Users tab shown above. Use Cloud AI or browser AI when available, or copy the prompt and paste the JSON response. Review the preview, check the confirmation box and select Confirm & Apply to save.')
            : t('modalHelpBody', '1. Review the selected calendar and copy the pre-filled prompt. 2. Paste it into your AI assistant (or use a WebMCP-enabled browser). 3. Paste the returned JSON below to preview every slot and confirm before saving.')));
        var helpCloseBtn = el('button', 'button button-secondary', t('close', 'Close'));
        helpCloseBtn.type = 'button';
        helpCloseBtn.addEventListener('click', function () {
            helpPopover.classList.add('hidden_panel');
        });
        helpPopover.appendChild(helpCloseBtn);
        modal.appendChild(helpPopover);
        domRefs.modalHelpPopover = helpPopover;

        // Body
        var body = el('div', 'bp-ai-admin-modal-body', null);

        var engineBar = el('div', 'bp-ai-admin-engine-bar', null);
        engineBar.id = 'bp_ai_admin_engine_bar';
        engineBar.hidden = true;
        var engineLabel = el('label', 'bp-ai-admin-engine-label', t('engineLabel', 'AI Engine'));
        engineLabel.htmlFor = 'bp_ai_admin_engine_select';
        var engineSelect = documentObj.createElement('select');
        engineSelect.id = 'bp_ai_admin_engine_select';
        engineSelect.className = 'bp-ai-admin-engine-select';
        engineSelect.addEventListener('change', function () {
            switchEngine(engineSelect.value);
        });
        engineBar.appendChild(engineLabel);
        engineBar.appendChild(engineSelect);
        body.appendChild(engineBar);
        domRefs.engineBar = engineBar;
        domRefs.engineSelect = engineSelect;

        var envBanner = el('div', 'bp-ai-admin-env-banner', null);
        envBanner.id = 'bp_ai_admin_env_banner';
        body.appendChild(envBanner);
        domRefs.envBanner = envBanner;

        // Read-only context meta (calendar name, type, tab, plan)
        var calGroup = el('div', 'bp-ai-admin-field-group bp-ai-admin-meta-group', null);
        var calMeta = el('div', 'bp-ai-admin-cal-meta', '');
        calMeta.id = 'bp_ai_admin_calendar_meta';
        calGroup.appendChild(calMeta);
        body.appendChild(calGroup);
        buildGenerationPanel(body);
        domRefs.calMeta = calMeta;

        // Prompt section
        var promptGroup = el('div', 'bp-ai-admin-field-group', null);
        var promptHead = el('div', 'bp-ai-admin-section-head', null);
        promptHead.appendChild(el('span', 'bp-ai-admin-label', t('promptSectionTitle', '1. Copy Prompt for AI Assistant')));
        var copyWrap = el('div', 'bp-ai-admin-copy-wrap', null);
        var copyBtn = el('button', 'button button-secondary', t('copyPrompt', 'Copy Prompt'));
        copyBtn.type = 'button';
        copyBtn.id = 'bp_ai_admin_copy_prompt_btn';
        copyBtn.addEventListener('click', function () {
            var text = domRefs.promptTextarea != null ? domRefs.promptTextarea.value : '';
            copyTextToClipboard(text);
        });
        copyWrap.appendChild(copyBtn);
        promptHead.appendChild(copyWrap);

        var promptTextarea = documentObj.createElement('textarea');
        promptTextarea.id = 'bp_ai_admin_prompt_text';
        promptTextarea.className = 'bp-ai-admin-textarea bp-ai-admin-prompt-textarea';
        promptTextarea.readOnly = true;
        promptTextarea.rows = 7;

        promptGroup.appendChild(promptHead);
        promptGroup.appendChild(promptTextarea);
        domRefs.manual.appendChild(promptGroup);
        domRefs.promptTextarea = promptTextarea;
        domRefs.copyBtn = copyBtn;

        // JSON paste section
        var jsonGroup = el('div', 'bp-ai-admin-field-group', null);
        var jsonLabel = el('label', 'bp-ai-admin-label', t('jsonSectionTitle', '2. Paste AI JSON Response'));
        jsonLabel.setAttribute('for', 'bp_ai_admin_json_input');
        var jsonTextarea = documentObj.createElement('textarea');
        jsonTextarea.id = 'bp_ai_admin_json_input';
        jsonTextarea.className = 'bp-ai-admin-textarea';
        jsonTextarea.rows = 6;
        jsonTextarea.placeholder = t('jsonPlaceholder', 'Paste the JSON response (Markdown code blocks such as ```json ... ``` and surrounding text are automatically cleaned)...');

        var overwriteRow = el('label', 'bp-ai-admin-checkbox-row', null);
        var overwriteCheck = documentObj.createElement('input');
        overwriteCheck.type = 'checkbox';
        overwriteCheck.id = 'bp_ai_admin_overwrite_existing';
        overwriteCheck.checked = true;
        overwriteCheck.addEventListener('change', function () {
            resetPreviewUi();
            if (domRefs.jsonTextarea.value.trim()) handlePreviewClick(true);
        });
        jsonTextarea.addEventListener('input', resetPreviewUi);
        overwriteRow.appendChild(overwriteCheck);
        overwriteRow.appendChild(el('span', null, t('overwriteLabel', 'Overwrite existing unbooked slots at matching dates/times')));

        var previewBtnRow = el('div', 'bp-ai-admin-actions-row', null);
        var previewBtn = el('button', 'button button-secondary', t('previewButton', 'Preview Schedule Changes'));
        previewBtn.type = 'button';
        previewBtn.id = 'bp_ai_admin_preview_btn';
        previewBtn.addEventListener('click', function () {
            handlePreviewClick(false);
        });
        previewBtnRow.appendChild(previewBtn);

        var errorBox = el('div', 'bp-ai-admin-error-box hidden_panel', '');
        errorBox.id = 'bp_ai_admin_error_box';
        errorBox.setAttribute('role', 'alert');

        jsonGroup.appendChild(jsonLabel);
        jsonGroup.appendChild(jsonTextarea);
        jsonGroup.appendChild(overwriteRow);
        jsonGroup.appendChild(previewBtnRow);
        domRefs.manual.appendChild(jsonGroup);
        body.appendChild(errorBox);
        domRefs.jsonTextarea = jsonTextarea;
        domRefs.overwriteCheck = overwriteCheck;
        domRefs.previewBtn = previewBtn;
        domRefs.errorBox = errorBox;

        // Preview table & confirmation
        var previewSection = el('div', 'bp-ai-admin-preview-section hidden_panel', null);
        previewSection.id = 'bp_ai_admin_preview_section';
        previewSection.appendChild(el('div', 'bp-ai-admin-label', t('previewSummary', 'Preview Summary')));

        var previewSummary = el('div', 'bp-ai-admin-preview-summary', null);
        previewSummary.id = 'bp_ai_admin_preview_summary';
        previewSection.appendChild(previewSummary);

        var weeklyNote = el('div', 'bp-ai-admin-inline-warn hidden_panel', t('fieldRefWeeklyTemplatesNote', 'Updating weekly schedule templates does not automatically modify existing date-specific schedules.'));
        weeklyNote.id = 'bp_ai_admin_weekly_note';
        previewSection.appendChild(weeklyNote);

        var tableWrap = el('div', 'bp-ai-admin-table-wrap', null);
        var table = el('table', 'wp-list-table widefat fixed striped bp-ai-admin-preview-table', null);
        table.id = 'bp_ai_admin_preview_table';
        var thead = documentObj.createElement('thead');
        var headTr = documentObj.createElement('tr');
        var headers = [
            t('colDate', 'Date'),
            t('colTime', 'Time'),
            t('colTitle', 'Title'),
            t('colCapacity', 'Capacity'),
            t('colCost', 'Cost'),
            t('colDeadline', 'Deadline (min)'),
            t('colStatus', 'Action')
        ];
        for (var h = 0; h < headers.length; h++) {
            headTr.appendChild(el('th', null, headers[h]));
        }
        domRefs.head = headTr;
        domRefs.scheduleHeaders = headers;
        thead.appendChild(headTr);
        var tbody = documentObj.createElement('tbody');
        table.appendChild(thead);
        table.appendChild(tbody);
        tableWrap.appendChild(table);
        previewSection.appendChild(tableWrap);

        var confirmRow = el('label', 'bp-ai-admin-checkbox-row bp-ai-admin-confirm-row', null);
        var confirmCheck = documentObj.createElement('input');
        confirmCheck.type = 'checkbox';
        confirmCheck.id = 'bp_ai_admin_confirm_checkbox';
        confirmCheck.addEventListener('change', function () {
            if (domRefs.applyBtn != null) {
                domRefs.applyBtn.disabled = !confirmCheck.checked;
            }
        });
        confirmRow.appendChild(confirmCheck);
        confirmRow.appendChild(el('span', null, t('confirmCheckboxLabel', 'I have reviewed the schedule preview above and confirm applying these changes.')));
        previewSection.appendChild(confirmRow);

        var applyRow = el('div', 'bp-ai-admin-actions-row', null);
        var applyBtn = el('button', 'button button-primary', t('applyButton', 'Confirm & Apply Schedules'));
        applyBtn.type = 'button';
        applyBtn.id = 'bp_ai_admin_apply_btn';
        applyBtn.disabled = true;
        applyBtn.addEventListener('click', handleApplyClick);
        applyRow.appendChild(applyBtn);
        previewSection.appendChild(applyRow);

        body.appendChild(previewSection);
        domRefs.previewSection = previewSection;
        domRefs.previewSummary = previewSummary;
        domRefs.weeklyNote = weeklyNote;
        domRefs.previewTbody = tbody;
        domRefs.confirmCheck = confirmCheck;
        domRefs.applyBtn = applyBtn;

        var resultBox = el('div', 'bp-ai-admin-result-box hidden_panel', '');
        resultBox.id = 'bp_ai_admin_result_box';
        resultBox.setAttribute('aria-live', 'polite');
        body.appendChild(resultBox);
        domRefs.resultBox = resultBox;

        modal.appendChild(body);
        documentObj.body.appendChild(backdrop);
        documentObj.body.appendChild(modal);
        domRefs.modalBackdrop = backdrop;
        domRefs.modal = modal;
    }

    function mountScheduleToolbarButton() {
        var panel = documentObj.getElementById('actionButtonsPanelForSchedules');
        if (panel == null) {
            return;
        }
        if (documentObj.getElementById('bp_ai_admin_toolbar_btn') == null) {
            var btn = createLaunchButton('bp_ai_admin_toolbar_btn', 'schedules');
            panel.appendChild(btn);
            domRefs.toolbarBtn = btn;
        }
    }

    async function maybeTriggerFirstOnboarding(preferredAnchor) {
        if (!isEnabled || onboardingDismissed) {
            return;
        }
        var tabFrame = documentObj.getElementById('tabFrame');
        if (tabFrame == null || tabFrame.classList.contains('hidden_panel')) {
            return;
        }
        var anchor = preferredAnchor || getVisibleTabLaunchBtn();
        if (anchor == null) {
            return;
        }
        if (!(await supported())) {
            return;
        }
        if (onboardingDismissed || tabFrame.classList.contains('hidden_panel')) {
            return;
        }
        var activeAnchor = getVisibleTabLaunchBtn() || anchor;
        if (activeAnchor != null && activeAnchor.getBoundingClientRect().width > 0) {
            showOnboardingTooltip(activeAnchor);
        }
    }

    function initUi() {
        if (uiState.mounted) {
            return;
        }
        uiState.mounted = true;

        buildOnboardingTooltip();
        buildDisabledPopover();
        if (isEnabled) {
            buildBulkModal();
        }
        mountScheduleToolbarButton();
        maybeTriggerFirstOnboarding();

        windowObj.addEventListener('bp_admin_calendar_list_rendered', function () {
            hideOnboardingTooltip(false);
            hideDisabledPopover();
        });

        windowObj.addEventListener('bp_admin_toolbar', function (event) {
            if (!event || !event.detail || !event.detail.panel || !event.detail.feature) {
                return;
            }
            var panel = event.detail.panel;
            var featureKey = event.detail.feature;
            if (featureKey === 'userSettings') {
                return;
            }
            var id = 'bp_ai_admin_' + featureKey + '_btn';
            var btn = panel.querySelector('#' + id);
            if (!btn) {
                btn = createLaunchButton(id, featureKey);
                panel.appendChild(btn);
            }
            maybeTriggerFirstOnboarding(btn);
        });

        windowObj.addEventListener('bp_admin_schedule_rendered', function () {
            mountScheduleToolbarButton();
            maybeTriggerFirstOnboarding(domRefs.toolbarBtn);
        });

        windowObj.addEventListener('bp_admin_calendar_changed', function (ev) {
            hideDisabledPopover();
            if (!ev || !ev.detail || !ev.detail.account) {
                hideOnboardingTooltip(false);
            } else if (ev.detail.account.type) {
                registerAdminWebMcp(ev.detail.account.type);
            }
        });

        windowObj.addEventListener('resize', function () {
            if (domRefs.onboardingTip != null && !domRefs.onboardingTip.classList.contains('hidden_panel')) {
                positionFloatingNearButton(domRefs.onboardingTip, getVisibleTabLaunchBtn() || uiState.lastTriggeredBtn || domRefs.toolbarBtn);
            }
            if (domRefs.disabledPopover != null && !domRefs.disabledPopover.classList.contains('hidden_panel')) {
                positionFloatingNearButton(domRefs.disabledPopover, uiState.lastTriggeredBtn || getVisibleTabLaunchBtn());
            }
        });

        documentObj.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') {
                closeBulkModal();
                hideDisabledPopover();
            }
        });
    }

    registerAdminWebMcp();
    if (documentObj.readyState === 'loading') {
        documentObj.addEventListener('DOMContentLoaded', initUi);
    } else {
        initUi();
    }
}(typeof window !== 'undefined' ? window : null, typeof document !== 'undefined' ? document : null));
