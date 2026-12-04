<?php

require_once __DIR__ . '/includes/admin-auth.php';

require_once __DIR__ . '/includes/db.php';

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

$newProductCategories = $pdo->query(
    'SELECT id, category_name FROM categories WHERE deleted_at IS NULL ORDER BY category_name'
)->fetchAll(PDO::FETCH_KEY_PAIR);
$newProductTaxClasses = $pdo->query(
    'SELECT id, class_name FROM product_tax_classes ORDER BY id'
)->fetchAll(PDO::FETCH_KEY_PAIR);
$newProductAttributeGroups = $pdo->query(
    'SELECT id, group_name FROM attribute_groups ORDER BY group_name'
)->fetchAll(PDO::FETCH_KEY_PAIR);

require __DIR__ . '/header.php';
?>

<section class="new-product">

    <div class="container-fluid">

        <!-- Page Header -->
        <div class="new-product-header">

            <div class="d-flex align-items-center gap-3">

                <a href="products.php"
                   class="new-product-back">
                    <i class="bi bi-arrow-left"></i>
                </a>

                <div>
                    <span class="new-product-eyebrow">
                        PRODUCT MANAGEMENT
                    </span>

                    <h1>Create a New Product</h1>

                    <p>Add product details, media and inventory.</p>
                </div>

            </div>

        </div>

        <form action="save-product.php"
              method="POST"
              enctype="multipart/form-data"
              id="newProductForm">
            <?php require __DIR__ . '/includes/catalog-flash.php'; ?>
            <?php if ($newProductCategories === []): ?>
                <p class="alert alert-info"><a href="new-category.php">Create a category</a> before saving a product.</p>
            <?php endif; ?>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

            <div class="row g-4">

                <!-- LEFT SIDE CONTENT -->

                <div class="col-12 col-xl-8">

                    <!-- General Information -->

                    <div class="new-product-card">

                        <div class="new-product-card-header">

                            <div class="new-product-card-icon">
                                <i class="bi bi-box-seam"></i>
                            </div>

                            <div>
                                <h2>General Information</h2>
                                <p>Manage the general information of the product.</p>
                            </div>

                        </div>

                        <div class="row g-3">

                            <div class="col-12">

                                <label for="newProductName"
                                       class="form-label">
                                    Product Name <span>*</span>
                                </label>

                                <input type="text"
                                       class="form-control"
                                       name="product_name"
                                       id="newProductName"
                                       placeholder="Enter product name"
                                       required>

                            </div>

                            <div class="col-md-6">

                                <label for="newProductSku"
                                       class="form-label">
                                    SKU <span>*</span>
                                </label>

                                <input type="text"
                                       class="form-control"
                                       name="sku"
                                       id="newProductSku"
                                       placeholder="Enter SKU"
                                       required>

                            </div>

                            <div class="col-md-6">

                                <label for="newProductPrice"
                                       class="form-label">
                                    Price / MRP <span>*</span>
                                </label>

                                <div class="input-group">

                                    <span class="input-group-text">₹</span>

                                    <input type="number"
                                           name="price"
                                           id="newProductPrice"
                                           class="form-control"
                                           min="0"
                                           step="0.01"
                                           placeholder="0.00"
                                           required>

                                    <span class="input-group-text">INR</span>

                                </div>

                            </div>

                            <!-- Automatic Discount -->

                            <div class="col-12">

                                <div class="new-product-discount">

                                    <div>

                                        <span class="new-product-discount-label">
                                            Default Discount
                                        </span>

                                        <strong>10% OFF</strong>

                                    </div>

                                    <div class="text-end">

                                        <span class="new-product-discount-label">
                                            Final Selling Price
                                        </span>

                                        <div class="d-flex align-items-center gap-2">

                                            <del id="newProductOriginalPrice">
                                                ₹0.00
                                            </del>

                                            <strong id="newProductSellingPrice">
                                                ₹0.00
                                            </strong>

                                        </div>

                                    </div>

                                </div>

                            </div>

                            <!-- Category -->

                            <div class="col-12">

                                <label for="newProductCategory"
                                       class="form-label">
                                    Category
                                </label>

                                <select name="category_id"
                                        id="newProductCategory"
                                        class="form-select">

                                    <option value="">
                                        Select category
                                    </option>

                                    <?php foreach ($newProductCategories as $id => $name): ?>

                                        <option value="<?= (int) $id; ?>">

                                            <?= htmlspecialchars($name); ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <!-- Tax Class -->

                            <div class="col-12">

                                <label for="newProductTax"
                                       class="form-label">
                                    Tax Class <span>*</span>
                                </label>

                                <select name="tax_class_id"
                                        id="newProductTax"
                                        class="form-select"
                                        required>

                                    <option value="">
                                        Select tax class
                                    </option>

                                    <?php foreach ($newProductTaxClasses as $id => $name): ?>

                                        <option value="<?= (int) $id; ?>">

                                            <?= htmlspecialchars($name); ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <!-- Description Editor -->

                            <div class="col-12">

                                <label for="newProductDescription"
                                       class="form-label">
                                    Description
                                </label>

                                <div class="new-product-editor">

                                    <div id="newProductDescription"></div>

                                </div>

                                <input type="hidden"
                                       name="description"
                                       id="newProductDescriptionValue">

                            </div>

                        </div>

                    </div>


                    <!-- MEDIA GALLERY -->

                    <div class="new-product-card">

                        <div class="new-product-card-header">

                            <div class="new-product-card-icon">
                                <i class="bi bi-images"></i>
                            </div>

                            <div>
                                <h2>Media Gallery</h2>
                                <p>Upload product images and drag to reorder.</p>
                            </div>

                        </div>

                        <input type="file"
                               name="product_images[]"
                               id="newProductImages"
                               accept="image/jpeg,image/png,image/webp"
                               multiple
                               hidden>

                        <!-- Drag & Drop Upload Area -->

                        <div class="new-product-upload"
                             id="newProductDropzone">

                            <div class="new-product-upload-icon">

                                <i class="bi bi-cloud-arrow-up"></i>

                            </div>

                            <h4>Drag & drop product images</h4>

                            <p>or select images from your device</p>

                            <button type="button"
                                    class="new-product-primary-btn"
                                    id="newProductBrowse">

                                <i class="bi bi-plus-lg"></i>
                                Add Images

                            </button>

                            <small>
                                Up to 10 JPG, PNG or WebP images. Maximum 10 MB per image.
                            </small>

                        </div>

                        <!-- Gallery Information -->

                        <div class="new-product-gallery-info">

                            <span id="newProductImageCount">
                                0 images selected
                            </span>

                            <span>
                                <i class="bi bi-info-circle"></i>
                                First image is the cover image
                            </span>

                        </div>

                        <div id="newProductImageError"
                             class="text-danger small mb-2"
                             role="alert"></div>

                        <!-- Dynamic Image Preview -->

                        <div class="new-product-gallery"
                             id="newProductGallery">
                        </div>

                    </div>


                    <!-- SEO SETTINGS -->

                    <div class="new-product-card">

                        <div class="new-product-card-header">

                            <div class="new-product-card-icon">
                                <i class="bi bi-search"></i>
                            </div>

                            <div>
                                <h2>SEO Settings</h2>
                                <p>Manage your product search engine visibility.</p>
                            </div>

                        </div>

                        <div class="row g-3">

                            <div class="col-12">

                                <label for="newProductSlug"
                                       class="form-label">
                                    URL Key <span>*</span>
                                </label>

                                <input type="text"
                                       name="url_key"
                                       id="newProductSlug"
                                       class="form-control"
                                       placeholder="product-url-key"
                                       pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                       required>

                                <div class="new-product-help">
                                    Use lowercase letters, numbers and hyphens.
                                </div>

                            </div>

                            <div class="col-12">

                                <label for="newProductMetaTitle"
                                       class="form-label">
                                    Meta Title <span>*</span>
                                </label>

                                <input type="text"
                                       name="meta_title"
                                       id="newProductMetaTitle"
                                       class="form-control"
                                       placeholder="Enter meta title"
                                       maxlength="70"
                                       required>

                                <div class="new-product-counter">

                                    <span id="newProductTitleCount">0</span>/70

                                </div>

                            </div>

                            <div class="col-12">

                                <label for="newProductMetaDescription"
                                       class="form-label">
                                    Meta Description
                                </label>

                                <textarea name="meta_description"
                                          id="newProductMetaDescription"
                                          class="form-control"
                                          rows="4"
                                          maxlength="160"
                                          placeholder="Enter meta description"></textarea>

                                <div class="new-product-counter">

                                    <span id="newProductDescriptionCount">0</span>/160

                                </div>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- RIGHT SIDE CONTENT -->

                <div class="col-12 col-xl-4">

                    <!-- Product Status -->

                    <div class="new-product-card">

                        <div class="new-product-card-header">

                            <div class="new-product-card-icon">
                                <i class="bi bi-toggle-on"></i>
                            </div>

                            <div>
                                <h2>Product Status</h2>
                                <p>Manage status and visibility.</p>
                            </div>

                        </div>

                        <div class="new-product-field-group">

                            <label class="form-label">
                                Status <span>*</span>
                            </label>

                            <div class="form-check">

                                <input type="radio"
                                       class="form-check-input"
                                       name="status"
                                       id="newProductEnabled"
                                       value="1"
                                       checked>

                                <label class="form-check-label"
                                       for="newProductEnabled">
                                    Enabled
                                </label>

                            </div>

                            <div class="form-check">

                                <input type="radio"
                                       class="form-check-input"
                                       name="status"
                                       id="newProductDisabled"
                                       value="0">

                                <label class="form-check-label"
                                       for="newProductDisabled">
                                    Disabled
                                </label>

                            </div>

                        </div>

                        <div class="new-product-divider"></div>

                        <div class="new-product-field-group">

                            <label class="form-label">
                                Visibility <span>*</span>
                            </label>

                            <div class="form-check">

                                <input type="radio"
                                       name="visibility"
                                       id="newProductVisible"
                                       class="form-check-input"
                                       value="catalog_search"
                                       checked>

                                <label class="form-check-label"
                                       for="newProductVisible">
                                    Catalog, Search
                                </label>

                            </div>

                            <div class="form-check">

                                <input type="radio"
                                       name="visibility"
                                       id="newProductHidden"
                                       class="form-check-input"
                                       value="hidden">

                                <label class="form-check-label"
                                       for="newProductHidden">
                                    Not visible individually
                                </label>

                            </div>

                        </div>

                    </div>


                    <!-- Inventory -->

                    <div class="new-product-card">

                        <div class="new-product-card-header">

                            <div class="new-product-card-icon">
                                <i class="bi bi-boxes"></i>
                            </div>

                            <div>
                                <h2>Inventory</h2>
                                <p>Manage product inventory settings.</p>
                            </div>

                        </div>

                        <label class="form-label">
                            Manage Stock <span>*</span>
                        </label>

                        <div class="form-check">

                            <input type="radio"
                                   name="manage_stock"
                                   id="newProductManageYes"
                                   class="form-check-input"
                                   value="1"
                                   checked>

                            <label class="form-check-label"
                                   for="newProductManageYes">
                                Yes
                            </label>

                        </div>

                        <div class="form-check">

                            <input type="radio"
                                   name="manage_stock"
                                   id="newProductManageNo"
                                   class="form-check-input"
                                   value="0">

                            <label class="form-check-label"
                                   for="newProductManageNo">
                                No
                            </label>

                        </div>

                        <div class="new-product-divider"></div>

                        <label class="form-label">
                            Stock Availability <span>*</span>
                        </label>

                        <div class="form-check">

                            <input type="radio"
                                   name="stock_status"
                                   id="newProductInStock"
                                   class="form-check-input"
                                   value="in_stock"
                                   checked>

                            <label class="form-check-label"
                                   for="newProductInStock">
                                In Stock
                            </label>

                        </div>

                        <div class="form-check">

                            <input type="radio"
                                   name="stock_status"
                                   id="newProductOutStock"
                                   class="form-check-input"
                                   value="out_of_stock">

                            <label class="form-check-label"
                                   for="newProductOutStock">
                                Out of Stock
                            </label>

                        </div>

                        <div id="newProductQuantityGroup">

                            <div class="new-product-divider"></div>

                            <label for="newProductQuantity"
                                   class="form-label">
                                Quantity <span>*</span>
                            </label>

                            <input type="number"
                                   name="quantity"
                                   id="newProductQuantity"
                                   class="form-control"
                                   min="0"
                                   step="1"
                                   placeholder="Enter quantity"
                                   required>

                        </div>

                    </div>


                    <!-- Shipping -->

                    <div class="new-product-card">

                        <div class="new-product-card-header">

                            <div class="new-product-card-icon">
                                <i class="bi bi-truck"></i>
                            </div>

                            <div>
                                <h2>Shipping</h2>
                                <p>Manage product shipping settings.</p>
                            </div>

                        </div>

                        <div class="form-check">

                            <input type="checkbox"
                                   name="no_shipping"
                                   id="newProductNoShipping"
                                   class="form-check-input"
                                   value="1">

                            <label class="form-check-label"
                                   for="newProductNoShipping">
                                No shipping required?
                            </label>

                        </div>

                        <div id="newProductWeightGroup">

                            <div class="new-product-divider"></div>

                            <label for="newProductWeight"
                                   class="form-label">
                                Weight <span>*</span>
                            </label>

                            <div class="input-group">

                                <input type="number"
                                       name="weight"
                                       id="newProductWeight"
                                       class="form-control"
                                       min="0.001"
                                       step="0.001"
                                       placeholder="Enter weight"
                                       required>

                                <span class="input-group-text">
                                    kg
                                </span>

                            </div>

                        </div>

                    </div>


                    <!-- Attribute Group -->

                    <div class="new-product-card">

                        <div class="new-product-card-header">

                            <div class="new-product-card-icon">
                                <i class="bi bi-sliders"></i>
                            </div>

                            <div>
                                <h2>Attribute Group</h2>
                                <p>Manage product attributes.</p>
                            </div>

                        </div>

                        <div class="mb-3">

                            <label for="newProductAttribute"
                                   class="form-label">
                                Attribute Group <span>*</span>
                            </label>

                            <select name="attribute_group_id"
                                    id="newProductAttribute"
                                    class="form-select"
                                    required>

                                <?php foreach ($newProductAttributeGroups as $id => $name): ?>

                                    <option value="<?= (int) $id; ?>">

                                        <?= htmlspecialchars($name); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="mb-3">

                            <label for="newProductColor"
                                   class="form-label">
                                Color
                            </label>

                            <select name="color"
                                    id="newProductColor"
                                    class="form-select">

                                <option value="">Select color</option>
                                <option value="white">White</option>
                                <option value="black">Black</option>
                                <option value="blue">Blue</option>
                                <option value="green">Green</option>
                                <option value="pink">Pink</option>

                            </select>

                        </div>

                        <div>

                            <label for="newProductSize"
                                   class="form-label">
                                Size
                            </label>

                            <select name="size"
                                    id="newProductSize"
                                    class="form-select">

                                <option value="">Select size</option>
                                <option value="30ml">30 ml</option>
                                <option value="50ml">50 ml</option>
                                <option value="100ml">100 ml</option>
                                <option value="200ml">200 ml</option>
                                <option value="75g">75 g</option>
                                <option value="100g">100 g</option>

                            </select>

                        </div>

                    </div>

                </div>

            </div>


            <!-- Bottom Action Bar -->

            <div class="new-product-footer">

                <a href="products.php"
                   class="new-product-cancel-btn">

                    <i class="bi bi-x-lg"></i>
                    Cancel

                </a>

                <button type="submit"
                        class="new-product-primary-btn">

                    <i class="bi bi-check2-circle"></i>
                    Save Product

                </button>

            </div>

        </form>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('newProductForm');

    if (!form) return;

    /* =========================================
       PRODUCT PRICE & AUTOMATIC 10% DISCOUNT
    ========================================= */

    const priceInput = document.getElementById(
        'newProductPrice'
    );

    const originalPrice = document.getElementById(
        'newProductOriginalPrice'
    );

    const sellingPrice = document.getElementById(
        'newProductSellingPrice'
    );

    const currency = new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR'
    });

    function calculateSellingPrice() {

        const price = Math.max(
            0,
            Number(priceInput.value) || 0
        );

        const discount = 10;

        const finalPrice = price - (
            price * discount / 100
        );

        originalPrice.textContent = currency.format(price);

        sellingPrice.textContent = currency.format(finalPrice);

    }

    priceInput.addEventListener(
        'input',
        calculateSellingPrice
    );

    calculateSellingPrice();


    /* =========================================
       RICH TEXT DESCRIPTION EDITOR
    ========================================= */

    let productEditor = null;

    const editorContainer = document.getElementById(
        'newProductDescription'
    );

    const descriptionValue = document.getElementById(
        'newProductDescriptionValue'
    );

    if (typeof Quill !== 'undefined') {

        productEditor = new Quill(
            '#newProductDescription',
            {
                theme: 'snow',

                placeholder: 'Write your product description...',

                modules: {
                    toolbar: [
                        [
                            { header: [1, 2, 3, false] }
                        ],

                        [
                            'bold',
                            'italic',
                            'underline',
                            'strike'
                        ],

                        [
                            { list: 'ordered' },
                            { list: 'bullet' }
                        ],

                        [
                            { align: [] }
                        ],

                        [
                            'link',
                            'clean'
                        ]
                    ]
                }
            }
        );

        productEditor.on('text-change', function () {

            descriptionValue.value =
                productEditor.root.innerHTML;

        });

    } else {

        editorContainer.contentEditable = 'true';

        editorContainer.style.minHeight = '180px';

        editorContainer.style.padding = '15px';

        editorContainer.addEventListener('input', function () {

            descriptionValue.value =
                editorContainer.innerHTML;

        });

    }


    /* =========================================
       MULTIPLE PRODUCT IMAGE UPLOAD
    ========================================= */

    const imageInput = document.getElementById(
        'newProductImages'
    );

    const browseButton = document.getElementById(
        'newProductBrowse'
    );

    const dropzone = document.getElementById(
        'newProductDropzone'
    );

    const gallery = document.getElementById(
        'newProductGallery'
    );

    const imageCount = document.getElementById(
        'newProductImageCount'
    );

    const imageError = document.getElementById(
        'newProductImageError'
    );

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    const maxImageSize = 10 * 1024 * 1024;

    let selectedImages = [];

    let imageSequence = 0;


    /* Open Image Picker */

    browseButton.addEventListener('click', function () {

        imageInput.click();

    });


    /* Select Images */

    imageInput.addEventListener('change', function () {

        addProductImages(
            Array.from(imageInput.files)
        );

    });


    /* Add Multiple Images */

    function addProductImages(files) {

        const errors = [];

        files.forEach(function (file) {

            if (!allowedTypes.includes(file.type)) {

                errors.push(
                    file.name + ': Unsupported image format.'
                );

                return;

            }

            if (file.size > maxImageSize) {

                errors.push(
                    file.name + ': Image exceeds 10 MB.'
                );

                return;

            }

            const duplicate = selectedImages.some(
                function (image) {

                    return image.file.name === file.name &&
                           image.file.size === file.size &&
                           image.file.lastModified === file.lastModified;

                }
            );

            if (duplicate) return;

            if (selectedImages.length >= 10) {
                if (!errors.includes('Select up to 10 product images.')) {
                    errors.push('Select up to 10 product images.');
                }
                return;
            }

            selectedImages.push({

                id: 'product-image-' + (++imageSequence),

                file: file,

                preview: URL.createObjectURL(file)

            });

        });

        imageError.textContent = errors.join(' ');

        renderProductGallery();

        syncProductFiles();

    }


    /* Render Image Gallery */

    function renderProductGallery() {

        gallery.replaceChildren();

        selectedImages.forEach(function (image, index) {

            const item = document.createElement('div');

            item.className = 'new-product-gallery-item';

            item.dataset.imageId = image.id;

            if (index === 0) {

                item.classList.add('is-cover');

            }

            const toolbar = document.createElement('div');

            toolbar.className = 'new-product-gallery-toolbar';

            const handle = document.createElement('span');

            handle.className = 'new-product-drag-handle';

            handle.innerHTML =
                '<i class="bi bi-grip-vertical"></i>';

            const removeButton = document.createElement('button');

            removeButton.type = 'button';

            removeButton.className =
                'new-product-image-remove';

            removeButton.setAttribute(
                'aria-label',
                'Remove ' + image.file.name
            );

            removeButton.innerHTML =
                '<i class="bi bi-x-lg"></i>';

            removeButton.addEventListener('click', function () {

                removeProductImage(image.id);

            });

            toolbar.append(handle, removeButton);

            const preview = document.createElement('img');

            preview.src = image.preview;

            preview.alt = image.file.name;

            const caption = document.createElement('div');

            caption.className = 'new-product-image-caption';

            caption.textContent = image.file.name;

            caption.title = image.file.name;

            item.append(toolbar, preview, caption);

            if (index === 0) {

                const coverLabel = document.createElement('span');

                coverLabel.className =
                    'new-product-cover-label';

                coverLabel.textContent = 'Cover Image';

                item.appendChild(coverLabel);

            }

            gallery.appendChild(item);

        });

        imageCount.textContent =
            selectedImages.length + ' images selected';

    }


    /* Remove Individual Image */

    function removeProductImage(imageId) {

        const image = selectedImages.find(
            item => item.id === imageId
        );

        if (image) {

            URL.revokeObjectURL(image.preview);

        }

        selectedImages = selectedImages.filter(
            item => item.id !== imageId
        );

        renderProductGallery();

        syncProductFiles();

    }


    /* Synchronize Actual File Input */

    function syncProductFiles() {

        const transfer = new DataTransfer();

        selectedImages.forEach(function (image) {

            transfer.items.add(image.file);

        });

        imageInput.files = transfer.files;

    }


    /* Drag & Drop Upload */

    ['dragenter', 'dragover'].forEach(function (eventName) {

        dropzone.addEventListener(eventName, function (event) {

            event.preventDefault();

            dropzone.classList.add('drag-over');

        });

    });

    ['dragleave', 'drop'].forEach(function (eventName) {

        dropzone.addEventListener(eventName, function (event) {

            event.preventDefault();

            dropzone.classList.remove('drag-over');

        });

    });

    dropzone.addEventListener('drop', function (event) {

        addProductImages(
            Array.from(event.dataTransfer.files)
        );

    });


    /* =========================================
       DRAG & DROP IMAGE REORDER
    ========================================= */

    if (typeof Sortable !== 'undefined') {

        Sortable.create(gallery, {

            animation: 180,

            handle: '.new-product-drag-handle',

            ghostClass: 'new-product-sort-ghost',

            onEnd: function () {

                const imageIds = Array.from(
                    gallery.children
                ).map(function (item) {

                    return item.dataset.imageId;

                });

                const imageMap = new Map(
                    selectedImages.map(
                        image => [image.id, image]
                    )
                );

                selectedImages = imageIds
                    .map(id => imageMap.get(id))
                    .filter(Boolean);

                renderProductGallery();

                syncProductFiles();

            }

        });

    }


    /* =========================================
       AUTOMATIC URL KEY GENERATION
    ========================================= */

    const productName = document.getElementById(
        'newProductName'
    );

    const slugInput = document.getElementById(
        'newProductSlug'
    );

    const metaTitle = document.getElementById(
        'newProductMetaTitle'
    );

    let slugManuallyEdited = false;

    let metaTitleManuallyEdited = false;

    slugInput.addEventListener('input', function () {

        slugManuallyEdited = true;

    });

    metaTitle.addEventListener('input', function () {

        metaTitleManuallyEdited = true;

    });

    productName.addEventListener('input', function () {

        const name = this.value;

        if (!slugManuallyEdited) {

            slugInput.value = name

                .toLowerCase()

                .normalize('NFKD')

                .replace(/[\u0300-\u036f]/g, '')

                .replace(/[^a-z0-9]+/g, '-')

                .replace(/^-+|-+$/g, '');

        }

        if (!metaTitleManuallyEdited) {

            metaTitle.value = name.slice(0, 70);

            updateSeoCounters();

        }

    });


    /* =========================================
       SEO CHARACTER COUNTERS
    ========================================= */

    const metaDescription = document.getElementById(
        'newProductMetaDescription'
    );

    function updateSeoCounters() {

        document.getElementById(
            'newProductTitleCount'
        ).textContent = metaTitle.value.length;

        document.getElementById(
            'newProductDescriptionCount'
        ).textContent = metaDescription.value.length;

    }

    metaTitle.addEventListener(
        'input',
        updateSeoCounters
    );

    metaDescription.addEventListener(
        'input',
        updateSeoCounters
    );

    updateSeoCounters();


    /* =========================================
       INVENTORY SETTINGS
    ========================================= */

    const quantityGroup = document.getElementById(
        'newProductQuantityGroup'
    );

    const quantityInput = document.getElementById(
        'newProductQuantity'
    );

    function updateStockSettings() {

        const manageStock = form.querySelector(
            'input[name="manage_stock"]:checked'
        ).value === '1';

        quantityGroup.hidden = !manageStock;

        quantityInput.disabled = !manageStock;

        quantityInput.required = manageStock;

    }

    form.querySelectorAll(
        'input[name="manage_stock"]'
    ).forEach(function (input) {

        input.addEventListener(
            'change',
            updateStockSettings
        );

    });

    updateStockSettings();


    /* =========================================
       SHIPPING SETTINGS
    ========================================= */

    const noShipping = document.getElementById(
        'newProductNoShipping'
    );

    const weightGroup = document.getElementById(
        'newProductWeightGroup'
    );

    const weightInput = document.getElementById(
        'newProductWeight'
    );

    function updateShippingSettings() {

        weightGroup.hidden = noShipping.checked;

        weightInput.disabled = noShipping.checked;

        weightInput.required = !noShipping.checked;

    }

    noShipping.addEventListener(
        'change',
        updateShippingSettings
    );

    updateShippingSettings();


    /* =========================================
       FORM SUBMISSION
    ========================================= */

    form.addEventListener('submit', function () {

        if (productEditor) {

            descriptionValue.value =
                productEditor.root.innerHTML;

        } else {

            descriptionValue.value =
                editorContainer.innerHTML;

        }

        syncProductFiles();

    });

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
