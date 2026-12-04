<?php
function renderCouponCondition(string $index, array $condition): void
{
    $prefix = 'conditions[' . $index . ']';
    ?>
    <div class="row g-2 align-items-end mb-3" data-condition-row>
        <label class="col-sm-3">Field
            <select class="form-select" name="<?= $prefix ?>[key]">
                <?php foreach (['product' => 'Product', 'category' => 'Category', 'sku' => 'SKU'] as $value => $label): ?>
                    <option value="<?= $value ?>" <?= ($condition['key'] ?? '') === $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="col-sm-3">Operator
            <select class="form-select" name="<?= $prefix ?>[operator]">
                <option value="equals">Equals</option>
                <option value="not_equals" <?= ($condition['operator'] ?? '') === 'not_equals' ? 'selected' : '' ?>>Does not equal</option>
            </select>
        </label>
        <label class="col-sm-3">Value
            <input class="form-control" name="<?= $prefix ?>[value]" value="<?= headerEscape($condition['value'] ?? '') ?>" maxlength="255" required>
        </label>
        <label class="col-sm-2">Minimum quantity
            <input class="form-control" type="number" name="<?= $prefix ?>[minimum_quantity]"
                   value="<?= headerEscape($condition['minimum_quantity'] ?? 1) ?>" min="1" required>
        </label>
        <div class="col-sm-1">
            <button class="btn btn-outline-danger" type="button" data-remove-condition aria-label="Remove condition">&times;</button>
        </div>
    </div>
    <?php
}
?>
<fieldset class="mt-4">
    <legend class="h5">Product conditions</legend>
    <div id="record-condition-rows">
        <?php foreach ($couponConditions as $index => $condition): ?>
            <?php renderCouponCondition((string) $index, $condition); ?>
        <?php endforeach; ?>
    </div>
    <button type="button" class="btn btn-outline-secondary" id="record-add-condition">Add condition</button>
    <template id="record-condition-template"><?php renderCouponCondition('__index__', []); ?></template>
</fieldset>
<fieldset class="mt-4">
    <legend class="h5">Customer groups</legend>
    <?php foreach ($couponGroups as $groupId => $groupName): ?>
        <label class="form-check">
            <input class="form-check-input" type="checkbox" name="customer_groups[]" value="<?= (int) $groupId ?>"
                   <?= in_array((int) $groupId, $assignedGroups, true) ? 'checked' : '' ?>>
            <span class="form-check-label"><?= headerEscape($groupName) ?></span>
        </label>
    <?php endforeach; ?>
</fieldset>
<script>
    (() => {
        const rows = document.getElementById('record-condition-rows');
        const template = document.getElementById('record-condition-template');
        let nextIndex = rows.children.length;

        document.getElementById('record-add-condition').addEventListener('click', () => {
            const row = template.content.cloneNode(true);
            row.querySelectorAll('[name]').forEach(field => {
                field.name = field.name.replace('__index__', nextIndex);
            });
            nextIndex++;
            rows.append(row);
            rows.lastElementChild.querySelector('input').focus();
        });
        rows.addEventListener('click', event => {
            const remove = event.target.closest('[data-remove-condition]');
            if (remove) {
                remove.closest('[data-condition-row]').remove();
            }
        });
    })();
</script>
