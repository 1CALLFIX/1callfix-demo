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
            'help' => 'The one switch for everything. On: customers see the Fresh button and page at once, even before the first shop is ready (the page then says shops are coming). Off: the Fresh button, the Home card and the page are gone at once, and meat, fish, fruit and vegetable shops are hidden and take no orders. Set it for everyone, or for one franchise or zone above.',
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
        'fresh.home_door' => ['group' => 'Home page', 'label' => 'Fresh button on the home and city pages', 'type' => 'switch', 'default' => '1', 'help' => 'Off: no button, but the Fresh page still opens from its link.'],
        'fresh.before_shops' => ['group' => 'Home page', 'label' => 'Show Fresh before the first shop is ready', 'type' => 'switch', 'default' => '1', 'help' => 'On: customers see the Fresh button at once; the page says shops are coming. Off: the button waits until something is on sale.'],
        'fresh.home_card' => [
            'group' => 'Home page', 'label' => 'Fresh card on the home page', 'type' => 'switch', 'default' => '1',
            'help' => 'The green "Fresh for your kitchen" card. It appears once a shop has something on sale. Its place on the page, and the Fresh button at the top, are on Admin → Homepage sections.',
        ],
        'fresh.home_needs_veg' => [
            'group' => 'Home page', 'label' => 'Wait for a fruit or vegetable shop before showing the Fresh card', 'type' => 'switch', 'default' => '1',
            'help' => 'On: with only a meat shop, Home shows the Fresh button but not the big card yet. Not used while both the Vegetables and Fruits tabs are off.',
        ],
        'fresh.sub_categories' => ['group' => 'Page parts', 'label' => 'Buttons for sub-categories (Mutton, Chicken, Fish, Prawns)', 'type' => 'switch', 'default' => '1', 'help' => 'Shown when a tab has more than one. Each sub-category is also on/off in Shop → Marketplace Categories.'],
        'fresh.join_button' => ['group' => 'Page parts', 'label' => '“Have a shop? Sell here” button', 'type' => 'switch', 'default' => '1', 'help' => 'On the Fresh page while nothing is on sale yet. Needs “Fresh shops can join” too.'],
        'fresh.badge_today' => ['group' => 'Page parts', 'label' => '“Fresh today” badge and the shop’s button for it', 'type' => 'switch', 'default' => '1', 'help' => 'Off: no shop shows the badge.'],
        'fresh.badge_halal' => ['group' => 'Page parts', 'label' => 'Halal badge', 'type' => 'switch', 'default' => '1', 'help' => 'Shown only for a meat shop that says its meat is halal.'],
        'fresh.items_at_once' => ['group' => 'Shop rules', 'label' => 'Items go on sale at once', 'type' => 'switch', 'default' => '1', 'help' => 'On: whatever an approved Fresh shop adds or changes is on sale straight away, with no approval. Blocked words are still refused, and an item you take down in Products stays down. Off: items wait as Shop Settings says.'],
        'fresh.ready_items' => ['group' => 'Shop rules', 'label' => 'Ready-made items for shops (mutton cuts, prawns, fish)', 'type' => 'switch', 'default' => '1', 'help' => 'On: a new shop only types its prices and its items are made. They show at once, without waiting for approval.'],
        'fresh.problem_reports' => ['group' => 'Shop rules', 'label' => 'Customers can report a problem with a fresh order', 'type' => 'switch', 'default' => '1', 'help' => 'Off: no “Report a problem” on fresh orders; customers must contact you another way.'],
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
