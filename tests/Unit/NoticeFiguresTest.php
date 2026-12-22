<?php

use App\Modules\Ingestion\Parsers\NoticeFigures;

/** Made-up sentences in the ways notices word these requirements. */
it('reads the figures a notice prints', function (string $text, array $expected) {
    expect(array_column(NoticeFigures::read($text), 'value', 'key'))->toEqual($expected);
})->with([
    'one sentence each' => ['(a) The Tenderer shall have minimum 3 (three) years of general experience in construction works. (b) Satisfactory completion of at least 1 contract of similar nature of value Tk. 5.00 (Five) Lac within the last 5 years. (c) Average annual construction turnover shall be greater than Tk. 4,00,000.00 (d) Minimum amount of liquid assets or working capital or credit facilities Tk. 5.00 lakh.',
        ['experience_years' => '3', 'similar_contract' => '500000', 'turnover' => '400000', 'liquid_assets' => '500000']],
    'one running sentence' => ['Minimum 5 years experience, average annual turnover Tk 1.20 crore during the last 5 years, liquid asset Tk 60 lakh and tender capacity BDT 80 lac',
        ['experience_years' => '5', 'turnover' => '12000000', 'liquid_assets' => '6000000', 'capacity' => '8000000']],
    'amount before the word' => ['The tenderer must show Tk. 25 lakh of liquid assets; Tk 50,00,000/- as annual turnover', ['liquid_assets' => '2500000', 'turnover' => '5000000']],
    'million' => ['Annual turnover of BDT 12.5 million', ['turnover' => '12500000']],
    'Bangla' => ['বার্ষিক গড় টার্নওভার ন্যূনতম ২ কোটি টাকা; সাধারণ অভিজ্ঞতা ন্যূনতম ৫ বছর; তারল্য সম্পদ ৪০ লক্ষ টাকা', ['turnover' => '20000000', 'experience_years' => '5', 'liquid_assets' => '4000000']],
    'two different values' => ['Lot 1: annual turnover Tk 50 lakh. Lot 2: annual turnover Tk 80 lakh.', []],
    'no figures' => ['As per the tender document. Similar works within the last 5 years. Any contractor enlisted with LGED may apply.', []],
    'small stray numbers' => ['Annual turnover as stated in Tk 14.1 of the data sheet, clause no. 5', []],
    'nothing' => ['', []],
]);
