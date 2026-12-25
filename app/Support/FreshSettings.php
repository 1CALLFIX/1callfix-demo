<?php

namespace App\Support;

/**
 * Fresh section (owner 2026-12-25: "everything is controlled by superadmin, on/off all the fresh section"): every Fresh
 * switch, on Admin → Shop → Fresh Settings, following the cascade zone → franchise → city → country → global.
 */
class FreshSettings extends MarketplaceSettings
{
    public const REGISTRY = [
        'fresh.enabled' => [
            'group' => 'Main switch', 'label' => 'Fresh section', 'type' => 'switch', 'default' => '0',
            'help' => 'The one switch for everything. On: customers see the Fresh page. Off: the Fresh button, the Home card and the page are gone at once, and meat, fish, fruit and vegetable shops are hidden and take no orders. Set it for everyone, or for one franchise or zone above.',
        ],
        'fresh.shops_can_join' => [
            'group' => 'Main switch', 'label' => 'Fresh shops can join', 'type' => 'switch', 'default' => '0', 'global' => true,
            'help' => 'On: a seller can choose "Meat, chicken & fish" or "Fruits & vegetables" as the kind of shop, and you can approve it. Turn this on first, get shops ready, then turn on the main switch.',
        ],
        'fresh.tab.vegetables' => ['group' => 'Tabs customers see', 'label' => '🥕 Vegetables', 'type' => 'switch', 'default' => '1', 'help' => 'A tab also hides by itself while no shop has anything in it.'],
        'fresh.tab.fruits' => ['group' => 'Tabs customers see', 'label' => '🍎 Fruits', 'type' => 'switch', 'default' => '1', 'help' => ''],
        'fresh.tab.meat' => ['group' => 'Tabs customers see', 'label' => '🥩 Meat', 'type' => 'switch', 'default' => '1', 'help' => 'Off: no Meat tab in Fresh. The shop itself still shows in Shop.'],
        'fresh.tab.fish' => ['group' => 'Tabs customers see', 'label' => '🐟 Fish & Prawns', 'type' => 'switch', 'default' => '1', 'help' => 'Off: no Fish tab in Fresh. The shop itself still shows in Shop.'],
        'fresh.tab.eggs' => ['group' => 'Tabs customers see', 'label' => '🥚 Eggs', 'type' => 'switch', 'default' => '1', 'help' => ''],
        'fresh.home_card' => [
            'group' => 'Home page', 'label' => 'Fresh card on the home page', 'type' => 'switch', 'default' => '1',
            'help' => 'The green "Fresh for your kitchen" card. Its place on the page, and the Fresh button at the top, are on Admin → Homepage sections.',
        ],
        'fresh.home_needs_veg' => [
            'group' => 'Home page', 'label' => 'Wait for a fruit or vegetable shop before showing Fresh on Home', 'type' => 'switch', 'default' => '1',
            'help' => 'On: with only a meat shop, the Fresh page works but Home shows no button or card yet, so everyone who opens Fresh finds something for them.',
        ],
        'fresh.fssai_required' => [
            'group' => 'Shop rules', 'label' => 'Fresh shops need an FSSAI number', 'type' => 'switch', 'default' => '1',
            'help' => 'On: a fresh shop cannot be approved, open or be seen without its 14-digit FSSAI registration or licence number. The food law asks every food seller for one.',
        ],
        'fresh.problem_window_minutes' => [
            'group' => 'Shop rules', 'label' => 'Report a problem with a fresh order within', 'type' => 'int', 'unit' => 'minutes', 'min' => 15, 'max' => 1440, 'default' => '120',
            'help' => 'After delivery, with a photo. Nothing is sent back. The shop is paid after this time. Refunds are still approved by your team.',
        ],
    ];
}
