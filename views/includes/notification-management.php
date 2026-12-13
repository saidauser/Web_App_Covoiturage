<?php
if (!function_exists('driverNotificationEscape')) {
    function driverNotificationEscape($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$filterQuery = [
    'status' => $status,
    'sort' => $sort,
    'q' => $search,
    'type' => $type,
];
$statusLabels = [
    'all' => 'Toutes',
    'unread' => 'Non lues',
    'read' => 'Lues',
];
$typeLabels = [
    'alerte' => 'Alerte',
    'offre' => 'Offre',
    'rappel' => 'Rappel',
    'annulation' => 'Annulation',
];
$flashType = ($flash['type'] ?? '') === 'error'
    ? 'danger'
    : (($flash['type'] ?? '') === 'success' ? 'success' : 'info');

require_once __DIR__ . '/header.php';
?>

<script>document.title = 'Mes notifications | InDrive Covoiturage';</script>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="text-success fw-bold small"><?= driverNotificationEscape($notificationAreaLabel) ?></span>
            <h1 class="h2 mb-1">Mes notifications</h1>
            <p class="text-secondary mb-0"><?= driverNotificationEscape($notificationPageDescription) ?></p>
        </div>
        <a class="btn btn-outline-secondary" href="<?= driverNotificationEscape($notificationBackUrl) ?>">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> <?= driverNotificationEscape($notificationBackLabel) ?>
        </a>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= driverNotificationEscape($flashType) ?>" role="alert">
            <?= driverNotificationEscape($flash['message'] ?? '') ?>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="get" action="<?= driverNotificationEscape($pageUrl) ?>">
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-lg-4">
                        <label class="form-label" for="notification-search">Rechercher</label>
                        <input
                            class="form-control"
                            id="notification-search"
                            type="search"
                            name="q"
                            maxlength="100"
                            value="<?= driverNotificationEscape($search) ?>"
                            placeholder="Titre ou contenu"
                        >
                    </div>
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="notification-status">État</label>
                        <select class="form-select" id="notification-status" name="status">
                            <?php foreach ($statusLabels as $value => $label): ?>
                                <option value="<?= driverNotificationEscape($value) ?>" <?= $status === $value ? 'selected' : '' ?>>
                                    <?= driverNotificationEscape($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="notification-type">Type</label>
                        <select class="form-select" id="notification-type" name="type">
                            <option value="">Tous les types</option>
                            <?php foreach ($types as $availableType): ?>
                                <option value="<?= driverNotificationEscape($availableType) ?>" <?= $type === $availableType ? 'selected' : '' ?>>
                                    <?= driverNotificationEscape($typeLabels[$availableType] ?? ucfirst((string) $availableType)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="notification-sort">Trier par date</label>
                        <select class="form-select" id="notification-sort" name="sort">
                            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Plus récentes</option>
                            <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Plus anciennes</option>
                        </select>
                    </div>
                    <div class="col-6 col-lg-2 d-grid">
                        <button class="btn btn-success" type="submit">
                            <i class="bi bi-search" aria-hidden="true"></i> Appliquer
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <p class="text-secondary mb-0">
            <?= (int) $totalNotifications ?> notification<?= $totalNotifications === 1 ? '' : 's' ?>
            <?php if ($status !== 'all'): ?> · <?= driverNotificationEscape($statusLabels[$status]) ?><?php endif; ?>
            <?php if ($search !== ''): ?> · recherche « <?= driverNotificationEscape($search) ?> »<?php endif; ?>
        </p>
        <?php if ($unreadCount > 0): ?>
            <form method="post" action="<?= driverNotificationEscape($pageUrl) ?>">
                <input type="hidden" name="csrf_token" value="<?= driverNotificationEscape($csrf) ?>">
                <input type="hidden" name="action" value="mark_all_read">
                <?php foreach ($filterQuery as $key => $value): ?>
                    <input type="hidden" name="filter_<?= driverNotificationEscape($key) ?>" value="<?= driverNotificationEscape($value) ?>">
                <?php endforeach; ?>
                <input type="hidden" name="filter_page" value="<?= (int) $page ?>">
                <button class="btn btn-sm btn-outline-success" type="submit">
                    <i class="bi bi-check2-all" aria-hidden="true"></i> Tout marquer comme lu
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (empty($notificationsForPage)): ?>
        <div class="card border-0 shadow-sm p-4 text-center">
            <i class="bi bi-bell-slash fs-1 text-success" aria-hidden="true"></i>
            <h2 class="h5 mt-2">Aucune notification trouvée</h2>
            <p class="text-secondary mb-0">Essayez de modifier les filtres ou la recherche.</p>
        </div>
    <?php else: ?>
        <div class="d-flex flex-column gap-3">
            <?php foreach ($notificationsForPage as $notification): ?>
                <?php
                $createdAt = strtotime((string) $notification['created_at']);
                $isRead = (int) $notification['is_read'] === 1;
                ?>
                <article class="card border-0 shadow-sm <?= $isRead ? '' : 'border-start border-4 border-success' ?>">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between gap-3">
                            <div class="flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                    <h2 class="h5 mb-0"><?= driverNotificationEscape($notification['titre']) ?></h2>
                                    <span class="badge rounded-pill text-bg-light">
                                        <?= driverNotificationEscape($typeLabels[$notification['type_notification']] ?? ucfirst((string) $notification['type_notification'])) ?>
                                    </span>
                                    <span class="badge rounded-pill <?= $isRead ? 'text-bg-secondary' : 'text-bg-success' ?>">
                                        <?= $isRead ? 'Lue' : 'Non lue' ?>
                                    </span>
                                </div>
                                <p class="mb-2 text-secondary"><?= nl2br(driverNotificationEscape($notification['message'])) ?></p>
                                <time class="small text-muted" datetime="<?= driverNotificationEscape($notification['created_at']) ?>">
                                    <i class="bi bi-clock" aria-hidden="true"></i>
                                    <?= $createdAt ? driverNotificationEscape(date('d/m/Y à H:i', $createdAt)) : 'Date inconnue' ?>
                                </time>
                            </div>
                            <div class="d-flex align-items-start gap-2">
                                <?php if (!$isRead): ?>
                                    <form method="post" action="<?= driverNotificationEscape($pageUrl) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= driverNotificationEscape($csrf) ?>">
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                                        <?php foreach ($filterQuery as $key => $value): ?>
                                            <input type="hidden" name="filter_<?= driverNotificationEscape($key) ?>" value="<?= driverNotificationEscape($value) ?>">
                                        <?php endforeach; ?>
                                        <input type="hidden" name="filter_page" value="<?= (int) $page ?>">
                                        <button class="btn btn-sm btn-outline-success" type="submit" aria-label="Marquer comme lue">
                                            <i class="bi bi-check2" aria-hidden="true"></i>
                                            <span class="d-none d-md-inline">Marquer comme lue</span>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <form
                                    method="post"
                                    action="<?= driverNotificationEscape($pageUrl) ?>"
                                    onsubmit="return confirm('Supprimer cette notification ?');"
                                >
                                    <input type="hidden" name="csrf_token" value="<?= driverNotificationEscape($csrf) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                                    <?php foreach ($filterQuery as $key => $value): ?>
                                        <input type="hidden" name="filter_<?= driverNotificationEscape($key) ?>" value="<?= driverNotificationEscape($value) ?>">
                                    <?php endforeach; ?>
                                    <input type="hidden" name="filter_page" value="<?= (int) $page ?>">
                                    <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Supprimer la notification">
                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                        <span class="d-none d-md-inline">Supprimer</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <?php
            $visiblePages = array_values(array_unique(array_filter([
                1,
                $page - 1,
                $page,
                $page + 1,
                $totalPages,
            ], static function (int $number) use ($totalPages): bool {
                return $number >= 1 && $number <= $totalPages;
            })));
            sort($visiblePages);
            ?>
            <nav class="mt-4" aria-label="Pagination des notifications">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <?php if ($page > 1): ?>
                            <a class="page-link" href="<?= driverNotificationEscape($pageUrl . '?' . http_build_query($filterQuery + ['page' => $page - 1])) ?>" aria-label="Page précédente">Précédente</a>
                        <?php else: ?>
                            <span class="page-link">Précédente</span>
                        <?php endif; ?>
                    </li>
                    <?php $previousPage = 0; ?>
                    <?php foreach ($visiblePages as $pageNumber): ?>
                        <?php if ($previousPage > 0 && $pageNumber - $previousPage > 1): ?>
                            <li class="page-item disabled" aria-hidden="true"><span class="page-link">…</span></li>
                        <?php endif; ?>
                        <?php $pageLink = $pageUrl . '?' . http_build_query($filterQuery + ['page' => $pageNumber]); ?>
                        <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= driverNotificationEscape($pageLink) ?>" <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>>
                                <?= $pageNumber ?>
                            </a>
                        </li>
                        <?php $previousPage = $pageNumber; ?>
                    <?php endforeach; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <?php if ($page < $totalPages): ?>
                            <a class="page-link" href="<?= driverNotificationEscape($pageUrl . '?' . http_build_query($filterQuery + ['page' => $page + 1])) ?>" aria-label="Page suivante">Suivante</a>
                        <?php else: ?>
                            <span class="page-link">Suivante</span>
                        <?php endif; ?>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
