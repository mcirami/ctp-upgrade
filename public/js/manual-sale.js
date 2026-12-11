(function () {
    'use strict';

    var affiliateSelect = document.getElementById('affiliateSelect');
    var offerSelect = document.getElementById('offerSelect');
    var affiliateSearch = document.getElementById('affiliateSearch');
    var offerSearch = document.getElementById('offerSearch');
    var submit = document.getElementById('createSaleButton');
    var status = document.getElementById('saleLoadStatus');
    var affiliates = [];
    var offers = [];
    var offerRequest = 0;

    function updateSubmit() {
        submit.disabled = affiliateSelect.disabled || offerSelect.disabled ||
            !affiliateSelect.value || !offerSelect.value;
    }

    function render(select, items, search, placeholder) {
        var selected = select.value;
        var filter = search.value.toLowerCase();
        select.textContent = '';
        var prompt = document.createElement('option');
        prompt.value = '';
        prompt.textContent = placeholder;
        select.appendChild(prompt);
        items.filter(function (item) {
            return String(item.name || '').toLowerCase().indexOf(filter) !== -1 ||
                String(item.id).indexOf(filter) !== -1;
        }).forEach(function (item) {
            var option = document.createElement('option');
            option.value = String(item.id);
            option.textContent = String(item.name || '') + ' - ' + item.id;
            select.appendChild(option);
        });
        select.value = selected;
        if (!select.value) select.value = '';
        select.disabled = select.options.length === 1;
        updateSubmit();
    }

    function load(url) {
        return fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (response) {
                if (!response.ok || response.redirected) throw new Error('Request failed');
                return response.json();
            }).then(function (items) {
                if (!Array.isArray(items)) throw new Error('Invalid response');
                return items;
            });
    }

    function changeAffiliate() {
        var request = ++offerRequest;
        var affiliate = affiliateSelect.value;
        offers = [];
        offerSearch.value = '';
        render(offerSelect, offers, offerSearch, affiliate ? 'Loading offers…' : 'Select an affiliate first');
        status.textContent = '';
        if (!affiliate) return;
        load('/sales/affiliate-offers/' + encodeURIComponent(affiliate)).then(function (items) {
            if (request !== offerRequest) return;
            offers = items;
            render(offerSelect, offers, offerSearch, items.length ? 'Select an offer' : 'No active offers assigned');
            status.textContent = items.length ? '' : 'This affiliate has no active offers assigned.';
        }).catch(function () {
            if (request !== offerRequest) return;
            render(offerSelect, [], offerSearch, 'Unable to load offers');
            status.textContent = 'Unable to load offers. Select the affiliate again or reload this page. If your session expired, sign in again.';
        });
    }

    affiliateSelect.addEventListener('change', changeAffiliate);
    offerSelect.addEventListener('change', updateSubmit);
    affiliateSearch.addEventListener('input', function () {
        var previous = affiliateSelect.value;
        render(affiliateSelect, affiliates, affiliateSearch, 'Select an affiliate');
        if (previous !== affiliateSelect.value) changeAffiliate();
    });
    offerSearch.addEventListener('input', function () {
        render(offerSelect, offers, offerSearch, 'Select an offer');
    });
    document.getElementById('customPayoutCheckBox').addEventListener('change', function () {
        document.getElementById('customPayout').disabled = !this.checked;
    });
    document.getElementById('form').addEventListener('submit', function (event) {
        updateSubmit();
        if (submit.disabled) event.preventDefault();
    });

    load('/sales/affiliates').then(function (items) {
        affiliates = items;
        render(affiliateSelect, affiliates, affiliateSearch, items.length ? 'Select an affiliate' : 'No active affiliates');
        status.textContent = items.length ? '' : 'No active affiliates are available for your account.';
    }).catch(function () {
        render(affiliateSelect, [], affiliateSearch, 'Unable to load affiliates');
        status.textContent = 'Unable to load affiliates. Reload this page, or sign in again if your session expired.';
    });
}());
