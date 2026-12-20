<?php

declare(strict_types=1);

use MoonShine\Crud\Components\Layout\Search;

uses()->group('search');

function renderSearchForm(): Dom\HTMLDocument
{
    $html = (string) Search::make()->enabled()->render();

    return Dom\HTMLDocument::createFromString(
        "<!doctype html><html><body>$html</body></html>",
        LIBXML_NOERROR,
    );
}

it('submits the form when the clear button resets an active search', function () {
    request()->merge(['search' => 'vracar']);

    $document = renderSearchForm();
    $clear = $document->querySelector('.search-form-clear');
    $state = $document->querySelector('.search-form [x-data]');

    expect($clear)->not->toBeNull()
        ->and($clear->getAttribute('x-on:click'))
        ->toContain('searchValue = ""')
        ->toContain('$refs.searchInput.value = ""')
        ->toContain('if (hasRequestValue) $refs.searchForm.submit()')
        ->and($state->getAttribute('x-data'))
        ->toContain('\\u0022hasRequestValue\\u0022:true');
});

it('does not reload the page when clearing an unsubmitted search', function () {
    $document = renderSearchForm();

    expect($document->querySelector('.search-form [x-data]')->getAttribute('x-data'))
        ->toContain('\\u0022hasRequestValue\\u0022:false');
});
