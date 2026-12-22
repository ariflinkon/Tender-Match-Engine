<?php

namespace App\Modules\Matching;

use App\Modules\Documents\Models\StdTemplate;
use App\Modules\Matching\Engine\Guidance;
use App\Modules\Matching\Engine\Relevance;
use App\Modules\Matching\Engine\WorkTypeClassifier;
use App\Modules\Matching\Models\RuleVersion;
use App\Modules\Tenders\Models\WorkTypePhrase;
use Illuminate\Support\Facades\DB;

/** The rules in force: factor weights, work type phrases and document guidance. Every change makes a new version. */
final class RuleBook
{
    private ?RuleVersion $active = null;

    private ?WorkTypeClassifier $classifier = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $guidance = null;

    public function active(): RuleVersion
    {
        return $this->active ??= RuleVersion::query()->where('active', true)->latest('id')->first() ?? $this->publish(Relevance::WEIGHTS, 'First version');
    }

    public function classifier(): WorkTypeClassifier
    {
        return $this->classifier ??= new WorkTypeClassifier($this->active()->phrases);
    }

    /** @return array<string, array<string, mixed>> */
    public function guidance(): array
    {
        return $this->guidance ??= StdTemplate::query()->with('versions')->get()->mapWithKeys(
            fn (StdTemplate $template): array => [$template->code => $template->versions->firstWhere('version', $template->active_version)?->definition['guidance'] ?? []],
        )->filter()->all() ?: Guidance::defaults();
    }

    /** Freezes the current phrase tables and the given weights as the rules in force. */
    public function publish(array $weights, string $note, ?int $userId = null): RuleVersion
    {
        $phrases = WorkTypePhrase::query()->orderBy('id')->get()
            ->map(fn (WorkTypePhrase $row): array => ['phrase' => $row->phrase, 'type' => $row->work_type_code, 'negative' => $row->negative])->all();

        return $this->activate(RuleVersion::query()->create(['weights' => $weights, 'phrases' => $phrases, 'note' => $note, 'created_by' => $userId]));
    }

    public function activate(RuleVersion $version): RuleVersion
    {
        DB::transaction(function () use ($version): void {
            RuleVersion::query()->where('active', true)->update(['active' => false]);
            $version->update(['active' => true]);
        });
        $this->forget();

        return $this->active = $version;
    }

    public function forget(): void
    {
        $this->active = $this->classifier = $this->guidance = null;
    }

    /** Changes whenever any rule does, so results know when they are out of date. */
    public function fingerprint(): string
    {
        return $this->active()->id.':'.md5(json_encode($this->guidance(), JSON_THROW_ON_ERROR));
    }
}
