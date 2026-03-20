<?php
/**
 * ICON BusinessOS — Omeka Classic config form.
 */
$is_registered = !empty(get_option('icon_businessos_silo_api_key'));
$tenant_id = get_option('icon_businessos_tenant_id');
$registered_at = get_option('icon_businessos_registered_at');
$last_heartbeat = get_option('icon_businessos_last_heartbeat');
$last_score = get_option('icon_businessos_last_score');
?>

<div class="field">
    <h3>Connection Status</h3>
    <?php if ($is_registered): ?>
        <p><strong>Status:</strong> ✅ Connected</p>
        <p><strong>Tenant ID:</strong> <code><?php echo html_escape($tenant_id); ?></code></p>
        <p><strong>Registered:</strong> <?php echo html_escape($registered_at); ?></p>
        <p><strong>Last Heartbeat:</strong> <?php echo $last_heartbeat ? html_escape($last_heartbeat) : 'Never'; ?></p>
        <p><strong>Health Score:</strong> <?php echo $last_score ? html_escape($last_score) . '/100' : 'Pending'; ?></p>
    <?php else: ?>
        <p><strong>Status:</strong> ❌ Not Registered</p>
    <?php endif; ?>
</div>

<div class="field">
    <div class="two columns alpha">
        <label for="tenant_id">Tenant ID</label>
    </div>
    <div class="five columns omega inputs">
        <input type="text" name="tenant_id" id="tenant_id"
               value="<?php echo html_escape(get_option('icon_businessos_tenant_id')); ?>"
               placeholder="e.g. bridgette-luminary" />
        <p class="explanation">Your BusinessOS tenant identifier. Provided during onboarding.</p>
    </div>
</div>

<div class="field">
    <div class="two columns alpha">
        <label for="fleet_master_url">Fleet Master URL</label>
    </div>
    <div class="five columns omega inputs">
        <input type="url" name="fleet_master_url" id="fleet_master_url"
               value="<?php echo html_escape(get_option('icon_businessos_fleet_master_url') ?: 'https://os.theicon.ai/api/silo'); ?>" />
        <p class="explanation">Default: https://os.theicon.ai/api/silo — only change for testing.</p>
    </div>
</div>

<div class="field">
    <div class="two columns alpha">
        <label for="phone_home_interval">Phone Home Interval</label>
    </div>
    <div class="five columns omega inputs">
        <select name="phone_home_interval" id="phone_home_interval">
            <?php
            $intervals = array(5 => '5 min', 10 => '10 min', 15 => '15 min (default)', 30 => '30 min', 60 => '60 min');
            $current = (int) get_option('icon_businessos_phone_home_interval') ?: 15;
            foreach ($intervals as $val => $label):
            ?>
                <option value="<?php echo $val; ?>" <?php echo $current == $val ? 'selected' : ''; ?>>
                    <?php echo html_escape($label); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
</div>

<?php if (!$is_registered && $tenant_id): ?>
<div class="field">
    <div class="two columns alpha">
        <label>Registration</label>
    </div>
    <div class="five columns omega inputs">
        <label><input type="checkbox" name="register_now" value="1" /> Register with Fleet Master now</label>
    </div>
</div>
<?php endif; ?>

<?php if ($is_registered): ?>
<div class="field">
    <div class="two columns alpha">
        <label>Heartbeat</label>
    </div>
    <div class="five columns omega inputs">
        <label><input type="checkbox" name="send_heartbeat" value="1" /> Send heartbeat now</label>
    </div>
</div>
<?php endif; ?>
