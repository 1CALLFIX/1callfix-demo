<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Careers posters (owner 2026-12-25: "every job should carry a image about that job", a detailed poster in English and
 * Telugu): the job's own photo (blank = its team's photo) and its Telugu words {title, summary, duties, requirements,
 * perks}. The three launch jobs get their Telugu here, only while their English is still the launch wording.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_openings', function (Blueprint $table) {
            $table->string('photo_path')->nullable()->after('perks');
            $table->json('telugu')->nullable()->after('photo_path');
        });

        foreach (self::telugu() as $slug => [$title, $firstDuty, $words]) {
            $job = DB::table('job_openings')->where('slug', $slug)->where('title', $title)->first();
            if ($job && (json_decode((string) $job->duties, true)[0] ?? null) === $firstDuty) {
                DB::table('job_openings')->where('id', $job->id)->update(['telugu' => json_encode($words, JSON_UNESCAPED_UNICODE)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('job_openings', function (Blueprint $table) {
            $table->dropColumn(['photo_path', 'telugu']);
        });
    }

    /** slug => [English title, first English duty, Telugu words] */
    private static function telugu(): array
    {
        return [
            'partner-onboarding-executive' => ['Partner Onboarding Executive (Field)', 'Visit local businesses in your area every day and explain 1CallFix in Telugu', [
                'title' => 'పార్ట్‌నర్ ఆన్‌బోర్డింగ్ ఎగ్జిక్యూటివ్ (ఫీల్డ్)',
                'summary' => 'నెల్లూరులోని షాపులు, రెస్టారెంట్లు, బేకరీలు, హోటళ్లు, ఫంక్షన్ హాళ్ల యజమానులను కలవండి. 1CallFixలో అమ్మడం ఎంత సులభమో చూపించి, యాప్‌లో మొదలుపెట్టడానికి వారికి సహాయం చేయండి.',
                'duties' => [
                    'రోజూ మీ ఏరియాలోని వ్యాపారులను కలిసి 1CallFix గురించి తెలుగులో చెప్పాలి',
                    'చిన్న వీడియోలు చూపించి, యజమాని ఫోన్‌లోనే సైన్ అప్ చేయించాలి',
                    'ఫోటోలు, మెనూ లేదా వస్తువులు, ధరలు పెట్టడంలో సహాయం చేయాలి',
                    'షాప్ ఆమోదం పొంది యాప్‌లో కనిపించే వరకు ఫాలో అప్ చేయాలి',
                    'కలిసిన వ్యాపారుల వివరాలతో రోజూ చిన్న రిపోర్ట్ ఇవ్వాలి',
                ],
                'requirements' => [
                    'తెలుగు బాగా మాట్లాడాలి, కొద్దిగా ఇంగ్లీష్ రావాలి',
                    'సొంత టూ-వీలర్, డ్రైవింగ్ లైసెన్స్ ఉండాలి',
                    'స్మార్ట్‌ఫోన్ ఉండాలి, యాప్‌లు వాడటం రావాలి',
                    'షాప్ యజమానులతో స్నేహంగా, ధైర్యంగా మాట్లాడాలి',
                    'ఫ్రెషర్లు కూడా అప్లై చేయవచ్చు; సేల్స్ లేదా ఫీల్డ్ అనుభవం ఉంటే ఇంకా మంచిది',
                ],
                'perks' => ['పని మొదలుపెట్టే ముందే యాప్‌పై శిక్షణ', 'మీ సొంత ఊరిలోనే పని', 'నెల్లూరులోని కొత్త కంపెనీతో పాటు ఎదగండి'],
            ]],
            'customer-support-executive' => ['Customer Support Executive (Telugu & English)', 'Answer calls and WhatsApp messages from customers and partners', [
                'title' => 'కస్టమర్ సపోర్ట్ ఎగ్జిక్యూటివ్ (తెలుగు & ఇంగ్లీష్)',
                'summary' => '1CallFix తరఫున స్నేహంగా మాట్లాడే గొంతు మీదే. కస్టమర్లకు, పార్ట్‌నర్లకు కాల్స్, వాట్సాప్‌లో తెలుగు, ఇంగ్లీష్‌లో సహాయం చేయండి. షిఫ్ట్‌లలో పని.',
                'duties' => [
                    'కస్టమర్లు, పార్ట్‌నర్ల కాల్స్, వాట్సాప్ మెసేజ్‌లకు సమాధానం ఇవ్వాలి',
                    'సర్వీస్ బుక్ చేయడం, ఆర్డర్ పెట్టడం, ట్రాక్ చేయడంలో సహాయం చేయాలి',
                    'పార్ట్‌నర్‌తో మాట్లాడి సమస్య పరిష్కరించి, కస్టమర్‌కు ఎప్పటికప్పుడు చెప్పాలి',
                    'ప్రతి ఫిర్యాదును నమోదు చేసి, పూర్తయ్యే వరకు ఫాలో అప్ చేయాలి',
                    'కొత్త కస్టమర్లు, పార్ట్‌నర్లకు కాల్ చేసి అంతా బాగుందో లేదో అడగాలి',
                ],
                'requirements' => [
                    'తెలుగు అనర్గళంగా, ఇంగ్లీష్ బాగా మాట్లాడాలి',
                    'ఓపికగా, మర్యాదగా వినాలి',
                    'కంప్యూటర్, స్మార్ట్‌ఫోన్ వాడటం రావాలి',
                    'షిఫ్ట్‌లలో పని చేయడానికి సిద్ధంగా ఉండాలి',
                    'ఫ్రెషర్లు కూడా అప్లై చేయవచ్చు; కాల్ సెంటర్ లేదా సపోర్ట్ అనుభవం ఉంటే ఇంకా మంచిది',
                ],
                'perks' => ['పని మొదలుపెట్టే ముందే యాప్‌పై శిక్షణ', 'మీ సొంత ఊరిలోనే పని', 'నెల్లూరులోని కొత్త కంపెనీతో పాటు ఎదగండి'],
            ]],
            'city-operations-marketing-manager' => ['City Operations & Marketing Manager', 'Run daily operations across services, shops, food, hotels, rentals and parcel', [
                'title' => 'సిటీ ఆపరేషన్స్ & మార్కెటింగ్ మేనేజర్',
                'summary' => 'నెల్లూరులో 1CallFixను రోజూ నడిపించి, పెంచండి: ఫీల్డ్, సపోర్ట్ టీమ్‌ను ముందుండి నడిపించండి, మంచి నాణ్యత ఉండేలా చూడండి, లోకల్ మార్కెటింగ్‌తో కస్టమర్లను తీసుకురండి.',
                'duties' => [
                    'సర్వీసులు, షాపులు, ఫుడ్, హోటళ్లు, అద్దెలు, పార్సిల్ రోజువారీ పనులు నడిపించాలి',
                    'పార్ట్‌నర్ ఆన్‌బోర్డింగ్, కస్టమర్ సపోర్ట్ టీమ్‌కు శిక్షణ ఇచ్చి నడిపించాలి',
                    'కొత్త పార్ట్‌నర్లను తనిఖీ చేసి ఆమోదించాలి, సర్వీస్ నాణ్యత చూసుకోవాలి',
                    'కస్టమర్లు, పార్ట్‌నర్ల పెద్ద సమస్యలు పరిష్కరించాలి',
                    'లోకల్ మార్కెటింగ్ చేయాలి: ఇన్‌స్టాగ్రామ్, వాట్సాప్, గూగుల్ బిజినెస్ ప్రొఫైల్, ఆఫర్లు, తెలుగు కంటెంట్',
                    'ఆర్డర్లు, పార్ట్‌నర్లు, కస్టమర్ల అభిప్రాయాలపై వారానికోసారి రిపోర్ట్ ఇవ్వాలి',
                ],
                'requirements' => [
                    'ఆపరేషన్స్, సేల్స్ లేదా మార్కెటింగ్‌లో 2+ సంవత్సరాల అనుభవం (లోకల్ వ్యాపారం, డెలివరీ లేదా స్టార్టప్)',
                    'తెలుగు, ఇంగ్లీష్ మాట్లాడటం, రాయడం రావాలి',
                    'చిన్న టీమ్‌ను నడిపించిన అనుభవం ఉండాలి',
                    'సోషల్ మీడియా, సులభమైన లెక్కలు తెలిసి ఉండాలి',
                    'సొంత టూ-వీలర్ ఉండాలి',
                ],
                'perks' => ['మొదటి రోజు నుంచే సిటీ బాధ్యత మీదే', 'నెల్లూరులోని కొత్త కంపెనీతో పాటు ఎదగండి'],
            ]],
        ];
    }
};
