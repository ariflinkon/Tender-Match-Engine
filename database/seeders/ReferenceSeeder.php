<?php

namespace Database\Seeders;

use App\Modules\Documents\StdDefinitions;
use App\Modules\Matching\Engine\Guidance;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Districts, work types, tender document templates and plans. Safe to run again: it adds what is missing and keeps admin edits. */
class ReferenceSeeder extends Seeder
{
    private const DISTRICTS = [
        ['bagerhat', 'Bagerhat', 'বাগেরহাট'],
        ['bandarban', 'Bandarban', 'বান্দরবান'],
        ['barguna', 'Barguna', 'বরগুনা'],
        ['barishal', 'Barishal', 'বরিশাল'],
        ['bhola', 'Bhola', 'ভোলা'],
        ['bogura', 'Bogura', 'বগুড়া'],
        ['brahmanbaria', 'Brahmanbaria', 'ব্রাহ্মণবাড়িয়া'],
        ['chandpur', 'Chandpur', 'চাঁদপুর'],
        ['chapainawabganj', 'Chapainawabganj', 'চাঁপাইনবাবগঞ্জ'],
        ['chattogram', 'Chattogram', 'চট্টগ্রাম'],
        ['chuadanga', 'Chuadanga', 'চুয়াডাঙ্গা'],
        ['coxsbazar', 'Cox\'s Bazar', 'কক্সবাজার'],
        ['cumilla', 'Cumilla', 'কুমিল্লা'],
        ['dhaka', 'Dhaka', 'ঢাকা'],
        ['dinajpur', 'Dinajpur', 'দিনাজপুর'],
        ['faridpur', 'Faridpur', 'ফরিদপুর'],
        ['feni', 'Feni', 'ফেনী'],
        ['gaibandha', 'Gaibandha', 'গাইবান্ধা'],
        ['gazipur', 'Gazipur', 'গাজীপুর'],
        ['gopalganj', 'Gopalganj', 'গোপালগঞ্জ'],
        ['habiganj', 'Habiganj', 'হবিগঞ্জ'],
        ['jamalpur', 'Jamalpur', 'জামালপুর'],
        ['jashore', 'Jashore', 'যশোর'],
        ['jhalokathi', 'Jhalokathi', 'ঝালকাঠি'],
        ['jhenaidah', 'Jhenaidah', 'ঝিনাইদহ'],
        ['joypurhat', 'Joypurhat', 'জয়পুরহাট'],
        ['khagrachhari', 'Khagrachhari', 'খাগড়াছড়ি'],
        ['khulna', 'Khulna', 'খুলনা'],
        ['kishoreganj', 'Kishoreganj', 'কিশোরগঞ্জ'],
        ['kurigram', 'Kurigram', 'কুড়িগ্রাম'],
        ['kushtia', 'Kushtia', 'কুষ্টিয়া'],
        ['lakshmipur', 'Lakshmipur', 'লক্ষ্মীপুর'],
        ['lalmonirhat', 'Lalmonirhat', 'লালমনিরহাট'],
        ['madaripur', 'Madaripur', 'মাদারীপুর'],
        ['magura', 'Magura', 'মাগুরা'],
        ['manikganj', 'Manikganj', 'মানিকগঞ্জ'],
        ['meherpur', 'Meherpur', 'মেহেরপুর'],
        ['moulvibazar', 'Moulvibazar', 'মৌলভীবাজার'],
        ['munshiganj', 'Munshiganj', 'মুন্সীগঞ্জ'],
        ['mymensingh', 'Mymensingh', 'ময়মনসিংহ'],
        ['naogaon', 'Naogaon', 'নওগাঁ'],
        ['narail', 'Narail', 'নড়াইল'],
        ['narayanganj', 'Narayanganj', 'নারায়ণগঞ্জ'],
        ['narsingdi', 'Narsingdi', 'নরসিংদী'],
        ['natore', 'Natore', 'নাটোর'],
        ['netrokona', 'Netrokona', 'নেত্রকোণা'],
        ['nilphamari', 'Nilphamari', 'নীলফামারী'],
        ['noakhali', 'Noakhali', 'নোয়াখালী'],
        ['pabna', 'Pabna', 'পাবনা'],
        ['panchagarh', 'Panchagarh', 'পঞ্চগড়'],
        ['patuakhali', 'Patuakhali', 'পটুয়াখালী'],
        ['pirojpur', 'Pirojpur', 'পিরোজপুর'],
        ['rajbari', 'Rajbari', 'রাজবাড়ী'],
        ['rajshahi', 'Rajshahi', 'রাজশাহী'],
        ['rangamati', 'Rangamati', 'রাঙ্গামাটি'],
        ['rangpur', 'Rangpur', 'রংপুর'],
        ['satkhira', 'Satkhira', 'সাতক্ষীরা'],
        ['shariatpur', 'Shariatpur', 'শরীয়তপুর'],
        ['sherpur', 'Sherpur', 'শেরপুর'],
        ['sirajganj', 'Sirajganj', 'সিরাজগঞ্জ'],
        ['sunamganj', 'Sunamganj', 'সুনামগঞ্জ'],
        ['sylhet', 'Sylhet', 'সিলেট'],
        ['tangail', 'Tangail', 'টাঙ্গাইল'],
        ['thakurgaon', 'Thakurgaon', 'ঠাকুরগাঁও'],
    ];

    /** Spellings the portal uses. */
    private const ALIASES = [
        'perojpur' => 'pirojpur',
        'norshingdi' => 'narsingdi',
        'narshingdi' => 'narsingdi',
        'laksmipur' => 'lakshmipur',
        'laxmipur' => 'lakshmipur',
        'chapai nawabganj' => 'chapainawabganj',
        'nawabganj' => 'chapainawabganj',
        'barisal' => 'barishal',
        'bogra' => 'bogura',
        'chittagong' => 'chattogram',
        'comilla' => 'cumilla',
        'jessore' => 'jashore',
        'jhalokati' => 'jhalokathi',
        'jhalakathi' => 'jhalokathi',
        'jhalakati' => 'jhalokathi',
        'jhenaidaha' => 'jhenaidah',
        'khagrachari' => 'khagrachhari',
        'khagrachori' => 'khagrachhari',
        'coxs bazar' => 'coxsbazar',
        'cox\'s bazar' => 'coxsbazar',
        'coxsbazar' => 'coxsbazar',
        'moulavibazar' => 'moulvibazar',
        'maulvibazar' => 'moulvibazar',
        'netrakona' => 'netrokona',
        'kishorganj' => 'kishoreganj',
        'munshigonj' => 'munshiganj',
        'narayangonj' => 'narayanganj',
        'gopalgonj' => 'gopalganj',
        'manikgonj' => 'manikganj',
        'sirajgonj' => 'sirajganj',
        'sunamgonj' => 'sunamganj',
        'habigonj' => 'habiganj',
        'brahamanbaria' => 'brahmanbaria',
        'rangamati hill tracts' => 'rangamati',
        'joypurhut' => 'joypurhat',
        'panchagar' => 'panchagarh',
        'shariyatpur' => 'shariatpur',
        'noagaon' => 'naogaon',
        'borguna' => 'barguna',
        'mymensing' => 'mymensingh',
    ];

    /** Code, English name, Bangla name, phrases, negative phrases. */
    private const WORK_TYPES = [
        ['roads', 'Roads and pavement', 'রাস্তা ও পেভমেন্ট', ['road', 'carpeting', 'HBB', 'BC road', 'RCC road', 'pavement', 'footpath', 'bituminous', 'সড়ক', 'রাস্তা', 'কার্পেটিং'], ['road roller', 'road marking machine']],
        ['bridges', 'Bridges and culverts', 'সেতু ও কালভার্ট', ['bridge', 'culvert', 'box culvert', 'girder bridge', 'flyover', 'সেতু', 'ব্রিজ', 'কালভার্ট'], ['bridge design', 'weighbridge', 'weigh bridge']],
        ['drains', 'Drains and sewer', 'ড্রেন ও পয়োনিষ্কাশন', ['drain', 'drainage', 'sewer', 'sewerage', 'waterlogging', 'ড্রেন', 'নালা'], []],
        ['buildings', 'Buildings', 'ভবন', ['academic building', 'office building', 'school building', 'storied', 'storeyed', 'construction of building', 'building construction', 'vertical extension', 'ভবন নির্মাণ', 'ভবন', 'একাডেমিক ভবন'], []],
        ['repair', 'Repair and renovation', 'মেরামত ও সংস্কার', ['repair', 'renovation', 'maintenance', 'rehabilitation', 'refurbishment', 'repairing', 'মেরামত', 'সংস্কার'], ['repair of vehicle', 'computer maintenance', 'software maintenance']],
        ['river', 'River and embankment', 'নদী ও বাঁধ', ['embankment', 'bank protection', 'dredging', 'river bank', 'slope protection', 'revetment', 'বাঁধ', 'নদী খনন', 'তীর সংরক্ষণ'], []],
        ['excavation', 'Canal and pond excavation', 'খাল ও পুকুর খনন', ['re-excavation', 'excavation', 'khal', 'pond', 'canal', 'খাল', 'পুকুর খনন', 'পুকুর'], []],
        ['water', 'Water supply', 'পানি সরবরাহ', ['pipeline', 'pipe line', 'tube well', 'tubewell', 'pump house', 'water supply', 'production well', 'পাইপলাইন', 'নলকূপ'], []],
        ['electrical', 'Electrical works', 'বৈদ্যুতিক কাজ', ['substation', 'sub-station', 'electrification', 'electrical works', 'electrical work', 'street light', 'বৈদ্যুতিক'], []],
        ['sanitary', 'Sanitary and plumbing', 'স্যানিটারি ও প্লাম্বিং', ['sanitary', 'plumbing', 'toilet block', 'toilet', 'wash block', 'স্যানিটারি', 'টয়লেট'], ['sanitary napkin']],
        ['boundary', 'Boundary walls and gates', 'সীমানা প্রাচীর ও গেট', ['boundary wall', 'gate', 'guard wall', 'palisading', 'সীমানা প্রাচীর', 'বাউন্ডারি ওয়াল'], ['gate valve', 'sluice gate']],
        ['steel', 'Steel structures and sheds', 'স্টিল কাঠামো ও শেড', ['steel structure', 'market shed', 'godown', 'warehouse', 'steel shed', 'গুদাম', 'শেড'], []],
        ['earth', 'Earthworks', 'মাটির কাজ', ['earth filling', 'land development', 'earthwork', 'earth work', 'sand filling', 'মাটি ভরাট'], []],
    ];

    /** Phrases that mark a purchase or a consultancy, whatever else the title says. */
    private const NEVER = ['consultancy', 'consulting service', 'procurement of vehicle'];

    /** Null is unlimited. Prices other than Starter are the owner's proposals and can be edited in the admin panel. */
    private const PLANS = [
        ['starter', 'Starter', 499, ['companies' => 1, 'users' => 1, 'analyses' => 5, 'telegram' => 0, 'jv_simulator' => 0, 'team_pipeline' => 0, 'export' => 0]],
        ['pro', 'Pro', 1299, ['companies' => 1, 'users' => 3, 'analyses' => 30, 'telegram' => 1, 'jv_simulator' => 1, 'team_pipeline' => 1, 'export' => 1]],
        ['business', 'Business', 2499, ['companies' => 3, 'users' => 10, 'analyses' => 100, 'telegram' => 1, 'jv_simulator' => 1, 'team_pipeline' => 1, 'export' => 1]],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::DISTRICTS as [$code, $en, $bn]) {
                DB::table('districts')->insertOrIgnore(['code' => $code, 'name_en' => $en, 'name_bn' => $bn]);
                DB::table('district_aliases')->insertOrIgnore([
                    ['alias' => mb_strtolower($en), 'district_code' => $code], ['alias' => $bn, 'district_code' => $code],
                ]);
            }
            foreach (self::ALIASES as $alias => $code) {
                DB::table('district_aliases')->insertOrIgnore(['alias' => $alias, 'district_code' => $code]);
            }
            foreach (self::WORK_TYPES as [$code, $en, $bn, $phrases, $negative]) {
                $isNew = DB::table('work_types')->insertOrIgnore(['code' => $code, 'name_en' => $en, 'name_bn' => $bn]) > 0;
                if (! $isNew) {
                    continue;
                }
                foreach ($phrases as $phrase) {
                    DB::table('work_type_phrases')->insertOrIgnore(['work_type_code' => $code, 'phrase' => $phrase, 'negative' => false]);
                }
                foreach ([...$negative, ...self::NEVER] as $phrase) {
                    DB::table('work_type_phrases')->insertOrIgnore(['work_type_code' => $code, 'phrase' => $phrase, 'negative' => true]);
                }
            }
            foreach (Guidance::defaults() as $code => $rules) {
                if (DB::table('std_templates')->where('code', $code)->exists()) {
                    continue;
                }
                $id = DB::table('std_templates')->insertGetId(['code' => $code, 'name' => $code, 'active_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('std_template_versions')->insert(['std_template_id' => $id, 'version' => 1, 'definition' => json_encode(['guidance' => $rules, 'fields' => StdDefinitions::fields()[$code]]), 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach (self::PLANS as $sort => [$code, $name, $price, $features]) {
                if (DB::table('plans')->where('code', $code)->exists()) {
                    continue;
                }
                $id = DB::table('plans')->insertGetId(['code' => $code, 'name' => $name, 'monthly_price' => $price, 'sort' => $sort, 'created_at' => now(), 'updated_at' => now()]);
                foreach ($features as $feature => $limit) {
                    DB::table('plan_features')->insert(['plan_id' => $id, 'feature' => $feature, 'limit' => $limit]);
                }
            }
        });
    }
}
