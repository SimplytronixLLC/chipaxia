<?php

use App\Services\Medhoryn\LocalReplyModel;

it('abstains with insufficient training evidence', function () {
    $service = new LocalReplyModel;
    expect($service->predict($service->train([]), 'please quote'))->toBeNull();
});

it('learns distinct local vocabulary without external services', function () {
    $service = new LocalReplyModel;
    $examples = array_merge(
        array_fill(0, 12, ['text' => 'please quote semiconductor requirement', 'label' => 'confirmed_rfq']),
        array_fill(0, 12, ['text' => 'unsubscribe remove mailing subscription', 'label' => 'unsubscribe'])
    );
    $model = $service->train($examples);
    expect($service->predict($model, 'please quote semiconductor'))->toBe('confirmed_rfq')
        ->and($service->predict($model, 'unsubscribe remove subscription'))->toBe('unsubscribe');
});
