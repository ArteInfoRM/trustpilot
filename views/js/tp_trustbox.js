/**
 * Trustpilot Module
 *
 *  @author    Trustpilot
 *  @copyright Trustpilot
 *  @license   https://opensource.org/licenses/OSL-3.0
 */

(() => {
  let pending;
  function render() {
    if (typeof tp === 'function' && typeof trustpilot_trustbox_settings !== 'undefined') {
      tp('trustBox', trustpilot_trustbox_settings);
    }
  }

  function refresh(list) {
    if (!list || !Array.isArray(list.products) || typeof trustpilot_trustbox_settings === 'undefined'
      || !Array.isArray(trustpilot_trustbox_settings.trustboxes)
      || !trustpilot_trustbox_settings.trustboxes.some((box) => box && box.repeat)) {
      return;
    }
    const ids = list.products.map((product) => Number(product.id_product));
    if (ids.length > 500 || !ids.every((id) => Number.isSafeInteger(id) && id > 0)) {
      return;
    }
    if (pending) {
      pending.abort();
    }
    const xhr = new XMLHttpRequest();
    pending = xhr;
    xhr.open('POST', trustpilot_ajax_url);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.responseType = 'json';
    xhr.onload = () => {
      if (xhr === pending && xhr.status === 200 && xhr.response
        && Array.isArray(xhr.response.categoryProductsData)) {
        trustpilot_trustbox_settings.categoryProductsData = xhr.response.categoryProductsData;
        render();
      }
    };
    const query = 'action=get_category_product_info&products=' + JSON.stringify(ids);
    xhr.send('settings=' + encodeURIComponent(btoa(query)));
  }

  function start() {
    render();
    if (typeof prestashop !== 'undefined' && typeof prestashop.on === 'function') {
      prestashop.on('updateProductList', refresh);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
