<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/** A saved page. The portal pages in tests/Fixtures are shortened and hold no official's details. */
function savedPage(string $name): string
{
    return file_get_contents(__DIR__.'/Fixtures/'.$name);
}
