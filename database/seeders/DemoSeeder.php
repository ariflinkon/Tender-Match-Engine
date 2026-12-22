<?php

namespace Database\Seeders;

use App\Modules\Estimates\Models\TenderEstimate;
use App\Modules\Tenders\Models\Tender;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Made-up tenders for local work and browser tests. Every title says so, and production refuses them. */
class DemoSeeder extends Seeder
{
    private const TENDERS = [
        ['উপজেলা সড়কে RCC রাস্তা নির্মাণ', 'roads', 'dhaka', 'LGED, Dhaka', 'OTM', '24000000', 12, 9],
        ['Construction of RCC box culvert at Ch. 3+200 on Sample Bazar road', 'bridges', 'gazipur', 'LGED, Gazipur', 'OTM', '68000000', 20, 14],
        ['পৌরসভার প্রধান ড্রেন পুনর্নির্মাণ ও স্ল্যাব স্থাপন', 'drains', 'dhaka', 'Sample Pourashava', 'LTM', '9500000', 2, 6],
        ['Vertical extension of four storied academic building at Sample College', 'buildings', 'cumilla', 'EED, Cumilla', 'OTM', '41000000', 8, 12],
        ['Repair and maintenance of upazila complex building', 'repair', 'dhaka', 'LGED, Dhaka', 'RFQU', null, 5, 3],
        ['নদীর তীর সংরক্ষণ কাজ, সিসি ব্লক ও জিও ব্যাগ', 'river', 'sirajganj', 'BWDB, Sirajganj', 'OSTETM', '185000000', 25, 18],
    ];

    public function run(): void
    {
        throw_if(app()->isProduction(), RuntimeException::class, 'Demo tenders are not allowed in production.');
        foreach (self::TENDERS as $index => [$title, $type, $district, $office, $method, $estimate, $days, $months]) {
            $tender = Tender::query()->create([
                'source' => 'egp', 'external_id' => (string) (9000001 + $index), 'nature' => 'Works', 'status' => 'Live', 'title' => "উদাহরণ: $title", 'method' => $method, 'office' => $office, 'district_code' => $district,
                'district_text' => ucfirst($district), 'closes_at' => now()->addDays($days), 'opens_at' => now()->addDays($days), 'published_at' => now()->subDay(), 'duration_months' => $months,
                'security_amount' => $estimate === null ? null : (string) ($estimate * 0.02), 'detail_fetched_at' => now(), 'content_hash' => hash('sha256', $title),
            ]);
            $tender->workTypes()->create(['work_type_code' => $type, 'phrase' => $type]);
            TenderEstimate::query()->create(['tender_id' => $tender->id, 'amount' => $estimate, 'confidence' => $estimate === null ? 'unknown' : 'exact']);
        }
        // Two of the figures are written in the notice of the first one, as many real notices do.
        Tender::query()->where('external_id', '9000001')->first()->update(['notice_figures' => [['key' => 'turnover', 'value' => '18000000', 'excerpt' => 'উদাহরণ'], ['key' => 'experience_years', 'value' => '5', 'excerpt' => 'উদাহরণ']]]);
        Tender::query()->where('external_id', '9000001')->first()->versions()->create(['version' => 1, 'changes' => [['field' => 'closes_at', 'old' => now()->addDays(9)->toIso8601ZuluString(), 'new' => now()->addDays(12)->toIso8601ZuluString()]]]);
    }
}
