<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once 'includes/db.php';

if (empty($_SESSION['admin_id'])) {
    http_response_code(403);
    exit('Unauthorized access.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function newAttributeEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* FETCH ATTRIBUTE GROUPS */

$stmt = $pdo->query("
    SELECT group_name
    FROM attribute_groups
    ORDER BY group_name ASC
");

$attributeGroups = $stmt->fetchAll(PDO::FETCH_COLUMN);

require __DIR__ . '/header.php';
?>

<section class="new-attributes-section">

    <div class="container-fluid">

        <!-- PAGE HEADER -->

        <div class="new-attributes-header">

            <a href="attributes.php"
               class="new-attributes-back"
               aria-label="Back to attributes">

                <i class="bi bi-arrow-left"></i>

            </a>

            <div>

                <span class="new-attributes-breadcrumb">
                    CATALOG / ATTRIBUTES / CREATE
                </span>

                <h1>Create a new attribute</h1>

                <p>
                    Configure product specifications and settings.
                </p>

            </div>

        </div>


        <!-- ERROR MESSAGE -->

        <?php if (!empty($_SESSION['error'])): ?>

            <div class="alert alert-danger">

                <?= newAttributeEscape($_SESSION['error']); ?>

            </div>

            <?php unset($_SESSION['error']); ?>

        <?php endif; ?>


        <!-- ATTRIBUTE FORM -->

        <form action="save-attribute.php"
              method="POST"
              id="newAttributeForm">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= newAttributeEscape(
                       $_SESSION['csrf_token']
                   ); ?>">

            <div class="row g-4 align-items-start">


                <!-- LEFT SIDE GENERAL INFORMATION -->

                <div class="col-lg-8">

                    <div class="new-attributes-card">

                        <div class="new-attributes-card-header">

                            <div class="new-attributes-icon">

                                <i class="bi bi-sliders"></i>

                            </div>

                            <div>

                                <h2>General Information</h2>

                                <p>
                                    Manage the general information
                                    of the attribute.
                                </p>

                            </div>

                        </div>


                        <div class="new-attributes-card-body">


                            <!-- ATTRIBUTE NAME -->

                            <div class="mb-4">

                                <label for="attributeName"
                                       class="form-label">

                                    Name <span>*</span>

                                </label>

                                <input type="text"
                                       name="attribute_name"
                                       id="attributeName"
                                       class="form-control"
                                       placeholder="Enter attribute name"
                                       maxlength="255"
                                       required>

                            </div>


                            <!-- ATTRIBUTE CODE -->

                            <div class="mb-4">

                                <label for="attributeCode"
                                       class="form-label">

                                    Code <span>*</span>

                                    <i class="bi bi-info-circle"
                                       title="Unique attribute identifier">
                                    </i>

                                </label>

                                <input type="text"
                                       name="attribute_code"
                                       id="attributeCode"
                                       class="form-control"
                                       placeholder="Enter attribute code"
                                       maxlength="150"
                                       pattern="[a-z0-9_]+"
                                       required>

                                <small class="new-attributes-help">

                                    Use lowercase letters, numbers
                                    and underscores only.

                                </small>

                            </div>


                            <!-- ATTRIBUTE TYPE -->

                            <div class="mb-4">

                                <label class="form-label">

                                    Type <span>*</span>

                                </label>

                                <?php

                                $types = [

                                    'text' => 'Text',
                                    'select' => 'Select',
                                    'multiselect' => 'Multiselect',
                                    'textarea' => 'Textarea'

                                ];

                                ?>

                                <?php foreach ($types as $value => $label): ?>

                                    <div class="form-check">

                                        <input class="form-check-input attribute-type"
                                               type="radio"
                                               name="attribute_type"
                                               id="type_<?= $value; ?>"
                                               value="<?= $value; ?>"
                                               <?= $value === 'text'
                                                   ? 'checked' : ''; ?>
                                               required>

                                        <label class="form-check-label"
                                               for="type_<?= $value; ?>">

                                            <?= $label; ?>

                                        </label>

                                    </div>

                                <?php endforeach; ?>

                            </div>


                            <!-- DYNAMIC ATTRIBUTE OPTIONS -->

                            <div id="attributeOptionsSection"
                                 class="new-attributes-options d-none">

                                <div class="new-attributes-options-header">

                                    <div>

                                        <h3>Attribute Options</h3>

                                        <p>
                                            Add the available values
                                            for this attribute.
                                        </p>

                                    </div>

                                    <button type="button"
                                            class="new-attributes-option-btn"
                                            id="addAttributeOption">

                                        <i class="bi bi-plus-lg"></i>

                                        Add Option

                                    </button>

                                </div>

                                <div id="attributeOptionsContainer"></div>

                            </div>


                            <!-- ATTRIBUTE GROUP -->

                            <div class="mt-4">

                                <label for="attributeGroup"
                                       class="form-label">

                                    Select groups the attribute belongs to

                                </label>

                                <div class="row g-3">

                                    <div class="col-md-6">

                                        <select name="group_name"
                                                id="attributeGroup"
                                                class="form-select"
                                                required>

                                            <?php foreach (
                                                $attributeGroups as $group
                                            ): ?>

                                                <option value="<?= newAttributeEscape($group); ?>"
                                                    <?= $group === 'Default'
                                                        ? 'selected' : ''; ?>>

                                                    <?= newAttributeEscape($group); ?>

                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                    </div>

                                    <div class="col-md-6">

                                        <div class="new-attributes-group-input">

                                            <input type="text"
                                                   id="newAttributeGroup"
                                                   class="form-control"
                                                   maxlength="150"
                                                   placeholder="Create a new group">

                                            <button type="button"
                                                    id="addAttributeGroup"
                                                    aria-label="Add new group">

                                                <i class="bi bi-plus-circle"></i>

                                            </button>

                                        </div>

                                    </div>

                                </div>

                                <small class="new-attributes-help">

                                    Select an existing group or
                                    create a new attribute group.

                                </small>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- RIGHT SIDE SETTINGS -->

                <div class="col-lg-4">

                    <div class="new-attributes-card">

                        <div class="new-attributes-card-header">

                            <div class="new-attributes-icon">

                                <i class="bi bi-gear"></i>

                            </div>

                            <div>

                                <h2>Settings</h2>

                                <p>
                                    Manage attribute configuration.
                                </p>

                            </div>

                        </div>

                        <?php

                        $settings = [

                            'is_required' => [
                                'label' => 'Is Required?',
                                'default' => 1,
                                'help' => 'Make this attribute mandatory.'
                            ],

                            'is_filterable' => [
                                'label' => 'Is Filterable?',
                                'default' => 0,
                                'help' => 'Allow filtering by this attribute.'
                            ],

                            'display_on_frontend' => [
                                'label' => 'Display on Frontend?',
                                'default' => 0,
                                'help' => 'Show this attribute on product pages.'
                            ]

                        ];

                        ?>

                        <?php foreach ($settings as $key => $setting): ?>

                            <div class="new-attributes-setting">

                                <label class="form-label">

                                    <?= $setting['label']; ?>

                                    <span>*</span>

                                </label>

                                <?php foreach ([0 => 'No', 1 => 'Yes'] as $value => $label): ?>

                                    <div class="form-check">

                                        <input type="radio"
                                               class="form-check-input"
                                               name="<?= $key; ?>"
                                               id="<?= $key . '_' . $value; ?>"
                                               value="<?= $value; ?>"
                                               <?= $setting['default'] === $value
                                                   ? 'checked' : ''; ?>
                                               required>

                                        <label class="form-check-label"
                                               for="<?= $key . '_' . $value; ?>">

                                            <?= $label; ?>

                                        </label>

                                    </div>

                                <?php endforeach; ?>

                                <small class="new-attributes-help">

                                    <?= $setting['help']; ?>

                                </small>

                            </div>

                        <?php endforeach; ?>


                        <!-- SORT ORDER -->

                        <div class="new-attributes-setting">

                            <label for="attributeSortOrder"
                                   class="form-label">

                                Sort Order <span>*</span>

                            </label>

                            <input type="number"
                                   name="sort_order"
                                   id="attributeSortOrder"
                                   class="form-control"
                                   placeholder="Sort order"
                                   value="0"
                                   min="0"
                                   max="2147483647"
                                   required>

                            <small class="new-attributes-help">

                                Lower numbers appear first.

                            </small>

                        </div>

                    </div>

                </div>

            </div>


            <!-- FORM FOOTER -->

            <div class="new-attributes-footer">

                <a href="attributes.php"
                   class="new-attributes-cancel">

                    <i class="bi bi-x-lg"></i>

                    Cancel

                </a>

                <button type="submit"
                        class="new-attributes-save">

                    <i class="bi bi-check2-circle"></i>

                    Save Attribute

                </button>

            </div>

        </form>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {

    const section = document.querySelector(
        '.new-attributes-section'
    );

    if (!section) return;

    const nameInput = section.querySelector('#attributeName');
    const codeInput = section.querySelector('#attributeCode');

    let manualCode = false;


    /* AUTOMATIC ATTRIBUTE CODE */

    codeInput.addEventListener('input', function () {

        manualCode = this.value.length > 0;

    });

    nameInput.addEventListener('input', function () {

        if (manualCode) return;

        codeInput.value = this.value
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .slice(0, 150);

    });


    /* ATTRIBUTE OPTIONS */

    const typeInputs = section.querySelectorAll('.attribute-type');

    const optionsSection = section.querySelector(
        '#attributeOptionsSection'
    );

    const optionsContainer = section.querySelector(
        '#attributeOptionsContainer'
    );

    const addOptionButton = section.querySelector(
        '#addAttributeOption'
    );


    function addOption() {

        const row = document.createElement('div');

        row.className = 'new-attributes-option-row';

        row.innerHTML = `

            <input type="text"
                   name="options[]"
                   class="form-control"
                   placeholder="Enter option value"
                   maxlength="255"
                   aria-label="Attribute option"
                   required>

            <button type="button"
                    class="new-attributes-option-remove"
                    aria-label="Remove option">

                <i class="bi bi-trash3"></i>

            </button>

        `;

        optionsContainer.appendChild(row);

        row.querySelector('button').addEventListener(
            'click',
            function () {

                row.remove();

                if (!optionsContainer.children.length) {

                    addOption();

                }

            }
        );

    }


    function updateAttributeType() {

        const selected = section.querySelector(
            'input[name="attribute_type"]:checked'
        );

        const showOptions = selected && (
            selected.value === 'select' ||
            selected.value === 'multiselect'
        );

        optionsSection.classList.toggle(
            'd-none',
            !showOptions
        );

        if (showOptions && !optionsContainer.children.length) {

            addOption();

        }

        optionsContainer.querySelectorAll('input').forEach(
            function (input) {

                input.disabled = !showOptions;
                input.required = showOptions;

            }
        );

    }

    typeInputs.forEach(function (input) {

        input.addEventListener(
            'change',
            updateAttributeType
        );

    });

    addOptionButton.addEventListener('click', addOption);

    updateAttributeType();


    /* CREATE NEW ATTRIBUTE GROUP */

    const groupInput = section.querySelector(
        '#newAttributeGroup'
    );

    const groupSelect = section.querySelector(
        '#attributeGroup'
    );

    const addGroupButton = section.querySelector(
        '#addAttributeGroup'
    );


    function addGroup() {

        const groupName = groupInput.value.trim();

        if (!groupName) {

            groupInput.focus();

            return;

        }

        const existingGroup = Array.from(
            groupSelect.options
        ).find(function (option) {

            return option.value.toLowerCase() ===
                   groupName.toLowerCase();

        });

        if (existingGroup) {

            groupSelect.value = existingGroup.value;

        } else {

            const option = new Option(
                groupName,
                groupName,
                true,
                true
            );

            groupSelect.add(option);

        }

        groupInput.value = '';

    }

    addGroupButton.addEventListener('click', addGroup);

    groupInput.addEventListener('keydown', function (event) {

        if (event.key === 'Enter') {

            event.preventDefault();

            addGroup();

        }

    });

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
