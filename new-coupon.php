<?php

require_once __DIR__ . '/includes/admin-auth.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/store-pricing.php';

$newCouponCustomerGroups = $pdo->query(
    'SELECT id, group_name FROM customer_groups ORDER BY group_name'
)->fetchAll(PDO::FETCH_KEY_PAIR);
$couponShipping = $pdo->query(
    'SELECT shipping_charge, free_shipping_enabled, free_shipping_minimum, show_regular_shipping_charge
     FROM store_settings WHERE id = 1'
)->fetch() ?: [];

$newCouponDiscountTypes = [
    'fixed_order' => 'Fixed discount to entire order',
    'percentage_order' => 'Percentage discount to entire order',
    'fixed_product' => 'Fixed discount to specific products',
    'percentage_product' => 'Percentage discount to specific products',
    'buy_x_get_y' => 'Buy X Get Y'
];

$loadStorePricing = true;
require __DIR__ . '/header.php';
?>

<section class="new-coupon">

    <div class="container-fluid">

        <!-- Page Header -->

        <div class="new-coupon-header">

            <a href="coupons.php"
               class="new-coupon-back"
               aria-label="Back to coupons">

                <i class="bi bi-arrow-left"></i>

            </a>

            <div>

                <span class="new-coupon-eyebrow">
                    PROMOTION MANAGEMENT
                </span>

                <h1>Create a New Coupon</h1>

                <p>
                    Create and manage promotional offers
                    for your store.
                </p>

            </div>

        </div>


        <form action="save-coupon.php"
              method="POST"
              id="newCouponForm">
            <?php require __DIR__ . '/includes/catalog-flash.php'; ?>

            <input type="hidden"
                   name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">


            <!-- GENERAL INFORMATION -->

            <div class="new-coupon-card">

                <div class="new-coupon-card-header">

                    <div class="new-coupon-card-icon">

                        <i class="bi bi-ticket-perforated"></i>

                    </div>

                    <div>

                        <h2>General Information</h2>

                        <p>
                            The general information about
                            the coupon.
                        </p>

                    </div>

                </div>


                <div class="row g-3">

                    <!-- Coupon Code -->

                    <div class="col-12">

                        <label for="newCouponCode"
                               class="form-label">

                            Coupon Code <span>*</span>

                        </label>

                        <div class="input-group">

                            <input type="text"
                                   name="coupon_code"
                                   id="newCouponCode"
                                   class="form-control"
                                   placeholder="Enter coupon code"
                                   maxlength="50"
                                   pattern="[A-Z0-9_-]+"
                                   required>

                            <button type="button"
                                    class="new-coupon-generate-btn"
                                    id="newCouponGenerate">

                                <i class="bi bi-stars"></i>
                                Generate Code

                            </button>

                        </div>

                        <div class="new-coupon-help">
                            Use uppercase letters, numbers,
                            hyphens and underscores.
                        </div>

                    </div>


                    <!-- Description -->

                    <div class="col-12">

                        <label for="newCouponDescription"
                               class="form-label">

                            Description <span>*</span>

                        </label>

                        <textarea name="description"
                                  id="newCouponDescription"
                                  class="form-control"
                                  rows="4"
                                  placeholder="Enter coupon description"
                                  required></textarea>

                    </div>


                    <!-- Status -->

                    <div class="col-12">

                        <label class="form-label">

                            Status <span>*</span>

                        </label>

                        <div class="new-coupon-status-options">

                            <label class="new-coupon-option">

                                <input type="radio"
                                       name="status"
                                       value="1"
                                       class="form-check-input"
                                       checked>

                                <span>Enabled</span>

                            </label>

                            <label class="new-coupon-option">

                                <input type="radio"
                                       name="status"
                                       value="0"
                                       class="form-check-input">

                                <span>Disabled</span>

                            </label>

                        </div>

                    </div>


                    <!-- Discount Amount -->

                    <div class="col-12 col-md-4"
                         id="newCouponAmountGroup">

                        <label for="newCouponAmount"
                               class="form-label">

                            Discount Amount <span>*</span>

                        </label>

                        <div class="input-group">

                            <span class="input-group-text"
                                  id="newCouponAmountSymbol">

                                %

                            </span>

                            <input type="number"
                                   name="discount_amount"
                                   id="newCouponAmount"
                                   class="form-control"
                                   min="0.01"
                                   max="100"
                                   step="0.01"
                                   placeholder="Enter discount"
                                   required>

                        </div>

                    </div>


                    <!-- Start Date -->

                    <div class="col-12 col-md-4">

                        <label for="newCouponStartDate"
                               class="form-label">

                            Start Date

                        </label>

                        <input type="date"
                               name="start_date"
                               id="newCouponStartDate"
                               class="form-control">

                    </div>


                    <!-- End Date -->

                    <div class="col-12 col-md-4">

                        <label for="newCouponEndDate"
                               class="form-label">

                            End Date

                        </label>

                        <input type="date"
                               name="end_date"
                               id="newCouponEndDate"
                               class="form-control">

                    </div>


                    <!-- Free Shipping -->

                    <div class="col-12">

                        <div class="new-coupon-shipping-option">

                            <div class="form-check form-switch">

                                <input type="checkbox"
                                       name="free_shipping"
                                       id="newCouponFreeShipping"
                                       class="form-check-input"
                                       value="1">

                                <label class="form-check-label"
                                       for="newCouponFreeShipping">

                                    <i class="bi bi-truck"></i>

                                    Free shipping?

                                </label>

                            </div>

                            <small>
                                Enable free shipping when
                                this coupon is successfully applied.
                            </small>

                        </div>

                    </div>

                </div>

            </div>


            <!-- DISCOUNT TYPE -->

            <div class="new-coupon-card">

                <div class="new-coupon-card-header">

                    <div class="new-coupon-card-icon">

                        <i class="bi bi-percent"></i>

                    </div>

                    <div>

                        <h2>Discount Type</h2>

                        <p>
                            The type of discount applied
                            by the coupon.
                        </p>

                    </div>

                </div>


                <div class="new-coupon-discount-types">

                    <?php foreach ($newCouponDiscountTypes as $value => $label): ?>

                        <label class="new-coupon-discount-option">

                            <input type="radio"
                                   name="discount_type"
                                   class="form-check-input"
                                   value="<?= htmlspecialchars($value); ?>"
                                   <?= $value === 'percentage_order' ? 'checked' : ''; ?>>

                            <span>
                                <?= htmlspecialchars($label); ?>
                            </span>

                        </label>

                    <?php endforeach; ?>

                </div>


                <!-- Buy X Get Y Dynamic Fields -->

                <div id="newCouponBuyGetGroup" hidden>

                    <div class="new-coupon-divider"></div>

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label for="newCouponBuyQuantity"
                                   class="form-label">

                                Buy Quantity (X) <span>*</span>

                            </label>

                            <input type="number"
                                   name="buy_quantity"
                                   id="newCouponBuyQuantity"
                                   class="form-control"
                                   min="1"
                                   step="1"
                                   placeholder="Example: 2"
                                   disabled>

                        </div>

                        <div class="col-md-6">

                            <label for="newCouponGetQuantity"
                                   class="form-label">

                                Free Quantity (Y) <span>*</span>

                            </label>

                            <input type="number"
                                   name="get_quantity"
                                   id="newCouponGetQuantity"
                                   class="form-control"
                                   min="1"
                                   step="1"
                                   placeholder="Example: 1"
                                   disabled>

                        </div>

                        <div class="col-12">

                            <label for="newCouponRewardProduct"
                                   class="form-label">

                                Reward Product ID <span>*</span>

                            </label>

                            <input type="number"
                                   name="reward_product_id"
                                   id="newCouponRewardProduct"
                                   class="form-control"
                                   min="1"
                                   step="1"
                                   placeholder="Enter free product ID"
                                   disabled>

                        </div>

                    </div>

                </div>

            </div>


            <!-- ORDER AND CUSTOMER CONDITIONS -->

            <div class="row g-4">

                <!-- ORDER CONDITIONS -->

                <div class="col-12 col-xl-8">

                    <div class="new-coupon-card h-100">

                        <div class="new-coupon-card-header">

                            <div class="new-coupon-card-icon">

                                <i class="bi bi-cart-check"></i>

                            </div>

                            <div>

                                <h2>Order Conditions</h2>

                                <p>
                                    Conditions related to the order
                                    for the coupon to be applied.
                                </p>

                            </div>

                        </div>


                        <div class="mb-3">

                            <label for="newCouponMinAmount"
                                   class="form-label">

                                Minimum Purchase Amount

                            </label>

                            <div class="input-group">

                                <span class="input-group-text">
                                    ₹
                                </span>

                                <input type="number"
                                       name="minimum_purchase_amount"
                                       id="newCouponMinAmount"
                                       class="form-control"
                                       min="0"
                                       step="0.01"
                                       value="0">

                            </div>

                            <div class="new-coupon-help">
                                Minimum cart subtotal after
                                product discounts.
                            </div>

                        </div>


                        <div class="mb-4">

                            <label for="newCouponMinQty"
                                   class="form-label">

                                Minimum Purchase Quantity

                            </label>

                            <input type="number"
                                   name="minimum_purchase_quantity"
                                   id="newCouponMinQty"
                                   class="form-control"
                                   min="0"
                                   step="1"
                                   value="0">

                        </div>


                        <!-- Product Conditions -->

                        <div class="new-coupon-condition-heading">

                            <h3>Product Conditions</h3>

                            <p>
                                Order must contain products
                                matching all conditions below.
                            </p>

                        </div>


                        <div class="table-responsive">

                            <table class="table new-coupon-condition-table">

                                <thead>

                                    <tr>

                                        <th>Key</th>

                                        <th>Operator</th>

                                        <th>Value</th>

                                        <th>Min. Qty</th>

                                        <th>Action</th>

                                    </tr>

                                </thead>

                                <tbody id="newCouponConditionRows">

                                </tbody>

                            </table>

                        </div>


                        <div class="new-coupon-empty"
                             id="newCouponEmptyConditions">

                            <i class="bi bi-box-seam"></i>

                            <p>No product conditions added.</p>

                        </div>


                        <button type="button"
                                class="new-coupon-outline-btn"
                                id="newCouponAddCondition">

                            <i class="bi bi-plus-lg"></i>

                            Add Product

                        </button>

                    </div>

                </div>


                <!-- CUSTOMER CONDITIONS -->

                <div class="col-12 col-xl-4">

                    <div class="new-coupon-card h-100">

                        <div class="new-coupon-card-header">

                            <div class="new-coupon-card-icon">

                                <i class="bi bi-people"></i>

                            </div>

                            <div>

                                <h2>Customer Conditions</h2>

                                <p>
                                    Manage customer eligibility
                                    for this coupon.
                                </p>

                            </div>

                        </div>


                        <!-- Customer Groups -->

                        <div class="mb-4">

                            <label for="newCouponCustomerGroups"
                                   class="form-label">

                                Customer Groups

                            </label>

                            <select name="customer_groups[]"
                                    id="newCouponCustomerGroups"
                                    class="form-select"
                                    multiple>

                                <?php foreach ($newCouponCustomerGroups as $id => $group): ?>

                                    <option value="<?= (int) $id; ?>">

                                        <?= htmlspecialchars($group); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <div class="new-coupon-help">

                                Select multiple customer groups.
                                Leave empty for all customers.

                            </div>

                        </div>


                        <!-- Customer Emails -->

                        <div class="mb-4">

                            <label for="newCouponEmailInput"
                                   class="form-label">

                                Customer Emails

                            </label>

                            <div class="input-group">

                                <input type="email"
                                       id="newCouponEmailInput"
                                       class="form-control"
                                       placeholder="Enter email">

                                <button type="button"
                                        class="new-coupon-email-btn"
                                        id="newCouponAddEmail"
                                        aria-label="Add customer email">

                                    <i class="bi bi-plus-lg"></i>

                                </button>

                            </div>

                            <div id="newCouponEmailList"
                                 class="new-coupon-email-list">
                            </div>

                            <div id="newCouponEmailError"
                                 class="text-danger small mt-2"
                                 role="alert">
                            </div>

                            <div class="new-coupon-help">

                                Add individual customer emails.
                                Leave empty for no email restriction.

                            </div>

                        </div>


                        <!-- Customer Purchase -->

                        <div>

                            <label for="newCouponCustomerPurchase"
                                   class="form-label">

                                Customer's Purchase

                            </label>

                            <input type="number"
                                   name="customer_purchase"
                                   id="newCouponCustomerPurchase"
                                   class="form-control"
                                   min="0"
                                   step="1"
                                   value="0">

                            <div class="new-coupon-help">

                                Minimum previous completed orders.

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- COUPON PREVIEW -->

            <div class="new-coupon-card mt-4">

                <div class="new-coupon-card-header">

                    <div class="new-coupon-card-icon">

                        <i class="bi bi-calculator"></i>

                    </div>

                    <div>

                        <h2>Coupon Calculation Preview</h2>

                        <p>
                            Preview your coupon before saving.
                        </p>

                    </div>

                </div>


                <div class="row g-4 align-items-center">

                    <div class="col-12 col-lg-5">

                        <label for="newCouponPreviewMRP"
                               class="form-label">

                            Example Cart MRP

                        </label>

                        <div class="input-group">

                            <span class="input-group-text">
                                ₹
                            </span>

                            <input type="number"
                                   id="newCouponPreviewMRP"
                                   class="form-control"
                                   min="0"
                                   step="0.01"
                                   value="1000">

                        </div>

                        <label for="newCouponPreviewProductDiscount" class="form-label mt-3">Example Product Discount (%)</label>
                        <input type="number" id="newCouponPreviewProductDiscount" class="form-control"
                               min="0" max="100" step="0.01" value="<?= NIVIS_DEFAULT_PRODUCT_DISCOUNT ?>">

                    </div>


                    <div class="col-12 col-lg-7">

                        <div class="new-coupon-preview">

                            <div class="new-coupon-preview-row">

                                <span>Original Cart Amount</span>

                                <del id="newCouponPreviewOriginal">
                                    ₹1,000.00
                                </del>

                            </div>

                            <div class="new-coupon-preview-row">

                                <span>Product Discount</span>

                                <strong id="newCouponPreviewDefaultDiscount">
                                    - ₹100.00
                                </strong>

                            </div>

                            <div class="new-coupon-preview-row">

                                <span>Discounted Cart Amount</span>

                                <strong id="newCouponPreviewBase">
                                    ₹900.00
                                </strong>

                            </div>

                            <div class="new-coupon-preview-row">

                                <span>Coupon Discount</span>

                                <strong id="newCouponPreviewSaving">
                                    ₹0.00
                                </strong>

                            </div>

                            <div class="new-coupon-preview-row">

                                <span>Shipping</span>

                                <div id="newCouponShippingRules" class="shipping-price"
                                     data-regular="<?= storePaise($couponShipping['shipping_charge'] ?? 0) ?>"
                                     data-free="<?= (int) ($couponShipping['free_shipping_enabled'] ?? false) ?>"
                                     data-minimum="<?= storePaise($couponShipping['free_shipping_minimum'] ?? 0) ?>"
                                     data-show-regular="<?= (int) ($couponShipping['show_regular_shipping_charge'] ?? true) ?>">
                                    <del id="newCouponPreviewRegularShipping" hidden></del>
                                    <strong id="newCouponPreviewShipping">Calculated at checkout</strong>
                                </div>

                            </div>

                            <div class="new-coupon-preview-total">

                                <span>Final Subtotal</span>

                                <strong id="newCouponPreviewTotal">
                                    ₹900.00
                                </strong>

                            </div>

                            <div id="newCouponPreviewMessage"
                                 class="new-coupon-help">
                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- FOOTER ACTIONS -->

            <div class="new-coupon-footer">

                <a href="coupons.php"
                   class="new-coupon-cancel-btn">

                    <i class="bi bi-x-lg"></i>

                    Cancel

                </a>

                <button type="submit"
                        class="new-coupon-primary-btn">

                    <i class="bi bi-check2-circle"></i>

                    Save Coupon

                </button>

            </div>

        </form>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('newCouponForm');

    if (!form) return;

    const get = id => document.getElementById(id);

    const currency = new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR'
    });


    /* =========================================
       COUPON CODE GENERATOR
    ========================================= */

    const couponCode = get('newCouponCode');

    couponCode.addEventListener('input', function () {

        this.value = this.value
            .toUpperCase()
            .replace(/[^A-Z0-9_-]/g, '');

    });

    get('newCouponGenerate').addEventListener('click', function () {

        const characters =
            'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        const random = new Uint32Array(8);

        crypto.getRandomValues(random);

        let code = 'NIVIS-';

        for (let i = 0; i < random.length; i++) {

            code += characters[
                random[i] % characters.length
            ];

        }

        couponCode.value = code;

    });


    /* =========================================
       DISCOUNT TYPE SETTINGS
    ========================================= */

    const amountInput = get('newCouponAmount');

    const amountSymbol = get('newCouponAmountSymbol');

    const amountGroup = get('newCouponAmountGroup');

    const buyGetGroup = get('newCouponBuyGetGroup');

    const buyQuantity = get('newCouponBuyQuantity');

    const getQuantity = get('newCouponGetQuantity');

    const rewardProduct = get('newCouponRewardProduct');


    function getDiscountType() {

        return form.querySelector(
            'input[name="discount_type"]:checked'
        ).value;

    }


    function updateDiscountType() {

        const type = getDiscountType();

        const isPercentage =
            type === 'percentage_order' ||
            type === 'percentage_product';

        const isBuyGet = type === 'buy_x_get_y';

        amountSymbol.textContent =
            isPercentage ? '%' : '₹';

        if (isPercentage) {

            amountInput.max = '100';

        } else {

            amountInput.removeAttribute('max');

        }

        amountGroup.hidden = isBuyGet;

        amountInput.disabled = isBuyGet;

        amountInput.required = !isBuyGet;

        buyGetGroup.hidden = !isBuyGet;

        [buyQuantity, getQuantity, rewardProduct]
            .forEach(function (input) {

                input.disabled = !isBuyGet;

                input.required = isBuyGet;

            });

        updateCouponPreview();

    }


    form.querySelectorAll(
        'input[name="discount_type"]'
    ).forEach(function (radio) {

        radio.addEventListener(
            'change',
            updateDiscountType
        );

    });


    /* =========================================
       START DATE & END DATE VALIDATION
    ========================================= */

    const startDate = get('newCouponStartDate');

    const endDate = get('newCouponEndDate');

    function validateCouponDates() {

        endDate.min = startDate.value || '';

        if (
            startDate.value &&
            endDate.value &&
            endDate.value < startDate.value
        ) {

            endDate.setCustomValidity(
                'End date cannot be before start date.'
            );

        } else {

            endDate.setCustomValidity('');

        }

    }

    startDate.addEventListener(
        'change',
        validateCouponDates
    );

    endDate.addEventListener(
        'change',
        validateCouponDates
    );


    /* =========================================
       DYNAMIC PRODUCT CONDITIONS
    ========================================= */

    const conditionRows = get('newCouponConditionRows');

    const emptyConditions = get('newCouponEmptyConditions');

    let conditionIndex = 0;


    function updateEmptyConditions() {

        emptyConditions.hidden =
            conditionRows.children.length > 0;

    }


    function addProductCondition() {

        const index = conditionIndex++;

        const row = document.createElement('tr');

        row.innerHTML = `

            <td>

                <select
                    name="conditions[${index}][key]"
                    class="form-select"
                    aria-label="Condition key"
                    required>

                    <option value="product">
                        Product ID
                    </option>

                    <option value="category">
                        Category ID
                    </option>

                    <option value="sku">
                        SKU
                    </option>

                </select>

            </td>

            <td>

                <select
                    name="conditions[${index}][operator]"
                    class="form-select"
                    aria-label="Condition operator"
                    required>

                    <option value="equals">
                        Equals
                    </option>

                    <option value="not_equals">
                        Not Equals
                    </option>

                </select>

            </td>

            <td>

                <input
                    type="text"
                    name="conditions[${index}][value]"
                    class="form-control"
                    placeholder="ID or SKU"
                    aria-label="Condition value"
                    required>

            </td>

            <td>

                <input
                    type="number"
                    name="conditions[${index}][minimum_quantity]"
                    class="form-control"
                    min="1"
                    step="1"
                    value="1"
                    aria-label="Minimum quantity"
                    required>

            </td>

            <td>

                <button
                    type="button"
                    class="new-coupon-remove-btn"
                    aria-label="Remove product condition">

                    <i class="bi bi-trash3"></i>

                </button>

            </td>

        `;

        row.querySelector(
            '.new-coupon-remove-btn'
        ).addEventListener('click', function () {

            row.remove();

            updateEmptyConditions();

        });

        conditionRows.appendChild(row);

        updateEmptyConditions();

    }


    get('newCouponAddCondition')
        .addEventListener(
            'click',
            addProductCondition
        );


    /* =========================================
       MULTIPLE CUSTOMER EMAILS
    ========================================= */

    const emailInput = get('newCouponEmailInput');

    const emailList = get('newCouponEmailList');

    const emailError = get('newCouponEmailError');

    let customerEmails = [];


    function addCustomerEmail() {

        const email = emailInput.value
            .trim()
            .toLowerCase();

        if (!email) return true;

        if (!emailInput.checkValidity()) {

            emailError.textContent =
                'Please enter a valid email address.';

            return false;

        }

        if (customerEmails.includes(email)) {

            emailError.textContent =
                'This email has already been added.';

            return false;

        }

        customerEmails.push(email);

        emailInput.value = '';

        emailError.textContent = '';

        renderCustomerEmails();

        return true;

    }


    function renderCustomerEmails() {

        emailList.replaceChildren();

        customerEmails.forEach(function (email) {

            const tag = document.createElement('div');

            tag.className = 'new-coupon-email-tag';

            const text = document.createElement('span');

            text.textContent = email;

            const remove = document.createElement('button');

            remove.type = 'button';

            remove.setAttribute(
                'aria-label',
                'Remove ' + email
            );

            remove.innerHTML =
                '<i class="bi bi-x-lg"></i>';

            remove.addEventListener('click', function () {

                customerEmails = customerEmails.filter(
                    item => item !== email
                );

                renderCustomerEmails();

            });

            const hiddenInput =
                document.createElement('input');

            hiddenInput.type = 'hidden';

            hiddenInput.name = 'customer_emails[]';

            hiddenInput.value = email;

            tag.append(text, remove, hiddenInput);

            emailList.appendChild(tag);

        });

    }


    get('newCouponAddEmail')
        .addEventListener(
            'click',
            addCustomerEmail
        );

    emailInput.addEventListener('keydown', function (event) {

        if (event.key === 'Enter') {

            event.preventDefault();

            addCustomerEmail();

        }

    });


    /* =========================================
       COUPON CALCULATION PREVIEW
    ========================================= */

    const previewMRP = get('newCouponPreviewMRP');
    const previewProductDiscount = get('newCouponPreviewProductDiscount');
    const shippingRules = get('newCouponShippingRules').dataset;
    const shippingOriginal = get('newCouponPreviewRegularShipping');
    const shippingResult = get('newCouponPreviewShipping');
    const pricing = window.NivisStorePricing;

    const freeShipping = get('newCouponFreeShipping');

    const minimumAmount = get('newCouponMinAmount');


    function updateCouponPreview() {

        const originalPaise = pricing.paise(previewMRP.value);
        const sellingPaise = pricing.sellingPrice(originalPaise, pricing.paise(previewProductDiscount.value));
        const mrp = originalPaise / 100;
        const productDiscount = (originalPaise - sellingPaise) / 100;
        const baseAmount = sellingPaise / 100;
        const discountAmount = pricing.paise(amountInput.value) / 100;
        const type = getDiscountType();

        const minimumPurchase = Math.max(
            0,
            Number(minimumAmount.value) || 0
        );

        let couponDiscount = 0;

        let message = '';

        let calculable = true;


        if (baseAmount < minimumPurchase) {

            message =
                'Minimum purchase amount is not met.';

        } else if (type === 'fixed_order') {

            couponDiscount = discountAmount;

        } else if (type === 'percentage_order') {

            couponDiscount = baseAmount *
                Math.min(discountAmount, 100) / 100;

        } else {

            calculable = false;

            message =
                'This coupon requires eligible product and quantity details.';

        }


        couponDiscount = Math.min(
            baseAmount,
            Math.max(0, couponDiscount)
        );

        couponDiscount =
            Math.round(couponDiscount * 100) / 100;

        const finalAmount =
            Math.round(
                (baseAmount - couponDiscount) * 100
            ) / 100;


        get('newCouponPreviewOriginal').textContent =
            currency.format(mrp);

        get('newCouponPreviewDefaultDiscount').textContent =
            '- ' + currency.format(productDiscount);

        get('newCouponPreviewBase').textContent =
            currency.format(baseAmount);

        get('newCouponPreviewSaving').textContent =
            calculable
                ? '- ' + currency.format(couponDiscount)
                : 'Product dependent';

        get('newCouponPreviewTotal').textContent =
            calculable
                ? currency.format(finalAmount)
                : 'Not calculated';


        const regularShipping = Number(shippingRules.regular);
        const freeByAmount = shippingRules.free === '1' && Math.round(finalAmount * 100) > Number(shippingRules.minimum);
        const freeByCoupon = freeShipping.checked && baseAmount >= minimumPurchase;
        const showFreeShipping = calculable && (freeByAmount || freeByCoupon);
        shippingOriginal.hidden = !showFreeShipping || shippingRules.showRegular !== '1' || regularShipping <= 0;
        shippingOriginal.textContent = pricing.format(regularShipping);
        shippingResult.classList.toggle('shipping-price-free', showFreeShipping);
        shippingResult.textContent = showFreeShipping ? pricing.format(0) : 'Calculated at checkout';

        get('newCouponPreviewMessage').textContent =
            message ||
            'Preview excludes taxes, shipping charges and other eligibility checks.';

    }


    [
        previewMRP,
        previewProductDiscount,
        amountInput,
        minimumAmount
    ].forEach(function (input) {

        input.addEventListener(
            'input',
            updateCouponPreview
        );

    });

    freeShipping.addEventListener(
        'change',
        updateCouponPreview
    );


    /* =========================================
       FORM VALIDATION
    ========================================= */

    form.addEventListener('submit', function (event) {

        validateCouponDates();

        if (!addCustomerEmail()) {

            event.preventDefault();

            emailInput.focus();

            return;

        }

        const type = getDiscountType();

        const needsProducts =
            type === 'fixed_product' ||
            type === 'percentage_product' ||
            type === 'buy_x_get_y';

        if (
            needsProducts &&
            conditionRows.children.length === 0
        ) {

            event.preventDefault();

            alert(
                'Please add at least one product condition.'
            );

            get('newCouponAddCondition').focus();

            return;

        }

        if (!form.checkValidity()) {

            event.preventDefault();

            form.reportValidity();

        }

    });


    /* Initialize */

    updateDiscountType();

    updateEmptyConditions();

    validateCouponDates();

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
