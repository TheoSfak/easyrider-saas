<?php
/**
 * EasyRide - Shared subscription payment-history modal.
 * Include-only partial: caller must set $paymentHistoryRows, $paymentHistoryModalId,
 * $paymentReceiptModalId, $paymentHistoryTitle before including this file.
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

$paymentHistoryRows = is_array($paymentHistoryRows ?? null) ? $paymentHistoryRows : [];
$paymentHistoryTotal = array_reduce(
    $paymentHistoryRows,
    static fn(float $sum, array $row): float => $sum + ($row['amount'] !== null ? (float)$row['amount'] : 0.0),
    0.0
);
?>
<div class="modal fade" id="<?= h($paymentHistoryModalId) ?>" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-clock-history me-2"></i><?= h($paymentHistoryTitle) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-3">
                    <?= count($paymentHistoryRows) ?> <?= _t(count($paymentHistoryRows) === 1 ? 'payment' : 'payments', 'πληρωμ' . (count($paymentHistoryRows) === 1 ? 'ή' : 'ές')) ?>,
                    <?= _t('total', 'σύνολο') ?> <strong><?= number_format($paymentHistoryTotal, 2) ?>€</strong>
                </p>
                <?php if (empty($paymentHistoryRows)): ?>
                <div class="alert alert-light mb-0"><?= _t('No payments recorded.', 'Δεν υπάρχουν καταχωρημένες πληρωμές.') ?></div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th><?= _t('Payment', 'Πληρωμή') ?></th>
                                <th><?= _t('Coverage until', 'Κάλυψη έως') ?></th>
                                <th><?= _t('Years', 'Έτη') ?></th>
                                <th><?= _t('Amount', 'Ποσό') ?></th>
                                <th><?= _t('Method', 'Τρόπος') ?></th>
                                <th><?= _t('Receipt No.', 'Αρ. απόδειξης') ?></th>
                                <th><?= _t('Receipt', 'Απόδειξη') ?></th>
                                <th><?= _t('Notes', 'Σημειώσεις') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($paymentHistoryRows as $row): ?>
                            <tr>
                                <td><?= h(formatDate($row['payment_date'])) ?></td>
                                <td><?= h(formatDate($row['expiry_date'])) ?></td>
                                <td><?= (int)$row['coverage_years'] ?></td>
                                <td><?= $row['amount'] !== null ? number_format((float)$row['amount'], 2) . '€' : '—' ?></td>
                                <td><?= h($row['payment_method'] ?? '—') ?></td>
                                <td><?= h($row['receipt_number'] ?? '—') ?></td>
                                <td>
                                    <?php if (!empty($row['receipt_stored_name'])): ?>
                                    <a href="#" class="btn btn-sm btn-outline-secondary"
                                       onclick="document.getElementById('<?= h($paymentReceiptModalId) ?>Frame').src='subscription-receipt.php?id=<?= (int)$row['id'] ?>';
                                                new bootstrap.Modal(document.getElementById('<?= h($paymentReceiptModalId) ?>')).show(); return false;">
                                        <i class="bi bi-file-earmark-image"></i>
                                    </a>
                                    <?php else: ?>
                                    <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= h($row['notes'] ?? '') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="<?= h($paymentReceiptModalId) ?>" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-receipt me-2"></i><?= _t('Receipt', 'Απόδειξη') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="<?= h($paymentReceiptModalId) ?>Frame" src="" style="width:100%;height:70vh;border:0;"></iframe>
            </div>
        </div>
    </div>
</div>
