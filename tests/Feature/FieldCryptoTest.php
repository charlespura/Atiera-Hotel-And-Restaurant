<?php

test('field crypto keeps the legacy format and plaintext compatibility', function () {
    config(['atiera.data_key' => 'base64:' . base64_encode(str_repeat('K', 32))]);

    $crypto = new App\Support\FieldCrypto();
    $encrypted = $crypto->encrypt('123456789012');

    expect($encrypted)->toStartWith('enc:v1:')
        ->and($crypto->decrypt($encrypted))->toBe('123456789012')
        ->and($crypto->decrypt('old unencrypted value'))->toBe('old unencrypted value')
        ->and($crypto->decrypt('enc:v1:invalid'))->toBeNull()
        ->and($crypto->mask('123456789012'))->toBe('••••••••9012');
});