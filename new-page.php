<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/admin-records.php';

/* ESCAPE HTML */

function newPageEscape($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* CSRF TOKEN */

if (empty($_SESSION['new_page_csrf'])) {
    $_SESSION['new_page_csrf'] =
        bin2hex(random_bytes(32));
}

/* DEFAULT VALUES */

$pageId = isset($_GET['id']) ? adminRecordId($_GET['id']) : null;
if ($pageId === false) {
    adminRecordNotFound('pages.php');
}
$existingPage = $pageId === null ? [] : adminRecordFind($pdo, 'page', $pageId);
if ($existingPage === null) {
    adminRecordNotFound('pages.php');
}
$formPage = $pageId === null ? 'new-page.php' : adminRecordEditUrl('page', $pageId);
$name = $existingPage['name'] ?? '';
$status = $existingPage['status'] ?? 'active';
$content = $existingPage['content'] ?? '';
$url_key = $existingPage['url_key'] ?? '';
$meta_title = $existingPage['meta_title'] ?? '';
$meta_description = $existingPage['meta_description'] ?? '';

$errors = [];

/* READ POST VALUES */

function newPagePost($key, $default = '') {

    $value = $_POST[$key] ?? $default;

    return is_string($value)
        ? trim($value)
        : $default;

}

/* SAVE PAGE */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = newPagePost('csrf_token');

    if (!hash_equals(
        $_SESSION['new_page_csrf'],
        $token
    )) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    $name = newPagePost('name');
    $status = newPagePost('status');
    $content = newPagePost('content');
    $url_key = newPagePost('url_key');
    $meta_title = newPagePost('meta_title');
    $meta_description = newPagePost('meta_description');


    /* VALIDATION */

    if ($name === '') {
        $errors[] = 'Page name is required.';
    }

    if (mb_strlen($name) > 255) {
        $errors[] = 'Page name is too long.';
    }

    if (!in_array(
        $status,
        ['active', 'inactive'],
        true
    )) {
        $errors[] = 'Please select a valid status.';
    }

    if (
        $url_key === '' ||
        strlen($url_key) > 255 ||
        !preg_match(
            '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
            $url_key
        )
    ) {
        $errors[] =
            'Enter a valid URL key using lowercase letters, numbers and hyphens.';
    }

    if ($meta_title === '') {
        $errors[] = 'Meta title is required.';
    }

    if (mb_strlen($meta_title) > 255) {
        $errors[] = 'Meta title is too long.';
    }

    if (strlen($content) > 2000000) {
        $errors[] = 'Page content is too large.';
    }

    if (mb_strlen($meta_description) > 5000) {
        $errors[] = 'Meta description is too long.';
    }


    /* SANITIZE RICH TEXT CONTENT */

    if ($content !== '' && empty($errors)) {

        require_once __DIR__ . '/includes/admin-rich-text.php';
        try {
            $content = sanitizeAdminRichText($content);
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }

    }


    /* CHECK DUPLICATE URL KEY */

    if (empty($errors)) {

        $check = $pdo->prepare("
            SELECT id
            FROM cms_pages
            WHERE url_key = :url_key
            AND id <> :id
            LIMIT 1
        ");

        $check->execute([
            'url_key' => $url_key,
            'id' => $pageId ?? 0,
        ]);

        if ($check->fetchColumn()) {

            $errors[] =
                'This URL key already exists. Please use another URL key.';

        }

    }


    /* SAVE TO DATABASE */

    if (empty($errors)) {

        try {

            $values = [
                'name' => $name,
                'status' => $status,
                'content' => $content,
                'url_key' => $url_key,
                'meta_title' => $meta_title,
                'meta_description' => $meta_description,
            ];
            if ($pageId === null) {
                $sql = 'INSERT INTO cms_pages (name, status, content, url_key, meta_title, meta_description)
                        VALUES (:name, :status, :content, :url_key, :meta_title, :meta_description)';
            } else {
                $pdo->beginTransaction();
                if (adminRecordFind($pdo, 'page', $pageId, true) === null) {
                    $pdo->rollBack();
                    adminRecordNotFound('pages.php');
                }
                $sql = 'UPDATE cms_pages SET name = :name, status = :status, content = :content,
                        url_key = :url_key, meta_title = :meta_title, meta_description = :meta_description WHERE id = :id';
                $values['id'] = $pageId;
            }
            $pdo->prepare($sql)->execute($values);
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }

            $_SESSION['page_message'] =
                $pageId === null ? 'Page created successfully.' : 'Page updated successfully.';

            unset($_SESSION['new_page_csrf']);

            header('Location: pages.php');

            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            if ($e->getCode() === '23000') {

                $errors[] =
                    'The URL key already exists or conflicts with an existing record.';

            } else {

                $errors[] =
                    'Unable to save the page. Please try again.';

            }

        }

    }

}

if ($pageId !== null) {
    $adminPageOverride = ['name' => 'Edit CMS Page', 'section' => 'Content', 'parent' => 'pages.php'];
}
require __DIR__ . '/header.php';
?>

<section class="new-pages">

    <div class="container-fluid">

        <div class="new-pages-container">


            <!-- PAGE HEADER -->

            <div class="new-pages-header">

                <a href="pages.php"
                   class="new-pages-back"
                   aria-label="Back to pages">

                    <i class="bi bi-arrow-left"></i>

                </a>

                <div>

                    <span class="new-pages-breadcrumb">

                        CMS / PAGES / CREATE

                    </span>

                    <h1><?= $pageId === null ? 'Create a New Page' : 'Edit CMS Page' ?></h1>

                    <p>
                        <?= $pageId === null ? 'Create and publish content for your website.' : 'Update content for your website.' ?>
                    </p>

                </div>

            </div>


            <!-- VALIDATION ERRORS -->

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger">

                    <strong>
                        Please check the following details.
                    </strong>

                    <ul class="mb-0 mt-2">

                        <?php foreach ($errors as $error): ?>

                            <li>
                                <?= newPageEscape($error); ?>
                            </li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>


            <!-- CREATE PAGE FORM -->

            <form method="POST"
                  action="<?= newPageEscape($formPage) ?>"
                  id="newPagesForm">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= newPageEscape(
                           $_SESSION['new_page_csrf']
                       ); ?>">


                <!-- GENERAL INFORMATION -->

                <div class="new-pages-card">

                    <div class="new-pages-card-header">

                        <div class="new-pages-card-icon">

                            <i class="bi bi-file-earmark-text"></i>

                        </div>

                        <div>

                            <h2>General Information</h2>

                            <p>
                                Provide the basic information for the CMS page.
                            </p>

                        </div>

                    </div>


                    <div class="new-pages-card-body">


                        <!-- PAGE NAME -->

                        <div class="new-pages-form-group">

                            <label for="newPagesName"
                                   class="form-label">

                                Page Name

                                <span class="new-pages-required">*</span>

                            </label>

                            <input type="text"
                                   name="name"
                                   id="newPagesName"
                                   class="form-control"
                                   placeholder="Enter page name"
                                   maxlength="255"
                                   value="<?= newPageEscape($name); ?>"
                                   required>

                        </div>


                        <!-- STATUS -->

                        <div class="new-pages-form-group">

                            <label class="form-label">

                                Status

                                <span class="new-pages-required">*</span>

                            </label>

                            <div class="row g-3">

                                <div class="col-md-6">

                                    <label class="new-pages-status-option">

                                        <input type="radio"
                                               name="status"
                                               value="active"
                                               class="form-check-input"
                                               <?= $status === 'active'
                                                   ? 'checked' : ''; ?>
                                               required>

                                        <span>

                                            <strong>Enabled</strong>

                                            <small>
                                                Available on your website
                                            </small>

                                        </span>

                                        <i class="bi bi-eye"></i>

                                    </label>

                                </div>


                                <div class="col-md-6">

                                    <label class="new-pages-status-option">

                                        <input type="radio"
                                               name="status"
                                               value="inactive"
                                               class="form-check-input"
                                               <?= $status === 'inactive'
                                                   ? 'checked' : ''; ?>>

                                        <span>

                                            <strong>Disabled</strong>

                                            <small>
                                                Hidden from your website
                                            </small>

                                        </span>

                                        <i class="bi bi-eye-slash"></i>

                                    </label>

                                </div>

                            </div>

                        </div>


                        <!-- CONTENT EDITOR -->

                        <div class="new-pages-form-group mb-0">

                            <label for="newPagesContent"
                                   class="form-label">

                                Content

                            </label>

                            <textarea name="content"
                                      id="newPagesContent"
                                      class="form-control"
                                      rows="12"
                                      placeholder="Start writing your page content..."><?= newPageEscape($content); ?></textarea>

                            <small class="new-pages-help">

                                Add headings, paragraphs, images,
                                links, lists and tables to your page.

                            </small>

                        </div>

                    </div>

                </div>


                <!-- SEO INFORMATION -->

                <div class="new-pages-card">

                    <div class="new-pages-card-header">

                        <div class="new-pages-card-icon">

                            <i class="bi bi-search"></i>

                        </div>

                        <div>

                            <h2>SEO Information</h2>

                            <p>
                                Optimize your CMS page for search engines.
                            </p>

                        </div>

                    </div>


                    <div class="new-pages-card-body">


                        <!-- URL KEY -->

                        <div class="new-pages-form-group">

                            <label for="newPagesUrlKey"
                                   class="form-label">

                                URL Key

                                <span class="new-pages-required">*</span>

                            </label>

                            <div class="input-group">

                                <span class="input-group-text">

                                    nivislabs.in/

                                </span>

                                <input type="text"
                                       name="url_key"
                                       id="newPagesUrlKey"
                                       class="form-control"
                                       placeholder="enter-url-key"
                                       maxlength="255"
                                       pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                       value="<?= newPageEscape($url_key); ?>"
                                       required>

                            </div>

                            <small class="new-pages-help">

                                Use lowercase letters, numbers and hyphens.

                            </small>

                        </div>


                        <!-- META TITLE -->

                        <div class="new-pages-form-group">

                            <label for="newPagesMetaTitle"
                                   class="form-label">

                                Meta Title

                                <span class="new-pages-required">*</span>

                            </label>

                            <input type="text"
                                   name="meta_title"
                                   id="newPagesMetaTitle"
                                   class="form-control"
                                   placeholder="Enter meta title"
                                   maxlength="255"
                                   value="<?= newPageEscape($meta_title); ?>"
                                   required>

                            <div class="new-pages-field-footer">

                                <small>

                                    Recommended: 50–60 characters

                                </small>

                                <small id="newPagesTitleCount">

                                    0 characters

                                </small>

                            </div>

                        </div>


                        <!-- META DESCRIPTION -->

                        <div class="new-pages-form-group">

                            <label for="newPagesMetaDescription"
                                   class="form-label">

                                Meta Description

                            </label>

                            <textarea name="meta_description"
                                      id="newPagesMetaDescription"
                                      class="form-control"
                                      rows="4"
                                      maxlength="5000"
                                      placeholder="Enter meta description"><?= newPageEscape($meta_description); ?></textarea>

                            <div class="new-pages-field-footer">

                                <small>

                                    Recommended: 150–160 characters

                                </small>

                                <small id="newPagesDescriptionCount">

                                    0 characters

                                </small>

                            </div>

                        </div>


                        <!-- GOOGLE SEARCH PREVIEW -->

                        <div class="new-pages-seo-preview">

                            <div class="new-pages-seo-header">

                                <i class="bi bi-globe2"></i>

                                <h3>Search Engine Preview</h3>

                            </div>

                            <div class="new-pages-seo-url"
                                 id="newPagesPreviewUrl">

                                https://nivislabs.in/page-url

                            </div>

                            <div class="new-pages-seo-title"
                                 id="newPagesPreviewTitle">

                                Your page title

                            </div>

                            <div class="new-pages-seo-description"
                                 id="newPagesPreviewDescription">

                                Your page description will appear
                                here in search results.

                            </div>

                        </div>

                    </div>

                </div>


                <!-- FORM FOOTER -->

                <div class="new-pages-footer">

                    <a href="pages.php"
                       class="new-pages-cancel">

                        <i class="bi bi-x-lg"></i>

                        Cancel

                    </a>

                    <button type="submit"
                            class="new-pages-save"
                            id="newPagesSaveBtn">

                        <i class="bi bi-check2-circle"></i>

                        Save Page

                    </button>

                </div>

            </form>

        </div>

    </div>

</section>
<script>
    document.addEventListener('DOMContentLoaded', function () {

    const section = document.querySelector('.new-pages');

    if (!section) return;


    /* FORM ELEMENTS */

    const form = section.querySelector('#newPagesForm');

    const pageName = section.querySelector('#newPagesName');

    const urlKey = section.querySelector('#newPagesUrlKey');

    const metaTitle = section.querySelector('#newPagesMetaTitle');

    const metaDescription = section.querySelector(
        '#newPagesMetaDescription'
    );

    const titleCount = section.querySelector(
        '#newPagesTitleCount'
    );

    const descriptionCount = section.querySelector(
        '#newPagesDescriptionCount'
    );

    const previewUrl = section.querySelector(
        '#newPagesPreviewUrl'
    );

    const previewTitle = section.querySelector(
        '#newPagesPreviewTitle'
    );

    const previewDescription = section.querySelector(
        '#newPagesPreviewDescription'
    );

    const saveBtn = section.querySelector(
        '#newPagesSaveBtn'
    );


    /* GENERATE URL KEY */

    let manualUrl = urlKey.value.trim() !== '';

    function generateSlug(value) {

        return value

            .toLowerCase()

            .trim()

            .normalize('NFD')

            .replace(/[\u0300-\u036f]/g, '')

            .replace(/[^a-z0-9]+/g, '-')

            .replace(/^-+|-+$/g, '');

    }


    pageName.addEventListener('input', function () {

        if (!manualUrl) {

            urlKey.value = generateSlug(this.value);

        }

        updateSeoPreview();

    });


    urlKey.addEventListener('input', function () {

        manualUrl = true;

        updateSeoPreview();

    });


    urlKey.addEventListener('blur', function () {

        this.value = generateSlug(this.value);

        if (!this.value) {

            manualUrl = false;

            this.value = generateSlug(pageName.value);

        }

        updateSeoPreview();

    });


    /* CHARACTER COUNTER */

    function updateCharacterCount() {

        const titleLength = Array.from(
            metaTitle.value
        ).length;

        const descriptionLength = Array.from(
            metaDescription.value
        ).length;


        titleCount.textContent =
            titleLength + ' characters';

        descriptionCount.textContent =
            descriptionLength + ' characters';


        titleCount.style.color =
            titleLength > 60
                ? '#d97706'
                : '#8492a6';

        descriptionCount.style.color =
            descriptionLength > 160
                ? '#d97706'
                : '#8492a6';

    }


    /* LIVE SEO PREVIEW */

    function updateSeoPreview() {

        previewUrl.textContent =

            'https://nivislabs.in/' +

            (urlKey.value || 'page-url');


        previewTitle.textContent =

            metaTitle.value ||

            pageName.value ||

            'Your page title';


        previewDescription.textContent =

            metaDescription.value ||

            'Your page description will appear here in search results.';


        updateCharacterCount();

    }


    metaTitle.addEventListener(
        'input',
        updateSeoPreview
    );

    metaDescription.addEventListener(
        'input',
        updateSeoPreview
    );


    /* TINYMCE CONTENT EDITOR */

    if (typeof tinymce !== 'undefined') {

        tinymce.init({

            selector: '#newPagesContent',

            license_key: 'gpl',

            height: 380,

            menubar: false,

            branding: false,

            promotion: false,

            plugins: [

                'lists',

                'link',

                'image',

                'table',

                'code',

                'wordcount',

                'fullscreen',

                'preview',

                'autoresize'

            ],

            toolbar:

                'undo redo | blocks | ' +

                'bold italic underline | ' +

                'alignleft aligncenter alignright | ' +

                'bullist numlist | ' +

                'link image table | ' +

                'removeformat code fullscreen preview',

            toolbar_mode: 'sliding',

            min_height: 350,

            max_height: 750,

            automatic_uploads: false,

            paste_data_images: false,

            image_advtab: true,

            convert_urls: false,

            content_style:

                'body {' +

                'font-family: Arial, sans-serif;' +

                'font-size: 14px;' +

                'line-height: 1.7;' +

                'color: #344054;' +

                'padding: 15px;' +

                '}' +

                'img {max-width: 100%; height: auto;}',

            setup: function (editor) {

                editor.on('change input undo redo', function () {

                    editor.save();

                });

            }

        });

    }


    /* FORM SUBMISSION */

    form.addEventListener('submit', function (event) {

        if (typeof tinymce !== 'undefined') {

            tinymce.triggerSave();

        }

        if (!form.checkValidity()) {

            event.preventDefault();

            form.reportValidity();

            return;

        }

        saveBtn.disabled = true;

        saveBtn.innerHTML =

            '<span class="spinner-border spinner-border-sm"></span>' +

            ' Saving Page...';

    });


    /* INITIAL PREVIEW */

    updateSeoPreview();

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
