<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function attributeEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* SEARCH FILTER */

$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';

$search = mb_substr($search, 0, 255);


/* PAGINATION */

$allowedLimits = [10, 20, 50, 100];

$limit = (int)($_GET['limit'] ?? 20);

if (!in_array($limit, $allowedLimits, true)) {
    $limit = 20;
}

$page = max(1, (int)($_GET['page'] ?? 1));


/* SORTING */

$allowedSort = [

    'id' => 'id',
    'name' => 'attribute_name',
    'group' => 'group_name',
    'type' => 'attribute_type',
    'required' => 'is_required',
    'filterable' => 'is_filterable'

];

$sort = $_GET['sort'] ?? 'id';

if (!is_string($sort) || !isset($allowedSort[$sort])) {
    $sort = 'id';
}

$sortColumn = $allowedSort[$sort];

$direction = ($_GET['direction'] ?? '') === 'desc'
    ? 'DESC'
    : 'ASC';


/* SEARCH CONDITIONS */

$where = "WHERE deleted_at IS NULL";

$params = [];

if ($search !== '') {

    $where .= " AND (
        attribute_name LIKE :search_name
        OR group_name LIKE :search_group
        OR attribute_type LIKE :search_type
    )";

    $params['search_name'] = '%' . $search . '%';

    $params['search_group'] = '%' . $search . '%';

    $params['search_type'] = '%' . $search . '%';

}


/* TOTAL ATTRIBUTES */

$totalAttributes = (int)$pdo->query("
    SELECT COUNT(*)
    FROM attributes
    WHERE deleted_at IS NULL
")->fetchColumn();


/* FILTERED RECORDS */

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM attributes
    $where
");

$countStmt->execute($params);

$totalRecords = (int)$countStmt->fetchColumn();

$totalPages = max(
    1,
    (int)ceil($totalRecords / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;


/* FETCH ATTRIBUTES */

$stmt = $pdo->prepare("
    SELECT
        id,
        attribute_name,
        group_name,
        attribute_type,
        is_required,
        is_filterable
    FROM attributes
    $where
    ORDER BY $sortColumn $direction, id ASC
    LIMIT :limit OFFSET :offset
");

foreach ($params as $key => $value) {

    $stmt->bindValue(
        ':' . $key,
        $value,
        PDO::PARAM_STR
    );

}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);

$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();

$attributes = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* GENERATE PAGE URL */

function attributePageUrl($changes = []) {

    global $search, $limit, $page, $sort, $direction;

    return 'attributes.php?' . http_build_query(
        array_merge([

            'search' => $search,
            'limit' => $limit,
            'page' => $page,
            'sort' => $sort,
            'direction' => strtolower($direction)

        ], $changes)
    );

}

require __DIR__ . '/header.php';
?>

<section class="attributes">

    <div class="container-fluid">

        <!-- PAGE HEADER -->

        <div class="attributes-header">

            <div>

                <span class="attributes-eyebrow">

                    CATALOG / ATTRIBUTES

                </span>

                <h1>Attributes</h1>

                <p>
                    Manage product attributes and filtering options.
                </p>

            </div>

            <a href="new-attribute.php"
               class="attributes-add">

                <i class="bi bi-plus-lg"></i>

                New Attribute

            </a>

        </div>


        <!-- SUCCESS AND ERROR MESSAGES -->

        <?php foreach (['success', 'error'] as $messageType): ?>

            <?php if (!empty($_SESSION[$messageType])): ?>

                <div class="alert alert-<?= $messageType === 'success'
                    ? 'success' : 'danger'; ?>
                    alert-dismissible fade show">

                    <?= attributeEscape($_SESSION[$messageType]); ?>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="alert"
                            aria-label="Close">
                    </button>

                </div>

                <?php unset($_SESSION[$messageType]); ?>

            <?php endif; ?>

        <?php endforeach; ?>


        <!-- MAIN CARD -->

        <div class="attributes-card">


            <!-- CARD HEADER -->

            <div class="attributes-card-header">

                <div class="attributes-heading">

                    <div class="attributes-icon">

                        <i class="bi bi-sliders"></i>

                    </div>

                    <div>

                        <h2>All Attributes</h2>

                        <p>
                            Manage your product specifications.
                        </p>

                    </div>

                </div>

                <span class="attributes-count">

                    <?= number_format($totalAttributes); ?>

                    Attributes

                </span>

            </div>


            <!-- SEARCH FILTERS -->

            <form method="GET"
                  action="attributes.php"
                  class="attributes-filters">

                <input type="hidden"
                       name="limit"
                       value="<?= $limit; ?>">

                <input type="hidden"
                       name="sort"
                       value="<?= attributeEscape($sort); ?>">

                <input type="hidden"
                       name="direction"
                       value="<?= strtolower($direction); ?>">

                <div class="attributes-search">

                    <i class="bi bi-search"></i>

                    <input type="search"
                           name="search"
                           class="form-control"
                           placeholder="Search attributes..."
                           aria-label="Search attributes"
                           value="<?= attributeEscape($search); ?>">

                </div>

                <button type="submit"
                        class="attributes-search-btn">

                    Search

                </button>

                <a href="attributes.php"
                   class="attributes-clear">

                    <i class="bi bi-arrow-counterclockwise"></i>

                    Clear Filters

                </a>

            </form>


            <!-- ATTRIBUTES TABLE -->

            <div class="table-responsive">

                <table class="table attributes-table">

                    <thead>

                        <tr>

                            <th class="attributes-checkbox">

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="attributeSelectAll"
                                       aria-label="Select all attributes">

                            </th>

                            <?php

                            $columns = [

                                'name' => 'Attribute Name',
                                'group' => 'Groups',
                                'type' => 'Type',
                                'required' => 'Is Required?',
                                'filterable' => 'Is Filterable?'

                            ];

                            ?>

                            <?php foreach ($columns as $key => $label): ?>

                                <th>

                                    <a href="<?= attributeEscape(
                                        attributePageUrl([

                                            'sort' => $key,

                                            'direction' =>
                                                $sort === $key &&
                                                $direction === 'ASC'
                                                ? 'desc' : 'asc',

                                            'page' => 1

                                        ])
                                    ); ?>">

                                        <?= attributeEscape($label); ?>

                                        <i class="bi bi-arrow-down-up"></i>

                                    </a>

                                </th>

                            <?php endforeach; ?>

                            <th class="text-end">

                                Action

                            </th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($attributes)): ?>

                            <?php foreach ($attributes as $attribute): ?>

                                <tr>

                                    <!-- CHECKBOX -->

                                    <td>

                                        <input type="checkbox"
                                               class="form-check-input attribute-row-checkbox"
                                               aria-label="Select attribute"
                                               value="<?= (int)$attribute['id']; ?>">

                                    </td>


                                    <!-- ATTRIBUTE NAME -->

                                    <td>

                                        <div class="attributes-name">

                                            <div class="attributes-row-icon">

                                                <i class="bi bi-tag"></i>

                                            </div>

                                            <span>

                                                <?= attributeEscape(
                                                    $attribute['attribute_name']
                                                ); ?>

                                            </span>

                                        </div>

                                    </td>


                                    <!-- GROUP -->

                                    <td>

                                        <span class="attributes-group">

                                            <?= attributeEscape(
                                                $attribute['group_name']
                                            ); ?>

                                        </span>

                                    </td>


                                    <!-- TYPE -->

                                    <td>

                                        <span class="attributes-type">

                                            <?= attributeEscape(
                                                $attribute['attribute_type']
                                            ); ?>

                                        </span>

                                    </td>


                                    <!-- IS REQUIRED -->

                                    <td>

                                        <?php if ((int)$attribute['is_required'] === 1): ?>

                                            <span class="attributes-yes">

                                                <i class="bi bi-check-circle"></i>

                                                Yes

                                            </span>

                                        <?php else: ?>

                                            <span class="attributes-no">

                                                No

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- IS FILTERABLE -->

                                    <td>

                                        <?php if ((int)$attribute['is_filterable'] === 1): ?>

                                            <span class="attributes-yes">

                                                <i class="bi bi-check-circle"></i>

                                                Yes

                                            </span>

                                        <?php else: ?>

                                            <span class="attributes-no">

                                                No

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- ACTION BUTTONS -->

                                    <td>

                                        <div class="attributes-actions">

                                            <a href="view-record.php?type=attribute&amp;id=<?= (int)$attribute['id']; ?>"
                                               class="attributes-view"
                                               title="View Attribute"
                                               aria-label="View attribute">

                                                <i class="bi bi-eye"></i>

                                            </a>

                                            <a href="edit-record.php?type=attribute&amp;id=<?= (int)$attribute['id']; ?>"
                                               class="attributes-edit"
                                               title="Edit Attribute"
                                               aria-label="Edit attribute">

                                                <i class="bi bi-pencil-square"></i>

                                            </a>

                                            <button type="button"
                                                    class="attributes-delete"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#attributeDeleteModal"
                                                    data-id="<?= (int)$attribute['id']; ?>"
                                                    data-name="<?= attributeEscape(
                                                        $attribute['attribute_name']
                                                    ); ?>"
                                                    title="Delete Attribute"
                                                    aria-label="Delete attribute">

                                                <i class="bi bi-trash3"></i>

                                            </button>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="7">

                                    <div class="attributes-empty">

                                        <div class="attributes-empty-icon">

                                            <i class="bi bi-sliders"></i>

                                        </div>

                                        <h3>No Attributes Found</h3>

                                        <p>

                                            <?= $search !== ''
                                                ? 'Try searching with a different keyword.'
                                                : 'Create your first product attribute.'; ?>

                                        </p>

                                        <a href="<?= $search !== ''
                                            ? 'attributes.php'
                                            : 'new-attribute.php'; ?>"
                                           class="attributes-empty-btn">

                                            <?= $search !== ''
                                                ? 'Clear Filters'
                                                : 'Create Attribute'; ?>

                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION FOOTER -->

            <div class="attributes-footer">

                <div class="attributes-footer-left">

                    <form method="GET"
                          action="attributes.php"
                          class="attributes-limit">

                        <input type="hidden"
                               name="search"
                               value="<?= attributeEscape($search); ?>">

                        <input type="hidden"
                               name="sort"
                               value="<?= attributeEscape($sort); ?>">

                        <input type="hidden"
                               name="direction"
                               value="<?= strtolower($direction); ?>">

                        <label for="attributeLimit">

                            Show

                        </label>

                        <select name="limit"
                                id="attributeLimit"
                                class="form-select">

                            <?php foreach ($allowedLimits as $option): ?>

                                <option value="<?= $option; ?>"
                                    <?= $limit === $option
                                        ? 'selected' : ''; ?>>

                                    <?= $option; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </form>

                    <span class="attributes-results">

                        Showing

                        <?= $totalRecords > 0 ? $offset + 1 : 0; ?>

                        –

                        <?= min($offset + $limit, $totalRecords); ?>

                        of <?= $totalRecords; ?>

                    </span>

                </div>


                <!-- PAGE NUMBERS -->

                <div class="attributes-pagination">

                    <?php if ($page > 1): ?>

                        <a href="<?= attributeEscape(
                            attributePageUrl(['page' => $page - 1])
                        ); ?>">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </a>

                    <?php else: ?>

                        <span class="is-disabled">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </span>

                    <?php endif; ?>


                    <?php for (
                        $i = max(1, $page - 2);
                        $i <= min($totalPages, $page + 2);
                        $i++
                    ): ?>

                        <a href="<?= attributeEscape(
                            attributePageUrl(['page' => $i])
                        ); ?>"
                           class="attributes-page-number
                           <?= $page === $i ? 'is-active' : ''; ?>">

                            <?= $i; ?>

                        </a>

                    <?php endfor; ?>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= attributeEscape(
                            attributePageUrl(['page' => $page + 1])
                        ); ?>">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </a>

                    <?php else: ?>

                        <span class="is-disabled">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </span>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>


    <!-- DELETE CONFIRMATION MODAL -->

    <div class="modal fade"
         id="attributeDeleteModal"
         tabindex="-1"
         aria-labelledby="attributeDeleteTitle"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content attributes-modal">

                <div class="modal-body text-center p-4">

                    <div class="attributes-modal-icon">

                        <i class="bi bi-trash3"></i>

                    </div>

                    <h4 id="attributeDeleteTitle">

                        Delete Attribute?

                    </h4>

                    <p>

                        Are you sure you want to delete

                        <strong id="deleteAttributeName"></strong>?

                    </p>

                    <p class="small text-muted">

                        This attribute will be removed from
                        the active attributes list.

                    </p>

                    <form action="delete-attribute.php"
                          method="POST">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= attributeEscape(
                                   $_SESSION['csrf_token']
                               ); ?>">

                        <input type="hidden"
                               name="attribute_id"
                               id="deleteAttributeId">

                        <div class="d-flex gap-3 mt-4">

                            <button type="button"
                                    class="btn btn-light flex-fill"
                                    data-bs-dismiss="modal">

                                Cancel

                            </button>

                            <button type="submit"
                                    class="btn btn-danger flex-fill">

                                Delete Attribute

                            </button>

                        </div>

                    </form>

                </div>

            </div>

        </div>

    </div>

</section>


<script>
    document.addEventListener('DOMContentLoaded', function () {

    const section = document.querySelector('.attributes');

    if (!section) return;


    /* SELECT ALL CHECKBOXES */

    const selectAll = section.querySelector(
        '#attributeSelectAll'
    );

    const rowCheckboxes = section.querySelectorAll(
        '.attribute-row-checkbox'
    );

    if (selectAll) {

        selectAll.disabled = rowCheckboxes.length === 0;

        selectAll.addEventListener('change', function () {

            rowCheckboxes.forEach(function (checkbox) {

                checkbox.checked = selectAll.checked;

            });

            selectAll.indeterminate = false;

        });

        rowCheckboxes.forEach(function (checkbox) {

            checkbox.addEventListener('change', function () {

                const checkedCount = Array.from(
                    rowCheckboxes
                ).filter(item => item.checked).length;

                selectAll.checked =
                    checkedCount === rowCheckboxes.length;

                selectAll.indeterminate =
                    checkedCount > 0 &&
                    checkedCount < rowCheckboxes.length;

            });

        });

    }


    /* RECORDS PER PAGE */

    const limitSelect = section.querySelector(
        '#attributeLimit'
    );

    if (limitSelect) {

        limitSelect.addEventListener('change', function () {

            this.form.submit();

        });

    }


    /* DELETE MODAL */

    const deleteModal = section.querySelector(
        '#attributeDeleteModal'
    );

    if (deleteModal) {

        deleteModal.addEventListener(
            'show.bs.modal',
            function (event) {

                const button = event.relatedTarget;

                if (!button) return;

                const attributeId =
                    button.getAttribute('data-id');

                const attributeName =
                    button.getAttribute('data-name');

                section.querySelector(
                    '#deleteAttributeId'
                ).value = attributeId;

                section.querySelector(
                    '#deleteAttributeName'
                ).textContent = attributeName;

            }
        );

    }

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
