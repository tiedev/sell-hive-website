<?php

use Base\Seller as BaseSeller;
use Propel\Runtime\ActiveQuery\Criteria;

/**
 * Skeleton subclass for representing a row from the 'seller' table.
 *
 *
 *
 * You should add additional methods to this class to meet the
 * application requirements.  This class will only be generated as
 * long as it does not already exist in the output directory.
 *
 */
class Seller extends BaseSeller
{
    public function getBarcodeId(): string
    {
        $year = date("Y");
        $prefixOfTheYear = chr($year - 1953);
        return $prefixOfTheYear . $this->getId();
    }

    /**
     * first and last name, empty until the seller has entered them (page "Daten")
     */
    public function getName(): string
    {
        return trim($this->getFirstName() . ' ' . $this->getLastName());
    }

    /**
     * name, or the mail address as long as the seller has not entered a name
     */
    public function getDisplayName(): string
    {
        return $this->getName() !== '' ? $this->getName() : $this->getMail();
    }

    /**
     * holder of the account of the IBAN: the account holder entered by the seller, else first and last name
     */
    public function getPayee(): string
    {
        return (string)$this->getAccountHolder() !== '' ? $this->getAccountHolder() : $this->getName();
    }

    /** fields of the profile (page "Daten"): name in the API => getter */
    public const PROFILE_FIELDS = [
        'first_name' => 'getFirstName',
        'last_name' => 'getLastName',
        'street' => 'getStreet',
        'house_number' => 'getHouseNumber',
        'zip' => 'getZip',
        'city' => 'getCity',
        'iban' => 'getIban',
    ];

    /**
     * all fields of the profile are filled
     */
    public function isProfileComplete(): bool
    {
        foreach (self::PROFILE_FIELDS as $getter) {
            if ((string)$this->$getter() === '') {
                return false;
            }
        }
        return true;
    }

    /**
     * the profile can only be changed until the first item of the seller is marked as handed over (transfered)
     */
    public function isProfileLocked(): bool
    {
        return ItemQuery::create()->filterBySeller($this)->filterByTransfered(null, Criteria::ISNOTNULL)->exists();
    }

    /**
     * profile with mail (not changeable) and state
     */
    public function toProfileArray(): array
    {
        $array = ['mail' => $this->getMail()];
        foreach (self::PROFILE_FIELDS as $field => $getter) {
            $array[$field] = $this->$getter();
        }
        // optional, not part of the completeness
        $array['account_holder'] = $this->getAccountHolder();
        $array['complete'] = $this->isProfileComplete();
        $array['locked'] = $this->isProfileLocked();
        return $array;
    }

    public function initLimit(int $limit, int $autoAccept, $limitTill): void
    {
        if ($limit > $autoAccept) {
            $this->setLimit($autoAccept);
            $this->setLimitRequest($limit);
        } else {
            $this->setLimit($limit);
            $this->setLimitRequest(null);
        }
        if (!empty($limitTill)) {
            $this->setLimitTill($limitTill);
        }
    }

    public function genPassword(): void
    {
        $this->setPassword(Seller::genSecret(8));
    }

    public function genPathSecret()
    {
        $this->setPathSecret(Seller::genSecret(32));
    }

    public function toFlatArray(): array
    {
        $array = array();
        $array['id'] = $this->getId();
        $array['barcode_id'] = $this->getBarcodeId();
        $array['name'] = $this->getDisplayName();
        return $array;
    }

    private static function genSecret($length): string
    {
        $alphabet = "abcdefghijklmnopqrstuwxyzABCDEFGHIJKLMNOPQRSTUWXYZ0123456789";

        $password = array();
        $alphabetMaxIndex = strlen($alphabet) - 1;
        for ($position = 0; $position < $length; $position++) {
            $alphabetRandomIndex = rand(0, $alphabetMaxIndex);
            $password[$position] = $alphabet[$alphabetRandomIndex];
        }
        return implode($password);
    }
}
