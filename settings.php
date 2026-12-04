<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';


/* HTML ESCAPE */

function settingEscape($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* CSRF TOKEN */

if (empty($_SESSION['setting_csrf'])) {

    $_SESSION['setting_csrf'] =
        bin2hex(random_bytes(32));

}


/* ACTIVE SETTINGS TAB */

$allowedTabs = [
    'store',
    'payment',
    'shipping',
    'tax'
];

$activeTab = $_GET['tab'] ?? 'store';

if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'store';
}


/* INDIAN STATES */

$states = [
    'Andhra Pradesh',
    'Arunachal Pradesh',
    'Assam',
    'Bihar',
    'Chhattisgarh',
    'Goa',
    'Gujarat',
    'Haryana',
    'Himachal Pradesh',
    'Jharkhand',
    'Karnataka',
    'Kerala',
    'Madhya Pradesh',
    'Maharashtra',
    'Manipur',
    'Meghalaya',
    'Mizoram',
    'Nagaland',
    'Odisha',
    'Punjab',
    'Rajasthan',
    'Sikkim',
    'Tamil Nadu',
    'Telangana',
    'Tripura',
    'Uttar Pradesh',
    'Uttarakhand',
    'West Bengal',
    'Andaman and Nicobar Islands',
    'Chandigarh',
    'Dadra and Nagar Haveli and Daman and Diu',
    'Delhi',
    'Jammu and Kashmir',
    'Ladakh',
    'Lakshadweep',
    'Puducherry'
];


/* INPUT HELPERS */

function settingText($key) {

    return isset($_POST[$key]) &&
           is_string($_POST[$key])
           ? trim($_POST[$key]) : '';

}

function settingAmount($key, $max = 99999999.99) {

    $value = filter_var(
        settingText($key),
        FILTER_VALIDATE_FLOAT
    );

    if ($value === false ||
        $value < 0 ||
        $value > $max) {

        throw new InvalidArgumentException(
            'Please enter a valid amount.'
        );

    }

    return round($value, 2);

}


/* SAVE SETTINGS */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = settingText('csrf_token');

    if (!hash_equals(
        $_SESSION['setting_csrf'],
        $token
    )) {

        http_response_code(403);
        exit('Invalid security token.');

    }

    $saveTab = settingText('setting_type');

    if (!in_array($saveTab, $allowedTabs, true)) {
        http_response_code(400);
        exit('Invalid settings type.');
    }

    try {

        /* STORE SETTINGS */

        if ($saveTab === 'store') {

            $storeName = settingText('store_name');

            $storeDescription =
                settingText('store_description');

            $storePhone = settingText('store_phone');

            $storeEmail = settingText('store_email');

            $country = settingText('country');

            $address = settingText('address');

            $city = settingText('city');

            $province = settingText('province');

            $postalCode = settingText('postal_code');


            if ($storeName === '' ||
                $storeDescription === '' ||
                $country !== 'India' ||
                !in_array($province, $states, true)) {

                throw new InvalidArgumentException(
                    'Please fill all required fields.'
                );

            }


            if ($storeEmail !== '' &&
                !filter_var(
                    $storeEmail,
                    FILTER_VALIDATE_EMAIL
                )) {

                throw new InvalidArgumentException(
                    'Please enter a valid email address.'
                );

            }

            if ($postalCode !== '' &&
                !preg_match('/^[1-9][0-9]{5}$/', $postalCode)) {

                throw new InvalidArgumentException(
                    'Please enter a valid Indian postal code.'
                );

            }


            $stmt = $pdo->prepare("

                UPDATE store_settings SET

                    store_name = ?,

                    store_description = ?,

                    store_phone = ?,

                    store_email = ?,

                    country = ?,

                    address = ?,

                    city = ?,

                    province = ?,

                    postal_code = ?

                WHERE id = 1

            ");

            $stmt->execute([

                $storeName,

                $storeDescription,

                $storePhone,

                $storeEmail,

                $country,

                $address,

                $city,

                $province,

                $postalCode

            ]);

        }


        /* PAYMENT SETTINGS */

        elseif ($saveTab === 'payment') {

            $razorpay = isset(
                $_POST['razorpay_enabled']
            ) ? 1 : 0;

            $cod = isset(
                $_POST['cod_enabled']
            ) ? 1 : 0;


            $stmt = $pdo->prepare("

                UPDATE store_settings SET

                    razorpay_enabled = ?,

                    cod_enabled = ?

                WHERE id = 1

            ");

            $stmt->execute([
                $razorpay,
                $cod
            ]);

        }


        /* SHIPPING SETTINGS */

        elseif ($saveTab === 'shipping') {

            $shiprocket = isset(
                $_POST['shiprocket_enabled']
            ) ? 1 : 0;

            $freeShipping = isset(
                $_POST['free_shipping_enabled']
            ) ? 1 : 0;

            $shippingCharge =
                settingAmount('shipping_charge');

            $freeShippingMinimum =
                settingAmount('free_shipping_minimum');


            $stmt = $pdo->prepare("

                UPDATE store_settings SET

                    shiprocket_enabled = ?,

                    shipping_charge = ?,

                    free_shipping_enabled = ?,

                    free_shipping_minimum = ?

                WHERE id = 1

            ");

            $stmt->execute([

                $shiprocket,

                $shippingCharge,

                $freeShipping,

                $freeShippingMinimum

            ]);

        }


        /* TAX SETTINGS */

        elseif ($saveTab === 'tax') {

            $taxEnabled = isset(
                $_POST['tax_enabled']
            ) ? 1 : 0;

            $taxRate = settingAmount(
                'tax_rate',
                100
            );


            $stmt = $pdo->prepare("

                UPDATE store_settings SET

                    tax_enabled = ?,

                    tax_rate = ?

                WHERE id = 1

            ");

            $stmt->execute([
                $taxEnabled,
                $taxRate
            ]);

        }


        $_SESSION['setting_message'] =
            'Settings saved successfully.';

        $_SESSION['setting_message_type'] =
            'success';


    } catch (InvalidArgumentException $e) {

        $_SESSION['setting_message'] =
            $e->getMessage();

        $_SESSION['setting_message_type'] =
            'danger';

    } catch (PDOException $e) {

        error_log($e->getMessage());

        $_SESSION['setting_message'] =
            'Unable to save settings. Please try again.';

        $_SESSION['setting_message_type'] =
            'danger';

    }


    header(
        'Location: settings.php?tab=' .
        urlencode($saveTab)
    );

    exit;

}


/* FETCH STORE SETTINGS */

$stmt = $pdo->query("

    SELECT *

    FROM store_settings

    WHERE id = 1

");

$settings = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$settings) {
    exit('Store settings have not been initialized.');
}


/* SETTINGS NAVIGATION */

$settingMenus = [

    'store' => [

        'title' => 'Store Settings',

        'description' =>
            'Configure your store information',

        'icon' => 'bi-shop-window'

    ],

    'payment' => [

        'title' => 'Payment Settings',

        'description' =>
            'Configure available payment methods',

        'icon' => 'bi-credit-card'

    ],

    'shipping' => [

        'title' => 'Shipping Settings',

        'description' =>
            'Shipping methods and delivery fees',

        'icon' => 'bi-truck'

    ],

    'tax' => [

        'title' => 'Tax Settings',

        'description' =>
            'Configure default tax rates',

        'icon' => 'bi-receipt'

    ]

];

require __DIR__ . '/header.php';
?>

<section class="setting-section">

    <div class="container-fluid">


        <!-- PAGE HEADER -->

        <div class="setting-section-header">

            <span class="setting-section-breadcrumb">

                ADMINISTRATION / SETTINGS

            </span>

            <h1>Settings</h1>

            <p>

                Manage your store configuration
                and preferences.

            </p>

        </div>


        <!-- SUCCESS / ERROR MESSAGE -->

        <?php if (isset($_SESSION['setting_message'])): ?>

            <div class="alert alert-<?=
                $_SESSION['setting_message_type'] === 'success'
                ? 'success' : 'danger';
            ?> alert-dismissible fade show">

                <?= settingEscape(
                    $_SESSION['setting_message']
                ); ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"
                        aria-label="Close">

                </button>

            </div>

            <?php

                unset(
                    $_SESSION['setting_message'],
                    $_SESSION['setting_message_type']
                );

            ?>

        <?php endif; ?>


        <div class="row g-4">


            <!-- LEFT SETTINGS NAVIGATION -->

            <div class="col-xl-4 col-lg-4">

                <div class="setting-section-navigation">

                    <?php foreach (
                        $settingMenus as $key => $menu
                    ): ?>

                        <a href="settings.php?tab=<?= $key; ?>"

                           class="setting-section-menu
                           <?= $activeTab === $key
                               ? 'active' : ''; ?>"

                           <?= $activeTab === $key
                               ? 'aria-current="page"' : ''; ?>>

                            <div class="setting-section-menu-icon">

                                <i class="bi <?=
                                    settingEscape($menu['icon']);
                                ?>"></i>

                            </div>

                            <div class="setting-section-menu-content">

                                <h6>

                                    <?= settingEscape(
                                        $menu['title']
                                    ); ?>

                                </h6>

                                <p>

                                    <?= settingEscape(
                                        $menu['description']
                                    ); ?>

                                </p>

                            </div>

                            <div class="setting-section-menu-arrow">

                                <i class="bi bi-chevron-right"></i>

                            </div>

                        </a>

                    <?php endforeach; ?>

                </div>

            </div>


            <!-- RIGHT SETTINGS CONTENT -->

            <div class="col-xl-8 col-lg-8">

                <form method="POST"
                      action="settings.php?tab=<?= $activeTab; ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= settingEscape(
                               $_SESSION['setting_csrf']
                           ); ?>">

                    <input type="hidden"
                           name="setting_type"
                           value="<?= $activeTab; ?>">


                    <!-- STORE SETTINGS -->

                    <?php if ($activeTab === 'store'): ?>

                        <div class="setting-section-card">


                            <!-- GENERAL INFORMATION -->

                            <div class="setting-section-block">

                                <div class="setting-section-block-heading">

                                    <div class="setting-section-block-icon">

                                        <i class="bi bi-shop-window"></i>

                                    </div>

                                    <div>

                                        <h5>Store Settings</h5>

                                        <p>

                                            Configure your store information.

                                        </p>

                                    </div>

                                </div>


                                <div class="mb-4">

                                    <label class="form-label">

                                        Store Name
                                        <span>*</span>

                                    </label>

                                    <input type="text"
                                           name="store_name"
                                           class="form-control"
                                           placeholder="Enter store name"
                                           maxlength="255"
                                           value="<?= settingEscape(
                                               $settings['store_name']
                                           ); ?>"
                                           required>

                                </div>


                                <div>

                                    <label class="form-label">

                                        Store Description
                                        <span>*</span>

                                    </label>

                                    <textarea name="store_description"
                                              class="form-control"
                                              rows="4"
                                              placeholder="Enter store description"
                                              required><?= settingEscape(
                                                  $settings['store_description']
                                              ); ?></textarea>

                                </div>

                            </div>


                            <!-- CONTACT INFORMATION -->

                            <div class="setting-section-block">

                                <div class="setting-section-block-heading">

                                    <div class="setting-section-block-icon">

                                        <i class="bi bi-person-lines-fill"></i>

                                    </div>

                                    <div>

                                        <h5>Contact Information</h5>

                                        <p>

                                            Manage your business contact details.

                                        </p>

                                    </div>

                                </div>


                                <div class="row g-3">

                                    <div class="col-md-6">

                                        <label class="form-label">

                                            Store Phone Number

                                        </label>

                                        <input type="tel"
                                               name="store_phone"
                                               class="form-control"
                                               maxlength="30"
                                               placeholder="Enter phone number"
                                               value="<?= settingEscape(
                                                   $settings['store_phone']
                                               ); ?>">

                                    </div>


                                    <div class="col-md-6">

                                        <label class="form-label">

                                            Store Email

                                        </label>

                                        <input type="email"
                                               name="store_email"
                                               class="form-control"
                                               maxlength="255"
                                               placeholder="Enter store email"
                                               value="<?= settingEscape(
                                                   $settings['store_email']
                                               ); ?>">

                                    </div>

                                </div>

                            </div>


                            <!-- ADDRESS INFORMATION -->

                            <div class="setting-section-block">

                                <div class="setting-section-block-heading">

                                    <div class="setting-section-block-icon">

                                        <i class="bi bi-geo-alt"></i>

                                    </div>

                                    <div>

                                        <h5>Address Information</h5>

                                        <p>

                                            Configure your business location.

                                        </p>

                                    </div>

                                </div>


                                <div class="mb-4">

                                    <label class="form-label">

                                        Country <span>*</span>

                                    </label>

                                    <select name="country"
                                            class="form-select"
                                            required>

                                        <option value="India">

                                            India

                                        </option>

                                    </select>

                                </div>


                                <div class="mb-4">

                                    <label class="form-label">

                                        Address

                                    </label>

                                    <input type="text"
                                           name="address"
                                           class="form-control"
                                           placeholder="Enter store address"
                                           value="<?= settingEscape(
                                               $settings['address']
                                           ); ?>">

                                </div>


                                <div class="row g-3">

                                    <div class="col-md-4">

                                        <label class="form-label">

                                            City / District

                                        </label>

                                        <input type="text"
                                               name="city"
                                               class="form-control"
                                               maxlength="150"
                                               placeholder="Enter city"
                                               value="<?= settingEscape(
                                                   $settings['city']
                                               ); ?>">

                                    </div>


                                    <div class="col-md-4">

                                        <label class="form-label">

                                            Province <span>*</span>

                                        </label>

                                        <select name="province"
                                                class="form-select"
                                                required>

                                            <option value="">

                                                Select state

                                            </option>

                                            <?php foreach (
                                                $states as $state
                                            ): ?>

                                                <option value="<?=
                                                    settingEscape($state);
                                                ?>"

                                                    <?= $settings['province']
                                                        === $state
                                                        ? 'selected' : ''; ?>>

                                                    <?= settingEscape($state); ?>

                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                    </div>


                                    <div class="col-md-4">

                                        <label class="form-label">

                                            Postal Code

                                        </label>

                                        <input type="text"
                                               name="postal_code"
                                               class="form-control"
                                               maxlength="6"
                                               inputmode="numeric"
                                               pattern="[1-9][0-9]{5}"
                                               placeholder="Enter postal code"
                                               value="<?= settingEscape(
                                                   $settings['postal_code']
                                               ); ?>">

                                    </div>

                                </div>

                            </div>

                        </div>


                    <!-- PAYMENT SETTINGS -->

                    <?php elseif ($activeTab === 'payment'): ?>

                        <div class="setting-section-card">

                            <div class="setting-section-block">

                                <div class="setting-section-block-heading">

                                    <div class="setting-section-block-icon">

                                        <i class="bi bi-credit-card"></i>

                                    </div>

                                    <div>

                                        <h5>Payment Settings</h5>

                                        <p>

                                            Manage available payment methods.

                                        </p>

                                    </div>

                                </div>


                                <!-- RAZORPAY -->

                                <div class="setting-section-method">

                                    <div class="setting-section-method-icon">

                                        <i class="bi bi-credit-card-2-front"></i>

                                    </div>

                                    <div class="setting-section-method-content">

                                        <h6>Razorpay</h6>

                                        <p>

                                            UPI, Credit Cards, Debit Cards
                                            and Net Banking.

                                        </p>

                                    </div>

                                    <div class="form-check form-switch">

                                        <input type="checkbox"
                                               class="form-check-input"
                                               name="razorpay_enabled"
                                               id="settingRazorpay"
                                               value="1"
                                               aria-label="Enable Razorpay"
                                               <?= $settings['razorpay_enabled']
                                                   ? 'checked' : ''; ?>>

                                    </div>

                                </div>


                                <!-- CASH ON DELIVERY -->

                                <div class="setting-section-method">

                                    <div class="setting-section-method-icon">

                                        <i class="bi bi-cash-stack"></i>

                                    </div>

                                    <div class="setting-section-method-content">

                                        <h6>Cash on Delivery</h6>

                                        <p>

                                            Customers can pay when
                                            their order is delivered.

                                        </p>

                                    </div>

                                    <div class="form-check form-switch">

                                        <input type="checkbox"
                                               class="form-check-input"
                                               name="cod_enabled"
                                               id="settingCOD"
                                               value="1"
                                               aria-label="Enable cash on delivery"
                                               <?= $settings['cod_enabled']
                                                   ? 'checked' : ''; ?>>

                                    </div>

                                </div>


                                <div class="setting-section-info">

                                    <i class="bi bi-shield-lock"></i>

                                    <p>

                                        Razorpay API credentials must be
                                        configured securely in your server
                                        environment.

                                    </p>

                                </div>

                            </div>

                        </div>


                    <!-- SHIPPING SETTINGS -->

                    <?php elseif ($activeTab === 'shipping'): ?>

                        <div class="setting-section-card">

                            <div class="setting-section-block">

                                <div class="setting-section-block-heading">

                                    <div class="setting-section-block-icon">

                                        <i class="bi bi-truck"></i>

                                    </div>

                                    <div>

                                        <h5>Shipping Settings</h5>

                                        <p>

                                            Configure delivery methods
                                            and shipping charges.

                                        </p>

                                    </div>

                                </div>


                                <div class="setting-section-method">

                                    <div class="setting-section-method-icon">

                                        <i class="bi bi-box-seam"></i>

                                    </div>

                                    <div class="setting-section-method-content">

                                        <h6>Shiprocket</h6>

                                        <p>

                                            Enable shipping provider preference.

                                        </p>

                                    </div>

                                    <div class="form-check form-switch">

                                        <input type="checkbox"
                                               class="form-check-input"
                                               name="shiprocket_enabled"
                                               value="1"
                                               aria-label="Enable Shiprocket"
                                               <?= $settings['shiprocket_enabled']
                                                   ? 'checked' : ''; ?>>

                                    </div>

                                </div>


                                <div class="mt-4">

                                    <label class="form-label">

                                        Default Shipping Charge
                                        <span>*</span>

                                    </label>

                                    <div class="input-group">

                                        <span class="input-group-text">

                                            ₹

                                        </span>

                                        <input type="number"
                                               name="shipping_charge"
                                               id="settingShippingCharge"
                                               class="form-control"
                                               min="0"
                                               max="99999999.99"
                                               step="0.01"
                                               value="<?= settingEscape(
                                                   $settings['shipping_charge']
                                               ); ?>"
                                               required>

                                    </div>

                                </div>

                            </div>


                            <!-- FREE SHIPPING -->

                            <div class="setting-section-block">

                                <div class="setting-section-method">

                                    <div class="setting-section-method-icon">

                                        <i class="bi bi-gift"></i>

                                    </div>

                                    <div class="setting-section-method-content">

                                        <h6>Free Shipping</h6>

                                        <p>

                                            Offer free delivery above
                                            a minimum order amount.

                                        </p>

                                    </div>

                                    <div class="form-check form-switch">

                                        <input type="checkbox"
                                               class="form-check-input"
                                               name="free_shipping_enabled"
                                               id="settingFreeShipping"
                                               value="1"
                                               aria-label="Enable free shipping"
                                               <?= $settings['free_shipping_enabled']
                                                   ? 'checked' : ''; ?>>

                                    </div>

                                </div>


                                <div class="mt-4">

                                    <label class="form-label">

                                        Free Shipping Above
                                        <span>*</span>

                                    </label>

                                    <div class="input-group">

                                        <span class="input-group-text">

                                            ₹

                                        </span>

                                        <input type="number"
                                               name="free_shipping_minimum"
                                               id="settingShippingMinimum"
                                               class="form-control"
                                               min="0"
                                               max="99999999.99"
                                               step="0.01"
                                               value="<?= settingEscape(
                                                   $settings['free_shipping_minimum']
                                               ); ?>"
                                               required>

                                    </div>

                                    <small class="setting-section-help">

                                        Free shipping applies when the
                                        eligible subtotal exceeds this amount.

                                    </small>

                                </div>


                                <!-- SHIPPING PREVIEW -->

                                <div class="setting-section-preview">

                                    <h6>

                                        Shipping Calculation Preview

                                    </h6>

                                    <div class="setting-section-preview-row">

                                        <span>Cart Subtotal</span>

                                        <strong>₹600.00</strong>

                                    </div>

                                    <div class="setting-section-preview-row">

                                        <span>Shipping Charge</span>

                                        <div id="settingShippingPreview"></div>

                                    </div>

                                    <div class="setting-section-preview-total">

                                        <span>Order Total</span>

                                        <strong id="settingTotalPreview">

                                            ₹600.00

                                        </strong>

                                    </div>

                                </div>

                            </div>

                        </div>


                    <!-- TAX SETTINGS -->

                    <?php elseif ($activeTab === 'tax'): ?>

                        <div class="setting-section-card">

                            <div class="setting-section-block">

                                <div class="setting-section-block-heading">

                                    <div class="setting-section-block-icon">

                                        <i class="bi bi-receipt"></i>

                                    </div>

                                    <div>

                                        <h5>Tax Settings</h5>

                                        <p>

                                            Configure your store's
                                            default tax preferences.

                                        </p>

                                    </div>

                                </div>


                                <div class="setting-section-method">

                                    <div class="setting-section-method-icon">

                                        <i class="bi bi-percent"></i>

                                    </div>

                                    <div class="setting-section-method-content">

                                        <h6>Enable Tax Calculation</h6>

                                        <p>

                                            Enable the store tax preference.

                                        </p>

                                    </div>

                                    <div class="form-check form-switch">

                                        <input type="checkbox"
                                               class="form-check-input"
                                               name="tax_enabled"
                                               value="1"
                                               aria-label="Enable tax calculation"
                                               <?= $settings['tax_enabled']
                                                   ? 'checked' : ''; ?>>

                                    </div>

                                </div>


                                <div class="mt-4">

                                    <label class="form-label">

                                        Default GST Rate
                                        <span>*</span>

                                    </label>

                                    <div class="input-group">

                                        <input type="number"
                                               name="tax_rate"
                                               class="form-control"
                                               min="0"
                                               max="100"
                                               step="0.01"
                                               value="<?= settingEscape(
                                                   $settings['tax_rate']
                                               ); ?>"
                                               required>

                                        <span class="input-group-text">

                                            %

                                        </span>

                                    </div>

                                </div>


                                <div class="setting-section-info">

                                    <i class="bi bi-info-circle"></i>

                                    <p>

                                        Configure applicable product-level
                                        GST rates and tax classes before
                                        enabling live tax calculations.

                                    </p>

                                </div>

                            </div>

                        </div>

                    <?php endif; ?>


                    <!-- SAVE SETTINGS -->

                    <div class="setting-section-footer">

                        <a href="settings.php?tab=<?= $activeTab; ?>"
                           class="setting-section-cancel-btn">

                            Cancel

                        </a>

                        <button type="submit"
                                class="setting-section-save-btn">

                            <i class="bi bi-check2-circle"></i>

                            Save Settings

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {

    const section = document.querySelector('.setting-section');

    if (!section) return;


    const shippingCharge = section.querySelector(
        '#settingShippingCharge'
    );

    const shippingMinimum = section.querySelector(
        '#settingShippingMinimum'
    );

    const freeShipping = section.querySelector(
        '#settingFreeShipping'
    );

    const shippingPreview = section.querySelector(
        '#settingShippingPreview'
    );

    const totalPreview = section.querySelector(
        '#settingTotalPreview'
    );


    if (
        !shippingCharge ||
        !shippingMinimum ||
        !freeShipping ||
        !shippingPreview ||
        !totalPreview
    ) return;


    function formatCurrency(amount) {

        return new Intl.NumberFormat('en-IN', {

            style: 'currency',

            currency: 'INR'

        }).format(amount);

    }


    function updateShippingPreview() {

        const cartSubtotal = 600;

        const charge = Math.max(
            0,
            Number(shippingCharge.value) || 0
        );

        const minimum = Math.max(
            0,
            Number(shippingMinimum.value) || 0
        );

        const isFreeShipping =
            freeShipping.checked &&
            cartSubtotal > minimum;

        const finalShipping =
            isFreeShipping ? 0 : charge;

        shippingPreview.replaceChildren();


        if (isFreeShipping) {

            const oldPrice =
                document.createElement('del');

            oldPrice.textContent =
                formatCurrency(charge);

            const newPrice =
                document.createElement('strong');

            newPrice.className =
                'setting-section-free';

            newPrice.textContent =
                formatCurrency(0);

            shippingPreview.append(
                oldPrice,
                newPrice
            );

        } else {

            const price =
                document.createElement('strong');

            price.textContent =
                formatCurrency(charge);

            shippingPreview.append(price);

        }


        totalPreview.textContent =
            formatCurrency(
                cartSubtotal + finalShipping
            );

    }


    shippingCharge.addEventListener(
        'input',
        updateShippingPreview
    );

    shippingMinimum.addEventListener(
        'input',
        updateShippingPreview
    );

    freeShipping.addEventListener(
        'change',
        updateShippingPreview
    );


    updateShippingPreview();

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
