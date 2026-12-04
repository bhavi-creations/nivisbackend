<?php

require_once __DIR__ . '/includes/admin-auth.php';

require_once 'includes/db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function ncEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$stmt = $pdo->query("
    SELECT id, category_name
    FROM categories
    WHERE deleted_at IS NULL
    AND status = 1
    ORDER BY category_name ASC
");

$parentCategories = $stmt->fetchAll(PDO::FETCH_ASSOC);
require __DIR__ . '/header.php';
?>

<section class="new-categories">

    <div class="container-fluid">

        <!-- PAGE HEADER -->

        <div class="new-categories-header">

            <a href="categories.php"
               class="new-categories-back">

                <i class="bi bi-arrow-left"></i>

            </a>

            <div>

                <span class="new-categories-eyebrow">
                    CATALOG / CATEGORIES
                </span>

                <h1>Create a New Category</h1>

                <p>
                    Organize your catalogue and manage
                    category visibility.
                </p>

            </div>

        </div>


        <!-- ERROR MESSAGE -->

        <?php if (!empty($_SESSION['error'])): ?>

            <div class="alert alert-danger">

                <?= ncEscape($_SESSION['error']); ?>

            </div>

            <?php unset($_SESSION['error']); ?>

        <?php endif; ?>


        <!-- CATEGORY FORM -->

        <form action="save-category.php"
              method="POST"
              enctype="multipart/form-data"
              id="newCategoriesForm">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= ncEscape($_SESSION['csrf_token']); ?>">

            <div class="row g-4">

                <!-- LEFT COLUMN -->

                <div class="col-lg-8">


                    <!-- GENERAL INFORMATION -->

                    <div class="new-categories-card">

                        <div class="new-categories-card-header">

                            <div class="new-categories-icon">

                                <i class="bi bi-folder-plus"></i>

                            </div>

                            <div>

                                <h2>General Information</h2>

                                <p>
                                    Manage the general information
                                    of the category.
                                </p>

                            </div>

                        </div>


                        <!-- CATEGORY NAME -->

                        <div class="mb-4">

                            <label for="categoryName"
                                   class="form-label">

                                Category Name
                                <span>*</span>

                            </label>

                            <input type="text"
                                   class="form-control"
                                   name="category_name"
                                   id="categoryName"
                                   maxlength="255"
                                   placeholder="Enter category name"
                                   required>

                        </div>


                        <!-- PARENT CATEGORY -->

                        <div class="mb-4">

                            <label for="parentCategory"
                                   class="form-label">

                                Parent Category

                            </label>

                            <select name="parent_id"
                                    id="parentCategory"
                                    class="form-select">

                                <option value="">
                                    None — Main Category
                                </option>

                                <?php foreach ($parentCategories as $parent): ?>

                                    <option value="<?= (int)$parent['id']; ?>">

                                        <?= ncEscape($parent['category_name']); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <small class="new-categories-help">

                                Select a parent category to create
                                a subcategory.

                            </small>

                        </div>


                        <!-- DESCRIPTION -->

                        <div>

                            <label for="categoryDescription"
                                   class="form-label">

                                Description

                            </label>

                            <textarea name="description"
                                      id="categoryDescription"
                                      class="form-control"
                                      rows="7"
                                      placeholder="Write a detailed category description..."></textarea>

                        </div>

                    </div>


                    <!-- SEO INFORMATION -->

                    <div class="new-categories-card">

                        <div class="new-categories-card-header">

                            <div class="new-categories-icon">

                                <i class="bi bi-search"></i>

                            </div>

                            <div>

                                <h2>Search Engine Optimization</h2>

                                <p>
                                    Improve your category's
                                    search engine visibility.
                                </p>

                            </div>

                        </div>


                        <!-- URL KEY -->

                        <div class="mb-4">

                            <label for="categorySlug"
                                   class="form-label">

                                URL Key <span>*</span>

                            </label>

                            <div class="input-group">

                                <span class="input-group-text">

                                    nivislabs.in/

                                </span>

                                <input type="text"
                                       name="slug"
                                       id="categorySlug"
                                       class="form-control"
                                       maxlength="255"
                                       pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                       placeholder="category-url-key"
                                       required>

                            </div>

                            <small class="new-categories-help">

                                Use lowercase letters, numbers
                                and hyphens.

                            </small>

                        </div>


                        <!-- META TITLE -->

                        <div class="mb-4">

                            <label for="categoryMetaTitle"
                                   class="form-label">

                                Meta Title <span>*</span>

                            </label>

                            <input type="text"
                                   name="meta_title"
                                   id="categoryMetaTitle"
                                   class="form-control"
                                   maxlength="255"
                                   placeholder="Enter meta title"
                                   required>

                            <div class="new-categories-counter">

                                <span id="metaTitleCount">0</span>
                                / 60 recommended characters

                            </div>

                        </div>


                        <!-- META DESCRIPTION -->

                        <div class="mb-4">

                            <label for="categoryMetaDescription"
                                   class="form-label">

                                Meta Description <span>*</span>

                            </label>

                            <textarea name="meta_description"
                                      id="categoryMetaDescription"
                                      class="form-control"
                                      rows="4"
                                      placeholder="Enter meta description"
                                      required></textarea>

                            <div class="new-categories-counter">

                                <span id="metaDescriptionCount">0</span>
                                / 160 recommended characters

                            </div>

                        </div>


                        <!-- SEO PREVIEW -->

                        <div class="new-categories-seo-preview">

                            <div class="new-categories-preview-label">

                                <i class="bi bi-globe"></i>

                                SEARCH ENGINE PREVIEW

                            </div>

                            <div class="new-categories-preview-url"
                                 id="seoPreviewUrl">

                                nivislabs.in/category-name

                            </div>

                            <h3 id="seoPreviewTitle">

                                Category Meta Title

                            </h3>

                            <p id="seoPreviewDescription">

                                Your category meta description
                                will appear here.

                            </p>

                        </div>

                    </div>

                </div>


                <!-- RIGHT COLUMN -->

                <div class="col-lg-4">


                    <!-- CATEGORY IMAGE -->

                    <div class="new-categories-card">

                        <div class="new-categories-card-header">

                            <div class="new-categories-icon">

                                <i class="bi bi-image"></i>

                            </div>

                            <div>

                                <h2>Category Image</h2>

                                <p>Upload a category image.</p>

                            </div>

                        </div>


                        <input type="file"
                               name="category_image"
                               id="categoryImage"
                               accept="image/jpeg,image/png,image/webp"
                               hidden>


                        <!-- IMAGE UPLOAD AREA -->

                        <label for="categoryImage"
                               class="new-categories-upload"
                               id="categoryUploadArea"
                               tabindex="0">

                            <div id="categoryUploadPlaceholder">

                                <div class="new-categories-upload-icon">

                                    <i class="bi bi-cloud-arrow-up"></i>

                                </div>

                                <h4>Upload Category Image</h4>

                                <p>Drag & drop your image here</p>

                                <span class="new-categories-browse">

                                    Browse Files

                                </span>

                                <small>

                                    JPG, PNG, WEBP — Max 5 MB

                                </small>

                            </div>

                            <img id="categoryImagePreview"
                                 alt="Category image preview"
                                 hidden>

                        </label>


                        <!-- REMOVE IMAGE -->

                        <button type="button"
                                id="removeCategoryImage"
                                class="new-categories-remove-image"
                                hidden>

                            <i class="bi bi-trash3"></i>

                            Remove Image

                        </button>

                        <small class="new-categories-help">

                            Recommended size: 1080 × 1080 px

                        </small>

                        <div id="categoryImageError"
                             class="text-danger small mt-2"
                             role="alert"></div>

                    </div>


                    <!-- CATEGORY STATUS -->

                    <div class="new-categories-card">

                        <div class="new-categories-card-header">

                            <div class="new-categories-icon">

                                <i class="bi bi-sliders"></i>

                            </div>

                            <div>

                                <h2>Category Status</h2>

                                <p>
                                    Manage category visibility.
                                </p>

                            </div>

                        </div>


                        <!-- STATUS -->

                        <div class="new-categories-setting">

                            <h4>Status</h4>

                            <p>
                                Enable or disable this category.
                            </p>

                            <div class="form-check">

                                <input type="radio"
                                       class="form-check-input"
                                       name="status"
                                       id="categoryEnabled"
                                       value="1"
                                       checked>

                                <label class="form-check-label"
                                       for="categoryEnabled">

                                    Enabled

                                </label>

                            </div>

                            <div class="form-check">

                                <input type="radio"
                                       class="form-check-input"
                                       name="status"
                                       id="categoryDisabled"
                                       value="0">

                                <label class="form-check-label"
                                       for="categoryDisabled">

                                    Disabled

                                </label>

                            </div>

                        </div>


                        <!-- INCLUDE IN STORE MENU -->

                        <div class="new-categories-setting">

                            <h4>Include in Store Menu?</h4>

                            <p>
                                Display this category in your
                                website navigation.
                            </p>

                            <div class="form-check">

                                <input type="radio"
                                       class="form-check-input"
                                       name="include_in_menu"
                                       id="includeMenuYes"
                                       value="1"
                                       checked>

                                <label class="form-check-label"
                                       for="includeMenuYes">

                                    Yes

                                </label>

                            </div>

                            <div class="form-check">

                                <input type="radio"
                                       class="form-check-input"
                                       name="include_in_menu"
                                       id="includeMenuNo"
                                       value="0">

                                <label class="form-check-label"
                                       for="includeMenuNo">

                                    No

                                </label>

                            </div>

                        </div>


                        <!-- SHOW PRODUCTS -->

                        <div class="new-categories-setting">

                            <h4>Show Products?</h4>

                            <p>
                                Display assigned products on
                                the category page.
                            </p>

                            <div class="form-check">

                                <input type="radio"
                                       class="form-check-input"
                                       name="show_products"
                                       id="showProductsYes"
                                       value="1"
                                       checked>

                                <label class="form-check-label"
                                       for="showProductsYes">

                                    Yes

                                </label>

                            </div>

                            <div class="form-check">

                                <input type="radio"
                                       class="form-check-input"
                                       name="show_products"
                                       id="showProductsNo"
                                       value="0">

                                <label class="form-check-label"
                                       for="showProductsNo">

                                    No

                                </label>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- FOOTER ACTION BUTTONS -->

            <div class="new-categories-footer">

                <a href="categories.php"
                   class="new-categories-cancel">

                    <i class="bi bi-x-lg"></i>

                    Cancel

                </a>

                <button type="submit"
                        class="new-categories-save"
                        id="saveCategoryButton">

                    <i class="bi bi-check2-circle"></i>

                    Save Category

                </button>

            </div>

        </form>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {

    const section = document.querySelector('.new-categories');

    if (!section) return;


    /* AUTO URL KEY AND META TITLE */

    const categoryName = document.getElementById('categoryName');

    const categorySlug = document.getElementById('categorySlug');

    const metaTitle = document.getElementById('categoryMetaTitle');

    const metaDescription = document.getElementById(
        'categoryMetaDescription'
    );

    let manualSlug = false;
    let manualMetaTitle = false;

    function generateSlug(value) {

        return value
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');

    }

    categoryName.addEventListener('input', function () {

        if (!manualSlug) {

            categorySlug.value = generateSlug(this.value);

        }

        if (!manualMetaTitle) {

            metaTitle.value = this.value;

        }

        updateSeoPreview();

    });

    categorySlug.addEventListener('input', function () {

        manualSlug = true;

        updateSeoPreview();

    });

    categorySlug.addEventListener('blur', function () {

        this.value = generateSlug(this.value);

        updateSeoPreview();

    });

    metaTitle.addEventListener('input', function () {

        manualMetaTitle = true;

        updateSeoPreview();

    });

    metaDescription.addEventListener(
        'input',
        updateSeoPreview
    );


    /* SEO LIVE PREVIEW */

    function updateSeoPreview() {

        const titleCount = document.getElementById(
            'metaTitleCount'
        );

        const descriptionCount = document.getElementById(
            'metaDescriptionCount'
        );

        titleCount.textContent = metaTitle.value.length;

        descriptionCount.textContent =
            metaDescription.value.length;

        titleCount.parentElement.classList.toggle(
            'is-over',
            metaTitle.value.length > 60
        );

        descriptionCount.parentElement.classList.toggle(
            'is-over',
            metaDescription.value.length > 160
        );

        document.getElementById(
            'seoPreviewUrl'
        ).textContent =

            'nivislabs.in/' +
            (categorySlug.value || 'category-name');

        document.getElementById(
            'seoPreviewTitle'
        ).textContent =

            metaTitle.value || 'Category Meta Title';

        document.getElementById(
            'seoPreviewDescription'
        ).textContent =

            metaDescription.value ||
            'Your category meta description will appear here.';

    }


    /* IMAGE UPLOAD */

    const imageInput = document.getElementById(
        'categoryImage'
    );

    const uploadArea = document.getElementById(
        'categoryUploadArea'
    );

    const placeholder = document.getElementById(
        'categoryUploadPlaceholder'
    );

    const preview = document.getElementById(
        'categoryImagePreview'
    );

    const removeButton = document.getElementById(
        'removeCategoryImage'
    );

    const imageError = document.getElementById(
        'categoryImageError'
    );

    let previewUrl = null;

    const allowedTypes = [

        'image/jpeg',
        'image/png',
        'image/webp'

    ];

    function validateImage(file) {

        if (!allowedTypes.includes(file.type)) {

            imageError.textContent =
                'Please select a JPG, PNG or WEBP image.';

            return false;

        }

        if (file.size > 5 * 1024 * 1024) {

            imageError.textContent =
                'Image size must not exceed 5 MB.';

            return false;

        }

        imageError.textContent = '';

        return true;

    }

    function showImage(file) {

        if (!file || !validateImage(file)) {

            clearImage(false);

            return;

        }

        if (previewUrl) {

            URL.revokeObjectURL(previewUrl);

        }

        previewUrl = URL.createObjectURL(file);

        preview.src = previewUrl;

        preview.hidden = false;

        placeholder.hidden = true;

        removeButton.hidden = false;

    }

    imageInput.addEventListener('change', function () {

        if (this.files.length > 0) {

            showImage(this.files[0]);

        }

    });


    /* KEYBOARD ACCESSIBILITY */

    uploadArea.addEventListener('keydown', function (event) {

        if (event.key === 'Enter' || event.key === ' ') {

            event.preventDefault();

            imageInput.click();

        }

    });


    /* DRAG AND DROP */

    uploadArea.addEventListener('dragover', function (event) {

        event.preventDefault();

        uploadArea.classList.add('is-dragging');

    });

    uploadArea.addEventListener('dragleave', function () {

        uploadArea.classList.remove('is-dragging');

    });

    uploadArea.addEventListener('drop', function (event) {

        event.preventDefault();

        uploadArea.classList.remove('is-dragging');

        const file = event.dataTransfer.files[0];

        if (!file) return;

        if (!validateImage(file)) {

            clearImage(false);

            return;

        }

        const transfer = new DataTransfer();

        transfer.items.add(file);

        imageInput.files = transfer.files;

        showImage(file);

    });


    /* REMOVE IMAGE */

    function clearImage(clearError = true) {

        imageInput.value = '';

        if (previewUrl) {

            URL.revokeObjectURL(previewUrl);

            previewUrl = null;

        }

        preview.removeAttribute('src');

        preview.hidden = true;

        placeholder.hidden = false;

        removeButton.hidden = true;

        if (clearError) {

            imageError.textContent = '';

        }

    }

    removeButton.addEventListener('click', function () {

        clearImage();

    });


    /* FORM SUBMISSION */

    const form = document.getElementById(
        'newCategoriesForm'
    );

    const saveButton = document.getElementById(
        'saveCategoryButton'
    );

    form.addEventListener('submit', function (event) {

        if (!form.checkValidity()) {

            event.preventDefault();

            form.reportValidity();

            return;

        }

        saveButton.disabled = true;

        saveButton.innerHTML = `

            <span class="spinner-border spinner-border-sm"></span>

            Saving Category...

        `;

    });

    window.addEventListener('pageshow', function () {

        saveButton.disabled = false;

        saveButton.innerHTML = `
            <i class="bi bi-check2-circle"></i>
            Save Category
        `;

    });

    updateSeoPreview();

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
