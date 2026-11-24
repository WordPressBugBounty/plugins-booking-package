	
	function Booking_App_Fetch() {
		
		
		
	}
	
	function Booking_App_XMLHttp(url, data, webApp, callback, responseCallback) {
		
		if(webApp == true){
			
			data.app = 'json';
			
		}
		
		this._error = false;
		this._count = 0;
		
		var object = this;
		object.request(url, data, callback, responseCallback);
		
	}
	
	Booking_App_XMLHttp.prototype.setError = function(error) {
		
		this._error = error;
		
	}
	
	Booking_App_XMLHttp.prototype.getError = function() {
		
		return this._error;
		
	}
	
	Booking_App_XMLHttp.prototype.addCount = function() {
		
		this._count++;
		
	}
	
	Booking_App_XMLHttp.prototype.getCount = function() {
		
		return this._count;
		
	}
	
	Booking_App_XMLHttp.prototype.setStatus = function(status){
		
		this._status = status;
		
	}
	
	Booking_App_XMLHttp.prototype.getStatus = function(){
		
		return this._status;
		
	}
	
	Booking_App_XMLHttp.prototype.requestCreate = function(){
		
		try{
			
			return new XMLHttpRequest();
			
		}catch(e){}
		
		return null;
			
	}
	
	Booking_App_XMLHttp.prototype.request = function(url, data, callback, responseCallback){
		
		var object = this;
		try {
			
			var xhr = new XMLHttpRequest();
			xhr.onreadystatechange = function(){
				
				switch (xhr.readyState) {
				
					case 4:
					if (xhr.status == 0) {
					
						//callback({status: "ERROR"});
					
					} else {
					
						if ((200 <= xhr.status && xhr.status < 300) || (xhr.status == 304)) {
							
							
							
						} else {
							
							//callback({status: "ERROR"});
							
						}
					
					}
					
					break;
					
				}
				
			};
			
			xhr.onload = function(e){
				
				object.setStatus(xhr.status);
				if (responseCallback != null && typeof responseCallback == "function") {
					
					responseCallback(xhr.responseText);
					
				}
				
				var isRestUrl = (typeof url === 'string' && (url.indexOf('/wp-json/') !== -1 || url.indexOf('rest_route=') !== -1));
				var isValidJson = object.isJSON(xhr.responseText);
				
				if (xhr.status == 200 || xhr.status == 304) {
					
					if (isValidJson === true) {
						
						var responseJson = JSON.parse(xhr.responseText);
						if (responseJson && (responseJson.verify_nonce === false || responseJson.status === 'nonce_error')) {
							console.error('[Booking Package][NONCE_MISMATCH]', {
								url: url,
								status: xhr.status,
								response: responseJson
							});
						}
						callback(responseJson);
						
					} else {
						
						console.error('[Booking Package][JSON_PARSE_ERROR] Non-JSON response (possible PHP Warning/Notice or HTML output from another plugin/theme):', {
							url: url,
							status: xhr.status,
							preview: (xhr.responseText || '').substring(0, 300)
						});
						object.errorJSONFormat(xhr.responseText, xhr.status, 'errorJsonFormat', url);
						
					}
					
				} else if (xhr.status == 401 || xhr.status == 403) {
					
					var parsedError = isValidJson ? JSON.parse(xhr.responseText) : null;
					var restCode = (parsedError && parsedError.code) ? parsedError.code : '';
					var isPluginNonceError = (parsedError && parsedError.status === 'error' && ('verify_nonce' in parsedError));
					
					if (isPluginNonceError) {
						
						console.error('[Booking Package][NONCE_MISMATCH]', {
							url: url,
							status: xhr.status,
							response: parsedError
						});
						callback(parsedError);
						
					} else if (restCode === 'rest_cookie_invalid_nonce') {
						
						console.error('[Booking Package][REST_COOKIE_NONCE_ERROR]', {
							url: url,
							status: xhr.status,
							response: parsedError
						});
						object.errorJSONFormat(xhr.responseText, xhr.status, 'errorRestCookieNonce', url);
						
					} else {
						
						console.error('[Booking Package][REST_OR_AUTH_BLOCKED]', {
							url: url,
							status: xhr.status,
							isRestUrl: isRestUrl,
							code: restCode,
							preview: (xhr.responseText || '').substring(0, 300)
						});
						
						if (isRestUrl || restCode.indexOf('rest_') === 0) {
							
							object.errorJSONFormat(xhr.responseText, xhr.status, 'errorRestBlocked', url);
							
						} else if (xhr.status == 401) {
							
							window.alert("Failed to load resource: the server responded with a status of 401 (Authorization Required). In order to use Booking Package, you need to cancel Basic Authentication. Basic authentication URL: " + url);
							object.errorJSONFormat(xhr.responseText, xhr.status, 'errorInServer', url);
							
						} else if (isValidJson === true) {
							
							callback(parsedError);
							
						} else {
							
							object.errorJSONFormat(xhr.responseText, xhr.status, 'errorInServer', url);
							
						}
						
					}
					
				} else {
					
					console.error('[Booking Package][HTTP_ERROR]', {
						url: url,
						status: xhr.status,
						preview: (xhr.responseText || '').substring(0, 300)
					});
					if (isValidJson === true) {
						
						var responseJson = JSON.parse(xhr.responseText);
						callback(responseJson);
						
					} else {
						
						object.errorJSONFormat(xhr.responseText, xhr.status, 'errorInServer', url);
						
					}
					
				}
				
				/** 
				object.setStatus(xhr.status);
				if (responseCallback != null && typeof responseCallback == "function") {
					
					responseCallback(xhr.responseText);
					
				}
				
				if (xhr.status == 401) {
					
					window.alert("Failed to load resource: the server responded with a status of 401 (Authorization Required). In order to use Booking Package, you need to cancel Basic Authentication. Basic authentication URL: " + url);
					
				}
				
				//var bool = object.isJSON(xhr.responseText);
				var bool = true;
				if (xhr.status == 200 || xhr.status == 304) {
					
					if (object.isJSON(xhr.responseText) === true) {
						
						var responseJson = JSON.parse(xhr.responseText);
						callback(responseJson);
						
					} else {
						
						object.errorJSONFormat(xhr.responseText, xhr.status, 'errorJsonFormat');
						
					}
					
				} else {
					
					console.log(xhr.responseText);
					if (object.isJSON(xhr.responseText) === true) {
						
						var responseJson = JSON.parse(xhr.responseText);
						callback(responseJson);
						
					} else {
						
						object.errorJSONFormat(xhr.responseText, xhr.status, 'errorInServer');
						
					}
					
					
				}
				*/
				
			}
			
			xhr.onerror = function(e){
				
				console.log(e);
				object.setError(true);
				var count = object.getCount();
				if (count < 10) {
					
					var timer = setInterval(function() {
                        
                        object.addCount();
						object.request(url, data, callback, responseCallback);
                        clearInterval(timer);
                        
                    }, 500);
					
				} else {
					
					callback({status: "ERROR"});
					
				}
				
			}
			
			xhr.open("POST", url);
			xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
			
			if (data.booking_package_wp_rest_nonce != null) {
				
				xhr.setRequestHeader('X-WP-Nonce', data.booking_package_wp_rest_nonce);
				xhr.withCredentials = true;
				
			}
			
			xhr.send(this.encodeHTMLForm(data));
			
		} catch(e) {
			
		} finally {
			
		}
		
		return null;
			
	}
		
	Booking_App_XMLHttp.prototype.encodeHTMLForm = function(data){
		
    	var params = [];
		
		for( var name in data ){
			
        	var value = data[ name ];
			var param = encodeURIComponent( name ) + '=' + encodeURIComponent( value );
			
			params.push( param );
    	}
		
		return params.join( '&' ).replace( /%20/g, '+' );
		
	}
	
	Booking_App_XMLHttp.prototype.isJSON = function(jsonString){
		
		try {
			JSON.parse(jsonString);
			return true;
		} catch (error) {
			return false;
		}
		
		/**
		arg = (typeof arg === "function") ? arg() : arg;
	    if(typeof arg  !== "string") {
	        return false;
	    }
	    
	    try{
	    	arg = (!JSON) ? eval("(" + arg + ")") : JSON.parse(arg);
			return true;
	    }catch(e){
			return false;
	    }
		**/
		
	}
	
	Booking_App_XMLHttp.prototype.errorJSONFormat = function(jsonString, status, errorType, requestUrl){
		
		var statusMessage = 'JSON format error: The server returned non-JSON output (HTTP ' + status + '). A PHP warning/notice or HTML output from another plugin or theme may be interfering with AJAX responses.';
		if (errorType == 'errorRestBlocked') {
			
			statusMessage = 'REST API request was blocked (HTTP ' + status + '). A security plugin, WAF, theme restriction, or Basic Authentication may be blocking the WordPress REST API. Try switching "Select the URL for AJAX on the public page" to "admin-ajax.php" in Booking Package > General Settings.' + (requestUrl ? ' URL: ' + requestUrl : '');
			
		}else if (errorType == 'errorRestCookieNonce') {

			statusMessage = 'Your session or security token has expired (HTTP ' + status + '). Please reload the page and try again.';

		} else if (errorType == 'errorInServer') {
			
			statusMessage = 'During the communication (AJAX) between this browser and the server, the server returned an HTTP status code ' + status + '. To resolve this issue, please contact the server administrator.';
			
		}
		
		var booking_package_json_format_error_panel = document.getElementById('booking_package_json_format_error_panel');
		if (booking_package_json_format_error_panel != null) {
			
			booking_package_json_format_error_panel.classList.remove('hidden_panel');
			var errorPanel = booking_package_json_format_error_panel.getElementsByTagName('p')[0];
			if (errorPanel != null) {
				
				errorPanel.textContent = statusMessage;
				
			}
			
			errorPanel = booking_package_json_format_error_panel.getElementsByTagName('p')[1];
			if (errorPanel != null) {
				
				errorPanel.textContent = (jsonString || '').substring(0, 500);
				
			}
			
			var blockPanel = document.getElementById('bookingBlockPanel');
			if (blockPanel != null) {
				blockPanel.classList.add('hidden_panel');
			}
			
		} else {
			
			window.alert(statusMessage + '\n\n' + (jsonString || '').substring(0, 300));
			
		}
		
	};
	
	/** 
	Booking_App_XMLHttp.prototype.errorJSONFormat = function(jsonString, status, errorType){
		
		var object = this;
		var statusMessage = 'JSON format error.';
		if (errorType == 'errorInServer') {
			
			statusMessage = 'During the communication (AJAX) between this browser and the server, the server returned an HTTP status code ' + status + ". To resolve this issue, please contact the server administrator. \n\n";
			
		}
		console.log(jsonString);
		var booking_package_json_format_error_panel = document.getElementById('booking_package_json_format_error_panel');
		if (booking_package_json_format_error_panel != null) {
			
			booking_package_json_format_error_panel.classList.remove('hidden_panel');
			var errorPanel = booking_package_json_format_error_panel.getElementsByTagName('p')[0];
			if (errorPanel !=  null) {
				
				errorPanel.textContent = statusMessage;
				
			}
			
			errorPanel = booking_package_json_format_error_panel.getElementsByTagName('p')[1];
			if (errorPanel !=  null) {
				
				errorPanel.textContent = jsonString;
				
			}
			
			document.getElementById('bookingBlockPanel').classList.add('hidden_panel');
			
		} else {
			
			window.alert(statusMessage + ': ' + jsonString);
			
		}
		
	};
	*/
	