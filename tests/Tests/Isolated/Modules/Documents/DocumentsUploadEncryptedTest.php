<?php

/**
 * An encrypted upload stores the decrypted file, and a file that cannot be
 * decrypted is not stored at all.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Modules\Documents;

use Document;
use Documents\Controller\DocumentsController;
use Documents\Model\DocumentsTable;
use Laminas\Http\Request;
use Laminas\Stdlib\Parameters;
use OpenEMR\Common\Crypto\KeyVersion;
use OpenEMR\Common\Crypto\PasswordBasedCrypto;
use OpenEMR\Common\Documents\UploadedDocumentStore;
use OpenEMR\Core\OEGlobalsBag;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[Group('isolated')]
final class DocumentsUploadEncryptedTest extends TestCase
{
    private const PLAINTEXT = '<ClinicalDocument xmlns="urn:hl7-org:v3"/>';
    private const PASSPHRASE = 'correct horse battery staple';

    public static function setUpBeforeClass(): void
    {
        $modules = dirname(__DIR__, 5) . '/interface/modules/zend_modules/module';
        require_once $modules . '/Application/src/Application/Listener/Listener.php';
        require_once $modules . '/Documents/src/Documents/Model/DocumentsTable.php';
        require_once $modules . '/Documents/src/Documents/Controller/DocumentsController.php';
    }

    protected function tearDown(): void
    {
        OEGlobalsBag::getInstance()->remove('documentStoredRemotely');
    }

    #[Test]
    public function storesTheDecryptedFile(): void
    {
        $ciphertext = (new PasswordBasedCrypto(KeyVersion::CURRENT))
            ->encrypt(self::PLAINTEXT, self::PASSPHRASE);

        $result = $this->upload($ciphertext, self::PASSPHRASE);

        self::assertSame([self::PLAINTEXT], $result['storedContents']);
        self::assertSame([12], $result['storedIds']);
        self::assertFalse($result['hasFailure']);
    }

    #[Test]
    public function storesNothingWhenDecryptionFails(): void
    {
        $ciphertext = (new PasswordBasedCrypto(KeyVersion::CURRENT))
            ->encrypt(self::PLAINTEXT, self::PASSPHRASE);

        $result = $this->upload($ciphertext, 'the wrong passphrase');

        self::assertSame([], $result['storedContents']);
        self::assertSame([], $result['storedIds']);
        self::assertTrue($result['hasFailure']);
    }

    #[Test]
    public function storesAnUnencryptedFileUnchanged(): void
    {
        $result = $this->upload(self::PLAINTEXT, null);

        self::assertSame([self::PLAINTEXT], $result['storedContents']);
        self::assertSame([12], $result['storedIds']);
        self::assertFalse($result['hasFailure']);
    }

    /**
     * Uploads one file, encrypted when a passphrase is given, capturing what
     * would be stored instead of saving a document.
     *
     * @return array{storedContents: list<string>, storedIds: list<int>, hasFailure: bool}
     */
    private function upload(string $contents, ?string $passphrase): array
    {
        $storedContents = [];
        $document = $this->createStub(Document::class);
        $document->method('get_id')->willReturn('12');
        $document->method('createDocument')->willReturnCallback(
            static function ($patientId, $categoryId, $name, $mimeType, &$data) use (&$storedContents): string {
                $storedContents[] = $data;
                return '';
            }
        );
        $store = new UploadedDocumentStore(new NullLogger(), static fn(): Document => $document);
        $controller = new DocumentsController(new DocumentsTable(), $store);

        $file = tempnam(sys_get_temp_dir(), 'ccda');
        self::assertIsString($file);
        file_put_contents($file, $contents);
        $savedFiles = $_FILES;
        $_FILES = ['file' => [
            'name' => 'ccda.xml',
            'type' => 'text/xml',
            'tmp_name' => $file,
            'size' => strlen($contents),
            'error' => 0,
        ]];
        $request = new Request();
        $request->setMethod('POST');
        $request->setPost(new Parameters([
            'patient_id' => '00',
            'document_category' => '3',
            'encrypted_file' => $passphrase === null ? '0' : '1',
            'encryption_key' => $passphrase ?? '',
        ]));
        try {
            $controller->uploadAction($request);
        } finally {
            $_FILES = $savedFiles;
            if (is_file($file)) {
                unlink($file);
            }
        }

        return [
            'storedContents' => $storedContents,
            'storedIds' => $store->storedIds(),
            'hasFailure' => $store->hasFailure(),
        ];
    }
}
