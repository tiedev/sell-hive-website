<?php /** @noinspection PhpUnused */

use Noodlehaus\Config;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;

/**
 * Profile of the logged in seller (page "Daten"): name, address and IBAN. The mail address can not be changed,
 * the other fields only until the first item of the seller is marked as handed over (transfered).
 */
class SellerProfileController
{
    private Logger $logger;
    private Config $config;
    private AuthService $auth;

    public function __construct(Logger $logger, Config $config, AuthService $auth)
    {
        $this->logger = $logger;
        $this->config = $config;
        $this->auth = $auth;
    }

    /**
     * @OA\Get(
     *     path="/backend/seller/profile",
     *     tags={"seller"},
     *     summary="name, address and IBAN of the logged in seller",
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(ref="#/components/schemas/SellerProfile")),
     *     @OA\Response(response="403", description="no seller session")
     * )
     */
    public function get(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerProfileController:get(...) ===');

        $seller = $this->loggedInSeller();
        if ($seller === null) {
            return $response->withStatus(403);
        }

        return $this->json($response, $seller->toProfileArray());
    }

    /**
     * @OA\Post(
     *     path="/backend/seller/profile",
     *     tags={"seller"},
     *     summary="save name, address, IBAN and account holder of the logged in seller",
     *     description="Possible until the first item of the seller is marked as handed over (transfered). The mail address can not be changed. Every field may be empty (null or empty text, the seller can complete it later); a field that is not given is not changed. Nothing is saved if a field is invalid.",
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         @OA\Property(property="first_name", type="string", nullable=true, description="1 to 64 letters of any alphabet (also with accents), spaces, apostrophes and the characters of validation.sellerName; at least one letter", example="Ada"),
     *         @OA\Property(property="last_name", type="string", nullable=true, description="1 to 64 letters of any alphabet (also with accents), spaces, apostrophes and the characters of validation.sellerName; at least one letter", example="Ada"),
     *         @OA\Property(property="street", type="string", nullable=true, description="1 to 128 letters of any alphabet, digits, spaces, apostrophes, the characters of validation.sellerName and . /; at least one letter", example="Am Wall"),
     *         @OA\Property(property="house_number", type="string", nullable=true, description="1 to 16 letters, digits, spaces and - /", example="12a"),
     *         @OA\Property(property="zip", type="string", nullable=true, description="3 to 10 letters, digits, spaces and -", example="28195"),
     *         @OA\Property(property="city", type="string", nullable=true, description="1 to 64 letters of any alphabet, spaces, apostrophes, the characters of validation.sellerName and . ( ) /; at least one letter", example="Bremen"),
     *         @OA\Property(property="iban", type="string", nullable=true, description="valid IBAN (check digits), spaces allowed; stored without spaces in upper case", example="DE89 3704 0044 0532 0130 00"),
     *         @OA\Property(property="account_holder", type="string", nullable=true, description="optional, if the account is not the seller's: 1 to 70 letters of any alphabet, spaces, apostrophes, the characters of validation.sellerName and . &; at least one letter", example="Bernd Schmidt")
     *     )),
     *     @OA\Response(response="200", description="valid and the saved profile (profile, only if valid), or for each invalid field the field name with 'invalid'",
     *         @OA\JsonContent(
     *             @OA\Property(property="valid", type="boolean"),
     *             @OA\Property(property="profile", ref="#/components/schemas/SellerProfile"),
     *             @OA\Property(property="first_name", type="string", enum={"invalid"}),
     *             @OA\Property(property="last_name", type="string", enum={"invalid"}),
     *             @OA\Property(property="street", type="string", enum={"invalid"}),
     *             @OA\Property(property="house_number", type="string", enum={"invalid"}),
     *             @OA\Property(property="zip", type="string", enum={"invalid"}),
     *             @OA\Property(property="city", type="string", enum={"invalid"}),
     *             @OA\Property(property="iban", type="string", enum={"invalid"}),
     *             @OA\Property(property="account_holder", type="string", enum={"invalid"})
     *         )
     *     ),
     *     @OA\Response(response="400", description="no JSON object"),
     *     @OA\Response(response="403", description="no seller session"),
     *     @OA\Response(response="409", description="locked: an item of the seller is already marked as handed over")
     * )
     */
    public function save(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerProfileController:save(...) ===');

        $seller = $this->loggedInSeller();
        if ($seller === null) {
            return $response->withStatus(403);
        }

        $in = $request->getParsedBody();
        if (!is_array($in)) {
            $this->logger->debug('parsed body is no array');
            return $response->withStatus(400);
        }
        $this->logger->debug('input', SellerProfileValidator::masked($in));

        if ($seller->isProfileLocked()) {
            $this->logger->info('profile of seller ' . $seller->getId() . ' is locked (item handed over)');
            return $response->withStatus(409);
        }

        $validator = new SellerProfileValidator($this->config->get('validation.sellerName'));
        $checked = $validator->validate($in);
        $out = ['valid' => !$checked['invalid']];
        foreach ($checked['invalid'] as $field) {
            $out[$field] = 'invalid';
        }

        if ($out['valid']) {
            foreach ($checked['values'] as $field => $value) {
                $setter = 'set' . str_replace('_', '', ucwords($field, '_'));
                $seller->$setter($value);
            }
            $seller->save();
            $this->logger->info('profile of seller ' . $seller->getId() . ' saved');
            $out['profile'] = $seller->toProfileArray();
        } else {
            $this->logger->debug('data invalid');
        }

        return $this->json($response, $out);
    }

    private function loggedInSeller(): ?Seller
    {
        if ($this->auth->isNoUser() || !$this->auth->isNoAdmin()) {
            return null;
        }
        return SellerQuery::create()->findOneById($_SESSION['user']);
    }

    private function json(Response $response, array $out): Response
    {
        $this->logger->debug('output', SellerProfileValidator::masked($out));

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
