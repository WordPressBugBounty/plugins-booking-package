    /* globals Booking_App_XMLHttp */
    /* globals Booking_Package_Elements */
    
    function Upgrade(nonce, action, url) {
        
        var object = this;
        object._nonce = nonce;
        object._action = action;
        object._url = url;
        object._webApp = false;
        
        object.getDetails();
        object.bindBannerDismiss();
        
    }
    
    Upgrade.prototype.isBannerHiddenByCss = function(banner) {
        
        if (!banner || !window.getComputedStyle) {
            
            return false;
            
        }
        const style = window.getComputedStyle(banner);
        if (!style) {
            
            return false;
            
        }
        if (style.display === 'none' || style.visibility === 'hidden' || style.visibility === 'collapse' || parseFloat(style.opacity) === 0) {
            
            return true;
            
        }
        const rect = banner.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) {
            
            return true;
            
        }
        return false;
        
    };
    
    Upgrade.prototype.moveUpgradeButtonToLegacySlot = function(banner) {
        
        if (!banner || banner.getAttribute('data-bp-fallback-applied') === '1') {
            
            return;
            
        }
        banner.setAttribute('data-bp-fallback-applied', '1');
        
        const form = banner.querySelector('#booking_package_paid_subscription');
        if (form) {
            
            const submitBtn = form.querySelector('#upgradeSubmit');
            if (submitBtn) {
                
                submitBtn.className = 'media-button button-primary button-large media-button-insert';
                
            }
            const target = banner.getAttribute('data-target') || '';
            if (target === 'booked_customers') {
                
                const headerPanel = document.getElementById('selectCalendarAccountPanel');
                const searchBtn = document.getElementById('openBookedCustomersSearchButton');
                const parkSlot = document.getElementById('bp_booked_customers_upgrade_slot');
                if (headerPanel) {
                    
                    if (searchBtn && searchBtn.parentNode === headerPanel) {
                        
                        headerPanel.insertBefore(form, searchBtn.nextSibling);
                        
                    } else {
                        
                        headerPanel.appendChild(form);
                        
                    }
                    
                } else if (parkSlot) {
                    
                    parkSlot.appendChild(form);
                    
                }
                
            } else {
                
                const legacySlot = document.getElementById('bp_legacy_upgrade_slot');
                if (legacySlot) {
                    
                    legacySlot.appendChild(form);
                    
                }
                
            }
            
        }
        
        if (banner.parentNode) {
            
            banner.parentNode.removeChild(banner);
            
        }
        
    };
    
    Upgrade.prototype.bindBannerDismiss = function() {
        
        const object = this;
        const banner = document.getElementById('bp_upgrade_banner');
        if (!banner) {
            
            return;
            
        }
        
        if (object.isBannerHiddenByCss(banner)) {
            
            object.moveUpgradeButtonToLegacySlot(banner);
            return;
            
        }
        
        if (banner.getAttribute('data-bp-load-check-bound') !== '1') {
            
            banner.setAttribute('data-bp-load-check-bound', '1');
            window.addEventListener('load', function() {
                
                if (banner.parentNode && object.isBannerHiddenByCss(banner)) {
                    
                    object.moveUpgradeButtonToLegacySlot(banner);
                    
                }
                
            });
            
        }
        
        const dismissBtn = document.getElementById('bp_upgrade_banner_dismiss');
        if (!dismissBtn || dismissBtn.getAttribute('data-bp-bound') === '1') {
            
            return;
            
        }
        dismissBtn.setAttribute('data-bp-bound', '1');
        dismissBtn.addEventListener('click', function() {
            
            const cookieName = banner.getAttribute('data-dismiss-cookie') || 'bp_upgrade_banner_dismissed';
            const parsedMaxAge = parseInt(banner.getAttribute('data-dismiss-max-age'), 10);
            const maxAge = (!isNaN(parsedMaxAge) && parsedMaxAge > 0) ? parsedMaxAge : 604800;
            let cookieStr = cookieName + '=1; max-age=' + maxAge + '; path=/; SameSite=Lax';
            if (window.location && window.location.protocol === 'https:') {
                
                cookieStr += '; Secure';
                
            }
            document.cookie = cookieStr;
            object.moveUpgradeButtonToLegacySlot(banner);
            
        });
        
    };
    
    Upgrade.prototype.getDetails = function() {
        
        const object = this;
        const post = {nonce: object._nonce, action: object._action, mode: 'getUpgradeSubscriptionDetails'};
        const element = new Booking_Package_Elements(0);
        const form = document.getElementById('booking_package_paid_subscription');
        if (form && form.getAttribute('data-bp-upgrade-bound') !== '1') {
            
            form.setAttribute('data-bp-upgrade-bound', '1');
            
            form.addEventListener('submit', function(e) {
                
                e.preventDefault();
                const submitBtn = form.querySelector('input[type="submit"]');
                if (submitBtn) {
                    
                    submitBtn.disabled = true;
                    
                }
                
                const xmlHttp = new Booking_App_XMLHttp(object._url, post, object._webApp, function(data) {
                    
                    console.log(data);
                    if (data.status === true) {
                        
                        for (const key in data) {
                            
                            if (data.hasOwnProperty(key)) {
                                
                                if (key === 'status') {
                                    
                                    continue;
                                    
                                }
                                
                                const input = element.createInputElement('input', 'hidden', key, data[key], null, false, null, null, null, null);
                                form.appendChild(input);
                                
                            }
                            
                        }
                        
                        console.log(form);
                        form.submit();
                        
                    } else {
                        
                        const errorMessage = (data && data.message) ? data.message : 'Failed to retrieve upgrade information.';
                        console.error('Failed to retrieve upgrade information:', errorMessage);
                        window.alert(errorMessage);
                        
                        if (submitBtn) {
                            
                            submitBtn.disabled = false;
                            
                        }
                        
                    }
                    
                });
                
            });
            
        }
        
    }
    
    function Add_on(nonce, action, url) {
        
        var object = this;
        object.download();
        
    }
    
    Add_on.prototype.download = function () {
        
        var btn = document.getElementById('booking-package-addon-install-btn');
        var form = document.getElementById('booking-package-addon-addon-form');
        var statusEl = document.getElementById('booking-package-addon-install-status');
        var fallbackEl = document.getElementById('booking-package-addon-manual-fallback');
        
        if (!btn || !form || typeof booking_package_install_addon_data === 'undefined') {
            return;
        }

        var config = booking_package_install_addon_data;

        btn.addEventListener('click', function() {
            btn.disabled = true;
            statusEl.style.display = 'block';
            statusEl.textContent = config.text_downloading || 'Downloading add-on...';
            
            fetch(config.download_url, { method: 'GET', mode: 'cors' })
                .then(function(response) {
                    if (!response.ok) {
                        throw new Error('Download failed with status: ' + response.status);
                    }
                    return response.blob();
                })
                .then(function(blob) {
                    statusEl.textContent = config.text_installing || 'Installing and activating add-on...';
                    var formData = new FormData(form);
                    
                    formData.set('pluginzip', blob, 'booking-package-addon.zip');
                    formData.append('is_ajax', '1');

                    var postUrl = form.getAttribute('action');

                    return fetch(postUrl, {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    });
                })
                .then(function(response) {
                    return response.json();
                })
                .then(function(data) {
                    if (data && data.success && data.data && data.data.redirect_url) {
                        statusEl.textContent = config.text_completed || 'Completed! Redirecting...';
                        window.location.href = data.data.redirect_url;
                    } else {
                        var errorMsg = (data && data.data && data.data.message) ? data.data.message : (config.text_failed || 'Installation failed.');
                        throw new Error(errorMsg);
                    }
                })
                .catch(function(error) {
                    console.error('Booking Package Addon Install Error:', error);
                    btn.style.display = 'none';
                    statusEl.style.display = 'none';
                    if (fallbackEl) {
                        fallbackEl.style.display = 'block';
                    }
                });
        });
        
    };
    
    
    