<?php

use Propel\Runtime\Propel;
use Psr\Log\LoggerInterface as Logger;

/**
 * Deletes the operational data (sellers with their print settings and PDFs, items, sales, sales log), e.g. after the
 * test phase before the real registration starts, also the card payments. Settings (table config), fee rules and
 * cashpoints stay unchanged.
 *
 * The rows are deleted, the tables are not truncated: the auto increment ids are not reset, so the session of a
 * seller of the test phase can never belong to a new seller with the same id.
 */
class DataResetService
{
    /** directory of the PDFs, one subdirectory per seller named after its path secret (see PdfController) */
    private const PDF_DIR = __DIR__ . '/../pdf';

    private Logger $logger;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    /** @return array<string, int> number of deleted rows per table */
    public function reset(): array
    {
        $connection = Propel::getWriteConnection(Map\SellerTableMap::DATABASE_NAME);
        $connection->beginTransaction();
        try {
            // children first (foreign keys); sale_report_item would also go with sale_report (on delete cascade)
            $deleted = [
                'payment_item' => PaymentItemQuery::create()->deleteAll($connection),
                'payment' => PaymentQuery::create()->deleteAll($connection),
                'item_sale' => ItemSaleQuery::create()->deleteAll($connection),
                'sale_report_item' => SaleReportItemQuery::create()->deleteAll($connection),
                'sale_report' => SaleReportQuery::create()->deleteAll($connection),
                'item' => ItemQuery::create()->deleteAll($connection),
                'seller_print_settings' => SellerPrintSettingsQuery::create()->deleteAll($connection),
                'seller' => SellerQuery::create()->deleteAll($connection),
            ];
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
        $this->logger->warning('operational data deleted', $deleted);

        // PDFs contain names and addresses: without sellers no directory of a seller is needed anymore, so all are
        // deleted, also those of sellers deleted before; a file that can not be deleted does not undo the reset
        $deleted['pdf_directories'] = 0;
        foreach (is_dir(self::PDF_DIR) ? scandir(self::PDF_DIR) : [] as $entry) {
            if (preg_match('/^[A-Za-z0-9]+$/', $entry) && $this->deleteDirectory(self::PDF_DIR . '/' . $entry)) {
                $deleted['pdf_directories']++;
            }
        }

        return $deleted;
    }

    /** @return bool true if the directory existed and was deleted completely */
    private function deleteDirectory(string $directory): bool
    {
        if (!is_dir($directory)) {
            return false;
        }
        foreach (array_diff(scandir($directory), ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->deleteDirectory($path);
            } elseif (!@unlink($path)) {
                $this->logger->error("could not delete $path");
            }
        }
        if (!@rmdir($directory)) {
            $this->logger->error("could not delete $directory");
            return false;
        }
        return true;
    }
}
