<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function collectionEscape($value) {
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

$search = substr($search, 0, 255);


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
    'name' => 'collection_name',
    'code' => 'code'
];

$sort = $_GET['sort'] ?? 'id';

if (!is_string($sort) || !isset($allowedSort[$sort])) {
    $sort = 'id';
}

$sortColumn = $allowedSort[$sort];

$direction = ($_GET['direction'] ?? '') === 'asc'
    ? 'ASC'
    : 'DESC';


/* SEARCH CONDITIONS */

$where = "WHERE deleted_at IS NULL";

$params = [];

if ($search !== '') {

    $where .= " AND (
        collection_name LIKE :search_name
        OR code LIKE :search_code
    )";

    $params['search_name'] = '%' . $search . '%';
    $params['search_code'] = '%' . $search . '%';

}


/* TOTAL COLLECTIONS */

$totalStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM collections
    WHERE deleted_at IS NULL
");

$totalStmt->execute();

$totalCollections = (int)$totalStmt->fetchColumn();


/* FILTERED COLLECTIONS COUNT */

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM collections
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


/* FETCH COLLECTIONS */

$stmt = $pdo->prepare("
    SELECT id, collection_name, code
    FROM collections
    $where
    ORDER BY $sortColumn $direction, id DESC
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

$collections = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* GENERATE PAGE URL */

function collectionPageUrl($changes = []) {

    global $search, $limit, $page, $sort, $direction;

    $query = array_merge([

        'search' => $search,
        'limit' => $limit,
        'page' => $page,
        'sort' => $sort,
        'direction' => strtolower($direction)

    ], $changes);

    return 'collections.php?' . http_build_query($query);

}

require __DIR__ . '/header.php';
?>

<section class="collection-secction">

    <div class="container-fluid">

        <!-- PAGE HEADER -->

        <div class="collection-secction-header">

            <div>

                <span class="collection-secction-eyebrow">
                    CATALOG / COLLECTIONS
                </span>

                <h1>Collections</h1>

                <p>
                    Organize and manage your product collections.
                </p>

            </div>

            <a href="edit-record.php?type=collection"
               class="collection-secction-add">

                <i class="bi bi-plus-lg"></i>

                New Collection

            </a>

        </div>


        <!-- SUCCESS MESSAGE -->

        <?php if (!empty($_SESSION['success'])): ?>

            <div class="alert alert-success alert-dismissible fade show">

                <?= collectionEscape($_SESSION['success']); ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                </button>

            </div>

            <?php unset($_SESSION['success']); ?>

        <?php endif; ?>


        <!-- ERROR MESSAGE -->

        <?php if (!empty($_SESSION['error'])): ?>

            <div class="alert alert-danger alert-dismissible fade show">

                <?= collectionEscape($_SESSION['error']); ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                </button>

            </div>

            <?php unset($_SESSION['error']); ?>

        <?php endif; ?>


        <!-- COLLECTION CARD -->

        <div class="collection-secction-card">


            <!-- CARD HEADER -->

            <div class="collection-secction-card-header">

                <div class="collection-secction-heading">

                    <div class="collection-secction-icon">

                        <i class="bi bi-collection"></i>

                    </div>

                    <div>

                        <h2>All Collections</h2>

                        <p>
                            Manage your catalogue collections.
                        </p>

                    </div>

                </div>

                <span class="collection-secction-count">

                    <?= number_format($totalCollections); ?>

                    Collections

                </span>

            </div>


            <!-- SEARCH FILTER -->

            <form method="GET"
                  action="collections.php"
                  class="collection-secction-filters">

                <input type="hidden"
                       name="limit"
                       value="<?= $limit; ?>">

                <input type="hidden"
                       name="sort"
                       value="<?= collectionEscape($sort); ?>">

                <input type="hidden"
                       name="direction"
                       value="<?= strtolower($direction); ?>">

                <div class="collection-secction-search">

                    <i class="bi bi-search"></i>

                    <input type="search"
                           name="search"
                           class="form-control"
                           placeholder="Search collections..."
                           value="<?= collectionEscape($search); ?>">

                </div>

                <button type="submit"
                        class="collection-secction-search-btn">

                    Search

                </button>

                <a href="collections.php"
                   class="collection-secction-clear">

                    <i class="bi bi-arrow-counterclockwise"></i>

                    Clear Filters

                </a>

            </form>


            <!-- COLLECTION TABLE -->

            <div class="table-responsive">

                <table class="table collection-secction-table">

                    <thead>

                        <tr>

                            <th class="collection-secction-checkbox">

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="collectionSelectAll"
                                       aria-label="Select all collections">

                            </th>

                            <th>

                                <a href="<?= collectionEscape(
                                    collectionPageUrl([
                                        'sort' => 'id',
                                        'direction' =>
                                            $sort === 'id' && $direction === 'ASC'
                                            ? 'desc' : 'asc',
                                        'page' => 1
                                    ])
                                ); ?>">

                                    ID

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th>

                                <a href="<?= collectionEscape(
                                    collectionPageUrl([
                                        'sort' => 'name',
                                        'direction' =>
                                            $sort === 'name' && $direction === 'ASC'
                                            ? 'desc' : 'asc',
                                        'page' => 1
                                    ])
                                ); ?>">

                                    Collection Name

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th>

                                <a href="<?= collectionEscape(
                                    collectionPageUrl([
                                        'sort' => 'code',
                                        'direction' =>
                                            $sort === 'code' && $direction === 'ASC'
                                            ? 'desc' : 'asc',
                                        'page' => 1
                                    ])
                                ); ?>">

                                    Code

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th class="text-end">

                                Action

                            </th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($collections)): ?>

                        <?php foreach ($collections as $collection): ?>

                            <tr>

                                <td>

                                    <input type="checkbox"
                                           class="form-check-input collection-row-checkbox"
                                           aria-label="Select collection"
                                           value="<?= (int)$collection['id']; ?>">

                                </td>

                                <td>

                                    <span class="collection-secction-id">

                                        #<?= (int)$collection['id']; ?>

                                    </span>

                                </td>

                                <td>

                                    <div class="collection-secction-name">

                                        <div class="collection-secction-row-icon">

                                            <i class="bi bi-collection"></i>

                                        </div>

                                        <span>

                                            <?= collectionEscape(
                                                $collection['collection_name']
                                            ); ?>

                                        </span>

                                    </div>

                                </td>

                                <td>

                                    <span class="collection-secction-code">

                                        <?= collectionEscape(
                                            $collection['code']
                                        ); ?>

                                    </span>

                                </td>

                                <td>

                                    <div class="collection-secction-actions">

                                        <!-- VIEW -->

                                        <a href="view-record.php?type=collection&amp;id=<?= (int)$collection['id']; ?>"
                                           class="collection-secction-view"
                                           title="View Collection"
                                           aria-label="View collection">

                                            <i class="bi bi-eye"></i>

                                        </a>


                                        <!-- EDIT -->

                                        <a href="edit-record.php?type=collection&amp;id=<?= (int)$collection['id']; ?>"
                                           class="collection-secction-edit"
                                           title="Edit Collection"
                                           aria-label="Edit collection">

                                            <i class="bi bi-pencil-square"></i>

                                        </a>


                                        <!-- DELETE -->

                                        <button type="button"
                                                class="collection-secction-delete"
                                                data-bs-toggle="modal"
                                                data-bs-target="#collectionDeleteModal"
                                                data-id="<?= (int)$collection['id']; ?>"
                                                data-name="<?= collectionEscape(
                                                    $collection['collection_name']
                                                ); ?>"
                                                title="Delete Collection"
                                                aria-label="Delete collection">

                                            <i class="bi bi-trash3"></i>

                                        </button>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <!-- EMPTY STATE -->

                        <tr>

                            <td colspan="5">

                                <div class="collection-secction-empty">

                                    <div class="collection-secction-empty-icon">

                                        <i class="bi bi-collection"></i>

                                    </div>

                                    <h3>

                                        <?= $search !== ''
                                            ? 'No matching collections'
                                            : 'No collections found'; ?>

                                    </h3>

                                    <p>

                                        <?= $search !== ''
                                            ? 'Try searching with a different name or code.'
                                            : 'Create your first collection to organize your products.'; ?>

                                    </p>

                                    <?php if ($search === ''): ?>

                                        <a href="edit-record.php?type=collection"
                                           class="collection-secction-empty-btn">

                                            <i class="bi bi-plus-lg"></i>

                                            Create Collection

                                        </a>

                                    <?php else: ?>

                                        <a href="collections.php"
                                           class="collection-secction-empty-btn">

                                            Clear Filters

                                        </a>

                                    <?php endif; ?>

                                </div>

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION FOOTER -->

            <div class="collection-secction-footer">

                <div class="collection-secction-footer-left">

                    <form method="GET"
                          action="collections.php"
                          class="collection-secction-limit">

                        <input type="hidden"
                               name="search"
                               value="<?= collectionEscape($search); ?>">

                        <input type="hidden"
                               name="sort"
                               value="<?= collectionEscape($sort); ?>">

                        <input type="hidden"
                               name="direction"
                               value="<?= strtolower($direction); ?>">

                        <label for="collectionLimit">

                            Show

                        </label>

                        <select name="limit"
                                id="collectionLimit"
                                class="form-select">

                            <?php foreach ($allowedLimits as $option): ?>

                                <option value="<?= $option; ?>"
                                    <?= $limit === $option ? 'selected' : ''; ?>>

                                    <?= $option; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </form>

                    <span class="collection-secction-results">

                        Showing

                        <?= $totalRecords > 0 ? $offset + 1 : 0; ?>

                        –

                        <?= min($offset + $limit, $totalRecords); ?>

                        of

                        <?= $totalRecords; ?>

                    </span>

                </div>


                <!-- PAGE NAVIGATION -->

                <div class="collection-secction-pagination">

                    <?php if ($page > 1): ?>

                        <a href="<?= collectionEscape(
                            collectionPageUrl(['page' => $page - 1])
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

                        <a href="<?= collectionEscape(
                            collectionPageUrl(['page' => $i])
                        ); ?>"
                           class="collection-secction-page-number
                           <?= $page === $i ? 'is-active' : ''; ?>">

                            <?= $i; ?>

                        </a>

                    <?php endfor; ?>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= collectionEscape(
                            collectionPageUrl(['page' => $page + 1])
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
         id="collectionDeleteModal"
         tabindex="-1"
         aria-labelledby="collectionDeleteTitle"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content collection-secction-modal">

                <div class="modal-body text-center p-4">

                    <div class="collection-secction-modal-icon">

                        <i class="bi bi-trash3"></i>

                    </div>

                    <h4 id="collectionDeleteTitle">

                        Delete Collection?

                    </h4>

                    <p>

                        Are you sure you want to delete

                        <strong id="deleteCollectionName"></strong>?

                    </p>

                    <p class="text-muted small">

                        Products will not be deleted.

                    </p>

                    <form action="delete-collection.php"
                          method="POST">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= collectionEscape(
                                   $_SESSION['csrf_token']
                               ); ?>">

                        <input type="hidden"
                               name="collection_id"
                               id="deleteCollectionId">

                        <div class="d-flex gap-3 mt-4">

                            <button type="button"
                                    class="btn btn-light flex-fill"
                                    data-bs-dismiss="modal">

                                Cancel

                            </button>

                            <button type="submit"
                                    class="btn btn-danger flex-fill">

                                Delete Collection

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

    const section = document.querySelector(
        '.collection-secction'
    );

    if (!section) return;


    /* SELECT ALL CHECKBOXES */

    const selectAll = section.querySelector(
        '#collectionSelectAll'
    );

    const rowCheckboxes = section.querySelectorAll(
        '.collection-row-checkbox'
    );

    if (selectAll) {

        selectAll.disabled = rowCheckboxes.length === 0;

        selectAll.addEventListener('change', function () {

            rowCheckboxes.forEach(function (checkbox) {

                checkbox.checked = selectAll.checked;

            });

            selectAll.indeterminate = false;

        });

    }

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


    /* CHANGE RECORDS PER PAGE */

    const limitSelect = section.querySelector(
        '#collectionLimit'
    );

    if (limitSelect) {

        limitSelect.addEventListener('change', function () {

            this.form.submit();

        });

    }


    /* DELETE CONFIRMATION MODAL */

    const deleteModal = section.querySelector(
        '#collectionDeleteModal'
    );

    if (deleteModal) {

        deleteModal.addEventListener(
            'show.bs.modal',
            function (event) {

                const button = event.relatedTarget;

                if (!button) return;

                const collectionId =
                    button.getAttribute('data-id');

                const collectionName =
                    button.getAttribute('data-name');

                section.querySelector(
                    '#deleteCollectionId'
                ).value = collectionId;

                section.querySelector(
                    '#deleteCollectionName'
                ).textContent = collectionName;

            }
        );

    }

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
