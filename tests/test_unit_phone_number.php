<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/PhoneNumber.php';

use DTBrand\PhoneNumber;

$localIndia = PhoneNumber::ownershipKey('7046363528');
$indiaPlus = PhoneNumber::ownershipKey('+91 70463 63528');
$india00 = PhoneNumber::ownershipKey('0091 70463 63528');
$indiaTrunk = PhoneNumber::ownershipKey('07046363528');
$us = PhoneNumber::ownershipKey('+1 70463 63528');
$uk = PhoneNumber::ownershipKey('+44 70463 63528');

$validMobileFormats = [
    ['7046363528', '7046363528'],
    ['+91 70463 63528', '7046363528'],
    ['0091 70463 63528', '7046363528'],
    ['07046363528', '7046363528'],
];
foreach ($validMobileFormats as [$input, $expected]) {
    if (PhoneNumber::normalizeIndianMobile($input) !== $expected) {
        fwrite(STDERR, "Indian mobile normalization failed for {$input}.\n");
        exit(1);
    }
}

$invalidMobileFormats = ['+1 70463 63528', '17046363528', '70463635280', '1234567890', '0091 70463635280', 'text 7046363528', '91+7046363528'];
foreach ($invalidMobileFormats as $input) {
    if (PhoneNumber::normalizeIndianMobile($input) !== null) {
        fwrite(STDERR, "Invalid mobile number was accepted: {$input}.\n");
        exit(1);
    }
}

$phoneSqlValue = null;
try {
    $phoneDb = new PDO('sqlite::memory:');
    $phoneDb->exec("CREATE TABLE phone_fixture (phone TEXT NOT NULL)");
    $phoneDb->exec("INSERT INTO phone_fixture (phone) VALUES ('+91 70463-63528')");
    $phoneSql = PhoneNumber::sqlDigitsExpression('phone');
    $phoneSqlValue = $phoneDb->query("SELECT {$phoneSql} LIKE '%7046363528' FROM phone_fixture")->fetchColumn();
} catch (Throwable $e) {
    $phoneSqlValue = null;
}
if ((int)$phoneSqlValue !== 1) {
    fwrite(STDERR, "SQL phone candidate normalization failed.\n");
    exit(1);
}

$invalidSqlIdentifierRejected = false;
try {
    PhoneNumber::sqlDigitsExpression('phone); DROP TABLE customers;--');
} catch (InvalidArgumentException $e) {
    $invalidSqlIdentifierRejected = true;
}
if (!$invalidSqlIdentifierRejected) {
    fwrite(STDERR, "Unsafe SQL phone column identifier was accepted.\n");
    exit(1);
}

if ($localIndia !== $indiaPlus || $localIndia !== $india00 || $localIndia !== $indiaTrunk
    || $us === $uk || $us === $localIndia || $uk === $localIndia) {
    fwrite(STDERR, "Phone ownership normalization assertions failed.\n");
    exit(1);
}

fwrite(STDOUT, "19 phone normalization assertions passed.\n");
