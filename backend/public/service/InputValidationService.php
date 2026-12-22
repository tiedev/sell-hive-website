<?php

use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;
use Respect\Validation\Exceptions\NestedValidationException;

class InputValidationService
{
    private Logger $logger;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    public function invalidEditSeller($inputArray)
    {
        $this->logger->debug('seller edit request input array', $inputArray);

        $tomorrow = new DateTime('tomorrow');

        $limitRequestValidator = v::key('limitRequest', v::intVal()->min(0));
        $limitValidator = v::key('limit', v::intVal()->min(0));
        $limitTillValidator = v::key('limitTill', v::optional(v::date()->min($tomorrow)));
        // optional: the seller may mark items that accept a donation / can be sold more than once
        $donationValidator = v::key('donationEnabled', v::boolVal(), false);
        $multiSaleValidator = v::key('multiSaleEnabled', v::boolVal(), false);
        // optional: listing fees of the seller in percent of the fee rules (100 = normal)
        $feePercentValidator = v::key('listingFeePercent', v::intVal()->between(0, 500), false);

        // TODO : require validation that limit is not lower than item count

        $validator = v::allOf($limitRequestValidator, $limitValidator, $limitTillValidator, $donationValidator, $multiSaleValidator, $feePercentValidator);

        try {
            $validator->assert($inputArray);
            $this->logger->debug('valid seller limit close request');
            return false;
        } catch (NestedValidationException $exception) {
            $this->logger->debug('invalid seller limit close request', $exception->getMessages());
            return $exception->getMessages();
        }
    }
}
