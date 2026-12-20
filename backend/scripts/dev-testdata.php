<?php
/**
 * Fills the local dev database with test data: sellers, items in every state, sales and the sales log.
 *
 * usage: docker compose exec app php scripts/dev-testdata.php
 *
 * Only for the local Docker environment. All test sellers have a mail address @testdaten.example and the password
 * "test1234"; the sales reports of the test data come from the client ip 192.0.2.10. A new run deletes these first
 * and creates them again, other data (own sellers, fee rules, settings) stays unchanged.
 */

if (getenv('APP_ENV') !== 'dev') {
    fwrite(STDERR, "only for the local dev environment (APP_ENV=dev)\n");
    exit(1);
}

// APP_ENV is "dev" in the container 'app' even with 'docker compose --env-file .env.prod', so the database must be
// the local container 'db' as well (host "db" in DB_DSN), never another one
if (!preg_match('/^mysql:(.*;)?host=db(;|$)/', (string)getenv('DB_DSN'))) {
    fwrite(STDERR, "only for the local dev database (host=db in DB_DSN)\n");
    exit(1);
}

$pdo = new PDO(getenv('DB_DSN'), getenv('DB_USER'), getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

const DOMAIN = '@testdaten.example';
const PASSWORD = 'test1234';
const CASHPOINT_IP = '192.0.2.10';

mt_srand(4711); // the same data on every run

// --- delete the test data of a former run ------------------------------------------------------------
$pdo->beginTransaction();
$sellerIds = "SELECT id FROM seller WHERE mail LIKE '%" . DOMAIN . "'";
$pdo->exec("DELETE FROM item_sale WHERE fk_item_id IN (SELECT id FROM item WHERE fk_seller_id IN ($sellerIds))");
$pdo->exec("DELETE FROM sale_report WHERE client_ip = '" . CASHPOINT_IP . "'"); // sale_report_item: on delete cascade
$pdo->exec("DELETE FROM item WHERE fk_seller_id IN ($sellerIds)");
$pdo->exec("DELETE FROM seller_print_settings WHERE fk_seller_id IN ($sellerIds)");
$pdo->exec("DELETE FROM seller WHERE mail LIKE '%" . DOMAIN . "'");

// --- sellers ------------------------------------------------------------------------------------------------
// [mail, first name, last name, street, no, zip, city, bank code + account (IBAN computed), limit, limit request, donation, multi sale]
$sellers = [
    ['anna.schmidt',   'Anna',    'Schmidt',    'Am Wall',            '12',  '28195', 'Bremen',    '290500001234567890', 40, null, false, false],
    ['bernd.mueller',  'Bernd',   'Müller',     'Ostertorsteinweg',   '5a',  '28203', 'Bremen',    '290501010012345678', 30, null, true,  false],
    ['clara.weber',    'Clara',   'Weber',      'Lindenstraße',       '88',  '28755', 'Bremen',    '291523000000456789', 25, null, false, true],
    ['dennis.wagner',  'Dennis',  'Wagner',     'Hauptstraße',        '1',   '27568', 'Bremerhaven', '292500000099887766', 20, null, true, true],
    ['eva.becker',     'Eva',     'Becker',     'Kirchweg',           '23',  '28201', 'Bremen',    '290700240555666777', 10, 50,   false, false],
    ['frank.hoffmann', 'Frank',   'Hoffmann',   'Schwachhauser Heerstraße', '210', '28211', 'Bremen', '290400900111222333', 10, 25, false, false],
    ['greta.schulz',   'Greta',   'Schulz',     'Am Dobben',          '7',   '28203', 'Bremen',    null,                  10, null, false, false],
    ['neu.registriert', null,     null,         null,                 null,  null,    null,        null,                  10, null, false, false],
];

function iban(string $bban): string
{
    $number = $bban . '131400'; // D = 13, E = 14, check digits 00
    $rest = 0;
    foreach (str_split($number, 7) as $chunk) {
        $rest = (int)($rest . $chunk) % 97;
    }
    return 'DE' . str_pad((string)(98 - $rest), 2, '0', STR_PAD_LEFT) . $bban;
}

$insertSeller = $pdo->prepare('INSERT INTO seller (last_name, first_name, street, house_number, zip, city, iban, mail, password,
    path_secret, `limit`, limit_request, donation_enabled, multi_sale_enabled, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW() - INTERVAL ? DAY, NOW())');
$sellerIdByMail = [];
foreach ($sellers as $s) {
    $mail = $s[0] . DOMAIN;
    $insertSeller->execute([$s[2], $s[1], $s[3], $s[4], $s[5], $s[6], $s[7] === null ? null : iban($s[7]), $mail,
        PASSWORD, bin2hex(random_bytes(16)), $s[8], $s[9], (int)$s[10], (int)$s[11], mt_rand(20, 60)]);
    $sellerIdByMail[$s[0]] = (int)$pdo->lastInsertId();
}

$pdo->prepare('INSERT INTO seller_print_settings (fk_seller_id, page_init_x, page_init_y, label_space_x, label_space_y,
    label_width, label_height) VALUES (?, 8.0, 13.0, 2.5, 0.0, 63.5, 38.1)')->execute([$sellerIdByMail['anna.schmidt']]);

// --- items --------------------------------------------------------------------------------------------------
$games = [
    ['Catan', 'Kosmos'], ['Carcassonne', 'Hans im Glück'], ['Azul', 'Plan B Games'], ['Wingspan', 'Feuerland'],
    ['Terraforming Mars', 'Schwerkraft'], ['Die Siedler von Catan: Seefahrer', 'Kosmos'], ['Dominion', 'Rio Grande'],
    ['7 Wonders', 'Repos Production'], ['Codenames', 'Czech Games Edition'], ['Ticket to Ride Europa', 'Days of Wonder'],
    ['Agricola', 'Lookout Games'], ['Puerto Rico', 'alea'], ['Die Burgen von Burgund', 'alea'], ['Splendor', 'Space Cowboys'],
    ['Pandemic', 'Z-Man Games'], ['Dixit', 'Libellud'], ['Kingdomino', 'Blue Orange'], ['Everdell', 'Pegasus Spiele'],
    ['Brass: Birmingham', 'Roxley'], ['Cascadia', 'Kosmos'], ['Patchwork', 'Lookout Games'], ['Qwirkle', 'Schmidt Spiele'],
    ['Heckmeck am Bratwurmeck', 'Zoch'], ['Wizard', 'Amigo'], ['Skull King', 'Schmidt Spiele'], ['Flügelschlag', 'Feuerland'],
    ['Die Crew', 'Kosmos'], ['Arche Nova', 'Feuerland'], ['Root', 'Leder Games'], ['Mysterium', 'Libellud'],
    ['Zug um Zug', 'Days of Wonder'], ['El Grande', 'Hans im Glück'], ['Tichu', 'Abacusspiele'], ['Hanabi', 'Abacusspiele'],
    ['Concept', 'Repos Production'], ['Just One', 'Repos Production'], ['Cartographers', 'Pegasus Spiele'],
    ['Spirit Island', 'Pegasus Spiele'], ['Gloomhaven: Die Pranken des Löwen', 'Feuerland'], ['Scythe', 'Feuerland'],
    ['Handgemachtes Holzpuzzle', 'Eigenbau'], ['Gestrickte Würfeltasche', 'Eigenbau'],
];

// items per seller: [count, how many labeled, of these transfered, of these sold]
$plan = [
    'anna.schmidt'    => [18, 16, 14, 9],
    'bernd.mueller'   => [12, 12, 10, 6],
    'clara.weber'     => [10, 8, 8, 5],
    'dennis.wagner'   => [8, 8, 6, 4],
    'eva.becker'      => [10, 4, 0, 0],
    'frank.hoffmann'  => [6, 0, 0, 0],
    'greta.schulz'    => [3, 0, 0, 0],
    'neu.registriert' => [0, 0, 0, 0],
];

$insertItem = $pdo->prepare('INSERT INTO item (fk_seller_id, name, publisher, price, boxed_as_new, labeled, transfered,
    sold, donation, multi_sale, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, NOW())');
$transferTime = date('Y-m-d H:i:s', strtotime('-1 day 09:30'));
$toSell = []; // [item id, price, donation allowed, multi sale]
foreach ($plan as $key => [$count, $labeled, $transfered, $sold]) {
    $sellerId = $sellerIdByMail[$key];
    $seller = $sellers[array_search($key, array_column($sellers, 0))];
    for ($n = 0; $n < $count; $n++) {
        $selfMade = $seller[11] && $n < 2; // multi sale: self-made items
        [$name, $publisher] = $selfMade ? $games[40 + $n] : $games[mt_rand(0, 39)];
        $price = $selfMade ? 500 : mt_rand(2, 80) * 50; // 1,00 € to 40,00 €, steps of 0,50 €
        $donation = $seller[10] && $n % 3 === 0;
        $created = date('Y-m-d H:i:s', strtotime('-' . mt_rand(5, 20) . ' days ' . mt_rand(8, 22) . ':' . mt_rand(10, 59)));
        $labeledAt = $n < $labeled ? date('Y-m-d H:i:s', strtotime('-' . mt_rand(2, 4) . ' days 20:15')) : null;
        $transferedAt = $n < $transfered ? $transferTime : null;
        $insertItem->execute([$sellerId, $name, $publisher, $price, (int)(mt_rand(0, 3) === 0), $labeledAt,
            $transferedAt, (int)$donation, (int)$selfMade, $created]);
        if ($n < $sold) {
            $toSell[] = [(int)$pdo->lastInsertId(), $price, $donation, $selfMade, $sellerId, $name];
        }
    }
}

// --- sales: reports of the cashpoint (sales log) and every sale ------------------------------------------------
shuffle($toSell);
$insertReport = $pdo->prepare('INSERT INTO sale_report (client_ip, created_at, updated_at) VALUES (?, ?, ?)');
$insertLog = $pdo->prepare('INSERT INTO sale_report_item (fk_sale_report_id, reported_id, result, item_id, seller_id,
    item_name, item_price, donation, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$insertSale = $pdo->prepare('INSERT INTO item_sale (fk_item_id, fk_sale_report_item_id, price, donation, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?)');
$setSold = $pdo->prepare('UPDATE item SET sold = ? WHERE id = ? AND sold IS NULL');

$soldItems = [];
$time = strtotime('-1 day 10:05');
$report = function (array $entries) use (&$time, $pdo, $insertReport, $insertLog, $insertSale, $setSold): void {
    $at = date('Y-m-d H:i:s', $time);
    $insertReport->execute([CASHPOINT_IP, $at, $at]);
    $reportId = (int)$pdo->lastInsertId();
    foreach ($entries as [$reportedId, $result, $item, $donation]) {
        $insertLog->execute([$reportId, $reportedId, $result, $item[0] ?? null, $item[4] ?? null, $item[5] ?? null,
            $item[1] ?? null, $donation, $at, $at]);
        if ($result === 'sold') {
            $insertSale->execute([$item[0], (int)$pdo->lastInsertId(), $item[1], $donation, $at, $at]);
            $setSold->execute([$at, $item[0]]);
        }
    }
    $time += mt_rand(3, 25) * 60;
};

// regular sales: 1 to 4 items per customer, sometimes with a donation
while ($toSell) {
    $entries = [];
    foreach (array_splice($toSell, 0, mt_rand(1, 4)) as $item) {
        $donation = $item[2] && mt_rand(0, 1) ? mt_rand(1, 10) * 50 : 0;
        $entries[] = [(string)$item[0], 'sold', $item, $donation];
        $soldItems[] = $item;
    }
    $report($entries);
}

// special cases of the sales log
$multi = array_values(array_filter($soldItems, fn($i) => $i[3]));
$single = array_values(array_filter($soldItems, fn($i) => !$i[3] && !$i[2]));
$report([[(string)$multi[0][0], 'sold', $multi[0], 0], [(string)$multi[1][0], 'sold', $multi[1], 0]]); // sold again
$report([[(string)$single[0][0], 'already_sold', $single[0], 0], ['99999', 'unknown', [], 0]]);
$report([['abc', 'invalid', [], 0], [(string)$single[1][0], 'donation_denied', $single[1], 200]]);
$report([[(string)$multi[0][0], 'sold', $multi[0], 0]]); // a third time

$pdo->commit();

// --- summary --------------------------------------------------------------------------------------------------
$count = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
$ids = "SELECT id FROM seller WHERE mail LIKE '%" . DOMAIN . "'";
printf("sellers: %d, items: %d (labeled %d, transfered %d, sold %d), sales: %d, sales reports: %d\n",
    $count("SELECT COUNT(*) FROM seller WHERE mail LIKE '%" . DOMAIN . "'"),
    $count("SELECT COUNT(*) FROM item WHERE fk_seller_id IN ($ids)"),
    $count("SELECT COUNT(*) FROM item WHERE labeled IS NOT NULL AND fk_seller_id IN ($ids)"),
    $count("SELECT COUNT(*) FROM item WHERE transfered IS NOT NULL AND fk_seller_id IN ($ids)"),
    $count("SELECT COUNT(*) FROM item WHERE sold IS NOT NULL AND fk_seller_id IN ($ids)"),
    $count("SELECT COUNT(*) FROM item_sale WHERE fk_item_id IN (SELECT id FROM item WHERE fk_seller_id IN ($ids))"),
    $count("SELECT COUNT(*) FROM sale_report WHERE client_ip = '" . CASHPOINT_IP . "'"));
echo "login: <name>" . DOMAIN . " / " . PASSWORD . " (e.g. anna.schmidt" . DOMAIN . ")\n";
