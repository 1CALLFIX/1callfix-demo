<?php

namespace App\Support\InfoPages;

use App\Models\Provider;
use App\Models\Service;
use App\Models\Setting;
use App\Services\ModuleActivationService;
use App\Support\Modules;

/**
 * The public /franchise page (owner 2026-11-07: "fully controlled by Super Admin only", attractive, trustable,
 * informative). Every word, list, picture and switch on it lives here: defaults in code, the Super Admin's version in
 * ONE settings key (`franchise_page.content`, JSON, audit-logged by SettingsAuditor) edited on Admin → Website & Pages →
 * Franchise page, which only a Super Admin can open.
 *
 * Trust rules for the defaults: nothing invented. No returns, payback periods, franchise counts or testimonials are
 * shipped — those blocks stay hidden until the Super Admin fills them in. Exceptions the owner approved 2026-11-17: the
 * "what it takes on your own" planning ranges and the "Revenue potential" model (illustrative orders x average order x
 * commission, three scenario buttons, always labelled an estimate, every number editable by the Super Admin). Owner
 * 2026-12-31: prices are a starting price by town size (the final cost depends on the businesses chosen, the full list is
 * sent on enquiry) and the revenue model shows 4 businesses, or 2 as a small start. The "live numbers" strip is
 * read from the database (services on sale, businesses live, approved partners) and a number that is 0 is not shown.
 *
 * Applying is NOT a second sign-up (owner rule: every partner joins through /partners): the page's buttons open the
 * /partners form with the "Franchise owner" card picked, and the lead lands in Admin → Partner leads.
 */
final class FranchisePage
{
    public const CONTENT = 'franchise_page.content';
    public const ENABLED = 'franchise_page.enabled';
    public const ACCEPTING = 'franchise_page.accepting';
    public const ROLE = 'franchise';

    /** Icons an admin can pick for a "why" tile (all exist in components/icon). */
    public const ICONS = ['squares', 'bolt', 'map-pin', 'banknotes', 'shield', 'users', 'chart-bar', 'sparkles', 'trophy', 'chat', 'megaphone', 'building', 'check-circle', 'star', 'wallet', 'clock'];

    /** Text fields: key => [admin label, max length]. */
    public const TEXT = [
        'hero_badge' => ['Hero: small label', 60],
        'hero_title' => ['Hero: heading', 120],
        'hero_subtitle' => ['Hero: line under the heading', 320],
        'cta_label' => ['Main button', 40],
        'call_label' => ['"Talk to us" button (shown when Contact page has a phone or WhatsApp)', 40],
        'why_title' => ['"Why" section heading', 80],
        'why_intro' => ['"Why" section line', 300],
        'biz_title' => ['"Every business" section heading (shows the businesses live on the app)', 80],
        'biz_intro' => ['"Every business" section line', 300],
        'biz_live' => ['"Every business" section: badge on each business', 20],
        'note_service' => ['"Every business" card line: Service', 200],
        'note_parcel' => ['"Every business" card line: Parcel Delivery', 200],
        'note_rental' => ['"Every business" card line: Rental', 200],
        'note_food' => ['"Every business" card line: Food Delivery', 200],
        'note_grocery' => ['"Every business" card line: Grocery', 200],
        'note_pharmacy' => ['"Every business" card line: Pharmacy', 200],
        'note_commerce' => ['"Every business" card line: E-commerce', 200],
        'note_taxi' => ['"Every business" card line: Taxi', 200],
        'note_hotel' => ['"Every business" card line: Hotel / Stay', 200],
        'note_events' => ['"Every business" card line: Events', 200],
        'note_secondhand' => ['"Every business" card line: Second-hand', 200],
        'plans_title' => ['Franchise plans: heading', 80],
        'plans_intro' => ['Franchise plans: line under the heading', 300],
        'plans_badge' => ['Franchise plans: offer label (e.g. Founding partner offer)', 60],
        'plans_note' => ['Franchise plans: offer small print', 300],
        'plans_royalty_label' => ['Franchise plans: word for royalty', 30],
        'plans_term_label' => ['Franchise plans: word for the term', 30],
        'pick_title' => ['Business picker: heading', 80],
        'pick_intro' => ['Business picker: line', 300],
        'fee_all' => ['Business picker: fee for ALL businesses, in rupees (numbers only; empty = picker hidden)', 12],
        'fee_two' => ['Business picker: fee for any TWO businesses, in rupees (numbers only)', 12],
        'fee_addon' => ['Business picker: fee for each business added after two, in rupees (numbers only)', 12],
        'fee_one' => ['Business picker: fee for ONE business on its own, in rupees (empty = "talk to our team")', 12],
        'pick_one_note' => ['Business picker: shown for one business when it has no fee', 160],
        'pick_result' => ['Business picker: label over the fee', 60],
        'pay_title' => ['Payment steps heading', 80],
        'areas_title' => ['Area table heading', 80],
        'alone_title' => ['"On your own" section heading', 80],
        'alone_intro' => ['"On your own" section line', 300],
        'alone_cost_label' => ['"On your own": word over the set-up cost', 40],
        'alone_time_label' => ['"On your own": word over the time to profit', 40],
        'alone_risk_label' => ['"On your own": word over the risks', 40],
        'alone_total_label' => ['"On your own": total line, left side label', 80],
        'alone_total' => ['"On your own": total line, left side figure (empty = total line hidden)', 40],
        'alone_us_label' => ['"On your own": total line, right side label', 80],
        'alone_us' => ['"On your own": total line, right side figure', 40],
        'alone_vs' => ['"On your own": total line, word in the middle', 10],
        'alone_note' => ['"On your own": small print', 300],
        'pitfalls_title' => ['"Starting from scratch" list heading', 80],
        'rev_title' => ['Revenue potential heading (the section shows only when it has rows)', 80],
        'rev_intro' => ['Revenue potential line under the heading', 300],
        'rev_scen_low' => ['Revenue potential: first button label (e.g. Just starting)', 30],
        'rev_scen_low_pct' => ['Revenue potential: first button, % of the monthly orders below (empty = button hidden)', 4],
        'rev_scen_mid' => ['Revenue potential: second button label (e.g. Growing)', 30],
        'rev_scen_mid_pct' => ['Revenue potential: second button, % of the monthly orders below (empty = button hidden)', 4],
        'rev_scen_high' => ['Revenue potential: third button label (e.g. Our target)', 30],
        'rev_scen_high_pct' => ['Revenue potential: third button, % of the monthly orders below (empty = button hidden)', 4],
        'rev_pack_all' => ['Revenue potential: button for all the rows below (:n = how many)', 40],
        'rev_pack_small' => ['Revenue potential: small start button (:n = how many)', 40],
        'rev_small_rows' => ['Revenue potential: the small start is the first how many rows? (empty = no small start button)', 2],
        'rev_total_label' => ['Revenue potential: total line label', 80],
        'rev_cost_label' => ['Revenue potential: running cost line label', 80],
        'rev_cost' => ['Revenue potential: typical monthly running cost of a small local team, in rupees (empty = hidden)', 10],
        'rev_royalty_pct' => ['Revenue potential: royalty in % of the earnings above, taken off in the result (empty = not shown; set it only when the royalty base is fixed in the agreement)', 5],
        'rev_left_label' => ['Revenue potential: result line label', 80],
        'rev_note' => ['Revenue potential: small print', 400],
        'compare_title' => ['Comparison table heading', 80],
        'compare_them' => ['Comparison table: left column heading', 40],
        'compare_us' => ['Comparison table: right column heading', 40],
        'calc_title' => ['Earnings calculator heading', 80],
        'calc_share' => ['Earnings calculator: your share of each order, in % (empty = calculator hidden)', 6],
        'calc_orders' => ['Earnings calculator: orders slider label', 60],
        'calc_value' => ['Earnings calculator: order value slider label', 60],
        'calc_share_label' => ['Earnings calculator: share line label', 60],
        'calc_result' => ['Earnings calculator: result heading', 80],
        'calc_note' => ['Earnings calculator: small print under it', 300],
        'support_title' => ['"What you get" heading', 80],
        'earn_title' => ['"How you earn" heading', 80],
        'earn_text' => ['"How you earn" text', 600],
        'invest_title' => ['Investment box heading', 80],
        'invest_note' => ['Investment box note (shown under the figures, or alone when there are none)', 400],
        'ideal_title' => ['"Who we look for" heading', 80],
        'steps_title' => ['Steps heading', 80],
        'cities_title' => ['Cities heading', 80],
        'cities_note' => ['Cities note', 300],
        'stories_title' => ['Partner stories heading', 80],
        'faq_title' => ['FAQ heading', 80],
        'final_title' => ['Closing band: heading', 120],
        'final_text' => ['Closing band: line', 300],
        'disclaimer' => ['Small print at the bottom', 600],
        'apply_done_title' => ['After applying: heading (on /partners)', 120],
        'apply_done_body' => ['After applying: text (on /partners)', 400],
        'card_label' => ['Card name on /partners', 40],
        'card_blurb' => ['"Franchise owner" card on /partners: line', 160],
        'seo_title' => ['Page title (Google, browser tab)', 120],
        'seo_description' => ['Page description (Google)', 320],
    ];

    /** Lists: key => [admin label, max items, fields => max length]. */
    public const LISTS = [
        'highlights' => ['Hero: tick lines', 4, ['text' => 80]],
        'stats' => ['Your own figures (value + label), shown beside the live numbers', 4, ['value' => 20, 'label' => 60]],
        'why' => ['"Why" tiles', 8, ['icon' => 20, 'title' => 80, 'text' => 260]],
        'plans' => ['Franchise plans (name, old fee, offer fee, royalty, term, what it covers)', 4, ['name' => 60, 'was' => 30, 'price' => 30, 'royalty' => 20, 'validity' => 30, 'text' => 160]],
        'payment' => ['Payment steps (title + text)', 4, ['title' => 60, 'text' => 200]],
        'areas' => ['Area table (franchise type, city population, exclusive area)', 6, ['type' => 60, 'population' => 60, 'radius' => 60]],
        'alone' => ['"On your own" cards (business, set-up cost, time to profit, risks)', 10, ['icon' => 20, 'name' => 60, 'cost' => 40, 'time' => 40, 'risks' => 200]],
        'pitfalls' => ['"Starting from scratch" risks (title + text)', 6, ['title' => 60, 'text' => 200]],
        'streams' => ['Revenue potential rows (business, orders a month, average order in rupees, our commission %, extra rupees per order)', 10, ['icon' => 20, 'name' => 60, 'orders' => 8, 'value' => 10, 'pct' => 6, 'extra' => 8]],
        'compare' => ['Comparison rows (what / one-business franchise / 1CallFix franchise)', 8, ['label' => 60, 'them' => 120, 'us' => 160]],
        'support' => ['"What you get" lines', 10, ['text' => 140]],
        'invest' => ['Investment figures (label + value), e.g. "Investment" / "₹…"', 6, ['label' => 60, 'value' => 60]],
        'ideal' => ['"Who we look for" lines', 8, ['text' => 140]],
        'steps' => ['Steps', 7, ['title' => 60, 'text' => 220]],
        'cities' => ['Cities open for franchise', 30, ['name' => 60]],
        'stories' => ['Partner stories (only real ones)', 6, ['name' => 60, 'city' => 60, 'quote' => 400]],
        'faq' => ['Questions and answers', 15, ['q' => 160, 'a' => 800]],
    ];

    /** List fields that may be left empty (e.g. an add-on plan has no royalty or term of its own). */
    public const OPTIONAL_FIELDS = ['plans.was', 'plans.royalty', 'plans.validity', 'plans.text', 'streams.extra'];

    /** Switches: key => [admin label, default]. */
    public const SWITCHES = [
        'show_live_stats' => ['Show live numbers from the app (services, businesses live, approved partners)', true],
        'show_contact' => ['Show phone / WhatsApp / email from the Contact page', true],
        // Franchise owner's "Franchise Insights" dashboard (Finance menu): which blocks the owners see. Super Admin always sees all.
        'insights_funnel' => ['Franchise dashboard: show the bookings block (placed, completed, cancelled, average job value)', true],
        'insights_customers' => ['Franchise dashboard: show the customers block (active, new, repeat)', true],
        'insights_services' => ['Franchise dashboard: show "top services" and the 14-day trend', true],
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'hero_badge' => 'Franchise opportunity',
            'hero_title' => 'Bring 1CallFix to your city',
            'hero_subtitle' => 'Run your city\'s home services, food delivery, shopping and parcel delivery on one app, with the technology, brand and online payments already built.',
            'cta_label' => 'Apply for a franchise',
            'call_label' => 'Talk to our team',
            'why_title' => 'Why a 1CallFix franchise',
            'why_intro' => 'You bring local know-how and a team. We bring the apps, the systems and the rules that keep customers and partners safe.',
            'biz_title' => 'Every business, one franchise',
            'biz_intro' => 'Most franchises give you one business. Yours runs every business live on the 1CallFix app in your city, from one login.',
            'biz_live' => 'Live',
            'note_service' => 'Every home needs AC, plumbing, electrical and appliance work, every season, again and again.',
            'note_parcel' => 'Shops, offices and families send things across town every day. Same-day delivery keeps growing.',
            'note_rental' => 'Function halls, homes, vehicles and equipment: big bookings, with your share on every one.',
            'note_food' => 'People order food online more every year, and local restaurants want those orders.',
            'note_grocery' => 'Daily needs that every family buys every week.',
            'note_pharmacy' => 'Medicines delivered home: a daily need for every family.',
            'note_commerce' => 'Local shops get an online store, and your city shops from home.',
            'note_taxi' => 'Rides across town, every day.',
            'note_hotel' => 'Rooms for visitors, weddings and business trips into your city.',
            'note_events' => 'Tickets for shows, concerts and local events, sold online.',
            'note_secondhand' => 'People near you buy and sell used things: furniture, phones, bikes and more.',
            'plans_title' => 'Pick the franchise that fits you',
            'plans_intro' => 'The final cost depends on the businesses you choose. Tell us your town and we send you the full price list on WhatsApp.',
            'plans_badge' => 'Founding partner offer',
            'plans_note' => 'Offer valid for the first 10 franchise sign-ups only. Fees and royalty are confirmed in your written franchise agreement.',
            'plans_royalty_label' => 'Royalty',
            'plans_term_label' => 'Term',
            'pick_title' => 'Build your own franchise',
            'pick_intro' => 'Tap the businesses you want to run in your city. The fee updates as you pick.',
            'fee_all' => '',
            'fee_two' => '500000',
            'fee_addon' => '100000',
            'fee_one' => '',
            'pick_one_note' => 'One business on its own: talk to our team for the fee.',
            'pick_result' => 'Your franchise fee (launch offer)',
            'pay_title' => 'Easy payment',
            'areas_title' => 'Your area, only yours',
            'alone_title' => 'What it takes to start each business on your own',
            'alone_intro' => 'Every business needs its own team, marketing and working money. With a franchise, the apps, brand and payments are ready on day one.',
            'alone_cost_label' => 'Set-up on your own',
            'alone_time_label' => 'Running cost a month',
            'alone_risk_label' => 'Risks',
            'alone_total_label' => 'Seven separate businesses, each on its own',
            'alone_total' => '',
            'alone_us_label' => '1CallFix All-in-One franchise fee, every business',
            'alone_us' => '₹9.5 Lakhs',
            'alone_vs' => 'vs',
            'alone_note' => 'Planning estimates for a small independent operator in a Tier-2 or Tier-3 Indian city, with a modest working reserve and without buying property. They are not quotes and vary by city and size. The franchise fee does not include your own local running costs: see the revenue section below.',
            'rev_title' => 'What your city can earn',
            'rev_intro' => 'An example month in a district. Tap the buttons to compare.',
            'rev_scen_low' => 'Just starting',
            'rev_scen_low_pct' => '40',
            'rev_scen_mid' => 'Growing',
            'rev_scen_mid_pct' => '70',
            'rev_scen_high' => 'Our target',
            'rev_scen_high_pct' => '100',
            'rev_pack_all' => ':n businesses',
            'rev_pack_small' => 'Small start: :n businesses',
            'rev_small_rows' => '2',
            'rev_total_label' => 'Commission earned in your city, a month',
            'rev_cost_label' => 'Typical running cost of a small local team',
            'rev_cost' => '75000',
            'rev_royalty_pct' => '8',
            'rev_left_label' => 'Left after running costs, before tax',
            'rev_note' => 'An example to help you plan, not a promise of income. Orders, order values and commission are our working assumptions for a district. A small town gets fewer orders and earns less; other businesses can earn less too. The royalty is a percentage of the total income your franchise earns (the commission above), not of order values. Your share is written in your franchise agreement.',
            'pitfalls_title' => 'The risks of starting from scratch',
            'compare_title' => 'One business, or all of them?',
            'compare_them' => 'A one-business franchise',
            'compare_us' => '1CallFix franchise',
            'calc_title' => 'Work out your monthly share',
            'calc_share' => '',
            'calc_orders' => 'Orders a day in your city',
            'calc_value' => 'Average order value',
            'calc_share_label' => 'Your share of every completed order',
            'calc_result' => 'Your share in a month (estimate)',
            'calc_note' => 'An estimate to help you plan, not a promise of income. Your real share, fees and territory are written in your franchise agreement.',
            'support_title' => 'What you get from day one',
            'earn_title' => 'How you earn',
            'earn_text' => 'You earn a share of every completed booking and order in your city. Your share, fees and territory are written in your franchise agreement, and your earnings show live in your own Franchise Earnings report.',
            'invest_title' => 'Investment and returns',
            'invest_note' => 'Investment and expected returns depend on the city. We share them in writing on your call with our team, together with the franchise agreement, before you commit to anything.',
            'ideal_title' => 'Who we are looking for',
            'steps_title' => 'From application to launch',
            'cities_title' => 'Cities open for franchise',
            'cities_note' => 'Don\'t see your city? Apply anyway and tell us where. We open new cities as we find the right partner.',
            'stories_title' => 'From our franchise partners',
            'faq_title' => 'Questions franchise applicants ask',
            'final_title' => 'Ready to bring 1CallFix to your city?',
            'final_text' => 'Apply in two minutes. Our team calls you to talk through your city, the agreement and the next steps. Applying is free and does not commit you to anything.',
            'disclaimer' => 'Applying does not create a franchise or any obligation for either side. A franchise is granted only by a signed written agreement with 1CallFix, after both sides have agreed the city, terms and fees.',
            'apply_done_title' => 'Thank you. Your franchise application is in.',
            'apply_done_body' => 'Our franchise team will call you on this number to talk about your city and the next steps.',
            'card_label' => 'Franchise owner',
            'card_blurb' => 'Run 1CallFix in your city: services, food, shop and parcel on one app.',
            'seo_title' => 'Franchise opportunity: bring 1CallFix to your city',
            'seo_description' => 'Run home services, food delivery, shopping and parcel delivery in your city on the 1CallFix app. Technology, brand and online payments ready. Apply in two minutes.',

            'highlights' => [
                ['text' => 'One app, many businesses'],
                ['text' => 'Technology ready on day one'],
                ['text' => 'Your city, your local team'],
            ],
            'stats' => [],
            'why' => [
                ['icon' => 'squares', 'title' => 'Many businesses, one app', 'text' => 'Home services, food delivery, shopping and parcel delivery in one customer app, so one customer can bring you many orders.'],
                ['icon' => 'bolt', 'title' => 'Technology already built', 'text' => 'Customer app, partner app, rider app, shop and restaurant portals, and an admin panel for your city. Nothing to build or buy.'],
                ['icon' => 'map-pin', 'title' => 'Your city to run', 'text' => 'Your franchise login shows and manages your own city: partners, bookings, local prices and your city\'s page content.'],
                ['icon' => 'banknotes', 'title' => 'Clear earnings', 'text' => 'Your share of every completed order in your city is worked out by the system and shown in your Franchise Earnings report.'],
                ['icon' => 'shield', 'title' => 'Safe payments', 'text' => 'Customers pay online through the 1CallFix payment gateway. Refunds and payouts follow written approval rules, never guesswork.'],
                ['icon' => 'users', 'title' => 'Checked local partners', 'text' => 'Every service pro, rider and shop joins through one sign-up, with documents checked and approved before they can take work.'],
            ],
            'support' => [
                ['text' => 'The 1CallFix brand, website and apps for your city'],
                ['text' => 'Your own admin login for your city, with reports'],
                ['text' => 'Partner sign-up with document checks and approval'],
                ['text' => 'Online payments, invoices, refunds and payouts'],
                ['text' => 'Your city\'s own pages on the website, found on Google'],
                ['text' => 'A start code (OTP) on every job, so customers trust your partners'],
                ['text' => 'Training for local service set-up and partner onboarding'],
                ['text' => 'Marketing material: banners, brochures and WhatsApp creatives'],
                ['text' => 'Franchise certificate and area rights'],
                ['text' => 'One month of help hiring your city coordinator'],
            ],
            'invest' => [],
            'plans' => [
                ['name' => 'Small town', 'was' => '', 'price' => 'From ₹2 Lakhs', 'royalty' => '8%', 'validity' => '3 years', 'text' => 'Start with any 2 businesses'],
                ['name' => 'District or district headquarters', 'was' => '', 'price' => 'From ₹5 Lakhs', 'royalty' => '8%', 'validity' => '3 years', 'text' => 'Start with any 2 businesses'],
            ],
            'payment' => [
                ['title' => 'Booking advance ₹50,000', 'text' => 'Locks your city rights.'],
                ['title' => 'Balance in 20–25 days', 'text' => 'Pay the balance within 20–25 days after signing the Letter of Intent (LOI).'],
                ['title' => 'Refund in 7 days', 'text' => 'Your advance is refundable within 7 days if the franchise is not allotted or approved.'],
            ],
            'areas' => [
                ['type' => 'Area Franchise', 'population' => '3–5 lakh people', 'radius' => '10–15 km radius'],
                ['type' => 'City Franchise', 'population' => '8–10 lakh people', 'radius' => '20–25 km radius'],
            ],
            'alone' => self::aloneDefaults(),
            // ₹460 = the average food order (Inc42, checked 2026-12-31). The first two rows are the small start.
            'streams' => [
                ['icon' => 'sparkles', 'name' => 'Food delivery', 'orders' => '500', 'value' => '460', 'pct' => '10', 'extra' => '15'],
                ['icon' => 'star', 'name' => 'Function halls', 'orders' => '10', 'value' => '50000', 'pct' => '10', 'extra' => ''],
                ['icon' => 'squares', 'name' => 'Shopping', 'orders' => '300', 'value' => '1000', 'pct' => '10', 'extra' => '10'],
                ['icon' => 'building', 'name' => 'Hotel booking', 'orders' => '100', 'value' => '2000', 'pct' => '15', 'extra' => ''],
            ],
            'pitfalls' => [
                ['title' => 'High first investment', 'text' => 'Setting up several businesses one by one costs a lot.'],
                ['title' => 'Competition', 'text' => 'Each business already has established players.'],
                ['title' => 'Hard to run', 'text' => 'Different services need different teams and logistics.'],
                ['title' => 'Slow to win customers', 'text' => 'Trust takes time and money to build.'],
                ['title' => 'Slow to grow', 'text' => 'Without a brand and technology, growing is slow.'],
            ],
            'compare' => [
                ['label' => 'Businesses you run', 'them' => 'One', 'us' => 'Every business live on the app: :businesses'],
                ['label' => 'Apps and website', 'them' => 'Often bought or built by you', 'us' => 'Customer, partner, rider, shop and restaurant apps, ready on day one'],
                ['label' => 'Online payments', 'them' => 'Set up on your own', 'us' => 'Through the 1CallFix gateway, with refunds and payouts by written rules'],
                ['label' => 'Your earnings', 'them' => 'Worked out by hand', 'us' => 'Worked out by the system, shown live in your Franchise Earnings report'],
                ['label' => 'Partner checks', 'them' => 'Your own process', 'us' => 'One sign-up with documents checked and approved before any work'],
                ['label' => 'Your city on Google', 'them' => 'Build your own pages', 'us' => 'Your city\'s own pages on the 1CallFix website, ready'],
            ],
            'ideal' => [
                ['text' => 'You live in the city, or know it well'],
                ['text' => 'You can build and lead a small local team'],
                ['text' => 'You are good with people: customers, partners and shop owners'],
                ['text' => 'You are comfortable with apps and a computer'],
                ['text' => 'You want to build a long-term business, not a quick return'],
            ],
            'steps' => [
                ['title' => 'Apply', 'text' => 'Two-minute form: your name, mobile and city.'],
                ['title' => 'Talk to our team', 'text' => 'We call you to understand you and your city, and answer your questions.'],
                ['title' => 'Agree the terms', 'text' => 'You get the city, terms and fees in writing and sign the franchise agreement.'],
                ['title' => 'Set up', 'text' => 'Your admin login, local prices, your first partners and your city\'s pages.'],
                ['title' => 'Launch', 'text' => 'Your city goes live on the 1CallFix app and website.'],
            ],
            'cities' => [],
            'stories' => [],
            'faq' => [
                ['q' => 'Who can apply?', 'a' => 'Anyone who wants to run a local business in their city and can build a small team. Business experience helps; we explain the rest.'],
                ['q' => 'Do I need technical knowledge?', 'a' => 'No. 1CallFix runs the apps, website, payments and updates. You run your city from your admin login.'],
                ['q' => 'How much does a franchise cost?', 'a' => 'A small town starts from ₹2 lakh, a district or district headquarters from ₹5 lakh. The final cost depends on the businesses you choose. You get the full price in writing before you commit to anything.'],
                ['q' => 'Can I run only one or two businesses?', 'a' => 'Yes. Pick only the businesses you want; you pay only for those and can add more later. Your city is switched on for exactly the businesses in your agreement.'],
                ['q' => 'How do I earn?', 'a' => 'You earn a share of every completed booking and order in your city. The exact share is written in your franchise agreement and you can see it live in your Franchise Earnings report.'],
                ['q' => 'Which businesses can I run?', 'a' => 'The businesses live on 1CallFix in your city: home services first, then food delivery, shopping and parcel delivery as each one opens there.'],
                ['q' => 'Is my city available?', 'a' => 'Apply with your city and our team will tell you. One franchise partner runs each city.'],
                ['q' => 'Does applying commit me to anything?', 'a' => 'No. Applying is free. A franchise starts only when both sides sign a written agreement.'],
            ],

            'show_live_stats' => true,
            'show_contact' => true,
            'insights_funnel' => true,
            'insights_customers' => true,
            'insights_services' => true,
        ];
    }

    /**
     * "What it takes on your own" cards (owner 2026-11-17, planning ranges for a small operator in a Tier-2/3 city:
     * set-up with a modest reserve, and the usual monthly running cost). The "time" field now holds the monthly cost.
     *
     * @return list<array<string, string>>
     */
    public static function aloneDefaults(): array
    {
        return [
            ['icon' => 'bolt', 'name' => 'Home services', 'cost' => '₹4–8 Lakhs', 'time' => '₹60,000–1.5 L', 'risks' => 'Winning trust against local rivals, paying for every new customer, finding and keeping skilled technicians.'],
            ['icon' => 'sparkles', 'name' => 'Food delivery', 'cost' => '₹6–12 Lakhs', 'time' => '₹75,000–2 L', 'risks' => 'Big apps already own the habit, riders and restaurants must both be kept happy, hard to keep customers.'],
            ['icon' => 'squares', 'name' => 'Shopping', 'cost' => '₹5–10 Lakhs', 'time' => '₹60,000–1.5 L', 'risks' => 'Getting shops to list and keep stock updated, delivery problems, strong online rivals.'],
            ['icon' => 'map-pin', 'name' => 'Parcel delivery', 'cost' => '₹3.5–7 Lakhs', 'time' => '₹60,000–1.5 L', 'risks' => 'Rider pay and fuel eat the margin, lost or damaged parcels, rules for vehicles and documents.'],
            ['icon' => 'building', 'name' => 'Hotel booking', 'cost' => '₹5–10 Lakhs', 'time' => '₹50,000–1.25 L', 'risks' => 'Big travel apps own the customer, hotels must keep rooms and prices current, cancellations and refunds.'],
            ['icon' => 'clock', 'name' => 'Rentals', 'cost' => '₹3–6 Lakhs', 'time' => '₹40,000–1 L', 'risks' => 'Getting owners to list, old or false listings, deposits and disputes.'],
            ['icon' => 'star', 'name' => 'Events & tickets', 'cost' => '₹3–6 Lakhs', 'time' => '₹40,000–1 L', 'risks' => 'Few events in some months, organisers who must trust your payouts, refunds when an event is cancelled.'],
        ];
    }

    /**
     * The revenue-potential model: each row earns orders x (average order x commission % + extra per order) a month.
     * Pure arithmetic over the Super Admin's own figures; nothing is read from or promised by the live business.
     *
     * @param  list<array<string, mixed>>  $streams
     * @return array{rows: list<array<string, mixed>>, orders: float, gmv: float, earn: float}
     */
    public static function revenueModel(array $streams): array
    {
        $rows = [];
        $orders = $gmv = $earn = 0.0;
        foreach ($streams as $s) {
            $o = (float) ($s['orders'] ?? 0);
            $v = (float) ($s['value'] ?? 0);
            $p = (float) ($s['pct'] ?? 0);
            $x = (float) ($s['extra'] ?? 0);
            $e = $o * ($v * $p / 100 + $x);
            $rows[] = $s + ['earn' => round($e, 2)];
            $orders += $o;
            $gmv += $o * $v;
            $earn += $e;
        }

        return ['rows' => $rows, 'orders' => $orders, 'gmv' => round($gmv, 2), 'earn' => round($earn, 2)];
    }

    /**
     * The page content in the visitor's language: the Super Admin's words, in Telugu where FranchisePageTelugu has
     * that exact line (owner 2026-11-28). The admin screen edits raw() (always English).
     */
    public static function content(): array
    {
        return FranchisePageTelugu::translate(self::raw(), app()->getLocale());
    }

    /** The Super Admin's saved version over the defaults (a saved key wins, even an empty list), in English. */
    public static function raw(): array
    {
        $saved = json_decode((string) Setting::get(self::CONTENT, ''), true);

        return array_replace(self::defaults(), is_array($saved) ? array_intersect_key($saved, self::defaults()) : []);
    }

    public static function get(string $key): mixed
    {
        return self::content()[$key] ?? null;
    }

    public static function enabled(): bool
    {
        return (string) Setting::get(self::ENABLED, '1') !== '0';
    }

    /** The "Franchise owner" card on /partners. Needs the page on too. */
    public static function accepting(): bool
    {
        return self::enabled() && (string) Setting::get(self::ACCEPTING, '1') !== '0';
    }

    /** Module => [homepage door (picture + words), fallback icon, colour when the door has no theme colour]. */
    private const BIZ_LOOK = [
        'service' => ['services', 'wrench', '#2563EB'], 'parcel' => ['parcel', 'map', '#7C3AED'], 'rental' => ['rentals', 'building', '#0D9488'],
        'food' => ['food', 'sparkles', '#E23744'], 'grocery' => [null, 'shopping-bag', '#65A30D'], 'pharmacy' => [null, 'shield', '#0891B2'],
        'commerce' => ['shop', 'shopping-bag', '#16A34A'], 'taxi' => [null, 'map-pin', '#CA8A04'], 'hotel' => ['hotels', 'building', '#0284C7'],
        'events' => ['events', 'star', '#C026D3'], 'secondhand' => ['secondhand', 'squares', '#0D9488'],
    ];

    /**
     * The businesses live on the app anywhere (module switches), for the hero tiles, "Every business, one franchise"
     * and the business picker. Each one looks like its homepage "Explore" tile: the same picture (Super Admin's upload
     * or our drawing), name, line and colour. Only what customers can really use today; nothing switched off is shown.
     *
     * @return list<array{slug: string, label: string, title: string, line: string, note: string, image: ?string, icon: string, style: string}>
     */
    public static function liveBusinesses(): array
    {
        try {
            $activation = app(ModuleActivationService::class);
            $content = self::content();

            $live = collect(Modules::ALL)->filter(fn ($label, $slug) => $activation->isActiveAnywhere($slug));
            // Second-hand (owner 2026-11-28: "8 businesses are live but ... its showing 7"): not a module switch of its
            // own but a door customers use, on wherever some city has it switched on.
            if (self::secondHandLiveAnywhere()) {
                $live->put('secondhand', 'Second-hand');
            }

            return $live
                ->map(function ($label, $slug) use ($content) {
                    [$door, $icon, $hex] = self::BIZ_LOOK[$slug] ?? [null, 'squares', '#2563EB'];
                    $style = $door ? \App\Support\ModuleTheme::style($door) : '';
                    if ($style === '') {
                        $style = "--mod: {$hex}; --mod-soft: {$hex}1A; --mod-ink: color-mix(in srgb, {$hex} 80%, black);";
                    }

                    return [
                        'slug' => $slug,
                        'label' => $label,
                        'title' => $door ? \App\Support\SiteText::get("home.door.{$door}.title") : $label,
                        'line' => $door ? \App\Support\SiteText::get("home.door.{$door}.line") : '',
                        'note' => (string) ($content['note_'.$slug] ?? ''),
                        'image' => $door ? \App\Support\HomeDoors::imageUrl($door) : null,
                        'icon' => $icon,
                        'style' => $style,
                    ];
                })->values()->all();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /** Second-hand is on in at least one city with an active franchise (the same check as its homepage door). */
    private static function secondHandLiveAnywhere(): bool
    {
        $cityIds = \App\Models\Franchise::query()->where('status', 'active')->distinct()->pluck('city_id')->filter();

        return \App\Models\City::query()->whereIn('id', $cityIds)->get()
            ->contains(fn ($city) => \App\Support\Seo\CityModules::secondHandLiveIn($city));
    }

    /** The live business names in one line, for ":businesses" in the Super Admin's words (e.g. the comparison table). */
    public static function businessList(array $businesses): string
    {
        return implode(', ', array_column($businesses, 'title'));
    }

    /** Where every "Apply" button goes: the one partner form, franchise card picked. */
    public static function applyUrl(): string
    {
        return route('customer.partners', ['role' => self::ROLE]).'#join';
    }

    /**
     * Live numbers, read from the database. A number that is 0 is left out, so a new install never shows "0 partners".
     *
     * @return list<array{value:string, label:string}>
     */
    public static function liveStats(): array
    {
        $out = [];
        try {
            $services = Service::where('is_active', true)->count();
            if ($services > 0) {
                $out[] = ['value' => number_format($services).'+', 'label' => \App\Support\SiteText::get('franchise.stat.services')];
            }
            // Every business live on the app, the same list the page shows (it was four fixed ones until 2026-11-14).
            $live = count(self::liveBusinesses());
            // "1 business" undersells a multi-business app; the number shows once two or more are live.
            if ($live > 1) {
                $out[] = ['value' => (string) $live, 'label' => \App\Support\SiteText::get('franchise.stat.businesses')];
            }
            // Test logins (@1callfix.test) are never counted.
            $partners = Provider::where('kyc_status', 'approved')
                ->whereDoesntHave('user', fn ($q) => $q->where('email', 'like', '%'.\App\Console\Commands\TestAccountsCommand::DOMAIN))
                ->count();
            if ($partners > 0) {
                $out[] = ['value' => number_format($partners).'+', 'label' => \App\Support\SiteText::get('franchise.stat.partners')];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $out;
    }

    /**
     * Checks a full content array from the admin screen. Returns field => message; empty means it can be saved.
     *
     * @return array<string, string>
     */
    public static function validate(array $c): array
    {
        $errors = [];
        $placeholder = fn (string $s) => str_contains($s, '[') || str_contains($s, ']');

        foreach (self::TEXT as $key => [$label, $max]) {
            $v = trim((string) ($c[$key] ?? ''));
            if (mb_strlen($v) > $max) {
                $errors[$key] = "{$label}: at most {$max} characters.";
            } elseif ($placeholder($v)) {
                $errors[$key] = "{$label}: remove the [ ] placeholder before publishing.";
            }
        }
        $share = trim((string) ($c['calc_share'] ?? ''));
        if ($share !== '' && (! is_numeric($share) || (float) $share <= 0 || (float) $share > 100)) {
            $errors['calc_share'] = 'Write a number between 0 and 100, like 10, or leave it empty to hide the calculator.';
        }
        foreach (['rev_scen_low_pct', 'rev_scen_mid_pct', 'rev_scen_high_pct', 'rev_royalty_pct'] as $pct) {
            $v = trim((string) ($c[$pct] ?? ''));
            if ($v !== '' && (! is_numeric($v) || (float) $v <= 0 || (float) $v > 100)) {
                $errors[$pct] = 'Write a number between 1 and 100, or leave it empty.';
            }
        }
        $small = trim((string) ($c['rev_small_rows'] ?? ''));
        if ($small !== '' && (! ctype_digit($small) || (int) $small < 1)) {
            $errors['rev_small_rows'] = 'Write a number like 2, or leave it empty.';
        }
        foreach (['rev_cost', 'fee_all', 'fee_two', 'fee_addon', 'fee_one'] as $fee) {
            $v = trim((string) ($c[$fee] ?? ''));
            if ($v !== '' && ! ctype_digit($v)) {
                $errors[$fee] = 'Numbers only, in rupees, like 350000 (no ₹, commas or spaces).';
            }
        }
        foreach (['hero_title', 'cta_label'] as $required) {
            if (trim((string) ($c[$required] ?? '')) === '' && ! isset($errors[$required])) {
                $errors[$required] = self::TEXT[$required][0].' is needed.';
            }
        }

        foreach (self::LISTS as $key => [$label, $maxItems, $fields]) {
            $rows = $c[$key] ?? [];
            if (! is_array($rows)) {
                $errors[$key] = "{$label}: not a list.";
                continue;
            }
            if (count($rows) > $maxItems) {
                $errors[$key] = "{$label}: at most {$maxItems}.";
                continue;
            }
            foreach (array_values($rows) as $i => $row) {
                foreach ($fields as $field => $max) {
                    $v = trim((string) ($row[$field] ?? ''));
                    if ($field === 'icon') {
                        if (! in_array($v, self::ICONS, true)) {
                            $errors["{$key}.{$i}.{$field}"] = 'Pick an icon from the list.';
                        }
                        continue;
                    }
                    if ($v === '') {
                        if (in_array("{$key}.{$field}", self::OPTIONAL_FIELDS, true)) {
                            continue;
                        }
                        $errors["{$key}.{$i}.{$field}"] = 'Fill this in, or remove the row.';
                    } elseif ($key === 'streams' && in_array($field, ['orders', 'value', 'pct', 'extra'], true) && (! is_numeric($v) || (float) $v < 0 || ($field === 'pct' && (float) $v > 100))) {
                        $errors["{$key}.{$i}.{$field}"] = $field === 'pct' ? 'A number from 0 to 100.' : 'A number, 0 or more (no ₹ or commas).';
                    } elseif (mb_strlen($v) > $max) {
                        $errors["{$key}.{$i}.{$field}"] = "At most {$max} characters.";
                    } elseif ($placeholder($v)) {
                        $errors["{$key}.{$i}.{$field}"] = 'Remove the [ ] placeholder before publishing.';
                    }
                }
            }
        }

        return $errors;
    }

    /** Clean a content array down to known keys and trimmed strings, ready to store. */
    public static function clean(array $c): array
    {
        $out = [];
        foreach (self::TEXT as $key => $_) {
            $out[$key] = trim((string) ($c[$key] ?? ''));
        }
        foreach (self::LISTS as $key => [$_l, $_m, $fields]) {
            $out[$key] = array_values(array_map(
                fn ($row) => array_map(fn ($f) => trim((string) ($row[$f] ?? '')), array_combine(array_keys($fields), array_keys($fields))),
                is_array($c[$key] ?? null) ? $c[$key] : [],
            ));
        }
        foreach (self::SWITCHES as $key => $_) {
            $out[$key] = (bool) ($c[$key] ?? false);
        }

        return $out;
    }
}
