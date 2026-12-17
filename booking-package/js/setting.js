/* globals Booking_App_XMLHttp */
/* globals scriptError */
/* globals Booking_App_Calendar */
/* globals FORMAT_COST */
/* globals Booking_Package_Console */
/* globals Booking_Package_Input */
/* globals Confirm */
/* globals Booking_Package_DatabaseUpdateErrors */
/* globals Booking_Package_Elements */
/* globals my_editor_settings */
/* globals jQuery */
/* globals wp */

/**
import { EditorState } from "https://cdn.skypack.dev/@codemirror/state";
import { EditorView, keymap } from "https://cdn.skypack.dev/@codemirror/view";
import { defaultKeymap } from "https://cdn.skypack.dev/@codemirror/commands"
//import { css } from "https://cdn.skypack.dev/@codemirror/lang-css";
**/

var setting_data = setting_data;
var booking_package_dictionary = booking_package_dictionary;

document.addEventListener('DOMContentLoaded', function() {
    
    window.addEventListener('load', function(){
        
        if (setting_data != null && booking_package_dictionary != null) {
	    	
	    	var setting = new Booking_Package_Settings(setting_data, booking_package_dictionary, false);
	    	setting.loadTabFrame();
	    	
	    }
        
    });
    
});
/**
window.addEventListener('load', function(){
	
	if(setting_data != null && booking_package_dictionary != null){
    	
    	var setting = new SETTING(setting_data, booking_package_dictionary, false);
    	setting.loadTabFrame();
    	
    }
	
});
**/


	function Booking_Package_Settings(setting_data, booking_package_dictionary, webApp) {
		
		var object = this;
	    this._debug = new Booking_Package_Console(setting_data.debug);
	    this._console = {};
	    this._console.log = this._debug.getConsoleLog();
	    this._element = new Booking_Package_Elements(setting_data.debug);
		this._webApp = webApp;
		this._setting_data = setting_data;
		this._url = setting_data['url'];
		this._nonce = setting_data['nonce'];
		this._action = setting_data['action'];
		this._settingList = setting_data['list'];
		this._bookingSyncList = setting_data['bookingSyncList'];
		this._isExtensionsValid = parseInt(setting_data.isExtensionsValid);
		this._siteToken = setting_data.siteToken;
		this._startOfWeek = setting_data.startOfWeek;
		this._function = {name: "root", post: {}};
		this._url = setting_data['url'];
		this._is_owner_site = parseInt(setting_data.is_owner_site);
		this._countCssPanel = 0;
		this._countJavascriptPanel = 0;
		this._jsEditor = null;
		this._tab = null;
		this._prefix = setting_data.prefix;
		this._my_subscription_url = setting_data.my_subscription_url
		this._wpEditor = null;
		this._wpJavaScriptEditor = null;
		if (setting_data.tab != null) {
			
			this._tab = setting_data.tab;
			
		}
		
		object._console.log(setting_data);
		
		const upgrade = new Upgrade(this._nonce, this._action, this._url);
		
		this._getSubscription = document.createElement('div');
		if (document.getElementById('booking_package_paid_subscription') != null) {
			
			this._getSubscription = document.getElementById('booking_package_paid_subscription');
			if (document.getElementById('upgradeSubmit') != null) {
				
				document.getElementById('upgradeSubmit').setAttribute('style', 'margin-left: 10px;');
				
			}
			object._console.log(this._getSubscription);
			
		}
		
		if (document.getElementById('booking_package_databaseUpdateErrors') != null) {
			
			object._console.log(document.getElementById('booking_package_databaseUpdateErrors'));
			var databaseUpdateErrors = new Booking_Package_DatabaseUpdateErrors(document.getElementById('booking_package_databaseUpdateErrors'));
			
		}
		
		this._i18n = new I18n(setting_data.locale);
		this._i18n.setDictionary(booking_package_dictionary);
		
		this._blockPanel = document.getElementById("blockPanel");
		this._editPanel = document.getElementById("editPanel");
		this._loadingPanel = document.getElementById("loadingPanel");
		
		
		this._timezoneGroup = document.getElementById("timezone_choice").getElementsByTagName("optgroup");
		this._timezoneGroup = [].slice.call(this._timezoneGroup);
		this._timezoneGroup.pop();
		this._timezoneOptions = document.getElementById("timezone_choice").getElementsByTagName("option");
		this._blockPanel.onclick = function(){
	    	
	    	this.editPanelShow(false);
	    	
		}
		
		document.getElementById("media_modal_close").onclick = function(){
	    	
	    	this.editPanelShow(false);
	    
		}
		
	};
	
	Booking_Package_Settings.prototype.setFunction = function(name, post){
        
        this._function = {name: name, post: post};
        
    };
    
    Booking_Package_Settings.prototype.getFunction = function(){
        
        return this._function;
        
    };
	
	Booking_Package_Settings.prototype.loadTabFrame = function(){
		
		var object = this;
		
		
		var menuList = {settingLink: 'settingPanel', holidayLink: 'holidayPanel', nationalHolidayLink: 'nationalHolidayPanel', blockEmailListsLink: 'blockEmailListsPanel', memberLink: "memberPanel", /**formLink: 'formPanel', courseLink: 'coursePanel', emailLink: 'emailPanel',**/ syncLink: "syncPanel", cssLink: "cssPanel", javascriptLink: "javascriptPanel", subscriptionLink: 'subscriptionPanel'};
		if (document.getElementById('aiAgentLink') != null && document.getElementById('aiAgentPanel') != null) {
			
			menuList.aiAgentLink = 'aiAgentPanel';
			
		}
		
		if (object._is_owner_site == 0) {
			
			delete menuList.subscriptionLink;
			object._tab = null;
			var subscriptionLink = document.getElementById("subscriptionLink");
			subscriptionLink.textContent = null;
			subscriptionLink.setAttribute("class", "");
			
		}
		
		object.createSettingPanel();
		if (object._tab == 'subscriptionLink') {
			
			object.subscriptionDiteilPanel();
			document.getElementById('settingLink').setAttribute('class', 'menuItem');
			document.getElementById('settingPanel').setAttribute('class', 'hidden_panel');
			document.getElementById('subscriptionLink').setAttribute('class', 'menuItem active');
			document.getElementById('subscriptionPanel').classList.remove('hidden_panel');
			
		} else if (object._tab == 'aiAgentLink' && menuList.aiAgentLink != null) {
			
			document.getElementById('settingLink').setAttribute('class', 'menuItem');
			document.getElementById('settingPanel').setAttribute('class', 'hidden_panel');
			document.getElementById('aiAgentLink').setAttribute('class', 'menuItem active');
			document.getElementById('aiAgentPanel').classList.remove('hidden_panel');
			
		}
		
		object.initAiAgentPanel();
		
		for (var key in menuList) {
			
			var button = document.getElementById(key);
			button.classList.remove("hidden_panel");
			button.setAttribute("data-key", key);
			button.onclick = function(event) {
				
				var clickKey = this.getAttribute("data-key");
				object._console.log(clickKey);
				for (var key in menuList) {
					
					var link = document.getElementById(key);
					var panel = document.getElementById(menuList[key]);
					if (clickKey == key) {
						
						link.setAttribute("class", "menuItem active");
						panel.setAttribute("class", "");
						
						if (clickKey == 'aiAgentLink') {
							window.requestAnimationFrame(function() {
								var lists = document.querySelectorAll('#aiAgentPanel .bp-ai-tabs[role="tablist"]');
								for (var i = 0; i < lists.length; i++) {
									if (typeof lists[i]._updateTabScrollButtons === 'function') {
										lists[i]._updateTabScrollButtons();
									}
								}
							});
						} else if (clickKey == 'formLink') {
							
							object.createFormPanel();
							
						} else if (clickKey == 'courseLink') {
							
							object.createCoursePanel();
							
						} else if (clickKey == 'emailLink') {
							
							object.emailSettingPanel();
							
						} else if (clickKey == 'subscriptionLink') {
							
							object.subscriptionDiteilPanel();
							
						} else if (clickKey == 'syncLink') {
							
							object.syncPanel();
							
						} else if (clickKey == 'memberLink') {
							
							object.memberPanel();
							
						} else if (clickKey == 'holidayLink') {
							
							object.holidayPanel("share");
							
						} else if (clickKey == 'nationalHolidayLink') {
							
							object.holidayPanel("national");
							
						} else if (clickKey == 'cssLink') {
							
							object.cssPanel();
							
						} else if (clickKey == 'javascriptLink') {
							
							object.javascriptPanel();
							
						} else if (clickKey == 'blockEmailListsLink') {
							
							
							var loadingPanel = document.getElementById("loadingPanel");
							loadingPanel.classList.remove("hidden_panel");
							var postData = {mode: "getBlockEmailLists", nonce: object._nonce, action: object._action};
							var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
								
								object._console.log(json);
								object.blockEmailListsPanel(json);
								loadingPanel.classList.add("hidden_panel");
								
							});
							
						}
						
					}else{
						
						link.setAttribute("class", "menuItem");
						panel.setAttribute("class", "hidden_panel");
						
					}
					
				}
				
			};
			
		}
		
		object.initTabScrollControls(document.getElementById('tabFrame'));
		
	};
	
	Booking_Package_Settings.prototype.initTabScrollControls = function(tabFrame) {
		
		if (tabFrame == null) {
			
			return;
			
		}
		
		var wrapper = tabFrame.firstElementChild;
		if (wrapper == null) {
			
			return;
			
		}
		
		var menuList = wrapper.querySelector('.menuList');
		if (menuList == null) {
			
			return;
			
		}
		
		this.attachTabScrollControls(tabFrame, wrapper, menuList, 200);
	};

	Booking_Package_Settings.prototype.attachTabScrollControls = function(owner, wrapper, menuList, minStep) {
		if (typeof owner._updateTabScrollButtons === 'function') {
			
			owner._updateTabScrollButtons();
			if (typeof window.requestAnimationFrame === 'function') {
				
				window.requestAnimationFrame(owner._updateTabScrollButtons);
				
			}
			return;
			
		}
		
		if (wrapper == null) {
			wrapper = document.createElement('div');
			wrapper.className = 'bp-ai-tabs-scroll-wrapper';
			menuList.parentNode.insertBefore(wrapper, menuList);
			wrapper.appendChild(menuList);
		}
		wrapper.classList.add('bp_tab_scroll_wrapper');
		wrapper.style.overflowX = 'hidden';
		
		var viewport = document.createElement('div');
		viewport.className = 'bp_tab_scroll_viewport';
		if (wrapper.classList.contains('bp-ai-tabs-scroll-wrapper')) {
			viewport.classList.add('bp-ai-tabs-scroll-viewport');
		}
		wrapper.insertBefore(viewport, menuList);
		viewport.appendChild(menuList);
		
		var prevBtn = document.createElement('button');
		prevBtn.type = 'button';
		prevBtn.className = 'bp_tab_scroll_btn bp_tab_scroll_prev hidden_panel';
		prevBtn.setAttribute('aria-label', 'Scroll tabs left');
		var prevIcon = document.createElement('span');
		prevIcon.className = 'material-icons';
		prevIcon.textContent = 'chevron_left';
		prevBtn.appendChild(prevIcon);
		
		var nextBtn = document.createElement('button');
		nextBtn.type = 'button';
		nextBtn.className = 'bp_tab_scroll_btn bp_tab_scroll_next hidden_panel';
		nextBtn.setAttribute('aria-label', 'Scroll tabs right');
		var nextIcon = document.createElement('span');
		nextIcon.className = 'material-icons';
		nextIcon.textContent = 'chevron_right';
		nextBtn.appendChild(nextIcon);
		
		wrapper.insertBefore(prevBtn, viewport);
		wrapper.appendChild(nextBtn);
		
		var updateTabScrollButtons = function() {
			
			var hasOverflow = viewport.scrollWidth > viewport.clientWidth + 2;
			var canScrollLeft = hasOverflow && viewport.scrollLeft > 2;
			var canScrollRight = hasOverflow && (viewport.scrollLeft + viewport.clientWidth < viewport.scrollWidth - 2);
			
			if (canScrollLeft === true) {
				
				prevBtn.classList.remove('hidden_panel');
				
			} else {
				
				prevBtn.classList.add('hidden_panel');
				
			}
			
			if (canScrollRight === true) {
				
				nextBtn.classList.remove('hidden_panel');
				
			} else {
				
				nextBtn.classList.add('hidden_panel');
				
			}
			
		};
		
		prevBtn.addEventListener('click', function() {
			
			var step = Math.max(minStep, Math.floor(viewport.clientWidth * 0.6));
			viewport.scrollBy({ left: -step, behavior: 'smooth' });
			
		});
		
		nextBtn.addEventListener('click', function() {
			
			var step = Math.max(minStep, Math.floor(viewport.clientWidth * 0.6));
			viewport.scrollBy({ left: step, behavior: 'smooth' });
			
		});
		
		viewport.addEventListener('scroll', updateTabScrollButtons, { passive: true });
		window.addEventListener('resize', updateTabScrollButtons);
		if (typeof window.ResizeObserver === 'function') {
			
			var ro = new window.ResizeObserver(updateTabScrollButtons);
			ro.observe(viewport);
			ro.observe(menuList);
			owner._tabScrollResizeObserver = ro;
			
		}
		
		owner._updateTabScrollButtons = updateTabScrollButtons;
		updateTabScrollButtons();
		if (typeof window.requestAnimationFrame === 'function') {
			
			window.requestAnimationFrame(updateTabScrollButtons);
			
		}
		
	};
	
	Booking_Package_Settings.prototype.subscriptionDiteilPanel = function(){
		
		var object = this;
		//var upgrade = new Upgrade();
		object._console.log(object._setting_data.customer_id_for_subscriptions);
		object._console.log(object._setting_data.id_for_subscriptions);
		object._loadingPanel.classList.add("hidden_panel");
		var showBool = true;
		if (object._setting_data.customer_id_for_subscriptions == null && object._setting_data.id_for_subscriptions == null) {
			
			showBool = false;
			
		}
		
		var subscriptionData = {
			subscription_statu: object._i18n.get(object._setting_data.subscription_status),
			customer_id_for_subscriptions: object._setting_data.customer_id_for_subscriptions,
			id_for_subscriptions: object._setting_data.id_for_subscriptions,
			/** invoice_id_for_subscriptions: object._setting_data.invoice_id_for_subscriptions, **/
			expiration_date_for_subscriptions: object._setting_data.expiration_date_for_subscriptions,
			expiration_date: object._setting_data.expiration_date,
			customer_email_for_subscriptions: object._setting_data.customer_email_for_subscriptions
		};
		
		var nameList = {
			subscription_statu: object._i18n.get('Status'),
			customer_id_for_subscriptions: object._i18n.get("ID"),
			id_for_subscriptions: object._i18n.get("Subscription ID"),
			customer_email_for_subscriptions: object._i18n.get("Email Address"),
			expiration_date: object._i18n.get("Expiration Date"),
			
		};
		object._console.log(subscriptionData);
		
		var subscriptionPanel = document.getElementById("subscriptionPanel");
		subscriptionPanel.textContent = null;
		
		var canceledMessage = object.create('div', object._i18n.get('The subscription has been canceled, so the paid subscription will end after the current expiration date unless this plugin is uninstalled.'), null, null, 'color: #ff3333;', null, null);
		var resetSubscriptionMessage = object.create('div', object._i18n.get('Reset the subscription immediately.'), null, null, 'color: #ff3333; text-decoration: underline; cursor: pointer;', null, null);
		var table = object.create('table', null, null, 'subscriptionTable', null, 'emails_table table_option wp-list-table widefat fixed striped', null);
		subscriptionPanel.appendChild(table);
		
		for (var key in nameList) {
			
			var valueLabel = object.create('div', subscriptionData[key], null, null, null, null, null);
			var nameTh = object.create('th', nameList[key], null, null, null, null, null);
			var valueTd = object.create('td', null, [valueLabel], null, null, null, null);
			if (showBool == false && key !== 'subscription_statu') {
				
				valueTd.textContent = "";
				
			}
			
			if (key === 'expiration_date' && (object._setting_data.subscription_status === 'Canceled' || object._setting_data.subscription_status === 'Inactive' || object._setting_data.subscription_status === 'Renewal Failed')) {
				
				valueTd.appendChild(canceledMessage);
				valueTd.appendChild(resetSubscriptionMessage);
				
			}
			
			var tr = object.create('tr', null, [nameTh, valueTd], null, null, null, null);
			table.appendChild(tr);
			
		}
		
		var cancelSubscription = object.createButton(null, null, 'media-button button-primary button-large media-button-insert deleteButton', null, this._i18n.get("Cancel Subscription") );
		var updateSubscriptionPayments = object.createButton(null, 'margin-left: 10px;', 'w3tc-button-save button-primary', null, this._i18n.get("Manage Billing") );
		var updateSubscription = object.createButton(null, 'margin-left: 10px;', 'w3tc-button-save button-primary', null, this._i18n.get("Update Subscription") );
		
		var getSubscription = null;
		if (this._getSubscription != null) {
			
			getSubscription = this._getSubscription;
			
		}
		
		var buttonPanel = object.create('div', null, null, null, null, 'buttonPanel', null);
		if (showBool == true) {
			
			buttonPanel.appendChild(updateSubscriptionPayments);
			
		}
		buttonPanel.appendChild(updateSubscription);
		if (showBool === false) {
			
			getSubscription.classList.remove('hidden_panel');
			buttonPanel.appendChild(getSubscription);
			
		}
		
		subscriptionPanel.appendChild(buttonPanel);
		if (showBool == true) {
			
			buttonPanel.appendChild(cancelSubscription);
			
		}
		
		resetSubscriptionMessage.onclick = function(event) {
			
			var confirm = new Confirm(object._debug);
			confirm.dialogPanelShow(object._i18n.get("Warning"), object._i18n.get("Resetting the subscription will deactivate all premium features. Are you sure you want to reset the subscription?"), false, 0, function(response) {
				
				object._console.log(response);
				if (response == true) {
					
					object._loadingPanel.setAttribute("class", "loading_modal_backdrop");
					var postData = {mode: "resetSubscription", nonce: object._nonce, action: object._action, customer_id: subscriptionData.customer_id_for_subscriptions, subscriptions_id: subscriptionData.id_for_subscriptions};
					
					var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
						
						if (json['status'] === true) {
							
							object.subscriptionDiteilPanel();
							window.location.replace(object._setting_data.subscriptionLink);
							
						}
						object._loadingPanel.setAttribute("class", "hidden_panel");
						
					});
					
				}
				
			});
			
		};
		
		cancelSubscription.onclick = function(event){
			
			object._console.log(subscriptionData);
			
			var confirm = new Confirm(object._debug);
			confirm.dialogPanelShow(object._i18n.get("Attention"), object._i18n.get("Do you really cancel the subscription?"), false, 0, function(response) {
				
				object._console.log(response);
				if (response == true) {
					
					object._loadingPanel.setAttribute("class", "loading_modal_backdrop");
					var postData = {mode: "deletePaidSubscription", type: "delete", nonce: object._nonce, action: object._action, customer_id: subscriptionData.customer_id_for_subscriptions, subscriptions_id: subscriptionData.id_for_subscriptions, delete_customer_id: 1, subscription_mode: 'cancelSubscription'};
					object.setFunction("subscriptionDiteilPanel", postData);
					var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
						
						if (json['status'] != 'error') {
							
							object.subscriptionDiteilPanel();
							window.location.replace(object._setting_data.subscriptionLink);
							
						}
						object._loadingPanel.setAttribute("class", "hidden_panel");
						
					});
					
				}
				
			});
			
		};
		
		updateSubscription.onclick = function() {
			
			updateSubscriptionPayments.classList.add("hidden_panel");
			table.classList.add("hidden_panel");
			updateSubscription.classList.add("hidden_panel");
			cancelSubscription.classList.add("hidden_panel");
			if (getSubscription != null) {
				
				getSubscription.classList.add('hidden_panel');
				
			}
			
			var updateTable = object.create('table', null, null, null, null, 'emails_table table_option wp-list-table widefat fixed striped', null);
			subscriptionPanel.appendChild(updateTable);
			
			var subscriptionData = {
				customer_id_for_subscriptions: null,
				subscriptions_id_for_subscriptions: null,
			};
			
			var nameList = {
				customer_id_for_subscriptions: object._i18n.get("ID"),
				subscriptions_id_for_subscriptions: object._i18n.get("Subscription ID"),
			};
			
			for (var key in nameList) {
				
				var nameTh = object.create('th', nameList[key], null, null, null, null, null);
				var input = object.createInputElement('input', 'text', null, null, null, null, key, null, 'regular-text', null);
				
				if (key == 'customer_id_for_subscriptions') {
					
					input.value = object._setting_data.customer_id_for_subscriptions;
					subscriptionData[key] = object._setting_data.customer_id_for_subscriptions;
					
				} else if (key == 'subscriptions_id_for_subscriptions') {
					
					input.value = object._setting_data.id_for_subscriptions;
					subscriptionData[key] = object._setting_data.id_for_subscriptions;
					
				}
				
				input.onchange = function() {
					
					var input = this;
					subscriptionData[input.id] = input.value;
					
				};
				
				var valueTd = object.create('td', null, [input], null, null, null, null);
				var tr = object.create('tr', null, [nameTh, valueTd], null, null, null, null);
				updateTable.appendChild(tr);
				
			}
			
			var updateSubscriptionButton = object.createButton(null, 'margin-top: 1em;', 'w3tc-button-save button-primary tokenButton', null, object._i18n.get("Update") );
			subscriptionPanel.appendChild(updateSubscriptionButton);
			updateSubscriptionButton.onclick = function() {
				
				object._console.log(subscriptionData);
				var postData = {mode: "lookingForSubscription", nonce: object._nonce, action: object._action, url: this._url};
				var send = true;
				for (var key in subscriptionData) {
					
					if (subscriptionData[key] == null || subscriptionData[key].length == 0) {
						
						send = false;
						window.alert(object._i18n.get("There are blank fields."));
						break;
						
					} else {
						
						postData[key] = subscriptionData[key];
						
					}
					
				}
				
				if (send == true) {
					
					object._console.log(send);
					object._console.log(postData);
					object.setFunction("subscriptionDiteilPanel", postData);
					object._loadingPanel.setAttribute("class", "loading_modal_backdrop");
					new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json) {
						
						object._console.log(json);
						object._loadingPanel.setAttribute("class", "hidden_panel");
						if (parseInt(json.status) === 1) {
							
							window.location.reload();
							
						} else {
							
							if (json.errorMessage.length > 0) {
								
								window.alert(json.errorMessage);
								
							} else {
								
								window.alert(object._i18n.get("We could not find your information"));
								
							}
							
						}
						
					});
					
				}
				
			};
			
		};
		
		updateSubscriptionPayments.onclick = function() {
			
			object._loadingPanel.setAttribute("class", "loading_modal_backdrop");
			var form = document.createElement("form");
			form.method = "post";
			form.action = object._my_subscription_url;
			subscriptionPanel.appendChild(form);
			var subscriptionDiteils = {
				customer_id: object._setting_data.customer_id_for_subscriptions,
				subscriptions_id: object._setting_data.id_for_subscriptions,
				email: object._setting_data.customer_email_for_subscriptions,
				local: object._setting_data.locale,
				return_url: object._setting_data.return_url,
			}
			
			for (var key in subscriptionDiteils) {
				
				var hiddenPanel = object.createInputElement('input', 'hidden', key, subscriptionDiteils[key], null, null, null, null, null, null);
				form.appendChild(hiddenPanel);
				
			}
			form.submit();
			
		};
		
		
		if (object._setting_data.subscription_status === 'Canceled') {
			
			cancelSubscription.disabled = true;
			updateSubscription.disabled = true;
			cancelSubscription.onclick = function(){};
			updateSubscription.onclick = function(){};
			
		}
	
	};
	
	Booking_Package_Settings.prototype.sortData = function(key, className, list, panel, mode){
		
		var object = this;
		object._console.log(list);
		var sortBool = false;
		var panelList = panel.getElementsByClassName(className);
		for(var i = 0; i < list.length; i++){
			
			var index = parseInt(panelList[i].getAttribute("data-key"));
			if(i != index){
				
				sortBool = true;
				break;
				
			}
			
		}
		
		var keyList = [];
		var indexList = [];
		if(sortBool === true){
			
			for(var i = 0; i < panelList.length; i++){
				
				keyList.push(list[i][key]);
				var index = parseInt(panelList[i].getAttribute("data-key"));
				indexList.push(index);
				object._console.log(panelList[i]);
				
			}
			
		}
		
		object._console.log(keyList);
		object._console.log(indexList);
		return sortBool;
		
	};
	
	Booking_Package_Settings.prototype.changeRank = function(key, className, list, panel, mode, callback){
		
		var object = this;
		object._loadingPanel.setAttribute("class", "loading_modal_backdrop");
		var newList = [];
		var keyList = [];
		var indexList = [];
		
		var panelList = panel.getElementsByClassName(className);
		for(var i = 0; i < panelList.length; i++){
			
			
			var panelKey = parseInt(panelList[i].getAttribute("data-key"));
			newList.push(list[panelKey]);
			keyList.push(list[panelKey][key]);
			
			indexList.push(i);
			object._console.log(panelList[i]);
			
		}
		
		var postData = {mode: mode, nonce: object._nonce, action: object._action, keyList: keyList.join(","), indexList: indexList.join(",")};
		object.setFunction("changeRank", postData);
		var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
			
			callback(json);
			object._loadingPanel.setAttribute("class", "hidden_panel");
			
		});
		
		return newList;
		
	};
	
	Booking_Package_Settings.prototype.isJSON = function(arg) {
		
		arg = (typeof arg === "function") ? arg() : arg;
		if (typeof arg  !== "string") {
			return false;
		}
    	
		try {
			arg = (!JSON) ? eval("(" + arg + ")") : JSON.parse(arg);
			return true;
		} catch (e) {
			return false;
		}
		
	};
	
	Booking_Package_Settings.prototype.blockEmailListsPanel = function(emails) {
		
		var object = this;
		object._console.log(emails);
		var blockEmailListsTable = document.getElementById('blockEmailListsTable');
		blockEmailListsTable.textContent = null;
		
		var blockTypeField = document.getElementById(object._prefix + 'blockType');
		var valueField = document.getElementById(object._prefix + 'newEmail');
		var addButton = document.getElementById(object._prefix + 'addBlockEmail');
		
		addButton.onclick = function() {
			
			object._console.log(this);
			var value = valueField.value;
			var blockType = (blockTypeField != null) ? blockTypeField.value : 'auto';
			object._console.log(value);
			if (value.length == 0) {
				
				return null;
				
			}
			var loadingPanel = document.getElementById("loadingPanel");
			loadingPanel.classList.remove("hidden_panel");
			var postData = {mode: "addBlockEmail", nonce: object._nonce, action: object._action, email: value, type: blockType};
			var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
				
				object._console.log(json);
				loadingPanel.classList.add("hidden_panel");
				if (json.status == 'error') {
					
					window.alert(json.message);
					
				} else {
					
					document.getElementById(object._prefix + 'newEmail').value = null;
					object.blockEmailListsPanel(json.blocskList);
					
				}
				
			});
			
		};
		
		var typeTd = object.create('td', object._i18n.get('Type'), null, null, null, 'headerType', null);
		var valueTd = object.create('td', object._i18n.get('Value'), null, null, null, null, null);
		var dateTd = object.create('td', object._i18n.get('Date'), null, null, null, null, null);
		var deleteTd = object.create('td', object._i18n.get('Delete'), null, null, null, 'headerDelete', null);
		var header = object.create('tr', null, [typeTd, valueTd, dateTd, deleteTd], null, null, null, null);
		blockEmailListsTable.appendChild(header);
		
		for (var i = 0; i < emails.length; i++) {
			
			var email = emails[i];
			object._console.log(email);
			var itemTypeLabel = (email.type === 'ip') ? object._i18n.get('IP Address') : object._i18n.get('Email');
			var itemTypeTd = object.create('td', itemTypeLabel, null, null, null, null, null);
			var dateTd = object.create('td', email.date, null, null, null, null, null);
			var valueLabel = object.create('span', email.value, null, null, null, null, null);
			var emailTd = object.create('td', null, [valueLabel], null, null, null, null);
			var deleteButton = object.create('label', 'delete', null, null, null, 'material-icons deleteLink', {key: email.key} );
			var deleteTd = object.create('td', null, [deleteButton], null, null, null, null);
			var tr = object.create('tr', null, [itemTypeTd, emailTd, dateTd, deleteTd], 'delete_' + email.key, null, null, null);
			deleteButton.addEventListener('click', function() {
				
				var key = this.getAttribute('data-key');
				var tr = document.getElementById('delete_' + key);
				object._console.log(key);
				object._console.log(tr);
				
				var loadingPanel = document.getElementById("loadingPanel");
				loadingPanel.classList.remove("hidden_panel");
				var postData = {mode: "deleteBlockEmail", nonce: object._nonce, action: object._action, key: parseInt(key)};
				var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
					
					object._console.log(json);
					loadingPanel.classList.add("hidden_panel");
					object.blockEmailListsPanel(json);
					
				});
				
			});
			
			
			blockEmailListsTable.appendChild(tr);
			
		}
		
	};
	
	Booking_Package_Settings.prototype.syncPanel = function(){
		
		var object = this;
		var google_calendar_api_panel = function(messagePanel, parse_url, bookingSyncList){
    		
    		object._console.log(bookingSyncList.booking_package_googleCalendar_json);
    		object._console.log(parse_url);
    		var sync_url = parse_url.scheme + "://" + parse_url.host + "/?webhook=google";
    		object._console.log("sync_url = " + sync_url);
    		
    		var client_email = "no value";
    		var booking_package_googleCalendar_json = bookingSyncList.booking_package_googleCalendar_json.value;
    		if(booking_package_googleCalendar_json != null && booking_package_googleCalendar_json.length != 0){
    			
    			if(object.isJSON(booking_package_googleCalendar_json)){
    				
    				var json = JSON.parse(booking_package_googleCalendar_json);
    				client_email = json.client_email;
    				object._console.log(client_email);
    				
    			}
    			
    		}
    		
    		var google_calendar_api = document.getElementById("google_calendar_api").cloneNode(true);
    		google_calendar_api.classList.remove("hidden_panel");
    		google_calendar_api.setAttribute("class", "");
    		messagePanel.appendChild(google_calendar_api);
    		
    		
    	}
		
		object._console.log(object._bookingSyncList);
		var bookingSync_table = document.getElementById("bookingSync_table");
		bookingSync_table.textContent = null;
		var inputData = {};
		var messageList = {};
		messageList["Google_Calendar"] = "";

    	for(var i in object._bookingSyncList){
    		
    		var disabled = false;
    		
    		if(i == 'Google_Calendar'){
    			
    			if(typeof ExtensionsFunction != "function"){
    				
    				disabled = true;
    				
    			}
    			
    		}
    		
    		var title = object.create('div', 'iCalendar', null, null, null, 'title', null);
    		bookingSync_table.appendChild(title);
    		
    		if(messageList[i] != null){
    			
    			var message = object.create('div', messageList[i], null, null, null, null, null);
    			bookingSync_table.appendChild(message);
    			
    			
    		}
    		
    		var table = object.create('table', null, null, null, null, 'form-table', null);
    		bookingSync_table.appendChild(table);
    		for(var key in object._bookingSyncList[i]){
    			
    			object._console.log(object._bookingSyncList[i]);
    			var list = object._bookingSyncList[i][key];
    			var th = object.create('th', list.name, null, null, null, null, null);
    			th.setAttribute("scope", "row");
				
				var inputPanel = object.createInput(key, list, inputData, disabled, false);
				if(list.inputType == "CUSTOMIZE"){
					
					object._console.log("CUSTOMIZE");
					var tokenDate = list;
					var tokenButton = object.createButton(null, null, 'w3tc-button-save button-primary tokenButton', {key: key}, this._i18n.get("Refresh Token") );
					var tokenValue = object.createInputElement('input', 'text', null, tokenDate.home + "?ical=" + tokenDate.value + '&site=' + object._siteToken, null, null, null, null, 'tokenValue', null);
					tokenValue.setAttribute("readonly", "readonly");
					tokenValue.style.width = "100%";
					inputPanel.appendChild(tokenValue);
					inputPanel.appendChild(tokenButton);
					tokenValue.onclick = function(){
                        
                        this.focus();
                        this.select();
                        
                    }
					
					tokenButton.onclick = function(){
						
						var key = this.getAttribute("data-key");
						object.refreshToken(key, function(new_token){
							
							object._console.log(new_token);
							tokenValue.value = tokenDate.home + "?ical=" + new_token.token  + '&site=' + object._siteToken;
							
						});
						
					}
					
				}
				
				var td = object.create('td', null, [inputPanel], null, null, null, null);
				if(list['type'] == 'radio' || list['type'] == 'check' || list['type'] == 'select'){
					
					object._console.log(list['type']);
					if(typeof list['valueList'] == 'object'){
						
						object._console.log(list['valueList']);
						
					}
				
				}
				
				var tr = object.create('tr', null, [th, td], null, null, null, null);
				tr.setAttribute("valign", "top");
				table.appendChild(tr);
    			
    		}
    		
		}
		
		object._console.log(inputData);
    	if(inputData.booking_app_googleCalendar_json){
    		
    		object._console.log(inputData.booking_app_googleCalendar_json.textBox);
    		var errorMessage = 'To display "Client ID" here, enter JSON in "Service account".';
    		var client_id_for_google = document.getElementById("client_id_for_google");
    		var value = inputData.booking_app_googleCalendar_json.textBox.value;
    		if(value.length != 0){
    			
    			var value = JSON.parse(value);
    			var client_email = value.client_email;
    			client_id_for_google.value = client_email;
    			object._console.log(client_id_for_google);
    			
    		}else{
    			
    			client_id_for_google.value = errorMessage;
    			
    		}
    		
    		inputData.booking_app_googleCalendar_json.textBox.onchange = function(){
    			
    			var value = inputData.booking_app_googleCalendar_json.textBox.value;
    			var value = JSON.parse(value);
    			if(value.client_email){
    				
    				var client_email = value.client_email;
    				client_id_for_google.value = client_email;
    				object._console.log(client_email);
    				object._console.log(client_id_for_google);
    				
    			}else{
    				
    				client_id_for_google.value = errorMessage;
    				
    			}
    			
   			}
   			
   		}
   		
		document.getElementById("save_bookingSync").onclick = function(){
        	
        	var postData = {mode: 'setting', type: 'bookingSync', nonce: object._nonce, action: object._action};
        	var input = new Booking_Package_Input(object._debug);
        	object._console.log(inputData);
        	var valueList = {};
        	
        	for(var i in object._bookingSyncList){
        		
        		for(var key in object._bookingSyncList[i]){
					
					if(inputData[key] != null){
						
						object._console.log(key);
						object._console.log(object._bookingSyncList[i][key]);
						object._console.log(inputData[key]);
						var bool = input.inputCheck(key, object._bookingSyncList[i][key], inputData[key], valueList);
						var value = valueList[key].join(',');
						if(value.length == 0 && Object.keys(inputData[key]).length == 1 && object._bookingSyncList[i][key].inputType == "CHECK"){
							value = 0;
						}
						
						postData[key] = value;
						
					}
        		
				}
				
        	}
			object._console.log(valueList);
			object._console.log(postData);
			
			if(postData.booking_package_googleCalendar_json != null && postData.booking_package_googleCalendar_json.length != 0 && object.isJSON(postData.booking_package_googleCalendar_json) == false){
				
				var confirm = new Confirm(object._debug);
				confirm.alertPanelShow(object._i18n.get("Error"), "The Service account must be in JSON format.", false, function(){});
				return null;
				
			}
			
			var loadingPanel = document.getElementById("loadingPanel");
			loadingPanel.classList.remove("hidden_panel");
			var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
				
				object._console.log(json);
				object._console.log(object._bookingSyncList);
				object._bookingSyncList.iCal.booking_package_ical_active.value = json.iCal.booking_package_ical_active;
				object._bookingSyncList.iCal.booking_package_syncPastCustomersForIcal.value = json.iCal.booking_package_syncPastCustomersForIcal;
				loadingPanel.classList.add("hidden_panel");
				
			});
        	
    	}
		
	};
	
	Booking_Package_Settings.prototype.holidayPanel = function(mode){
		
		var object = this;
		object._console.log("holidayPanel");
		var holidayPanel = document.getElementById("holidayPanel");
		var regularHolidays = object._setting_data.regularHolidays;
		if (mode == 'national') {
			
			holidayPanel = document.getElementById("nationalHolidayPanel");
			regularHolidays = object._setting_data.nationalHolidays;
			
		}
		var month = parseInt(regularHolidays.date.month);
		var year = parseInt(regularHolidays.date.year);
		object._console.log(regularHolidays);
		var weekName = [object._i18n.get('Sun'), object._i18n.get('Mon'), object._i18n.get('Tue'), object._i18n.get('Wed'), object._i18n.get('Thu'), object._i18n.get('Fri'), object._i18n.get('Sat')];
        var calendar = new Booking_App_Calendar(weekName, object._setting_data.dateFormat, object._setting_data.positionOfWeek, object._setting_data.positionTimeDate, object._startOfWeek, object._i18n, object._debug);
		
		var calendarPanel = document.getElementById("holidaysCalendarPanel");
		calendarPanel.classList.add("hidden_panel");
		calendarPanel.textContent = null;
		if (mode == 'national') {
			
			calendarPanel = document.getElementById("nationalHolidaysCalendarPanel");
			calendarPanel.classList.add("hidden_panel");
			calendarPanel.textContent = null;
			
		}
		
		calendar.holidayPanel(mode, holidayPanel, calendarPanel, month, year, regularHolidays, function(postData, callback) {
			
			postData.nonce = object._nonce;
			postData.action = object._action;
			object._console.log(postData);
			var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
				
				object._console.log(json);
				if (mode == 'share') {
					
					object._setting_data.regularHolidays = json;
					
				} else if (mode == 'national') {
					
					object._setting_data.nationalHolidays = json;
					
				}
				
				callback(true, json);
				
			});
			
		});
		
	};
	
	Booking_Package_Settings.prototype.memberPanel = function(){
		
		var object = this;
		object._console.log("memberPanel");
		var memberSetting = object._setting_data.memberSetting;
		object._console.log(memberSetting);
		var memberPanel = document.getElementById("memberPanel");
		if(parseInt(object._isExtensionsValid) == 1){
			
			var tags = memberPanel.getElementsByClassName("extensionsValid");
			object._console.log(tags);
			for(var i = 0; i < tags.length; i++){
				
				tags[i].classList.add("hidden_panel");
				
			}
			
		}
		//memberPanel.textContent = "Member";
		for(var key in memberSetting){
			
			var data = memberSetting[key];
			if(data.value != null && typeof data.value == "string"){
				
				data.value = data.value.replace(/\\/g, "");
				
			}
			
			object._console.log(data);
			var inputElement = document.getElementById(key);
			object._console.log(inputElement);
			if(inputElement.tagName == "INPUT" && inputElement.type.toLocaleUpperCase() == "CHECKBOX"){
				
				object._console.log(inputElement.type.toLocaleUpperCase());
				if(parseInt(data.value) == 1){
					
					inputElement.checked = true;
					
				}
				
			}else if(inputElement.tagName == "INPUT" && inputElement.type.toLocaleUpperCase() == "TEXT"){
				
				object._console.log(inputElement.type.toLocaleUpperCase());
				inputElement.value = data.value;
				
			}else if(inputElement.tagName == "TEXTAREA"){
				
				inputElement.textContent = data.value;
				
			}
			
		}
		
		var save_member_setting_button = document.getElementById("save_member_setting_button");
		if(parseInt(object._isExtensionsValid) == 1){
			
			save_member_setting_button.removeEventListener("click", null);
			save_member_setting_button.onclick = function(){
				
				var postData = {mode: 'updateMemberSetting', nonce: object._nonce, action: object._action};
				for(var key in memberSetting){
					
					var data = memberSetting[key];
					var inputElement = document.getElementById(key);
					if(data.inputType.toLocaleUpperCase() == "CHECK"){
						
						postData[key] = 0;
						if(inputElement.checked == true){
							
							postData[key] = 1;
							
						}
						
					}else if(data.inputType.toLocaleUpperCase() == "TEXT"){
						
						postData[key] = inputElement.value;
						
					}else if(data.inputType.toLocaleUpperCase() == "TEXTAREA"){
						
						postData[key] = inputElement.value;
						
					}
					
				}
				
				object._console.log(postData);
				var loadingPanel = document.getElementById("loadingPanel");
	        	loadingPanel.classList.remove("hidden_panel");
	        	object.setFunction("memberPanel", postData);
	        	var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
					
					object._console.log(json);
					object._setting_data.memberSetting = json;
					loadingPanel.classList.add("hidden_panel");
										
				});
				
			}
			
		}else{
			
			save_member_setting_button.disabled = true;
			
		}
		
	};
	
	Booking_Package_Settings.prototype.cssPanel = function() {
		
		var object = this;
		object._console.log("cssPanel");
		var $textarea = jQuery('#css_textarea');
		if ($textarea.length === 0) return;
		
		if (object._wpEditor == null) {
			
			if (typeof wp !== 'undefined' && wp.codeEditor && typeof my_editor_settings !== 'undefined') {
				
				var settings = jQuery.extend(true, {}, my_editor_settings);
				settings.codemirror.mode = "css";
				settings.codemirror.lint = false;
				settings.codemirror.indentUnit = 4;
				settings.codemirror.lineNumbers = true;
				
				object._wpEditor = wp.codeEditor.initialize($textarea, settings);
            	object._wpEditor.codemirror.focus();
				
			}
			
			
		} else {
			
			object._wpEditor.codemirror.refresh();
			
		}
		
		document.getElementById("save_css").onclick = function() {
			
			if (object._wpEditor) {
				
				const value = object._wpEditor.codemirror.getValue();
				console.log(value);
				object._console.log(value);
				var loadingPanel = document.getElementById("loadingPanel");
		    	loadingPanel.classList.remove("hidden_panel");
		    	
		    	var postData = {mode: 'updateCss', nonce: object._nonce, action: object._action, value: value};
				object._console.log(postData);
		    	var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
					
					object._console.log(json);	
					loadingPanel.classList.add("hidden_panel");
										
				});
				
			}
			
		}
		
	};
	
	Booking_Package_Settings.prototype.javascriptPanel = function() {
		
		var object = this;
		object._console.log("javascriptPanel");
		object._console.log("_isExtensionsValid = " + object._isExtensionsValid);
		var $textarea = jQuery('#javascript_booking_package');
		if ($textarea.length === 0) return;
		
		if (object._wpJavaScriptEditor == null) {
			
			if (typeof wp !== 'undefined' && wp.codeEditor && typeof my_editor_settings !== 'undefined') {
				
				var settings = jQuery.extend(true, {}, my_editor_settings);
				settings.codemirror.mode = "javascript";
				settings.codemirror.lint = false;
				settings.codemirror.indentUnit = 4;
				settings.codemirror.lineNumbers = true;
				
				object._wpJavaScriptEditor = wp.codeEditor.initialize($textarea, settings);
            	object._wpJavaScriptEditor.codemirror.focus();
				
			}
			
			
		} else {
			
			object._wpJavaScriptEditor.codemirror.refresh();
			
		}
		
		document.getElementById("save_javascript").onclick = function() {
			
			if (object._wpJavaScriptEditor) {
				
				const value = object._wpJavaScriptEditor.codemirror.getValue();
				object._console.log(value);
				var loadingPanel = document.getElementById("loadingPanel");
				loadingPanel.classList.remove("hidden_panel");
				
				var postData = {mode: 'updateJavaScript', nonce: object._nonce, action: object._action, value: value};
				object._console.log(postData);
				var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
					
					object._console.log(json);	
					loadingPanel.classList.add("hidden_panel");
					
				});
				
			}
			
		}
		
	};
	
	Booking_Package_Settings.prototype.createSettingPanel = function() {
		
		var object = this;
		
		var links = {
			Mailgun: "https://www.mailgun.com/",
			twilio: "https://www.twilio.com/",
			Stripe: "https://stripe.com",
			PayPal: "https://developer.paypal.com",
			reCAPTCHA: "https://www.google.com/recaptcha/",
			hCaptcha: "https://www.hcaptcha.com/",
		}
		
		object._loadingPanel.classList.add("hidden_panel");
		object._console.log(object._settingList);
		document.getElementById("settingPanel").classList.remove("hidden_panel");
		var setting_table = document.getElementById("setting_table");
		var inputData = {};
		var messageList = {};
		
		for(var i in object._settingList){
			
			var disabled = false;
			if (links[i] != null) {
				
				var title = object.create('a', i, null, null, null, 'title', null);
				title.href = links[i];
				title.target = "_blank";
				setting_table.appendChild(title);
				
				if (i == 'twilio') {
					
					title.textContent = i + ' SMS';
					
				}
				
			} else {
				
				var title = object.create('div', object._i18n.get(i), null, null, null, 'title', null);
				setting_table.appendChild(title);
				
			}
			
			if (messageList[i] != null) {
				
				var message = object.create('div', messageList[i], null, null, null, null, null);
				setting_table.appendChild(message);
				
			}
			
			var table = object.create('table', null, null, null, null, 'form-table', null);
			setting_table.appendChild(table);
			for (var key in object._settingList[i]) {
				
				var list = object._settingList[i][key];
				disabled = false;
				if (object._isExtensionsValid == 0 && parseInt(list.isExtensionsValid) == 1) {
					
					disabled = true;
					
				}
				
				var settingNameSpan = object.create('span', list.name, null, null, null, null, null);
				var th = object.create('th', null, [settingNameSpan], null, null, null, null);
				th.setAttribute("scope", "row");
				if (list.deprecated != null && list.deprecated === true) {
					
					object._console.log(list.deprecated);
					var deprecatedSpan = object.create('span', object._i18n.get('Deprecated'), null, null, null, 'deprecatedSpan', null);
					th.appendChild(deprecatedSpan);
					
				}
				
				var idBool = false;
				if (i == 'Design') {
					idBool = true;
				}
				
				var inputPanel = object.createInput(key, list, inputData, disabled, idBool);
				var td = object.create('td', null, [inputPanel], null, null, null, null);
				if (list['type'] == 'radio' || list['type'] == 'check' || list['type'] == 'select') {
					
					object._console.log(list['type']);
					object._console.log(list.valueList);
					if (typeof list['valueList'] == 'object') {
						
						object._console.log(list['valueList']);
						
					}
				
				}
				
				var tr = object.create('tr', null, [th, td], null, null, null, null);
				tr.setAttribute("valign", "top");
				table.appendChild(tr);
				
				if(i == 'Design' && list.js != null){
					
					(function( $ ) {
						
						$(function() {
							
							object._console.log("key = " + key);
							object._console.log($('#' + key));
							object._console.log(typeof $('#' + key).wpColorPicker);
							if (typeof $('#' + key).wpColorPicker == 'function') {
								
								object._console.log(typeof $('#' + key).wpColorPicker());
								$('#' + key).wpColorPicker();
								
							}
							
						});
						
					})( jQuery );
					
				}
				
			}
			
		}
		
		document.getElementById('booking_package_googleReCAPTCHA_active_1').onclick = function() {
			
			object._console.log(this);
			var hCaptcha_0 = document.getElementById('booking_package_hCaptcha_active_0');
			var hCaptcha_1 = document.getElementById('booking_package_hCaptcha_active_1');
			if (this.checked === true) {
				
				if (hCaptcha_0 != null) {
					
					hCaptcha_0.checked = true;
					hCaptcha_1.checked = false;
					
				}
				
			}
			
		};
		
		document.getElementById('booking_package_hCaptcha_active_1').onclick = function() {
			
			object._console.log(this);
			var reCaptcha_0 = document.getElementById('booking_package_googleReCAPTCHA_active_0');
			var reCaptcha_1 = document.getElementById('booking_package_googleReCAPTCHA_active_1');
			if (this.checked === true) {
				
				if (reCaptcha_0 != null) {
					
					reCaptcha_0.checked = true;
					reCaptcha_1.checked = false;
					
				}
				
			}
			
		};
    	
    	document.getElementById("save_setting").onclick = function(){
        	
        	var loadingPanel = document.getElementById("loadingPanel");
        	loadingPanel.classList.remove("hidden_panel");
        	
        	var postData = {mode: 'setting', nonce: object._nonce, action: object._action};
        	var input = new Booking_Package_Input(object._debug);
        	object._console.log(inputData);
        	var valueList = {};
        	
        	for (var i in object._settingList) {
        		
        		for (var key in object._settingList[i]) {
					
					if (inputData[key] != null) {
						
						object._console.log(key);
						object._console.log(object._settingList[i][key]);
						object._console.log(inputData[key]);
						if (object._settingList[i][key]['inputType'] !== 'MULTIPLE_FIELDS') {
							
							var bool = input.inputCheck(key, object._settingList[i][key], inputData[key], valueList);
							
						} else {
							
							(function(options, inputObject, postData) {
								
								for (var i = 0; i < options.length; i++) {
									
									var key = options[i].key;
									var bool = input.inputCheck(key, options[i], inputObject[i].inputObjects, valueList);
									postData[key] = options[i].value;
									if (inputObject[i].inputType === 'TEXT') {
										
										postData[key] = inputObject[i].inputObjects[0].value;
										
									}
									
									
								}
								
								
								
							})(object._settingList[i][key]['valueList'], inputData[key], postData);
							
						}
						
						object._console.log(valueList);
						object._console.log(typeof valueList[key]);
						var value = [];
						if (typeof valueList[key] == 'object') {
							
							value = valueList[key].join(',');
							
						} else if (valueList[key] != null) {
							
							value = JSON.parse(valueList[key]);
							
						}
						
						if(value.length == 0 && Object.keys(inputData[key]).length == 1 && object._settingList[i][key].inputType == "CHECK"){
							value = 0;
						}
						
						postData[key] = value;
						
					}
        			
				}
				
        	}
        	
        	object._console.log(valueList);
        	object._console.log(postData);
        	var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
				
				object._console.log(json);	
				loadingPanel.classList.add("hidden_panel");
									
			});
        	
    	}
		
	};
	
	Booking_Package_Settings.prototype.getInputData = function(inputTypeList, inputData){
		
		var object = this;
		var postData = {};
		for(var key in inputTypeList){
			
			object._console.log(key);
			var values = [];
			var inputType = inputTypeList[key];
			object._console.log(inputType);
			for (var inputKey in inputData[key]) {
				
				var bool = true;
				if (inputType['inputType'] == 'TEXT' || inputType['inputType'] == 'TEXTAREA') {
					
					if (inputData[key][inputKey].value.length == 0 && inputType.inputLimit == '1') {
						
						bool = false;
						
					} else {
						
						values.push(inputData[key][inputKey].value);
						
					}
					
				} else if (inputType['inputType'] == 'CHECK' || inputType['inputType'] == 'RADIO') {
					
					if (inputData[key][inputKey].checked == true) {
					
					values.push(inputData[key][inputKey].getAttribute("data-value"));
					
					}
					
				} else if (inputType['inputType'] == 'OPTION') {
					
					if (inputData[key][inputKey].checked == true) {
						
						values.push(inputData[key][inputKey].value);
						
					}
					
				} else if (inputType['inputType'] == 'SELECT') {
					
					var index = inputData[key][inputKey].selectedIndex;
					values.push(inputData[key][inputKey].options[index].value);
					
				} else if (inputType['inputType'] == 'MULTIPLE_FIELDS') {
                    
                    object._console.log('MULTIPLE_FIELDS');
                    object._console.log(key);
                    object._console.log(inputKey);
                    object._console.log(inputType);
                    var field = inputData[key][inputKey];
                    var inputObjects = field.inputObjects;
                    object._console.log(field);
                    object._console.log(inputObjects);
                    if (field.inputType == 'CHECK' || field.inputType == 'RADIO') {
                        
                        var checkValues = [];
                        for (var objectKey in inputObjects) {
                            
                            var inputObject = inputObjects[objectKey];
                            if (inputObject.checked === true) {
                                
                                checkValues.push(inputObject.getAttribute("data-value"));
                                
                            }
                            
                        }
                        
                        postData[field.key] = checkValues.join(',');
                        
                    } else if (field.inputType == 'SELECT') {
                        
                        var inputObject = inputObjects[0];
                        var index = inputObject.selectedIndex;
                        object._console.log(inputObject)
                        object._console.log(index);
                        if (inputObject.options[index] != null) {
                            
                            object._console.log(inputObject.options[index].value);
                            postData[field.key] = inputObject.options[index].value;
                            
                        }
                        
                    } else if (field.inputType == 'TEXT') {
                        
                        var inputObject = inputObjects[0];
                        postData[field.key] = inputObject.value;
                        
                    }
                    
                    console.error(postData);
                    
                }
				
			}
			
			if (bool === true) {
				
				postData[key] = values.join(",");
				
			} else {
				
				postData[key] = false;
				
			}
			
			//postData[key] = false;
			object._console.log(inputData[key]);
			
		}
		
		return postData;
		
	};
	
	Booking_Package_Settings.prototype.createInput = function(inputName, input, inputData, disabled, idBool){
		
		var object = this;
		object._console.log("createInput");
		object._console.log(input);
		if(typeof input['value'] == "string" && inputName != 'booking_package_googleCalendar_json'){
			
			input['value'] = input['value'].replace(/\\/g, "");
			
		}
		
		var isExtensionsValid = 0;
		if(input.isExtensionsValid != null){
			
			isExtensionsValid = parseInt(input.isExtensionsValid);
			
		}
		var list = null;
		if(input['valueList'] != null){
			
			list = input['valueList'];
			
		}
		
		var deprecated = false;
		if (input.deprecated != null && input.deprecated === true) {
			
			deprecated = true;
			object._console.log(input.deprecated);
			
		}
		
		object._console.log(list);
		var valuePanel = object.create('div', null, null, null, null, 'valuePanel', null);
		if (isExtensionsValid == 1 && object._isExtensionsValid == 0) {
			
			object._console.log("isExtensionsValid = " + isExtensionsValid);
			var extensionsValidPanel = object.create('div', object._i18n.get("Paid plan subscription required."), null, null, null, 'extensionsValid', null);
            valuePanel.appendChild(extensionsValidPanel);
			
		}
		
		if (input['inputType'] == 'MULTIPLE_FIELDS') {
			
			object._console.log('MULTIPLE_FIELDS');
            object._console.log(input);
            object._console.log(input.value);
            var timeColorPicker =[];
            valuePanel.id = 'setting_' + input.key;
            inputData[inputName] = [];
            var fields = input.valueList;
            for (var i = 0; i < fields.length; i++) {
                
                var fieldKey = i;
                var field = fields[i];
                
                var fieldPanel = document.createElement('div');
                if (field.inputType == 'COLOR') {
                    
                    var valueName = object.create('div', field.name, null, null, null, 'multiple_fields_margin_top', null);
                    valuePanel.appendChild(valueName);
                    
                    var color = document.createElement("input");
                    color.type = "text";
                    color.id = field.key + "_color";
                    color.setAttribute("data-key", fieldKey);
                    color.value = field.value;
                    valuePanel.appendChild(color);
                    (function( $, timeColorPicker, field) {
                        
                        
                        timeColorPicker[field.key] = setInterval(function(){
                            
                            object._console.log(field);
                            $(function() {
                                
                                $('#' + field.key + "_color").wpColorPicker({
                                    defaultColor: false,
                                    change: function(event, ui){
                                        
                                        var key = this.getAttribute("data-key");
                                        var color = "#" + ui.color._color.toString(16);
                                        if (color === '#0') {
                                        	
                                        	color = '#000000';
                                        	
                                        }
                                        inputData[inputName][key].value = color;
                                        object._console.log(inputData[inputName][key]);
                                        
                                    },
                                    clear: function(){
                                    
                                    }
                                    
                                });
                                
                            });
                            
                            clearInterval(timeColorPicker[field.key]);
                        
                        }, 500);
                        
                    })( jQuery, timeColorPicker, field);
                    
                } else if (field.inputType == 'TEXT') {
                	
                	
                	
                }
                
            }
			
			
		} if (input['inputType'] == 'TEXT') {
			
			var textBox = object.createInputElement('input', 'text', null, input['value'], null, disabled, null, null, 'regular-text', null);
			if (idBool == true) {
				
				textBox.id = inputName;
				
			}
			
			if (input.placeholder != null) {
				
				textBox.placeholder = input.placeholder;
				
			}
			
			valuePanel.appendChild(textBox);
			inputData[inputName] = {textBox: textBox};
			
		} else if (input['inputType'] == 'SELECT') {
			
			var selectBox = object.createInputElement('select', null, null, null, null, disabled, null, null, null, null);
			object._console.log(typeof list);
			object._console.log(list);
			for (var key in list) {
				
				var optionBox = object.createInputElement('option', null, null, key, list[key], null, null, null, null, null);
				if (key == input['value']) {
					
					//object._console.log("value = " + input['value']);
					optionBox.selected = true;
					
				}
				
				selectBox.appendChild(optionBox);
				
			}
			
			valuePanel.appendChild(selectBox);
			inputData[inputName] = {selectBox: selectBox};
			
		} else if (input['inputType'] == 'SELECT_GROUP') {
			
			var selectBox = object.createInputElement('select', null, null, null, null, disabled, null, null, null, null);
			object._console.log(typeof list);
			object._console.log(list);
			
			var selectedvalue = null;
			for (var key in list) {
				
				if(list[key]['alpha-2'] == input['value']){
					
					selectedvalue = key;
					break;
					
				}
				
			}
			
			if (selectedvalue == null) {
				
				selectedvalue = "United States of America";
				
			}
			
			var selectedCountry = list[selectedvalue];
			object._console.log(selectedCountry)
			
			var optionBox = object.createInputElement('option', null, null, selectedCountry['alpha-2'], selectedCountry.name, null, null, null, null, null);
			
			var optgroup = document.createElement("optgroup");
			optgroup.setAttribute("label", this._i18n.get("Selected country"));
			optgroup.appendChild(optionBox);
			selectBox.appendChild(optgroup);
			
			var frequently = ["Canada", "France", "Germany", "Italy", "Japan", "United Kingdom of Great Britain and Northern Ireland", "United States of America"];
			var optgroup = document.createElement("optgroup");
			optgroup.setAttribute("label", this._i18n.get("Frequently used countries"));
			selectBox.appendChild(optgroup);
			
			object._console.log("selectedvalue = " + selectedvalue);
			for (var i = 0; i < frequently.length; i++) {
				
				var key = frequently[i];
				if (list[key].name != selectedvalue) {
					
					var optionBox = object.createInputElement('option', null, null, list[key]['alpha-2'], list[key].name, null, null, null, null, null);
					optgroup.appendChild(optionBox);
					
				}
				
			}
			
			var optgroup = document.createElement("optgroup");
			optgroup.setAttribute("label", this._i18n.get("Other countries"));
			selectBox.appendChild(optgroup);
			
			for (var key in list) {
				
				var optionBox = object.createInputElement('option', null, null, list[key]['alpha-2'], list[key].name, null, null, null, null, null);
				if (key == input['value']) {
					
					object._console.log("value = " + input['value']);
					optionBox.selected = true;
					
				}
				
				optgroup.appendChild(optionBox);
				
			}
			
			valuePanel.appendChild(selectBox);
			inputData[inputName] = {selectBox: selectBox};
			
		} else if (input['inputType'] == 'SELECT_TIMEZONE') {
			
			var timezoneGroup = object._timezoneGroup;
			var options = [];
			var timezoneSelect = document.createElement("select");
			
			for (var i = 0; i < timezoneGroup.length; i++) {
				
				var group = timezoneGroup[i];
				var optionsInGroup = group.getElementsByTagName("option");
				optionsInGroup = [].slice.call(optionsInGroup);
				options = options.concat(optionsInGroup);
				
				timezoneSelect.appendChild(group);
				
			}
			
			for (var i = 0; i < options.length; i++) {
				
				var option = options[i];
				if (option.value == input.value) {
					
					option.selected = true;
					break;
					
				} else {
					
					option.selected = false;
					
				}
				
			}
			
            valuePanel.appendChild(timezoneSelect);
			inputData[inputName] = {selectBox: timezoneSelect};
			
		} else if (input['inputType'] == 'OPTION') {
			
			object._console.log("inputType = " + input['inputType']);
			object._console.log(input);
			var options = [];
			if(input['value'] != null){
				
				options = input['value'].split(",");
				
			}
			
			object._console.log(options);
			var addButton = object.create('label', this._i18n.get("Add"), null, null, null, 'addLink', null);
			valuePanel.appendChild(addButton);
			var table = object.create('table', null, null, null, null, 'table_option wp-list-table widefat fixed striped', null);
			valuePanel.appendChild(table);
			
			inputData[inputName] = {};
			var tr_index = 0;
			var table_tr = {};
			
			for(var i = 0; i < options.length; i++){
				
				create_tr(tr_index, table, options[i]);
				tr_index++;
				
			}
			
			addButton.onclick = function(){
				
				create_tr(tr_index, table, null);
				tr_index++;
				
			}
			
		} else if (input['inputType'] == 'CHECK') {
			
			inputData[inputName] = {};
			for (var key in list) {
				
				object._console.log("key = " + key + " value = " + list[key])
				var valueName = object.create('span', list[key], null, null, null, 'radio_title', null);
				var checkBox = object.createInputElement('input', 'checkbox', inputName, list[key], null, disabled, null, null, null, {value: key} );
				if (input['value'] == key) {
					
					checkBox.checked = "checked";
					
				}
				
				var label = object.create('label', null, [checkBox, valueName], null, null, null, null);
				valuePanel.appendChild(label);
				inputData[inputName][key] = checkBox;
				
			}
			
		} else if (input['inputType'] == 'RADIO') {
				
			inputData[inputName] = {};
			for (var key in list) {
				
				object._console.log(key + " = " + list[key]);
				var valueName = object.create('span', list[key], null, null, null, 'radio_title', null);
				var radioBox = object.createInputElement('input', 'radio', inputName, list[key], null, disabled, inputName + '_' + key, null, null, {value: key} );
				if (input['value'] == key) {
					
					object._console.log("value = " + input['value']);
					radioBox.checked = "checked";
					
				}
				
				var label = object.create('label', null, [radioBox, valueName], null, null, null, null);
				valuePanel.appendChild(label);
				inputData[inputName][key] = radioBox;
				
			}
			
		}else if(input['inputType'] == 'TEXTAREA'){
			
			var textareaBox = object.createInputElement('textarea', null, null, input['value'], null, disabled, null, null, null, null);
			valuePanel.appendChild(textareaBox);
			inputData[inputName] = {textBox: textareaBox};
			
		} if (input['inputType'] == "MULTIPLE_FIELDS") {
            
            object._console.log('MULTIPLE_FIELDS');
            object._console.log(input);
            object._console.log(input.value);
            var timeColorPicker =[];
            //inputData[inputName][key] = radioBox;
            valuePanel.id = 'setting_' + input.key;
            inputData[inputName] = [];
            var fields = input.valueList;
            var hasLockedMultipleField = false;
            for (var i = 0; i < fields.length; i++) {
                
                var fieldKey = i;
                var field = fields[i];
                field.inputObjects = {};
                inputData[inputName][i] = field;
                object._console.log(field);
                
                var fieldPanel = document.createElement('div');
                
                if (field.target != null && field.target != 'both' && field.target != account.type) {
                    
                    fieldPanel.classList.add('hidden_panel');
                    
                }
                
                if (field.inputType == 'CHECK') {
                    
                    var valueName = object.create('span', field.name, null, null, null, null, null);
                    if (typeof field.class == 'string') {
                        
                        fieldPanel.setAttribute('class', field.class);
                        
                    }
                    
                    if (field.className != null && typeof field.className == "string") {
                        
                        fieldPanel.setAttribute('class', field.className);
                        
                    }
                    
                    fieldPanel.appendChild(valueName);
                    object._console.log(field.value);
                    for (var key in field.valueList) {
                        
                        object._console.log(key);
                        var value = field.valueList[key];
                        var valueName = object.create('span', value, null, null, null, 'radio_title', null);
                        var checkBox = object.createInputElement('input', 'checkbox', field.key, value, null, disabled, null, null, null, {value: key} );
                        if (parseInt(field.isExtensionsValid) == 1 && isExtensionsValid == 0) {
                            
                            checkBox.disabled = true;
                            
                        }
                        //object._console.log(parseInt(field.value));
                        if (isNaN(parseInt(field.value)) === true) {
                            
                            if (field.value == key) {
                                
                                checkBox.checked = "checked";
                                
                            }
                            
                        } else {
                            
                            if (parseInt(field.value) == key) {
                                
                                checkBox.checked = "checked";
                                
                            }
                            
                        }
                        
                        if (field.actions != null && field.actions[key] != null && typeof field.actions[key] == 'function') {
                            
                            object._console.log(typeof field.actions[key]);
                            checkBox.onclick = field.actions[key];
                            
                        } else {
                            
                            checkBox.onclick = function(event) {
                                
                                var checkBox = this;
                                object._console.log(checkBox);
                                
                            };
                            
                        }
                        
                        field.inputObjects[key] = checkBox;
                        var label = object.create('label', null, [checkBox, valueName], null, null, null, null);
                        fieldPanel.appendChild(label);
                        valuePanel.appendChild(fieldPanel);
                        
                    }
                    
                } else if (field.inputType == 'RADIO') {
                    
                    var raidoField = document.createElement('div');
                    var valueName = object.create('div', field.name, null, null, null, null, null);
                    raidoField.appendChild(valueName);
                    
                    for (var key in field.valueList) {
                        
                        var value = field.valueList[key];
                        var valueName = object.create('span', value, null, null, null, 'radio_title', null);
                        var radioBox = object.createInputElement('input', 'radio', field.key, value, null, disabled, null, null, null, {value: key} );
                        if (field.value == key) {
                            
                            radioBox.checked = "checked";
                            
                        }
                        
                        if (parseInt(field.isExtensionsValid) == 1 && isExtensionsValid == 0) {
                            
                            radioBox.disabled = true;
                            
                        }
                        
                        if (field.actions != null && field.actions[key] != null && typeof field.actions[key] == 'function') {
                            
                            object._console.log(typeof field.actions[key]);
                            radioBox.onclick = field.actions[key];
                            
                        } else {
                            
                            radioBox.onclick = function(event) {
                                
                                var radioBox = this;
                                object._console.log(radioBox);
                                
                            };
                            
                        }
                        
                        field.inputObjects[key] = radioBox;
                        var label = object.create('label', null, [radioBox, valueName], null, null, null, null);
                        fieldPanel.appendChild(label);
                        raidoField.appendChild(fieldPanel);
                        
                    }
                    
                    if (field.className != null && typeof field.className == "string") {
                        
                        raidoField.setAttribute('class', field.className);
                        
                    }
                    
                    if (field.class != null && typeof field.class == "string") {
                        
                        raidoField.setAttribute('class', field.class);
                        
                    }
                    valuePanel.appendChild(raidoField);
                    
                } else if (field.inputType == 'TEXT') {
                    
                    var valueName = object.create('span', field.name, null, null, null, null, null);
                    var inputText = object.createInputElement('input', 'text', null, field.value, null, null, null, null, null, null);
                    field.inputObjects[0] = inputText;
                    if (field.placeholder != null) {
						
						inputText.placeholder = field.placeholder;
						
					}
                    
                    
                    if (parseInt(field.isExtensionsValid) == 1 && object._isExtensionsValid == 0) {
                        
                        inputText.disabled = true;
                        inputText.setAttribute('data-disabled', 1);
                        inputText.classList.add('bp-pro-locked-input');
                        inputText.setAttribute('title', object._i18n.get('Paid plan subscription required.'));
                        if (field.value == null || String(field.value) === '') {
                            
                            inputText.value = '';
                            inputText.placeholder = '';
                            
                        }
                        if (!(field.extensionsValidMessage != null && parseInt(field.extensionsValidMessage) == 1)) {
                            
                            hasLockedMultipleField = true;
                            
                        }
                        
                    }
                    
                    var label = object.create('div', null, [valueName, inputText], null, 'margin-top: 0.5em;', null, null);
                    if (field.className != null && typeof field.className == "string") {
                        
                        label.setAttribute('class', field.className);
                        
                    }
                    
                    if (field.class != null && typeof field.class == "string") {
                        
                        label.setAttribute('class', field.class);
                        
                    }
                    fieldPanel.appendChild(label);
                    valuePanel.appendChild(fieldPanel);
                    
                } else if (field.inputType == 'SELECT') {
                    
                    var valueName = object.create('span', field.name, null, null, null, null, null);
                    var select = document.createElement('select');
                    if (parseInt(field.isExtensionsValid) == 1 && isExtensionsValid == 0) {
                        
                        select.disabled = true;
                        
                    }
                    field.inputObjects[0] = select;
                    for (var key in field.valueList) {
                        
                        var option = field.valueList[key];
                        object._console.log(option);
                        var optionBox = object.createInputElement('option', null, null, option.key, option.name, null, null, null, null, null);
                        if (isNaN(parseInt(option.key)) === false) {
                            
                            if (parseInt(field.value) == key) {
                                
                                optionBox.selected = true;
                                
                            }
                            
                        } else {
                            
                            if (field.value == option.key) {
                                
                                optionBox.selected = true;
                                
                            }
                            
                        }
                        
                        select.appendChild(optionBox);
                        
                    }
                    
                    if (field.actions != null && field.actions[0] != null && typeof field.actions[0] == 'function') {
                        
                        object._console.log(typeof field.actions[0]);
                        select.onchange = field.actions[0];
                        
                    } else {
                        
                        select.onchange = function(event) {
                            
                            var select = this;
                            object._console.log(select);
                            
                        }
                        
                    }
                    
                    if (field.isExtensionsValid != null && parseInt(field.isExtensionsValid) == 1 && isExtensionsValid == 0) {
                        
                        select.disabled = true;
                        
                    }
                    
                    var label = object.create('div', null, [valueName, select], null, null, 'multiple_fields_margin_top', null);
                    if (field.className != null && typeof field.className == "string") {
                        
                        label.setAttribute('class', field.className);
                        
                    }
                    fieldPanel.appendChild(label);
                    valuePanel.appendChild(fieldPanel);
                    
                }
                
                if (field.message != null && typeof field.message == "string") {
                    
                    var messageLabel = object.create('div', null, null, null, null, 'messageLabel', null);
                    messageLabel.insertAdjacentHTML("beforeend", field.message);
                    valuePanel.appendChild(messageLabel);
                    
                    
                }
                
                if (field.extensionsValidMessage != null && parseInt(field.extensionsValidMessage) == 1 && parseInt(field.isExtensionsValid) == 1 && object._isExtensionsValid == 0) {
                    
                    var extensionsValidPanel = object.create('div', object._i18n.get("Paid plan subscription required."), null, null, null, 'extensionsValid', null);
                    fieldPanel.insertAdjacentElement("afterbegin", extensionsValidPanel);
                    
                }
                
            }
            
            if (hasLockedMultipleField === true && !(isExtensionsValid == 1 && object._isExtensionsValid == 0)) {
                
                var multipleFieldNotice = object.create('div', object._i18n.get("Paid plan subscription required."), null, null, null, 'extensionsValid', null);
                valuePanel.insertAdjacentElement("afterbegin", multipleFieldNotice);
                
            }
            
            object._console.log(inputData[inputName]);
            
        };
		
		function create_tr(tr_index, table, value){
			
			var textBox = object.createInputElement('input', 'text', null, null, null, null, null, 'width: 100%;', 'regular-text', {key: tr_index} );
			var filedTd = object.create('td', null, [textBox], null, null, 'td_option', null);
			var deleteButton = object.create('label', 'delete', null, null, null, 'material-icons deleteLink', {key: tr_index} );
			var deleteTd = object.create('td', null, [deleteButton], null, null, 'td_delete td_option', null);
			var tr = object.create('tr', null, [filedTd, deleteTd], null, null, 'tr_option', null);
			table_tr[tr_index] = tr;
			table.appendChild(tr);
			
			var checkBox = object.createInputElement('input', 'checkbox', tr_index, null, null, null, null, null, null, {value: tr_index} );
			inputData[inputName][tr_index] = checkBox;
			if (value != null && value.length != 0) {
			
				textBox.value = value;
				checkBox.value = value;
				checkBox.checked = true;
				
			}
			
			textBox.onchange = function(){
				
				var dataKey = this.getAttribute("data-key");
				var value = this.value;
				var bool = false;
				if(value.length != 0){
					bool = true;
				}else{
					value = null;
				}
				
				inputData[inputName][dataKey].value = value;
				inputData[inputName][dataKey].checked = bool;
				object._console.log("dataKey = " + dataKey + " value = " + value + " bool = " + bool);
				
			}
			
			deleteButton.onclick = function(){
				
				var result = false;
				var dataKey = this.getAttribute("data-key");
				var length = inputData[inputName][dataKey].value.length;
				if(length == 0){
					
					result = true;
					
				}
				
				if(result === false){
					
					result = confirm(this._i18n.get("Do you delete the \"%s\"?", [inputData[inputName][dataKey].value]));
					
				}
				
				if(result === true){
					
					var tr = table_tr[parseInt(dataKey)];
					table.removeChild(tr);
					delete table_tr[dataKey];
					delete inputData[inputName][dataKey];
					object._console.log(tr);
					object._console.log(table_tr);
					object._console.log(inputData[inputName]);
					object._console.log("tr_index = " + tr_index);
					
				}
				
			}
			
		}
		
		return valuePanel;
		
	};
	
	Booking_Package_Settings.prototype.refreshToken = function(key, callback){
		
		var object = this;
		object._console.log(key);
		var postData = {mode: "refreshToken", nonce: object._nonce, action: object._action, key: key};
		object._loadingPanel.setAttribute("class", "loading_modal_backdrop");
    	var xmlHttp = new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json){
			
			if(json['status'] != 'error'){
				
				callback(json);
				
			}
			object._loadingPanel.setAttribute("class", "hidden_panel");
							
		});
		
	};
	
	Booking_Package_Settings.prototype.editPanelShow = function(showBool){
    	
    	var object = this;
    	var body = document.getElementsByTagName("body")[0];
    	object._console.log(body);
    	if(showBool == true){
        	
        	body.classList.add("modal-open");
        	object.editPanel.setAttribute("class", "edit_modal");
        	object.blockPanel.setAttribute("class", "edit_modal_backdrop");
			
    	}else{
        	
        	body.classList.remove("modal-open");
        	object.editPanel.setAttribute("class", "hidden_panel");
        	object.blockPanel.setAttribute("class", "hidden_panel");
			
    	}
		
	};
	
	Booking_Package_Settings.prototype.create = function(elementType, text, childElements, id, style, className, data_x) {
        
        var panel = this._element.create(elementType, text, childElements, id, style, className, data_x);
        return panel;
        
    };
    
    Booking_Package_Settings.prototype.createButtonPanel = function(id, style, className, buttons) {
        
        var buttonPanel = this._element.createButtonPanel(id, style, className, buttons);
        return buttonPanel;
        
    };
    
    Booking_Package_Settings.prototype.createButton = function(id, style, className, data_x, text) {
        
        var button = this._element.createButton(id, style, className, data_x, text);
        return button;
        
    };
    
    Booking_Package_Settings.prototype.createInputElement = function(tagName, type, name, value, text, disabled, id, style, className, data_x) {
        
        var input = this._element.createInputElement(tagName, type, name, value, text, disabled, id, style, className, data_x);
        return input;
        
    };
    
    Booking_Package_Settings.prototype.initAiAgentPanel = function() {
        
        var object = this;
        var panel = document.getElementById('aiAgentPanel');
        var saveButton = document.getElementById('save_ai_agent_setting');
        if (panel == null || saveButton == null) {
            
            return;
            
        }
        
        var statusEl = document.getElementById('ai_agent_save_status');
        var prereqConfig = null;
        var prereqConfigRaw = panel.getAttribute('data-bp-ai-prereq-config');
        if (typeof prereqConfigRaw === 'string' && prereqConfigRaw !== '') {
            try {
                prereqConfig = JSON.parse(prereqConfigRaw);
            } catch (err) {
                prereqConfig = null;
            }
        }

        var isSafePrereqUrl = function(url) {
            if (typeof url !== 'string' || url === '') {
                return false;
            }
            return /^(https?:\/\/|\/)/i.test(url);
        };

        var buildMcpAdapterItem = function(mcpAdapter) {
            var li = document.createElement('li');
            if (mcpAdapter == null || typeof mcpAdapter !== 'object') {
                return li;
            }
            var template = typeof mcpAdapter.template === 'string' ? mcpAdapter.template : '';
            var pluginName = typeof mcpAdapter.pluginName === 'string' ? mcpAdapter.pluginName : '';
            var orgUrl = typeof mcpAdapter.orgUrl === 'string' ? mcpAdapter.orgUrl : '';
            var searchUrl = typeof mcpAdapter.searchUrl === 'string' ? mcpAdapter.searchUrl : '';
            var searchLabel = typeof mcpAdapter.searchLabel === 'string' ? mcpAdapter.searchLabel : '';
            var tokens = template.split(/(%[123]\$s)/g);
            for (var idx = 0; idx < tokens.length; idx++) {
                var token = tokens[idx];
                if (token === '') {
                    continue;
                }
                if (token === '%1$s') {
                    var strongEl = document.createElement('strong');
                    strongEl.textContent = pluginName;
                    li.appendChild(strongEl);
                } else if (token === '%2$s') {
                    if (isSafePrereqUrl(orgUrl)) {
                        var orgLink = document.createElement('a');
                        orgLink.setAttribute('href', orgUrl);
                        orgLink.setAttribute('target', '_blank');
                        orgLink.setAttribute('rel', 'noopener noreferrer');
                        orgLink.textContent = orgUrl;
                        li.appendChild(orgLink);
                    } else {
                        li.appendChild(document.createTextNode(orgUrl));
                    }
                } else if (token === '%3$s') {
                    if (isSafePrereqUrl(searchUrl)) {
                        var searchLink = document.createElement('a');
                        searchLink.setAttribute('href', searchUrl);
                        searchLink.textContent = searchLabel;
                        li.appendChild(searchLink);
                    } else {
                        li.appendChild(document.createTextNode(searchLabel));
                    }
                } else {
                    li.appendChild(document.createTextNode(token));
                }
            }
            return li;
        };

        var syncAiAgentPrerequisites = function(savedSettings) {
            if (prereqConfig == null || typeof prereqConfig !== 'object') {
                return;
            }
            var settingsObj = (savedSettings != null && typeof savedSettings === 'object') ? savedSettings : {};
            var isFlagOn = function(key) {
                if (!Object.prototype.hasOwnProperty.call(settingsObj, key)) {
                    return false;
                }
                var val = settingsObj[key];
                return val === true || val === 1 || val === '1';
            };

            var enabled = isFlagOn('ai_agent_enabled');
            var publicRead = isFlagOn('ai_agent_public_read');
            var publicBooking = isFlagOn('ai_agent_public_booking');
            var adminRead = isFlagOn('ai_agent_admin_read');
            var webmcpEnabled = isFlagOn('ai_agent_webmcp_enabled');

            var env = (prereqConfig.env != null && typeof prereqConfig.env === 'object') ? prereqConfig.env : {};
            var messages = (prereqConfig.messages != null && typeof prereqConfig.messages === 'object') ? prereqConfig.messages : {};
            var activeCalendars = parseInt(env.activeCalendars, 10) || 0;
            var bookingEnabledCalendars = parseInt(env.bookingEnabledCalendars, 10) || 0;
            var abilitiesApi = env.abilitiesApi === true;
            var mcpAdapterDetected = env.mcpAdapterDetected === true;
            var httpsEnabled = env.httpsEnabled === true;

            var missingPublic = [];
            if (!enabled) {
                missingPublic.push({ type: 'text', key: 'enable_ai_agent' });
            }
            if (!publicRead) {
                missingPublic.push({ type: 'text', key: 'public_read' });
            }
            if (activeCalendars <= 0) {
                missingPublic.push({ type: 'text', key: 'calendar_any' });
            }
            if (!httpsEnabled) {
                missingPublic.push({ type: 'text', key: 'https_public' });
            }

            var missingConnectMcp = [];
            if (!enabled) {
                missingConnectMcp.push({ type: 'text', key: 'enable_ai_agent' });
            }
            if (!abilitiesApi) {
                missingConnectMcp.push({ type: 'text', key: 'abilities_api' });
            }
            if (!mcpAdapterDetected) {
                missingConnectMcp.push({ type: 'mcp_adapter' });
            }
            if (!httpsEnabled) {
                missingConnectMcp.push({ type: 'text', key: 'https_mcp' });
            }

            var missingConnectWebMcp = [];
            if (!enabled) {
                missingConnectWebMcp.push({ type: 'text', key: 'enable_ai_agent' });
            }
            if (!publicRead) {
                missingConnectWebMcp.push({ type: 'text', key: 'public_read' });
            }
            if (!webmcpEnabled) {
                missingConnectWebMcp.push({ type: 'text', key: 'webmcp_enabled' });
            }
            if (activeCalendars <= 0) {
                missingConnectWebMcp.push({ type: 'text', key: 'calendar_any' });
            }

            var missingTestBooking = [];
            if (!enabled) {
                missingTestBooking.push({ type: 'text', key: 'enable_ai_agent' });
            }
            if (!publicRead) {
                missingTestBooking.push({ type: 'text', key: 'public_read' });
            }
            if (!publicBooking) {
                missingTestBooking.push({ type: 'text', key: 'public_booking' });
            }
            if (bookingEnabledCalendars <= 0) {
                missingTestBooking.push({ type: 'text', key: 'calendar_booking' });
            }
            if (!abilitiesApi) {
                missingTestBooking.push({ type: 'text', key: 'abilities_api' });
            }
            if (!mcpAdapterDetected) {
                missingTestBooking.push({ type: 'mcp_adapter' });
            }
            if (!httpsEnabled) {
                missingTestBooking.push({ type: 'text', key: 'https_mcp' });
            }

            var missingAdminList = [];
            if (!enabled) {
                missingAdminList.push({ type: 'text', key: 'enable_ai_agent' });
            }
            if (!adminRead) {
                missingAdminList.push({ type: 'text', key: 'admin_read' });
            }
            if (!abilitiesApi) {
                missingAdminList.push({ type: 'text', key: 'abilities_api' });
            }
            if (!mcpAdapterDetected) {
                missingAdminList.push({ type: 'mcp_adapter' });
            }
            if (!httpsEnabled) {
                missingAdminList.push({ type: 'text', key: 'https_mcp' });
            }

            var scopeMissingMap = {
                connect_rest: missingPublic,
                connect_mcp: missingConnectMcp,
                connect_webmcp: missingConnectWebMcp,
                prompt_public: missingPublic,
                prompt_test_booking: missingTestBooking,
                prompt_admin_list: missingAdminList,
                prompt_end_user: missingPublic
            };

            var scopeNames = Object.keys(scopeMissingMap);
            for (var s = 0; s < scopeNames.length; s++) {
                var scopeName = scopeNames[s];
                var items = scopeMissingMap[scopeName];
                var isBlocked = items.length > 0;

                var alertNodes = panel.querySelectorAll('[data-bp-ai-prereq-scope="' + scopeName + '"][data-bp-ai-prereq-role="alert"]');
                for (var a = 0; a < alertNodes.length; a++) {
                    var alertEl = alertNodes[a];
                    var listEl = alertEl.querySelector('.bp-ai-warning-list');
                    if (listEl != null) {
                        while (listEl.firstChild) {
                            listEl.removeChild(listEl.firstChild);
                        }
                        if (isBlocked) {
                            for (var m = 0; m < items.length; m++) {
                                var item = items[m];
                                if (item.type === 'mcp_adapter') {
                                    listEl.appendChild(buildMcpAdapterItem(prereqConfig.mcpAdapter));
                                } else {
                                    var textMsg = typeof messages[item.key] === 'string' ? messages[item.key] : '';
                                    if (textMsg !== '') {
                                        var liEl = document.createElement('li');
                                        liEl.textContent = textMsg;
                                        listEl.appendChild(liEl);
                                    }
                                }
                            }
                        }
                    }
                    alertEl.hidden = !isBlocked;
                    if (isBlocked) {
                        alertEl.removeAttribute('hidden');
                    } else {
                        alertEl.setAttribute('hidden', 'hidden');
                    }
                }

                var lockNodes = panel.querySelectorAll('[data-bp-ai-prereq-scope="' + scopeName + '"][data-bp-ai-prereq-role="lock"]');
                for (var l = 0; l < lockNodes.length; l++) {
                    var lockEl = lockNodes[l];
                    if (isBlocked) {
                        lockEl.classList.add('bp-ai-prompt-blocked');
                    } else {
                        lockEl.classList.remove('bp-ai-prompt-blocked');
                    }
                    var controls = lockEl.querySelectorAll('textarea, input, button');
                    for (var k = 0; k < controls.length; k++) {
                        var ctrl = controls[k];
                        ctrl.disabled = isBlocked;
                        if (isBlocked) {
                            ctrl.setAttribute('aria-disabled', 'true');
                        } else {
                            ctrl.removeAttribute('aria-disabled');
                        }
                    }
                }
            }
        };

        saveButton.onclick = function() {
            
            var postData = {
                mode: 'updateAiAgentSetting',
                nonce: object._nonce,
                action: object._action
            };
            var assignBoolIfPresent = function(optKey) {
                var el = document.getElementById(object._prefix + optKey);
                if (el != null) {
                    postData[optKey] = (el.checked === true) ? 1 : 0;
                }
            };
            assignBoolIfPresent('ai_agent_admin_assistant_enabled');
            var defaultEngineEl = document.getElementById(object._prefix + 'ai_agent_admin_default_engine');
            if (defaultEngineEl != null) {
                postData.ai_agent_admin_default_engine = String(defaultEngineEl.value || 'auto');
            }
            var cloudProviders = ['gemini', 'openai', 'claude'];
            for (var pIdx = 0; pIdx < cloudProviders.length; pIdx++) {
                var pName = cloudProviders[pIdx];
                var keyEl = document.getElementById(object._prefix + 'ai_agent_admin_' + pName + '_api_key');
                var clearEl = document.getElementById(object._prefix + 'ai_agent_admin_' + pName + '_api_key_clear');
                var modelEl = document.getElementById(object._prefix + 'ai_agent_admin_' + pName + '_model');
                if (keyEl != null) {
                    postData['ai_agent_admin_' + pName + '_api_key'] = String(keyEl.value || '').trim();
                }
                if (clearEl != null) {
                    postData['ai_agent_admin_' + pName + '_api_key_clear'] = (clearEl.checked === true) ? 1 : 0;
                }
                if (modelEl != null) {
                    postData['ai_agent_admin_' + pName + '_model'] = String(modelEl.value || '').trim();
                }
            }
            assignBoolIfPresent('ai_agent_enabled');
            assignBoolIfPresent('ai_agent_public_read');
            assignBoolIfPresent('ai_agent_admin_read');
            assignBoolIfPresent('ai_agent_admin_include_pii');
            assignBoolIfPresent('ai_agent_public_booking');
            assignBoolIfPresent('ai_agent_member_self_service');
            assignBoolIfPresent('ai_agent_admin_booking_write');
            assignBoolIfPresent('ai_agent_admin_settings_write');
            assignBoolIfPresent('ai_agent_webmcp_enabled');
            var originTrialTokenEl = document.getElementById(object._prefix + 'ai_agent_webmcp_origin_trial_token');
            if (originTrialTokenEl != null) {
                postData.ai_agent_webmcp_origin_trial_token = String(originTrialTokenEl.value || '').trim();
            }
            assignBoolIfPresent('ai_agent_anonymize_ip');
            assignBoolIfPresent('ai_agent_log_readonly');
            assignBoolIfPresent('ai_agent_accept_agent_payment_tokens');
            var retentionEl = document.getElementById(object._prefix + 'ai_agent_log_retention_days');
            if (retentionEl != null) {
                var parsedRetention = parseInt(retentionEl.value, 10);
                postData.ai_agent_log_retention_days = isNaN(parsedRetention) ? 90 : parsedRetention;
            }
            
            if (statusEl != null) {
                statusEl.textContent = '';
            }
            object._loadingPanel.setAttribute('class', 'loading_modal_backdrop');
            new Booking_App_XMLHttp(object._url, postData, object._webApp, function(json) {
                
                object._loadingPanel.setAttribute('class', 'hidden_panel');
                if (json != null && json.status === 'success') {
                    if (statusEl != null) {
                        statusEl.textContent = object._i18n.get('Saved');
                    }
                    if (originTrialTokenEl != null && json.settings != null && typeof json.settings.ai_agent_webmcp_origin_trial_token === 'string') {
                        originTrialTokenEl.value = json.settings.ai_agent_webmcp_origin_trial_token;
                    }
                    var syncedSettings = {};
                    var syncKeys = [
                        'ai_agent_enabled',
                        'ai_agent_public_read',
                        'ai_agent_public_booking',
                        'ai_agent_admin_read',
                        'ai_agent_webmcp_enabled'
                    ];
                    for (var skIdx = 0; skIdx < syncKeys.length; skIdx++) {
                        var skKey = syncKeys[skIdx];
                        if (json.settings != null && Object.prototype.hasOwnProperty.call(json.settings, skKey)) {
                            syncedSettings[skKey] = json.settings[skKey];
                        } else if (Object.prototype.hasOwnProperty.call(postData, skKey)) {
                            syncedSettings[skKey] = postData[skKey];
                        }
                    }
                    syncAiAgentPrerequisites(syncedSettings);
                    if (json.cloudStatus != null && typeof json.cloudStatus === 'object') {
                        for (var cIdx = 0; cIdx < cloudProviders.length; cIdx++) {
                            var cp = cloudProviders[cIdx];
                            var cpStatus = json.cloudStatus[cp];
                            if (cpStatus == null) {
                                continue;
                            }
                            var cpKeyEl = document.getElementById(object._prefix + 'ai_agent_admin_' + cp + '_api_key');
                            var cpClearEl = document.getElementById(object._prefix + 'ai_agent_admin_' + cp + '_api_key_clear');
                            var cpModelEl = document.getElementById(object._prefix + 'ai_agent_admin_' + cp + '_model');
                            var cpBadgeEl = document.getElementById(object._prefix + 'ai_agent_admin_' + cp + '_api_key_status');
                            if (cpKeyEl != null) {
                                cpKeyEl.value = '';
                                if (typeof cpStatus.placeholder === 'string') {
                                    cpKeyEl.placeholder = cpStatus.placeholder;
                                }
                            }
                            if (cpClearEl != null) {
                                cpClearEl.checked = false;
                            }
                            if (cpModelEl != null && typeof cpStatus.model === 'string' && cpStatus.model !== '') {
                                cpModelEl.value = cpStatus.model;
                            }
                            if (cpBadgeEl != null) {
                                if (typeof cpStatus.statusLabel === 'string' && cpStatus.statusLabel !== '') {
                                    cpBadgeEl.textContent = cpStatus.statusLabel;
                                }
                                cpBadgeEl.classList.toggle('bp-ai-badge-success', cpStatus.configured === true);
                                cpBadgeEl.classList.toggle('bp-ai-badge-muted', cpStatus.configured !== true);
                            }
                        }
                    }
                }
                
            });
            
        };
        
        // Step 2 & Step 3: Scoped AI tab groups (independent per tablist)
        var tabLists = panel.querySelectorAll('.bp-ai-tabs[role="tablist"]');
        for (var g = 0; g < tabLists.length; g++) {
            (function(tabList) {
                object.attachTabScrollControls(tabList, null, tabList, 180);
                var groupButtons = tabList.querySelectorAll('.bp-ai-tab-btn');
                var groupPanels = [];
                for (var p = 0; p < groupButtons.length; p++) {
                    var panelId = groupButtons[p].getAttribute('aria-controls');
                    if (panelId) {
                        var panelEl = document.getElementById(panelId);
                        if (panelEl != null) {
                            groupPanels.push(panelEl);
                        }
                    }
                }
                var activateTab = function(targetBtn) {
                    if (targetBtn == null) {
                        return;
                    }
                    var targetPanelId = targetBtn.getAttribute('aria-controls');
                    for (var i = 0; i < groupButtons.length; i++) {
                        var btn = groupButtons[i];
                        var isSelected = (btn === targetBtn);
                        btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
                        if (isSelected) {
                            btn.classList.add('is-active');
                        } else {
                            btn.classList.remove('is-active');
                        }
                    }
                    for (var j = 0; j < groupPanels.length; j++) {
                        var tabPanel = groupPanels[j];
                        var isMatch = (tabPanel.id === targetPanelId);
                        if (isMatch) {
                            tabPanel.classList.add('is-active');
                            tabPanel.removeAttribute('hidden');
                        } else {
                            tabPanel.classList.remove('is-active');
                            tabPanel.setAttribute('hidden', 'hidden');
                        }
                    }
                };
                for (var t = 0; t < groupButtons.length; t++) {
                    (function(btn, idx) {
                        btn.onclick = function() {
                            activateTab(btn);
                        };
                        btn.onkeydown = function(e) {
                            var key = e ? e.key : '';
                            if (key === 'ArrowRight' || key === 'ArrowLeft') {
                                if (e && e.preventDefault) {
                                    e.preventDefault();
                                }
                                var nextIdx = (key === 'ArrowRight')
                                    ? (idx + 1) % groupButtons.length
                                    : (idx - 1 + groupButtons.length) % groupButtons.length;
                                activateTab(groupButtons[nextIdx]);
                                groupButtons[nextIdx].focus();
                            }
                        };
                    })(groupButtons[t], t);
                }
            })(tabLists[g]);
        }
        
        // Step 2 & Step 3: One-click copy buttons with clipboard + execCommand fallback
        var copyTextFallback = function(text) {
            var temp = document.createElement('textarea');
            temp.value = text;
            temp.setAttribute('readonly', 'readonly');
            temp.style.position = 'fixed';
            temp.style.top = '-9999px';
            temp.style.left = '-9999px';
            document.body.appendChild(temp);
            temp.select();
            var ok = false;
            try {
                ok = document.execCommand('copy');
            } catch (err) {
                ok = false;
            }
            document.body.removeChild(temp);
            return ok;
        };
        
        var findFeedbackElement = function(btn) {
            var parent = btn.parentElement;
            if (parent != null) {
                var direct = parent.querySelector('.bp-ai-copy-feedback');
                if (direct != null) {
                    return direct;
                }
                if (parent.parentElement != null) {
                    return parent.parentElement.querySelector('.bp-ai-copy-feedback');
                }
            }
            return null;
        };
        
        var showCopyFeedback = function(btn, succeeded) {
            var feedbackEl = findFeedbackElement(btn);
            var copiedLabel = object._i18n.get('Copied!');
            var failedLabel = object._i18n.get('Copy failed');
            if (!btn.getAttribute('data-original-label')) {
                btn.setAttribute('data-original-label', btn.textContent);
            }
            if (btn._bpCopyTimer) {
                clearTimeout(btn._bpCopyTimer);
            }
            if (succeeded) {
                btn.classList.add('is-copied');
                btn.textContent = copiedLabel;
                if (feedbackEl != null) {
                    feedbackEl.textContent = copiedLabel;
                    feedbackEl.classList.remove('is-error');
                }
            } else {
                btn.classList.remove('is-copied');
                if (feedbackEl != null) {
                    feedbackEl.textContent = failedLabel;
                    feedbackEl.classList.add('is-error');
                }
            }
            btn._bpCopyTimer = setTimeout(function() {
                var orig = btn.getAttribute('data-original-label');
                if (orig) {
                    btn.textContent = orig;
                }
                btn.classList.remove('is-copied');
                if (feedbackEl != null) {
                    feedbackEl.textContent = '';
                    feedbackEl.classList.remove('is-error');
                }
            }, 2000);
        };
        
        var copyButtons = panel.querySelectorAll('.bp-ai-copy-btn');
        for (var c = 0; c < copyButtons.length; c++) {
            (function(btn) {
                btn.onclick = function() {
                    if (btn.disabled || btn.getAttribute('aria-disabled') === 'true') {
                        return;
                    }
                    var targetId = btn.getAttribute('data-copy-target');
                    var textToCopy = '';
                    if (targetId) {
                        var targetEl = document.getElementById(targetId);
                        if (targetEl != null) {
                            var tag = targetEl.tagName ? targetEl.tagName.toUpperCase() : '';
                            textToCopy = (tag === 'INPUT' || tag === 'TEXTAREA') ? targetEl.value : targetEl.textContent;
                        }
                    } else if (btn.getAttribute('data-copy-text')) {
                        textToCopy = btn.getAttribute('data-copy-text');
                    }
                    if (!textToCopy) {
                        showCopyFeedback(btn, false);
                        return;
                    }
                    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                        navigator.clipboard.writeText(textToCopy).then(function() {
                            showCopyFeedback(btn, true);
                        }, function() {
                            showCopyFeedback(btn, copyTextFallback(textToCopy));
                        });
                    } else {
                        showCopyFeedback(btn, copyTextFallback(textToCopy));
                    }
                };
            })(copyButtons[c]);
        }
        
        // Basic Authorization header generator (runs entirely in browser memory; nothing is sent or stored).
        var basicUser = document.getElementById('bp_ai_basic_username');
        var basicPass = document.getElementById('bp_ai_basic_password');
        var basicOut = document.getElementById('bp_ai_basic_output');
        var basicToggle = document.getElementById('bp_ai_basic_toggle');
        var basicClear = document.getElementById('bp_ai_basic_clear');
        if (basicUser != null && basicPass != null && basicOut != null) {
            var utf8Base64 = function(text) {
                var binary = '';
                if (typeof TextEncoder === 'function') {
                    var bytes = new TextEncoder().encode(text);
                    for (var i = 0; i < bytes.length; i++) {
                        binary += String.fromCharCode(bytes[i]);
                    }
                } else {
                    binary = unescape(encodeURIComponent(text));
                }
                return window.btoa(binary);
            };
            var generateBasicHeader = function() {
                if (basicUser.value === '' || basicPass.value === '') {
                    basicOut.value = '';
                    return;
                }
                basicOut.value = 'Basic ' + utf8Base64(basicUser.value + ':' + basicPass.value);
            };
            basicUser.addEventListener('input', generateBasicHeader);
            basicPass.addEventListener('input', generateBasicHeader);
            if (basicToggle != null) {
                basicToggle.onclick = function() {
                    var showing = basicPass.type === 'text';
                    basicPass.type = showing ? 'password' : 'text';
                    basicToggle.textContent = basicToggle.getAttribute(showing ? 'data-show-label' : 'data-hide-label') || basicToggle.textContent;
                };
            }
            if (basicClear != null) {
                basicClear.onclick = function() {
                    basicUser.value = '';
                    basicPass.value = '';
                    basicOut.value = '';
                    basicPass.type = 'password';
                    if (basicToggle != null) {
                        basicToggle.textContent = basicToggle.getAttribute('data-show-label') || basicToggle.textContent;
                    }
                    basicUser.focus();
                };
            }
            generateBasicHeader();
        }
        
    };
	

