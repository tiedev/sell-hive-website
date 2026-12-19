<?php

use PHPUnit\Framework\TestCase;

class SellerProfileTest extends TestCase
{
    public function testValidIbans(): void
    {
        // examples of the banks / the ISO standard
        foreach (['DE89370400440532013000', 'GB82WEST12345698765432', 'NL91ABNA0417164300', 'AT611904300234573201'] as $iban) {
            $this->assertTrue(SellerProfileController::isValidIban($iban), $iban);
        }
    }

    public function testInvalidIbans(): void
    {
        $this->assertFalse(SellerProfileController::isValidIban('DE88370400440532013000'), 'wrong check digits');
        $this->assertFalse(SellerProfileController::isValidIban('DE89370400440532013001'), 'changed account number');
        $this->assertFalse(SellerProfileController::isValidIban('DE8937040044053201300'), 'too short for the check digits');
        $this->assertFalse(SellerProfileController::isValidIban('de89370400440532013000'), 'not normalized (lower case)');
        $this->assertFalse(SellerProfileController::isValidIban('DE89 3704 0044 0532 0130 00'), 'not normalized (spaces)');
        $this->assertFalse(SellerProfileController::isValidIban('DE89'), 'too short');
        $this->assertFalse(SellerProfileController::isValidIban(''), 'empty');
    }

    public function testNameFallsBackToMail(): void
    {
        $seller = new Seller();
        $seller->setMail('seller@example.org');
        $this->assertSame('', $seller->getName());
        $this->assertSame('seller@example.org', $seller->getDisplayName());

        $seller->setFirstName('Ada');
        $seller->setLastName('Lovelace');
        $this->assertSame('Ada Lovelace', $seller->getName());
        $this->assertSame('Ada Lovelace', $seller->getDisplayName());
    }

    public function testProfileIsCompleteOnlyWithAllFields(): void
    {
        $seller = new Seller();
        $seller->setFirstName('Ada');
        $seller->setLastName('Lovelace');
        $seller->setStreet('Am Wall');
        $seller->setHouseNumber('12a');
        $seller->setZip('28195');
        $seller->setCity('Bremen');
        $this->assertFalse($seller->isProfileComplete(), 'without IBAN');

        $seller->setIban('DE89370400440532013000');
        $this->assertTrue($seller->isProfileComplete());
    }
}
