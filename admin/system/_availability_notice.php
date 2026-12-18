<?php if (isset($sm) && !$sm->isDatabaseAvailable()): ?>
<div role="status" style="margin:0 0 16px;padding:13px 16px;border:1px solid #FCD34D;border-radius:10px;background:#FFFBEB;color:#92400E;font-size:13px;line-height:1.5;">
    <strong>Database data is unavailable.</strong> This page cannot confirm saved settings, job states, migration history, or persisted changes. Values shown as empty or unknown are not confirmed production values.
</div>
<?php endif; ?>
