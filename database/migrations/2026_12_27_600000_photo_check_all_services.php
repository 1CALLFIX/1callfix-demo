<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner 2026-12-27: "check all the services images thoroughly, change duplicates and images not related, every image HD".
 * All 258 photos on live were looked at. These 98 change: old pictures of 65 to 532 px, one photo shared by several
 * categories, subcategories or services, and heavy PNGs. Each new Unsplash photo was looked at and is used once.
 * A row changes only while it still has the photo it had at the check, so the team's own change since then stays.
 */
return new class extends Migration
{
    /** [table, id, old photo, new photo]: a storage path, or an Unsplash photo id */
    public const PHOTOS = [
        ['service_categories', 7, '1792799888905-8696bd32a11a', '1753964724380-2c5ae02512a8'], // Appliance Repair
        ['service_categories', 8, '1721333089073-215a56fd710c', '1593640495253-23196b27a87f'], // Computer Repair
        ['service_categories', 9, '1721333089073-215a56fd710c', '1528312635006-8ea0bc49ec63'], // CCTV
        ['service_categories', 10, '1721333089073-215a56fd710c', '1594915440248-1e419eba6611'], // IT & Networking
        ['service_categories', 13, 'subcategories/61iuXSKzXl7wGKI0QmdhWRtwPgMS3qY9apqZw5rl.png', '1676210134188-4c05dd172f89'], // Plumbing
        ['service_categories', 15, 'subcategories/njieOsA34vGm8CgV8TdKb74w7fybeYeMlcwCVNPZ.png', '1694715669993-ea0022b470f7'], // Packers & Movers
        ['service_categories', 16, 'subcategories/dknDDJBErZAboHFWKIztZv2TvIlejNTApPvGOzY1.png', '1765518440022-10242cc86895'], // Installation & Gardening
        ['service_categories', 18, '1613844044163-1ad2f2d0b152', '1786295866839-d17f879c65cd'], // Painting
        ['service_subcategories', 2, 'subcategories/UxZuwZGhPx5WhruyRt4irhC7wxQwxK8098E5tJj7.png', '1785974040340-7991fefbf76f'], // AC Repair > Window AC
        ['service_subcategories', 3, 'subcategories/0jHKxLkdhgxDKzlUpJ8d79aegMFPSPoo3dlu9GgL.png', '1721152531946-040f73b312e2'], // AC Repair > Other AC
        ['service_subcategories', 10, 'subcategories/lZ813Z6JfeqbQ0owcqPYHLQQdKoQYv07mpBcVOEW.png', '1614598642118-7841d2d5bc18'], // Appliance Repair > Water Purifier
        ['service_subcategories', 12, 'subcategories/xw5OtqbKYC2esnBSQbVq2OLSxvnayjHU7dWKtBHU.png', '1636299385442-5e2b2ab8e495'], // Appliance Repair > Chimney
        ['service_subcategories', 13, 'subcategories/61iuXSKzXl7wGKI0QmdhWRtwPgMS3qY9apqZw5rl.png', '1646592491489-ebdf758b9d11'], // Plumbing > Taps & Mixers
        ['service_subcategories', 14, '1758101755915-462eddc23f57', '1792630862082-9c9256b82a56'], // Electrical > Fans & Lights
        ['service_subcategories', 43, '1687819280272-95f9d2a3cdab', '1751486289947-4f5f5961b3aa'], // Electrical > Switches & Sockets
        ['service_subcategories', 44, '1621905251189-08b45d6a269e', '1553873002-785d775854c9'], // Electrical > Wiring
        ['service_subcategories', 45, '1576446470246-499c738d1c8e', '1576446468729-7674e99608f5'], // Electrical > MCB & Fuse
        ['service_subcategories', 15, '1779031242515-205111711b23', '1631396326838-de37e5f8bcbc'], // Carpentry > Furniture Repair
        ['service_subcategories', 17, 'subcategories/QW24h0GHIE04NkCcZ51LaiuzjswFQSCyELxuaWsX.png', '1766040923580-16ad32fae8b4'], // Packers & Movers > Packing
        ['service_subcategories', 18, 'subcategories/njieOsA34vGm8CgV8TdKb74w7fybeYeMlcwCVNPZ.png', '1730154838368-c37b1fdebcf6'], // Packers & Movers > Home Shifting
        ['service_subcategories', 19, 'subcategories/dknDDJBErZAboHFWKIztZv2TvIlejNTApPvGOzY1.png', '1567361602593-987543f95be7'], // Installation & Gardening > Item Installation
        ['service_subcategories', 20, 'subcategories/D2ocGduNUW8PwQp4bnkL0UfxA600QxTPKfevy1g8.png', '1700689807667-82630348b301'], // Installation & Gardening > Landscaping
        ['service_subcategories', 22, '1721333089073-215a56fd710c', '1544281679-70f2022b5ced'], // Laptop Repair > Laptop Repair
        ['service_subcategories', 23, '1612815154858-60aa4c59eaa6', '1650094980833-7373de26feb6'], // Computer Repair > Printer Service
        ['service_subcategories', 24, '1589935447067-5531094415d1', '1563920443079-783e5c786b83'], // CCTV > CCTV Service
        ['service_subcategories', 26, '1606904825846-647eb07f5be2', '1745847768408-b7b83796cae6'], // IT & Networking > Wi-Fi Setup
        ['service_subcategories', 28, 'subcategories/sMfx6AaQhSUPdSQJuBGFJpcZu03Mt46490ri5tDB.png', '1671040690726-b78261eff126'], // IT & Networking > Breakdown Help
        ['service_subcategories', 29, 'subcategories/2l9L4PdaGwi3PrgwojMoQGQFulWNxIg76AlelgPr.png', '1719461341347-dac3e2087b59'], // Blood Test > Popular Packages
        ['service_subcategories', 31, 'subcategories/cvNBaxAKi8uUBX8zU4V5PIIYwlhycJWq9csCZstF.png', '1593702295094-aea22597af65'], // Beauty Care > Men's Salon
        ['service_subcategories', 32, 'subcategories/R54rMvxEIevjPVdyHu6ykLLZRtqEd705yF28vSEl.png', '1728221052130-810b42a6130e'], // Beauty Care > Mens Bridal Makeup
        ['service_subcategories', 33, 'subcategories/RhDzjLXbT0ZCOcLQaeVpy7jeqZEhs6u1agKpGCc0.png', '1559599101-f09722fb4948'], // Beauty Care > Women's Salon
        ['service_subcategories', 34, 'subcategories/93nXvmNfsVU5mLnbwHrn3xXNb660PasI0X1cm0I3.png', '1684868264466-4c4fcf0a5b37'], // Beauty Care > Womens Bridal Makeup
        ['service_subcategories', 46, '1580401410158-1f0b0a406762', '1698031610493-c19fa20dfeab'], // Plumbing > Pipes & Leaks
        ['service_subcategories', 47, '1656646523723-b660b32dbaaf', '1668910227848-8b604673e051'], // Plumbing > Toilet & Flush
        ['service_subcategories', 48, '1654440122140-f1fc995ddb34', '1763100351670-756f71d57c9f'], // Plumbing > Drain Blockage
        ['service_subcategories', 49, '1787672358293-7d58b1fc2d6c', '1693463735697-73df1f35930d'], // Plumbing > Water Tank & Motor
        ['service_subcategories', 50, '1571018400279-7f33252d0ad6', '1653971858625-9cb23d0dca80'], // Carpentry > Furniture Assembly
        ['service_subcategories', 51, '1772338537689-056082f100a9', '1601760561441-16420502c7e0'], // Carpentry > Cupboards
        ['service_subcategories', 52, '1722605090433-41d1183a792d', '1682662044733-9120471befc7'], // Interior Design > Modular Kitchen
        ['service_subcategories', 53, '1631889993877-71e193bf79b8', '1631048499455-4f9e26f23b9f'], // Interior Design > Wardrobes
        ['service_subcategories', 54, '1720247520862-7e4b14176fa8', '1667893310241-08bf719d6fce'], // Interior Design > False Ceiling
        ['service_subcategories', 55, '1768144092684-c1a5dd6c7aad', '1704040686428-7534b262d0d8'], // Interior Design > Full Home Interiors
        ['service_subcategories', 56, '1562259949-e8e7689d7828', '1693985120993-e9b203ce7631'], // Painting > Room Painting
        ['service_subcategories', 57, '1511822148790-e7b58ba14c72', '1652829069862-87874e119527'], // Painting > Full Home Painting
        ['service_subcategories', 58, '1674485169641-bcb2bf6f1df9', '1635424709845-3a85ad5e1f5e'], // Painting > Waterproofing
        ['service_subcategories', 59, '1740657254989-42fe9c3b8cce', '1585421514284-efb74c2b69ba'], // Home Cleaning > Full Home Cleaning
        ['service_subcategories', 60, '1776585617123-84cb50100bd0', '1714479120969-436c216a3cd4'], // Home Cleaning > Bathroom Cleaning
        ['service_subcategories', 61, '1647381518264-97ff1835026f', '1583907659441-addbe699e921'], // Home Cleaning > Kitchen Cleaning
        ['service_subcategories', 62, '1686178827149-6d55c72d81df', '1664623770970-a49e994b096b'], // Home Cleaning > Sofa Cleaning
        ['service_subcategories', 63, '1727198634627-645ef5356455', '1643578918159-2ab8889c7471'], // Pest Control > Cockroach & Ant
        ['service_subcategories', 64, '1612960891902-b525d250aa89', '1562123404-528b41e573a0'], // Pest Control > Termite
        ['service_subcategories', 65, '1698566445612-b6e552371334', '1707943768453-7850f916ebde'], // Pest Control > Mosquito
        ['service_subcategories', 66, '1747659629851-a92bd71149f6', '1581578017093-cd30fce4eeb7'], // Pest Control > General Pest Control
        ['service_subcategories', 67, '1647376036543-f9f543601a1d', '1582582621959-48d27397dc69'], // Pest Control > Bed Bugs
        ['service_subcategories', 68, '1650569663281-44a28c984e2a', '1623220988124-bcd1bad9a408'], // Bike Service > Service & Repairs
        ['service_subcategories', 69, '1600920716019-2da25833765d', '1769028886710-3ecefa6d0acd'], // Bike Service > Puncture & Breakdown
        ['services', 57, '1758101755915-462eddc23f57', '1625276254563-f0fbbf66a5e7'], // Electrical > Wiring > New Wiring Work
        ['services', 93, '1626806787461-102c1bfaaea1', '1762341123204-b4c3e04e6e93'], // Electrical > Switches & Sockets > Fridge or Washing Machine Point Fitting
        ['services', 116, '1758273238415-01ec03d9ef27', '1758272421516-9593de0fb5bf'], // Home Cleaning > Full Home Cleaning > General Home Cleaning
        ['services', 165, '1650569663281-44a28c984e2a', '1650569663338-f6921d483868'], // Bike Service > Service & Repairs > Bike Full Service
        ['services', 1, 'services/LCRWknCTnxSqG5u5h0YJxGuaPYh1T83IsaFs2dJI.jpg', '1721045030396-a6af775ba1f7'], // AC Repair > Split AC > Split AC General Service
        ['services', 2, 'services/RZyZ3hU7QsIyFhuhM7MlZ3MdkMqrXi7mhTNoUsjz.jpg', '1792799881226-e841c0f9c125'], // AC Repair > Split AC > Split AC Repair
        ['services', 5, 'services/y4W2jhZL4P2zEAMEskJbcRCeQrUeIE0yTQFXOMez.jpg', '1778355603636-1b06fb1db14b'], // AC Repair > Split AC > Split AC Chemical Wash
        ['services', 6, 'services/xwXmnVunOkiA3BV0Dd5e2NB5jDrUMKahkI98S0oU.jpg', '1776860150250-757406c52438'], // AC Repair > Split AC > Split AC Full Service
        ['services', 7, 'services/mBkbqwNv4FmjbD7g62PXiD2NCSAp6fgxpVC8cC4u.jpg', '1546079406-046e141edf3d'], // AC Repair > Split AC > Split AC Install
        ['services', 8, 'services/pEnMJVljW65ZzYG98iYzwSqxWXQgcxbI1qRZvdJY.jpg', '1757219525975-03b5984bc6e8'], // AC Repair > Split AC > Split AC Un-Install
        ['services', 9, 'services/y1dggMA2fCgvQlnPqOCDKTP2TPp3zcc2vmF95aIm.jpg', '1722010811002-a772b2066890'], // AC Repair > Split AC > Split AC Shifting
        ['services', 10, 'services/8QqLCUQLvVklaGeZ6KJWIxXDsdP5X5jj4rlpYXcD.jpg', '1694532438941-06bb0d95dae5'], // AC Repair > Split AC > Split AC Gas Top- Up
        ['services', 11, 'services/8QqLCUQLvVklaGeZ6KJWIxXDsdP5X5jj4rlpYXcD.jpg', '1584774354932-62ceb99e6053'], // AC Repair > Split AC > Split AC Gas Charging Full
        ['services', 19, 'services/DUv06r97B2OiOnRkMljqO4jpishdULM3r8WBdluu.jpg', '1737012197886-7d5a52ded45b'], // AC Repair > Other AC > Other AC Service
        ['services', 18, 'services/u91JELpKwrw4KmzqWOxbKrWpm5mAncKiMEqIETeU.jpg', '1785682118449-21da8825754d'], // AC Repair > Other AC > Other AC Repair
        ['services', 20, 'services/JqI7dapx02aIpxuTbPOEiKk2kj5mvF4ymiyf0ctU.jpg', '1637296001293-9b5ed34740f9'], // AC Repair > Other AC > Other AC Gas Refill
        ['services', 21, 'services/v72whIMw8FAGwkhsHnqiFTAb9XeFFRqxLFBp52p1.jpg', '1662220984920-3bd1f88e846f'], // Appliance Repair > Washing Machine > Washing Machine Service
        ['services', 22, 'services/DkYdoaVBrBlTYY9EnCLLS9rZwwhGi0p0NVJHFnId.jpg', '1742344334609-a92761c4b1d5'], // Appliance Repair > Washing Machine > Washing Machine Repair
        ['services', 23, 'services/txHUmHdrL3axvVBU8PFJqHtpSCZT5J0SfF1fPKAL.jpg', '1722764375817-4f9ca20aefc1'], // Appliance Repair > Washing Machine > Washing Machine Install
        ['services', 24, 'services/n7cIbCUQKJ3LbuiMFa6pkyL8DGE7EOScVcGrzia8.jpg', '1722603929403-de9e80c46a9a'], // Appliance Repair > Refrigerator/Fridge > Refrigerator | Fridge Service
        ['services', 26, 'services/q1B2HCrPq1Um6JzD8E3yn7N8kFDyy5wVE9z0pq4E.jpg', '1716846135834-ae0490d08c83'], // Appliance Repair > TV Repair > TV Repair
        ['services', 27, 'services/RNhvwM2sQm9PyLn0ytGwYzVrAVVUI6DdRCUYQYa7.jpg', '1633604712918-6ab1173d0ecd'], // Appliance Repair > TV Repair > TV Install
        ['services', 28, 'services/pzUp6HE40yFnZePW8aKgy7Wcz4D84q9SMxfu4r7t.jpg', '1773867567704-6e39f26a5655'], // Appliance Repair > TV Repair > TV Un-Install
        ['services', 35, 'services/2DftzKnHQcZ5MrbIdxxhanQ3S2bTbarMrjxJ4TQU.jpg', '1765211003026-f7666ea3a948'], // Appliance Repair > Inverter Repair > Inverter Repair
        ['services', 36, 'services/wd94MZZOzM19VU58ZHvytv3ojpsqh422iw81BK1c.jpg', '1766507680004-1c71007aefe5'], // Appliance Repair > Inverter Repair > Inverter Install
        ['services', 37, 'services/odGEc2t2CO68DrFriU5oVttWkcWSIGou76zscERV.jpg', '1742899273038-67ff67477663'], // Appliance Repair > Inverter Repair > Inverter Un-Install
        ['services', 38, 'services/p9uHZEYsry9AtIx4YRl52lIlz4UNbVa0AOQEUakw.jpg', '1674516598933-f0dba8d5903b'], // Appliance Repair > Grinder/Mixie Repair > Grinder | Mixie Repair
        ['services', 39, 'services/poVi8qkGrm0WFL9GnlyB1nqA9Gj7EfOe79SopjHJ.jpg', '1654220691341-be23a137bd0c'], // Appliance Repair > Water Purifier > Water Purifier Repair
        ['services', 40, 'services/5BUzoVPBQyW64jZQThscvils274AOS8L7XlLVuIy.jpg', '1659346435902-9bd10146b5d9'], // Appliance Repair > Water Purifier > Water Purifier Install
        ['services', 41, 'services/ThOluadw1tVDeQE6B5HRI9eavBxjBNMPHTGEerPQ.jpg', '1661767013569-da7dce8ea409'], // Appliance Repair > Water Purifier > Water Purifier Un-Install
        ['services', 43, 'services/7B1on7fP2lku6U8aQBCdku1buSeddWGiunAi7jdF.jpg', '1722605904854-a55f19b523ac'], // Appliance Repair > Chimney > Chimney Service
        ['services', 44, 'services/V4a18h4pOktNzBS5Dtn4DVIsiV5Ur7EhaV1sIJFc.jpg', '1714358013380-b75b16127007'], // Appliance Repair > Chimney > Chimney Repair
        ['services', 45, 'services/qiJ1JnfVgXdVFWFOe5gdLBo5l7c9edIgCe0g56FO.jpg', '1629042306650-62a83c847b15'], // Appliance Repair > Chimney > Chimney Install
        ['services', 46, 'services/BDWKjHpbxsScFyOWtbbT7i9SF3AM8kx5zyV7C63E.jpg', '1556908493-4ac5f138ab77'], // Appliance Repair > Chimney > Chimney Un-Install
        ['services', 3, 'services/y4W2jhZL4P2zEAMEskJbcRCeQrUeIE0yTQFXOMez.jpg', '1787496994867-939269b4d323'], // AC Repair > Split AC > Split AC Jet Service
        ['services', 4, 'services/y4W2jhZL4P2zEAMEskJbcRCeQrUeIE0yTQFXOMez.jpg', '1634207523205-cf9ef97a31d1'], // AC Repair > Split AC > Split AC Foam Service
        ['service_subcategories', 11, 'subcategories/11tNFg33sNLt0Ox6ArJa0BVyG0ymaLgrgOvb9tu5.png', '1719639946820-40dce8ae4d30'], // Appliance Repair > Air Cooler Repair
        ['services', 42, 'services/okHrhNWN9h58EIfjuz4FM4pi68kRjcURaKgmpXwk.jpg', '1713874990887-6e76a16a2884'], // Appliance Repair > Air Cooler Repair > Air Cooler Repair
        ['service_subcategories', 7, 'subcategories/YlCpf879LmpYWVWdPVeyAlL5npJ9GuQONF6PUk1a.png', '1783685633414-a32b931e5b97'], // Appliance Repair > Geyser Repair
        ['services', 29, 'services/ZhkqzZmzfqAmfnjwu1LFLwc7t6NmChEu545F1YkE.jpg', '1575299737366-39c143459bc5'], // Appliance Repair > Geyser Repair > Gas Geyser Repair
        ['services', 32, 'services/YnCXpbg6SIv7DQsUcgyyDWhV1DeoqkBv0bgq8gpE.jpg', '1594233078955-e1f73a02ebb2'], // Appliance Repair > Geyser Repair > Geyser Repair
        ['services', 16, 'services/SNW4zTabO9y4084VpFlXVKoRBtBj6hPpVoRWw5Lk.jpg', '1727925831078-fff9051cd4ed'], // AC Repair > Window AC > Window AC Shifting
    ];

    public function up(): void
    {
        foreach (self::PHOTOS as [$table, $id, $old, $new]) {
            $this->swap($table, $id, $old, $new);
        }
    }

    public function down(): void
    {
        foreach (self::PHOTOS as [$table, $id, $old, $new]) {
            $this->swap($table, $id, $new, $old);
        }
    }

    private function swap(string $table, int $id, string $from, string $to): void
    {
        $column = $table === 'services' ? 'cover_image' : 'image';
        DB::table($table)->where('id', $id)->where($column, self::value($from))->update([$column => self::value($to)]);
    }

    /** What the column holds for a photo. */
    public static function value(string $photo): string
    {
        return str_contains($photo, '/') ? $photo : "https://images.unsplash.com/photo-{$photo}?w=1200&q=80&auto=format&fit=crop";
    }
};
