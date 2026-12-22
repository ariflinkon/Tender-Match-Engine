<?php

namespace App\Modules\Ingestion\Sources;

/** Somewhere tenders come from. */
interface TenderSource
{
    public function name(): string;

    /** @return array{rows: list<array<string, mixed>>, total_pages: int} one page of the source's list */
    public function discover(int $page): array;

    /** @return array<string, mixed> the facts of one notice */
    public function fetchNotice(string $externalId): array;

    /** @return array<string, mixed> */
    public function health(): array;
}
