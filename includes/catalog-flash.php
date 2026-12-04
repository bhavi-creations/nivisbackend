<?php foreach (['success' => 'success', 'error' => 'danger'] as $statusKey => $style): ?>
    <?php if (!empty($_SESSION[$statusKey])): ?>
        <p class="alert alert-<?= $style ?> mt-3" role="<?= $statusKey === 'error' ? 'alert' : 'status' ?>">
            <?= htmlspecialchars($_SESSION[$statusKey], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
        </p>
        <?php unset($_SESSION[$statusKey]); ?>
    <?php endif; ?>
<?php endforeach; ?>
