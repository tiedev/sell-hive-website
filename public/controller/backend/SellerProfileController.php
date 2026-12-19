<?php /** @noinspection PhpUnused */

use Noodlehaus\Config;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validatable;
use Respect\Validation\Validator as v;

/**
 * Profile of the logged in seller (page "Meine Daten"): name, address and IBAN. The mail address can not be changed,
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
     *     summary="save name, address and IBAN of the logged in seller",
     *     description="Possible until the first item of the seller is marked as handed over (transfered). The mail address can not be changed. Every field may be empty (null or empty text, the seller can complete it later); a field that is not given is not changed. Nothing is saved if a field is invalid.",
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         @OA\Property(property="first_name", type="string", nullable=true, description="1 to 64 letters, spaces and the characters of validation.sellerName"),
     *         @OA\Property(property="last_name", type="string", nullable=true, description="1 to 64 letters, spaces and the characters of validation.sellerName"),
     *         @OA\Property(property="street", type="string", nullable=true, description="1 to 128 letters, digits, spaces, the characters of validation.sellerName and . ' /"),
     *         @OA\Property(property="house_number", type="string", nullable=true, description="1 to 16 letters, digits, spaces and - /", example="12a"),
     *         @OA\Property(property="zip", type="string", nullable=true, description="3 to 10 letters, digits, spaces and -", example="28195"),
     *         @OA\Property(property="city", type="string", nullable=true, description="1 to 64 letters, spaces, the characters of validation.sellerName and . ' ( ) /"),
     *         @OA\Property(property="iban", type="string", nullable=true, description="valid IBAN (check digits), spaces allowed; stored without spaces in upper case", example="DE89 3704 0044 0532 0130 00")
     *     )),
     *     @OA\Response(response="200", description="valid and the saved profile, or for each invalid field the field name with 'invalid'",
     *         @OA\JsonContent(
     *             @OA\Property(property="valid", type="boolean"),
     *             @OA\Property(property="profile", ref="#/components/schemas/SellerProfile", description="only if valid"),
     *             @OA\Property(property="first_name", type="string", enum={"invalid"}),
     *             @OA\Property(property="last_name", type="string", enum={"invalid"}),
     *             @OA\Property(property="street", type="string", enum={"invalid"}),
     *             @OA\Property(property="house_number", type="string", enum={"invalid"}),
     *             @OA\Property(property="zip", type="string", enum={"invalid"}),
     *             @OA\Property(property="city", type="string", enum={"invalid"}),
     *             @OA\Property(property="iban", type="string", enum={"invalid"})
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
        $this->logger->debug('input', self::masked($in));

        if ($seller->isProfileLocked()) {
            $this->logger->info('profile of seller ' . $seller->getId() . ' is locked (item handed over)');
            return $response->withStatus(409);
        }

        $out = ['valid' => true];
        $values = array();
        foreach ($this->validators() as $field => $validator) {
            if (!array_key_exists($field, $in)) {
                continue;
            }
            $value = self::normalized($field, $in[$field]);
            if ($value === false || ($value !== null && !$validator->validate($value))) {
                $out[$field] = 'invalid';
                $out['valid'] = false;
            } else {
                $values[$field] = $value;
            }
        }

        if ($out['valid']) {
            foreach ($values as $field => $value) {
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

    /**
     * @return array<string, Validatable> field => validator for a non-empty value
     */
    private function validators(): array
    {
        $nameChars = $this->config->get('validation.sellerName');
        return [
            // alpha / alnum do not accept spaces by themselves
            'first_name' => v::alpha($nameChars . ' ')->length(1, 64),
            'last_name' => v::alpha($nameChars . ' ')->length(1, 64),
            'street' => v::alnum($nameChars . " .'/")->length(1, 128),
            'house_number' => v::alnum(' -/')->length(1, 16),
            'zip' => v::regex('/^[0-9A-Za-z][0-9A-Za-z -]{2,9}$/'),
            'city' => v::alpha($nameChars . " .'()/")->length(1, 64),
            // own check: v::iban() needs the PHP extension bcmath
            'iban' => v::callback([self::class, 'isValidIban']),
        ];
    }

    /**
     * IBAN without spaces in upper case: country code, check digits, 11 to 30 letters / digits, and the check digits
     * fit (ISO 13616: moved to the end, letters as numbers A = 10 ... Z = 35, the number modulo 97 is 1)
     */
    public static function isValidIban(string $iban): bool
    {
        if (!preg_match('/^[A-Z]{2}[0-9]{2}[0-9A-Z]{11,30}$/', $iban)) {
            return false;
        }
        $digits = '';
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
            $digits .= ctype_digit($char) ? $char : (string)(ord($char) - 55);
        }
        // modulo in parts, the number is too big for an integer
        $rest = 0;
        foreach (str_split($digits, 7) as $part) {
            $rest = (int)($rest . $part) % 97;
        }
        return $rest === 1;
    }

    /**
     * trimmed text, null if empty, false if no text; the IBAN without spaces in upper case
     */
    private static function normalized(string $field, $value): string|null|false
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            return false;
        }
        $value = $field === 'iban' ? strtoupper(preg_replace('/\s+/', '', $value)) : trim($value);
        return $value === '' ? null : $value;
    }

    /** for the log: an IBAN (also in the profile of an answer) only with country and last digits */
    private static function masked(array $data): array
    {
        if (isset($data['iban']) && is_string($data['iban']) && $data['iban'] !== 'invalid') {
            $iban = preg_replace('/\s+/', '', $data['iban']);
            $data['iban'] = substr($iban, 0, 2) . '...' . substr($iban, -4);
        }
        if (isset($data['profile']) && is_array($data['profile'])) {
            $data['profile'] = self::masked($data['profile']);
        }
        return $data;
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
        $this->logger->debug('output', self::masked($out));

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
