/**
 * Trustpilot Module
 *
 *  @author    Trustpilot
 *  @copyright Trustpilot
 *  @license   https://opensource.org/licenses/OSL-3.0
 */

window.addEventListener("message", this.receiveSettings);

function receiveSettings(e) {
    if (e.origin === location.origin){
        return receiveInternalData(e);
    }
    if (e.origin !== trustpilot_integration_app_url) {
        return;
    }
    const data = e.data;

    if (typeof data !== 'string') {
        return;
    }

    if (data.startsWith('sync:')) {
        if (!/^sync:[1-9][0-9]{0,3}$/.test(data)) {
            return;
        }
        const split = data.split(':');
        const action = {};
        action['action'] = 'sync_past_orders';
        action[split[0]] = split[1];
        this.submitPastOrdersCommand(action);
    } else if (data.startsWith('resync')) {
        const action = {};
        action['action'] = 'resync_past_orders';
        action['resync'] = 'resync';
        this.submitPastOrdersCommand(action);
    } else if (data.startsWith('issynced')) {
        const action = {};
        action['action'] = 'is_past_orders_synced';
        action['issynced'] = 'issynced';
        this.submitPastOrdersCommand(action);
    } else if (data.startsWith('showPastOrdersInitial:')) {
        const split = data.split(':');
        const action = {};
        action['action'] = 'show_past_orders_initial';
        action[split[0]] = split[1];
        this.submitPastOrdersCommand(action);
    } else if (data.startsWith('check_product_skus')) {
        const split = data.split(':');
        const action = {};
        action['action'] = 'check_product_skus';
        action['skuSelector'] = encodeURIComponent(split.slice(1).join(':'));
        this.submitCheckProductSkusCommand(action);
    } else if (data === 'reload') {
        this.reloadSettings();
    } else {
        this.handleJSONMessage(data);
    }
}

function receiveInternalData(e) {
    const data = e.data;
    const parsedData = {};
    if (data && typeof data === 'string' && tryParseJson(data, parsedData)) {
        if (parsedData.type == 'newTrustBox' || parsedData.type === 'updatePageUrls') {
            submitSettings(parsedData);
        }
        if (parsedData.type === 'loadCategoryProductInfo') {
            requestCategoryInfo();
        }
    }
}

function handleJSONMessage(data) {
    const parsedData = {};
    if (tryParseJson(data, parsedData)) {
        if (parsedData.TrustBoxPreviewMode) {
            this.trustBoxPreviewMode(parsedData);
        } else if (parsedData.window) {
            this.updateIframeSize(parsedData);
        } else if (parsedData.type === 'submit') {
            this.submitSettings(parsedData);
        } else if (parsedData.trustbox) {
            const iframe = document.getElementById('trustbox_preview_frame');
            iframe.contentWindow.postMessage(JSON.stringify(parsedData.trustbox), "*");
        }
    }
}

function requestCategoryInfo() {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', trustpilot_ajax_url);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onreadystatechange = function () {
        if (xhr.readyState === 4) {
            if (xhr.status >= 400) {
                console.warn(`Trustpilot request failed (${xhr.status})`);
            } else {
                window.postMessage(xhr.response, window.origin);
            }
        }
    };

    const data = {
        action: 'get_category_product_info',
        products: JSON.stringify(list.products.map((p) => p.id_product)),
    };
    xhr.send('ajax=1&action=trustpilot&settings=' + encodeURIComponent(btoa(encodeSettings(data))));
}

function trustBoxPreviewMode(settings) {
    const div = document.getElementById('trustpilot-trustbox-preview');
    if (settings.TrustBoxPreviewMode.enable) {
        div.hidden = false;
    } else {
        div.hidden = true;
    }
}

function submitPastOrdersCommand(data) {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', trustpilot_ajax_url);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onreadystatechange = function () {
        if (xhr.readyState === 4) {
            if (xhr.status >= 400) {
                console.warn(`Trustpilot request failed (${xhr.status})`);
            } else {
                sendPastOrdersInfo(xhr.response);
            }
        }
    };
    xhr.send('ajax=1&action=trustpilot&settings=' + encodeURIComponent(btoa(encodeSettings(data))));
}

function submitCheckProductSkusCommand(data) {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', trustpilot_ajax_url);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onreadystatechange = function () {
        if (xhr.readyState === 4) {
            if (xhr.status >= 400) {
                console.warn(`Trustpilot request failed (${xhr.status})`);
            } else {
                const iframe = document.getElementById('configuration_iframe');
                iframe.contentWindow.postMessage(xhr.response, iframe.dataset.transfer);
            }
        }
    };
    xhr.send('ajax=1&action=trustpilot&settings=' + encodeURIComponent(btoa(encodeSettings(data))));
}

function reloadSettings() {
    const data = {
        action: 'reload_trustpilot_settings',
    };
    const xhr = new XMLHttpRequest();
    xhr.open('POST', trustpilot_ajax_url);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onreadystatechange = function () {
        if (xhr.readyState === 4) {
            if (xhr.status >= 400) {
                console.warn(`Trustpilot request failed (${xhr.status})`);
            } else {
                const pluginOldVersion = document.getElementById('configuration_iframe').dataset.pluginVersion;
                const response = JSON.parse(xhr.response);
                if (response.pluginVersion !== pluginOldVersion) {
                    window.location.reload(true);
                }
            }
        }
    };
    xhr.send('ajax=1&action=trustpilot&settings=' + encodeURIComponent(btoa(encodeSettings(data))));
}

function sendPastOrdersInfo(data) {
    const iframe = document.getElementById('configuration_iframe');
    const attrs = iframe.dataset;
    if (data === undefined) {
        data = attrs.pastOrders;
    }
    iframe.contentWindow.postMessage(data, attrs.transfer);
}

function submitSettings(parsedData) {
    const data = {
        action: 'save_changes',
    };

    if (parsedData.type === 'updatePageUrls') {
        data.pageUrls = encodeURIComponent(JSON.stringify(parsedData.pageUrls));
    } else if (parsedData.type === 'newTrustBox') {
        data.customTrustboxes = encodeURIComponent(JSON.stringify(parsedData));
    } else {
        data.settings = encodeURIComponent(JSON.stringify(parsedData.settings));
        const frame = document.getElementById('trustbox_preview_frame');
        if (frame) {
            frame.dataset.settings = btoa(data.settings);
        }
    }

    const xhr = new XMLHttpRequest();
    xhr.open('POST', trustpilot_ajax_url);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.send('ajax=1&action=trustpilot&settings=' + encodeURIComponent(btoa(encodeSettings(data))));

}

function encodeSettings(settings) {
    let encodedString = '';
    for (const setting in settings) {
        encodedString += setting + '=' + settings[setting] + '&';
    }
    return encodedString.substring(0, encodedString.length - 1);
}

function updateIframeSize(settings) {
    const iframe = document.getElementById('configuration_iframe');
    if (iframe) {
        iframe.height=(settings.window.height) + "px";
    }
}

function sendSettings() {
    const iframe = document.getElementById('configuration_iframe');

    const attrs = iframe.dataset;
    const settings = JSON.parse(atob(attrs.settings));

    if (!settings.trustbox) {
        settings.trustbox = {};
    }

    settings.trustbox.pageUrls = JSON.parse(atob(attrs.pageUrls));
    settings.pluginVersion = attrs.pluginVersion;
    settings.source = attrs.source;
    settings.version = attrs.version;
    settings.basis = 'plugin';
    settings.productIdentificationOptions = JSON.parse(attrs.productIdentificationOptions);
    settings.isFromMarketplace = attrs.isFromMarketplace;
    settings.configurationScopeTree = JSON.parse(atob(attrs.configurationScopeTree));

    if (settings.trustbox.trustboxes && attrs.sku) {
        for (trustbox of settings.trustbox.trustboxes) {
            trustbox.sku = attrs.sku;
        }
    }

    if (settings.trustbox.trustboxes && attrs.name) {
        for (trustbox of settings.trustbox.trustboxes) {
            trustbox.name = attrs.name;
        }
    }

    iframe.contentWindow.postMessage(JSON.stringify(settings), attrs.transfer);
}

function tryParseJson(str, out) {
    try {
        out = Object.assign(out, JSON.parse(str));
    } catch (e) {
        return false;
    }
    return true;
}
