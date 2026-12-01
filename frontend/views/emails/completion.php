<?php /** @var array $a  @var string $reviewUrl  @var bool $hasAccount */ ?>
<div style="text-align:center;margin:0 0 20px;">
    <?= email_img('hd-check', 44, 'Service completed', 'margin:0 auto;') ?>
    <h1 style="font-family:Georgia,'Times New Roman',serif;font-size:26px;line-height:1.25;color:#3B2B29;margin:8px 0 4px;">Service Completed!</h1>
    <p style="margin:0;color:#5B4A48;">Hi <strong><?= e($a['customer']) ?></strong>,</p>
    <p style="margin:4px 0 0;color:#5B4A48;">Your salon service has been successfully completed.<br>We hope you love your new look!</p>
</div>
<?php require __DIR__ . '/_details.php'; ?>
<?php if ($hasAccount && $reviewUrl !== ''): ?>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0 0;background:#FDEDEE;border-radius:14px;">
        <tr>
            <td align="center" style="padding:20px 16px 18px;">
                <h2 style="font-family:Georgia,'Times New Roman',serif;font-size:20px;line-height:1.3;color:#3B2B29;margin:0;">How was your experience?</h2>
                <p style="margin:4px 0 8px;color:#76625E;font-size:14px;">We'd love to hear your feedback!</p>
                <p aria-label="Rate your experience on the review page" style="font-size:30px;letter-spacing:5px;color:#D5797D;margin:0 0 12px;">☆ ☆ ☆ ☆ ☆</p>
                <?php $btnUrl = $reviewUrl; $btnLabel = 'Leave a Review'; require __DIR__ . '/_button.php'; ?>
            </td>
        </tr>
    </table>
<?php endif; ?>
