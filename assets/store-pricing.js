(() => {
    const currency = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' });

    function paise(value) {
        const match = String(value).trim().match(/^(\d{0,10})(?:\.(\d{1,2}))?$/);
        if (!match) return 0;
        return Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0'));
    }

    function sellingPrice(original, discountHundredths) {
        const discount = Math.min(10000, Math.max(0, discountHundredths));
        return Number((BigInt(original) * BigInt(10000 - discount) + 5000n) / 10000n);
    }

    function shippingPrice(subtotal, regular, minimum, freeShipping) {
        return freeShipping && subtotal > minimum ? 0 : regular;
    }

    function format(amount) {
        return currency.format(amount / 100);
    }

    window.NivisStorePricing = { paise, sellingPrice, shippingPrice, format };

    document.querySelectorAll('[data-product-price-preview]').forEach(preview => {
        const form = preview.closest('form');
        const originalInput = form.elements.namedItem('price');
        const discountInput = form.elements.namedItem('discount_percent');
        const productSelect = form.querySelector('[data-price-product]');
        const originalDisplay = preview.querySelector('[data-price-original]');
        const discountDisplay = preview.querySelector('[data-price-discount]');
        const sellingDisplay = preview.querySelector('[data-price-selling]');

        function update() {
            const original = paise(originalInput.value);
            const selling = sellingPrice(original, paise(discountInput.value));
            originalDisplay.textContent = format(original);
            discountDisplay.textContent = format(original - selling);
            sellingDisplay.textContent = format(selling);
        }

        if (productSelect) {
            productSelect.addEventListener('change', () => {
                const selected = productSelect.selectedOptions[0];
                originalInput.value = selected.dataset.price || '';
                discountInput.value = selected.dataset.discount || '';
                preview.hidden = originalInput.value === '';
                update();
            });
        } else {
            originalInput.addEventListener('input', update);
        }
        discountInput.addEventListener('input', update);
        update();
    });

    const shippingPreview = document.querySelector('[data-shipping-preview]');
    if (shippingPreview) {
        const subtotalInput = document.getElementById('settingPreviewSubtotal');
        const quoteInput = document.getElementById('settingPreviewQuote');
        const defaultCharge = document.getElementById('settingShippingCharge');
        const minimumInput = document.getElementById('settingShippingMinimum');
        const freeShipping = document.getElementById('settingFreeShipping');
        const showRegular = document.getElementById('settingShowRegularShipping');
        const regularDisplay = shippingPreview.querySelector('[data-shipping-regular]');
        const payableDisplay = shippingPreview.querySelector('[data-shipping-payable]');
        const totalDisplay = document.getElementById('settingTotalPreview');

        function update() {
            const subtotal = paise(subtotalInput.value);
            const regular = paise(quoteInput.value === '' ? defaultCharge.value : quoteInput.value);
            const payable = shippingPrice(subtotal, regular, paise(minimumInput.value), freeShipping.checked);

            regularDisplay.hidden = !showRegular.checked || regular <= payable;
            regularDisplay.textContent = format(regular);
            payableDisplay.textContent = format(payable);
            payableDisplay.classList.toggle('shipping-price-free', payable === 0);
            totalDisplay.textContent = format(subtotal + payable);
        }

        shippingPreview.closest('form').addEventListener('input', update);
        update();
    }
})();
