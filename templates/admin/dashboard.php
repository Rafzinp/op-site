<div class="stats">
<a href="/admin/quotes?status=Pending"><b data-pending><?= (int) $pending ?></b>Pending quote requests</a>
<a href="/admin/messages?unread=1"><b data-unread><?= (int) $unread ?></b>Unread messages</a>
<a href="/admin"><b data-failed><?= (int) $failed ?></b>Emails that failed</a>
</div>
<?php if ($failed): ?><form method="post" action="/admin/mail/retry" style="margin-top:16px"><?= csrf_field($app) ?><p class="err">Some emails could not be sent. Check the mail settings, then retry. The requests themselves are saved.</p><button style="margin-top:10px">Retry failed emails</button></form><?php endif ?>
