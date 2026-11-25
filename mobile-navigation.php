<?php
// Included by the authenticated page shell, after the desktop navigation.
if (!isset($role, $items)) return;
$mobileActive = $active;
$tabs = ['dashboard' => ['Dashboard', 'house', "$role.php?action=dashboard"]];
$notifications = ['Notifications', 'bell', "$role.php?action=notifications"];
$moreItems = [];
if ($role === 'admin') {
    $attendanceUrl = 'admin.php?action=reports';
    $historyUrl = $attendanceUrl.'&date='.date('Y-m-d', strtotime('yesterday'));
    $tabs['students'] = ['Student Management', $items['students'][1], 'admin.php?action=students'];
    $tabs['more'] = ['More', 'grid', '#more'];
    $tabs['notifications'] = $notifications;
    if ($active === 'update_student') $mobileActive = 'students';
    $isReportHistory = $active === 'reports' && ($_GET['date'] ?? date('Y-m-d')) !== date('Y-m-d');
    $moreItems = [
        ['Add Bus', $items['add_bus'][1], 'admin.php?action=add_bus', $active === 'add_bus'],
        ['Faculty Management', $items['faculty'][1], 'admin.php?action=faculty', in_array($active, ['faculty', 'update_faculty'], true)],
        ['Bus Attendance', 'check2-square', $attendanceUrl, $active === 'reports' && !$isReportHistory],
        ['Attendance History', 'clock-history', $historyUrl, $isReportHistory],
        ['Synchronize Students', $items['sync_students'][1], 'admin.php?action=sync_students', in_array($active, ['sync_students', 'inspect'], true)],
    ];
    $activeMore = null;
    foreach ($moreItems as $moreItem) {
        if ($moreItem[3]) {
            $activeMore = $moreItem;
            break;
        }
    }
    if ($activeMore) $mobileActive = 'more';
} else {
    $tabs['attendance'] = ['Bus Attendance', 'bus-front', 'staff.php?action=attendance'];
    $tabs['history'] = ['Attendance History', 'clock-history', 'staff.php?action=history'];
    $tabs['notifications'] = $notifications;
}
$tabs += [
    'profile' => ['Profile', 'person', '#profile'],
];
?>
<nav class="mobile-dock" aria-label="Mobile navigation" data-page="<?=e($mobileActive)?>">
<?php foreach ($tabs as $key => [$label, $icon, $url]): ?>
    <?php if ($key === 'more'):
        $moreTriggerLabel = $activeMore ? $activeMore[0] : $label;
        $moreTriggerIcon = $activeMore ? $activeMore[1] : $icon;
        $moreClasses = 'mobile-dock-more' . ($activeMore ? ' has-active-destination' : '');
        $moreAriaLabel = $activeMore ? $activeMore[0] . ' (More menu)' : $label;
    ?>
    <button type="button" class="<?=e($moreClasses)?>" data-tab="more" data-default-label="<?=e($label)?>" data-default-icon="<?=e($icon)?>" data-active-label="<?=e($activeMore ? $activeMore[0] : '')?>" data-active-icon="<?=e($activeMore ? $activeMore[1] : '')?>" aria-label="<?=e($moreAriaLabel)?>" aria-expanded="false" aria-haspopup="menu" aria-controls="mobile-more-menu" <?=$mobileActive === 'more' ? 'aria-current="page"' : ''?>>
        <i class="bi bi-<?=e($moreTriggerIcon)?>" aria-hidden="true"></i>
        <span aria-hidden="true"><?=e($moreTriggerLabel)?></span>
    </button>
    <?php else: ?>
    <a href="<?=e($url)?>" data-tab="<?=$key?>" aria-label="<?=e($label)?>" <?=$mobileActive === $key ? 'aria-current="page"' : ''?>>
        <i class="bi bi-<?=$icon?>" aria-hidden="true"></i>
        <span aria-hidden="true"><?=$key === 'notifications' ? 'Notifi<wbr>cations' : e($label)?></span>
    </a>
    <?php endif; ?>
<?php endforeach; ?>
</nav>
<?php if ($moreItems): ?>
<div class="radial-backdrop" id="mobile-more-backdrop" hidden></div>
<div class="radial-menu" id="mobile-more-menu" role="menu" aria-label="More navigation" hidden>
    <div class="radial-arc" aria-hidden="true"></div>
    <div class="radial-items">
        <?php foreach ($moreItems as $index => [$label, $icon, $url, $isCurrent]): ?>
        <a class="radial-item<?= $isCurrent ? ' active' : '' ?>" role="menuitem" href="<?=e($url)?>" data-label="<?=e($label)?>" data-icon="<?=e($icon)?>" style="--i: <?=$index?>;"<?=$isCurrent ? ' aria-current="page"' : ''?>>
            <span class="radial-icon"><i class="bi bi-<?=e($icon)?>" aria-hidden="true"></i></span>
            <span class="radial-label"><?=e($label)?></span>
        </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
<section class="mobile-screen" id="profile" aria-labelledby="profile-heading">
    <h1 id="profile-heading" class="heading-4" tabindex="-1">Profile</h1>
    <dl class="panel">
        <?php if (!empty($_SESSION['faculty_name'])): ?><dt>Name</dt><dd><?=e($_SESSION['faculty_name'])?></dd><?php endif; ?>
        <dt><?=$role === 'staff' ? 'Faculty ID' : 'Username'?></dt><dd><?=e($_SESSION['username'])?></dd>
        <dt>Role</dt><dd><?=$role === 'staff' ? 'Faculty / Staff' : 'Administrator'?></dd>
    </dl>
    <?php if ($role === 'admin'): ?><nav class="panel" aria-label="Administration">
        <a href="admin.php?action=faculty"><?=e($items['faculty'][0])?></a>
        <a href="<?=e($attendanceUrl)?>">Bus Attendance</a>
        <a href="<?=e($historyUrl)?>">Attendance History</a>
        <a href="admin.php?action=sync_students"><?=e($items['sync_students'][0])?></a>
    </nav><?php endif; ?>
    <div class="panel mobile-theme-setting"><span>Light / Dark mode</span></div>
    <div class="profile-logout"></div>
</section>
