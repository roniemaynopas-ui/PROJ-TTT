<?php
/**
 * MatiSafe - Resident: Disaster Preparedness Guide.
 * Static, curated preparedness content for the most common hazards in Mati City.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

$pageTitle = 'Preparedness Guide';
$activeNav = 'guide';
require __DIR__ . '/../includes/header.php';

$guides = [
    'Typhoon' => [
        'icon' => 'alert',
        'before' => [
            'Monitor PAGASA weather bulletins and Mati City DRRMO advisories.',
            'Prepare a "go-bag": water, non-perishable food, flashlight, batteries, first-aid kit, documents in a waterproof bag.',
            'Secure loose outdoor items; reinforce roofs and windows.',
            'Charge devices and keep a power bank ready.',
        ],
        'during' => [
            'Stay indoors and away from windows.',
            'Do not cross flooded roads or streams — turn around, don\'t drown.',
            'If your area is ordered to evacuate, proceed to the nearest open evacuation center.',
            'Keep your emergency hotlines accessible.',
        ],
        'after' => [
            'Wait for the official "all clear" before going outside.',
            'Avoid downed power lines and report them immediately.',
            'Check on neighbours, especially elderly or disabled residents.',
            'Photograph damage for incident reports and insurance.',
        ],
    ],
    'Earthquake' => [
        'icon' => 'alert',
        'before' => [
            'Identify safe spots in each room (under sturdy tables, away from windows).',
            'Secure heavy furniture and hanging objects.',
            'Know your evacuation center and route.',
        ],
        'during' => [
            'Drop, Cover, and Hold On — do not run outside during shaking.',
            'Stay away from glass, mirrors, and exterior walls.',
            'If outdoors, move to an open area away from buildings, trees, and power lines.',
        ],
        'after' => [
            'Expect aftershocks; be ready to drop and cover again.',
            'Check yourself and others for injuries.',
            'If near the coast and shaking is strong or long, move to higher ground immediately (tsunami risk).',
            'Report structural damage through the Report Incident page.',
        ],
    ],
    'Flood' => [
        'icon' => 'hazard',
        'before' => [
            'Know if your barangay is flood-prone (see the Disaster Map).',
            'Keep valuables and documents elevated or in waterproof containers.',
            'Identify the safest route to higher ground or an evacuation center.',
        ],
        'during' => [
            'Do not walk, swim, or drive through flood water — 15 cm of moving water can knock you down.',
            'Move to higher ground if advised.',
            'Turn off utilities at the main if instructed.',
        ],
        'after' => [
            'Avoid flood water — it may be contaminated or electrically charged.',
            'Do not return home until authorities declare it safe.',
            'Clean and disinfect anything that touched flood water.',
        ],
    ],
    'Tsunami / Storm Surge' => [
        'icon' => 'alert',
        'before' => [
            'Know your barangay\'s elevation and distance from the coast.',
            'Coastal residents (Dahican, Tamisan, Badas) should know the tsunami/storm surge zones.',
            'Plan a route inland or to higher ground that takes less than 15 minutes on foot.',
        ],
        'during' => [
            'If you feel strong or long earthquake shaking near the coast, do not wait for a warning — move to higher ground immediately.',
            'Move at least 1 km inland or 30 m above sea level.',
            'Never go to the coast to watch a tsunami.',
        ],
        'after' => [
            'Stay away until authorities confirm it is safe; multiple waves can arrive hours apart.',
            'Avoid flood water and debris.',
        ],
    ],
];
?>

<div class="page-head-row">
    <div><h2 class="page-title">Disaster Preparedness Guide</h2>
    <p class="muted">Practical before / during / after guidance for the hazards most relevant to Mati City.</p></div>
</div>

<div class="guide-grid">
<?php foreach ($guides as $title => $g): ?>
    <article class="card guide-card">
        <div class="card-head"><h3><?php echo ms_icon($g['icon']); ?> <?php echo e($title); ?></h3></div>
        <div class="guide-section">
            <h4>Before</h4>
            <ul class="bullet"><?php foreach ($g['before'] as $t): ?><li><?php echo e($t); ?></li><?php endforeach; ?></ul>
        </div>
        <div class="guide-section">
            <h4>During</h4>
            <ul class="bullet"><?php foreach ($g['during'] as $t): ?><li><?php echo e($t); ?></li><?php endforeach; ?></ul>
        </div>
        <div class="guide-section">
            <h4>After</h4>
            <ul class="bullet"><?php foreach ($g['after'] as $t): ?><li><?php echo e($t); ?></li><?php endforeach; ?></ul>
        </div>
    </article>
<?php endforeach; ?>
</div>

<section class="card note-card">
    <h4>Emergency Go-Bag Checklist</h4>
    <div class="chip-list">
        <span class="chip">Water (3 L/person/day)</span>
        <span class="chip">Non-perishable food (3 days)</span>
        <span class="chip">First-aid kit</span>
        <span class="chip">Flashlight + batteries</span>
        <span class="chip">Whistle</span>
        <span class="chip">Power bank</span>
        <span class="chip">Cash (small bills)</span>
        <span class="chip">Copies of IDs</span>
        <span class="chip">Medication</span>
        <span class="chip">Clothes &amp; rain gear</span>
        <span class="chip">Map of evacuation routes</span>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
