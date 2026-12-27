<?php

use App\Models\Service;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner 2026-12-27: "there are no images of the services, add at least 1 HD image". One Unsplash photo for each of the
 * 119 ready-made jobs, each looked at before it was chosen. (The owner's own gallery is mostly under 300 px wide.)
 * A subcategory without a photo takes the photo of its first ready-made job. Only empty photos are filled, so one the
 * team uploaded stays. Same kind of address as the category photos; the models show both paths and URLs. Data only.
 */
return new class extends Migration
{
    /** job name => Unsplash photo id */
    public const PHOTOS = [
        'Refrigerator | Fridge Repair' => '1721613877687-c9099b698faa',
        'Ceiling Fan Repair' => '1677959098115-1aafeb9313c0',
        'Ceiling Fan Installation' => '1576503963299-fcd31822b523',
        'Light Fitting' => '1508232069669-e31574bd5320',
        'Switch or Socket Repair' => '1687819280272-95f9d2a3cdab',
        'New Switchboard Fitting' => '1795575634200-900eb4a183bf',
        'Wiring Repair' => '1621905251189-08b45d6a269e',
        'New Wiring Work' => '1758101755915-462eddc23f57',
        'MCB or Fuse Repair' => '1576446470246-499c738d1c8e',
        'AC Power Point Fitting' => '1759772238012-9d5ad59ae637',
        'Fridge or Washing Machine Point Fitting' => '1626806787461-102c1bfaaea1',
        'New Electric Point' => '1767514536575-82aaf8b0afc4',
        'Inverter or Stabilizer Connection' => '1780445392417-68b9dccc45f2',
        'Tap Repair' => '1637939157373-2198d933afdf',
        'Tap or Mixer Installation' => '1629078692818-c5a0443f4ae3',
        'Pipe Leak Repair' => '1580401410158-1f0b0a406762',
        'Flush Tank Repair' => '1656646523723-b660b32dbaaf',
        'Toilet Seat Installation' => '1569597967185-cd6120712154',
        'Drain Blockage Removal' => '1654440122140-f1fc995ddb34',
        'Water Tank Cleaning' => '1787672358293-7d58b1fc2d6c',
        'Water Motor Repair' => '1649038780045-235e4b6e40b4',
        'Shower Repair or Fitting' => '1627008952471-a0339ea450c7',
        'Sink or Wash Basin Repair' => '1747227830516-b9643cc377fb',
        'Jet Spray (Health Faucet) Fitting' => '1738787411537-611a923a6ce6',
        'Bathroom Tile Grouting' => '1699543909013-4b9c73081b48',
        'Toilet Repair' => '1589824783837-6169889fa20f',
        'Water Tank Leak or Valve Repair' => '1639600993675-2281b2c939f0',
        'Furniture Repair Visit' => '1679797850019-3d0d8659a695',
        'Door Repair' => '1603468969098-58d768cc57dd',
        'Door Lock Repair or Fitting' => '1562259929-b4e1fd3aef09',
        'Bed or Table Assembly' => '1571018400279-7f33252d0ad6',
        'Cupboard Repair' => '1772338537689-056082f100a9',
        'Bed or Sofa Repair' => '1699901524281-423398392936',
        'New Furniture Making' => '1659930087003-2d64e33181f7',
        'Window Repair' => '1646640381839-02748ae8ddf0',
        'Mosquito Net Fitting' => '1789857431858-47e75dbca05b',
        'Door Lock Opening (Lost Key)' => '1685886069739-c1b96bba7953',
        'Modular Kitchen Work' => '1722605090433-41d1183a792d',
        'Wardrobe Work' => '1631889993877-71e193bf79b8',
        'False Ceiling Work' => '1720247520862-7e4b14176fa8',
        'Full Home Interior Work' => '1768144092684-c1a5dd6c7aad',
        'Interior Designer Visit' => '1730342754687-956c90fb0db9',
        'New Home Interior Design' => '1770200574989-a4cca2c70c00',
        'Full Home Renovation' => '1618832515490-e181c4794a45',
        'Small Renovation Work' => '1768839725085-829e6ac7ac26',
        'Tiles, Marble or Granite Work' => '1734079692087-91bac04efcd1',
        'One Room Painting' => '1562259949-e8e7689d7828',
        'Full Home Painting Work' => '1511822148790-e7b58ba14c72',
        'Roof or Wall Waterproofing' => '1674485169641-bcb2bf6f1df9',
        'Wall Art or Design Painting' => '1665947765226-12cf3f16409f',
        'House Front Painting' => '1613844044163-1ad2f2d0b152',
        'Full Building Painting' => '1785234598179-24bf745a33ad',
        'Slab or Wall Leakage Repair' => '1693594559531-e057f85f5ff0',
        'Full Home Deep Cleaning' => '1740657254989-42fe9c3b8cce',
        'Bathroom Deep Cleaning' => '1776585617123-84cb50100bd0',
        'Kitchen Deep Cleaning' => '1647381518264-97ff1835026f',
        'Sofa Shampoo Cleaning' => '1686178827149-6d55c72d81df',
        'General Home Cleaning' => '1758273238415-01ec03d9ef27',
        'Cleaning After Painting or Work' => '1758523670739-0d26a3ee976d',
        'Cleaning After a Party' => '1794123879907-1017ace38664',
        'Office Cleaning' => '1781637590564-01c65dbf2039',
        'Cockroach and Ant Treatment' => '1727198634627-645ef5356455',
        'Termite Treatment' => '1612960891902-b525d250aa89',
        'Mosquito Treatment' => '1698566445612-b6e552371334',
        'General Pest Control Treatment' => '1747659629851-a92bd71149f6',
        'Bed Bug Treatment' => '1647376036543-f9f543601a1d',
        'Home Shifting Within the City' => '1601467995997-ac1ae9a8fff4',
        'Packing Help' => '1600725935160-f67ee4f6084a',
        '1 BHK Shifting' => '1714647211902-bb711d643a17',
        '2 BHK Shifting' => '1657049199023-87fb439d47c5',
        '3 BHK Shifting' => '1707407087163-7ab35bca9ffc',
        'TV, Curtain or Shelf Fitting' => '1676630656246-3047520adfdf',
        'Garden Care Visit' => '1617576683096-00fc8eecb3af',
        'Artificial Grass Fitting' => '1783125127199-860da9744dcc',
        'Drilling and Wall Hanging' => '1592054286113-649ba108e968',
        'Landscaping Work' => '1597201278257-3687be27d954',
        'Laptop Windows Install' => '1588872657578-7efd1f1555ed',
        'Laptop Windows Install with Data Backup' => '1610414330910-5f46ecb309e1',
        'Laptop Software Install' => '1504868584819-f8e8b4b6d7e3',
        'Laptop Antivirus Install' => '1614064641938-3bbee52942c7',
        'Laptop Not Switching On' => '1658240527554-9cf987b4de49',
        'Laptop On but No Display' => '1515803171005-2d5e90f7b4d3',
        'Laptop Checkup (Other Problem)' => '1654593114209-d915f46be333',
        'Desktop Windows Install' => '1587831990711-23ca6441447b',
        'Desktop Windows Install with Data Backup' => '1703756291643-df456ffc8079',
        'Desktop Software Install' => '1499951360447-b19be8fe80f5',
        'Desktop Antivirus Install' => '1654588831193-0285dab84d5a',
        'Desktop Not Switching On' => '1604754742629-3e5728249d73',
        'Desktop On but No Display' => '1527443224154-c4a3942d3acf',
        'Desktop Checkup (Other Problem)' => '1676630444903-163fe485c5d1',
        'Printer Repair' => '1706895040634-62055892cbbb',
        'Printer Installation' => '1612815154858-60aa4c59eaa6',
        'CCTV Repair' => '1666613789268-e8f311259920',
        'New CCTV Installation' => '1549109926-58f039549485',
        'CCTV Removal or Shifting' => '1589935447067-5531094415d1',
        'CCTV Mobile Viewing Setup' => '1715869428589-366729e7fdcd',
        'Network (LAN) Problem Repair' => '1544197150-b99a580bb7a8',
        'LAN Cable Laying' => '1683322499436-f4383dd59f5a',
        'Router or Switch Setup' => '1682559736721-c2e77ff4c650',
        'Intercom Repair or Fitting' => '1477083674134-3f8aff18ad3a',
        'Biometric Attendance Machine Setup' => '1585079374502-415f8516dcc3',
        'Wi-Fi Router Setup' => '1606904825846-647eb07f5be2',
        'Wi-Fi Problem Repair' => '1681383064412-171e5bee5f6e',
        'Engineer Visit for Breakdown' => '1731694411560-050e5b91e943',
        'Bike Full Service' => '1650569663281-44a28c984e2a',
        'Bike General Checkup' => '1578474005126-89909099fed6',
        'Bike Minor Repairs' => '1517524206127-48bbd363f3d7',
        'Bike Puncture Repair' => '1600920716019-2da25833765d',
        'Bike Breakdown Help' => '1766170507864-cdd271978132',
        "Men's Haircut" => '1593702275687-f8b402bf1fb5',
        "Men's Shave" => '1532710093739-9470acff878f',
        "Men's Facial" => '1728949202477-bad2935775cb',
        "Kids' Haircut" => '1521490683712-35a1cb235d1c',
        'Groom Makeup' => '1762709413447-15781dbc08f7',
        "Women's Haircut" => '1562322140-8baeececf3df',
        "Women's Facial" => '1570172619644-dfd03ed5d881',
        'Bride Makeup' => '1638628064365-f08ad0ec8245',
        'Mehandi for Hands' => '1792928179580-e7428974d383',
        'Bridal Mehandi for Hands and Feet' => '1730003873829-09b4b16444c1',
    ];

    public function up(): void
    {
        foreach (self::PHOTOS as $name => $id) {
            $this->jobs()->where('name', $name)->where(fn ($q) => $q->whereNull('cover_image')->orWhere('cover_image', ''))
                ->update(['cover_image' => $this->url($id)]);
        }

        $subs = DB::table('service_subcategories')->where(fn ($q) => $q->whereNull('image')->orWhere('image', ''))->pluck('id');
        foreach ($subs as $subId) {
            $photo = $this->jobs()->where('subcategory_id', $subId)->whereNull('deleted_at')
                ->whereNotNull('cover_image')->where('cover_image', '!=', '')->orderBy('sort_order')->orderBy('id')->value('cover_image');
            if ($photo !== null) {
                DB::table('service_subcategories')->where('id', $subId)->update(['image' => $photo]);
            }
        }
    }

    public function down(): void
    {
        // Data only. Change a photo in Services, or restore the pre-deploy backup.
    }

    private function jobs()
    {
        return DB::table('services')->where('external_id', 'like', Service::PRICE_NEEDED.'%');
    }

    private function url(string $id): string
    {
        return "https://images.unsplash.com/photo-{$id}?w=1200&q=80&auto=format&fit=crop";
    }
};
