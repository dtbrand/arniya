<?php
/** Shared Indian state and union-territory options for customer profile forms. */
$customerStateOptions = [
    ['Jammu & Kashmir', 'Jammu & Kashmir (01)', ['JK', '01']],
    ['Himachal Pradesh', 'Himachal Pradesh (02)', ['HP', '02']],
    ['Punjab', 'Punjab (03)', ['PB', '03']],
    ['Chandigarh', 'Chandigarh (04)', ['CH', '04']],
    ['Uttarakhand', 'Uttarakhand (05)', ['UT', 'UK', '05']],
    ['Haryana', 'Haryana (06)', ['HR', '06']],
    ['Delhi', 'Delhi (07)', ['DL', '07', 'DELHI NCR']],
    ['Rajasthan', 'Rajasthan (08)', ['RJ', '08']],
    ['Uttar Pradesh', 'Uttar Pradesh (09)', ['UP', '09']],
    ['Bihar', 'Bihar (10)', ['BR', '10']],
    ['Sikkim', 'Sikkim (11)', ['SK', '11']],
    ['Arunachal Pradesh', 'Arunachal Pradesh (12)', ['AR', '12']],
    ['Nagaland', 'Nagaland (13)', ['NL', '13']],
    ['Manipur', 'Manipur (14)', ['MN', '14']],
    ['Mizoram', 'Mizoram (15)', ['MZ', '15']],
    ['Tripura', 'Tripura (16)', ['TR', '16']],
    ['Meghalaya', 'Meghalaya (17)', ['ML', '17']],
    ['Assam', 'Assam (18)', ['AS', '18']],
    ['West Bengal', 'West Bengal (19)', ['WB', '19']],
    ['Jharkhand', 'Jharkhand (20)', ['JH', '20']],
    ['Odisha', 'Odisha (21)', ['OR', 'OD', '21']],
    ['Chhattisgarh', 'Chhattisgarh (22)', ['CT', 'CG', '22']],
    ['Madhya Pradesh', 'Madhya Pradesh (23)', ['MP', '23']],
    ['Gujarat', 'Gujarat (24)', ['GJ', '24']],
    ['Dadra & Nagar Haveli and Daman & Diu', 'Dadra & Nagar Haveli and Daman & Diu (26)', ['DN', 'DD', '26']],
    ['Maharashtra', 'Maharashtra (27)', ['MH', '27']],
    ['Karnataka', 'Karnataka (29)', ['KA', '29']],
    ['Goa', 'Goa (30)', ['GA', '30']],
    ['Lakshadweep', 'Lakshadweep (31)', ['LD', '31']],
    ['Kerala', 'Kerala (32)', ['KL', '32']],
    ['Tamil Nadu', 'Tamil Nadu (33)', ['TN', '33']],
    ['Puducherry', 'Puducherry (34)', ['PY', '34']],
    ['Andaman & Nicobar Islands', 'Andaman & Nicobar Islands (35)', ['AN', '35']],
    ['Telangana', 'Telangana (36)', ['TS', '36']],
    ['Andhra Pradesh', 'Andhra Pradesh (37)', ['AP', '28', '37']],
    ['Ladakh', 'Ladakh (38)', ['LA', '38']],
];
$customerStateRaw = trim((string)($customerSelectedState ?? ''));
$customerStateSelectedValue = $customerStateRaw;
$customerStateKnown = false;
foreach ($customerStateOptions as [$stateName, $stateLabel, $stateAliases]) {
    if (strcasecmp($customerStateRaw, $stateName) === 0
        || in_array(strtoupper($customerStateRaw), $stateAliases, true)) {
        $customerStateSelectedValue = $stateName;
        $customerStateKnown = true;
        break;
    }
}
if ($customerStateRaw !== '' && !$customerStateKnown):
    ?><option value="<?= htmlspecialchars($customerStateRaw, ENT_QUOTES, 'UTF-8') ?>" selected><?= htmlspecialchars($customerStateRaw, ENT_QUOTES, 'UTF-8') ?> (current)</option><?php
endif;
foreach ($customerStateOptions as [$stateName, $stateLabel, $stateAliases]):
    ?>
    <option value="<?= htmlspecialchars($stateName, ENT_QUOTES, 'UTF-8') ?>" data-aliases="<?= htmlspecialchars(implode('|', $stateAliases), ENT_QUOTES, 'UTF-8') ?>" <?= $customerStateSelectedValue === $stateName ? 'selected' : '' ?>><?= htmlspecialchars($stateLabel, ENT_QUOTES, 'UTF-8') ?></option>
    <?php
endforeach;
unset($customerStateOptions, $customerStateRaw, $customerStateSelectedValue, $customerStateKnown, $stateName, $stateLabel, $stateAliases);
?>
