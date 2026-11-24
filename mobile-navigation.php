<?php
// Included by the authenticated page shell, after the desktop navigation.
if (!isset($role, $items)) return;
$mobileActive = $active;
$attendanceUrl = "$role.php?action=attendance";
$historyUrl = "$role.php?action=history";
if ($role === 'admin') {
    $attendanceUrl = 'admin.php?action=reports';
    $historyUrl = $attendanceUrl.'&date='.date('Y-m-d', strtotime('yesterday'));
    if ($active === 'reports') {
        $mobileActive = ($_GET['date'] ?? date('Y-m-d')) === date('Y-m-d') ? 'attendance' : 'history';
    }
}
$tabs = [
    'dashboard' => ['Dashboard', 'house', "$role.php?action=dashboard"],
    'attendance' => ['Bus Attendance', 'bus-front', $attendanceUrl],
    'history' => ['Attendance History', 'clock-history', $historyUrl],
    'notifications' => ['Notifications', 'bell', "$role.php?action=notifications"],
    'profile' => ['Profile', 'person', '#profile'],
    'settings' => ['Settings', 'gear', '#settings'],
];
?>
<nav class="mobile-dock" aria-label="Mobile navigation" data-page="<?=e($mobileActive)?>">
<?php foreach ($tabs as $key => [$label, $icon, $url]): ?>
    <a href="<?=e($url)?>" data-tab="<?=$key?>" aria-label="<?=e($label)?>" <?=$mobileActive === $key ? 'aria-current="page"' : ''?>>
        <i class="bi bi-<?=$icon?>" aria-hidden="true"></i>
        <span aria-hidden="true"><?=$key === 'notifications' ? 'Notifi<wbr>cations' : e($label)?></span>
    </a>
<?php endforeach; ?>
</nav>
<section class="mobile-screen" id="profile" aria-labelledby="profile-heading">
    <h1 id="profile-heading" class="heading-4" tabindex="-1">Profile</h1>
    <dl class="panel">
        <?php if (!empty($_SESSION['faculty_name'])): ?><dt>Name</dt><dd><?=e($_SESSION['faculty_name'])?></dd><?php endif; ?>
        <dt><?=$role === 'staff' ? 'Faculty ID' : 'Username'?></dt><dd><?=e($_SESSION['username'])?></dd>
        <dt>Role</dt><dd><?=$role === 'staff' ? 'Faculty / Staff' : 'Administrator'?></dd>
    </dl>
    <?php if ($role === 'admin'): ?><nav class="panel" aria-label="Administration">
    <?php foreach (['students','faculty','add_bus','sync_students'] as $key): ?>
        <a href="admin.php?action=<?=$key?>"><?=e($items[$key][0])?></a>
    <?php endforeach; ?></nav><?php endif; ?>
    <div class="profile-logout"></div>
</section>
<section class="mobile-screen" id="settings" aria-labelledby="settings-heading">
    <h1 id="settings-heading" class="heading-4" tabindex="-1">Settings</h1>
    <div class="panel mobile-theme-setting"><span>Light / Dark mode</span></div>
</section>
