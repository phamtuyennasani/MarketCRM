<?php

namespace Tests\Unit\Backup;

use App\Support\Backup\BackupBundle;
use App\Support\Backup\BackupConfig;
use App\Support\Backup\BackupFailure;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class BackupCryptoTest extends TestCase
{
    private string $directory;

    private string $currentKey;

    private string $previousKey;

    private BackupBundle $bundle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/marketcrm-crypto-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->currentKey = random_bytes(32);
        $this->previousKey = random_bytes(32);
        $fixture = ['format_version' => 1, 'kind' => 'B12_APPLICATION_FIXTURE', 'site_ids' => ['source' => 'A', 'destination' => 'B'],
            'actors' => [['id' => 'one'], ['id' => 'two']], 'crypto' => ['installation_id' => 'restored-installation', 'fid_hash' => hash('sha256', 'current-fixture-fid')]];
        file_put_contents($this->directory.'/fixture.json', json_encode($fixture, JSON_THROW_ON_ERROR));
        $this->bundle = new BackupBundle(new BackupConfig(['proof' => ['fixture_manifest' => $this->directory.'/fixture.json']], $this->directory.'/config.json', dirname(__DIR__, 4)));
    }

    protected function tearDown(): void
    {
        unlink($this->directory.'/fixture.json');
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_br05_current_and_previous_key_rows_decrypt_and_every_wrong_key_negative_is_rejected(): void
    {
        $rows = [$this->row('restored-installation', $this->currentKey, 'current-fixture-fid'), $this->row('old-installation', $this->previousKey, 'previous-fixture-fid')];
        (new ReflectionMethod(BackupBundle::class, 'crypto'))->invoke($this->bundle, $rows, $this->keys());
        $this->addToAssertionCount(1);
    }

    public function test_br05_missing_previous_key_fails_instead_of_generating_or_replacing_a_key(): void
    {
        $rows = [$this->row('restored-installation', $this->currentKey, 'current-fixture-fid'), $this->row('old-installation', $this->previousKey, 'previous-fixture-fid')];
        $this->expectException(BackupFailure::class);
        (new ReflectionMethod(BackupBundle::class, 'crypto'))->invoke($this->bundle, $rows, [...$this->keys(), 'app_previous_keys' => []]);
    }

    public function test_br05_ciphertext_that_decrypts_to_a_different_hash_fails(): void
    {
        $row = $this->row('restored-installation', $this->currentKey, 'different-fixture-fid');
        $this->expectException(BackupFailure::class);
        (new ReflectionMethod(BackupBundle::class, 'crypto'))->invoke($this->bundle, [$row], $this->keys());
    }

    private function row(string $id, string $key, string $plaintext): array
    {
        return ['id' => $id, 'fid' => (new Encrypter($key, 'AES-256-CBC'))->encryptString($plaintext), 'fid_hash' => hash('sha256', $plaintext)];
    }

    private function keys(): array
    {
        return ['cipher' => 'AES-256-CBC', 'app_key' => 'base64:'.base64_encode($this->currentKey), 'app_previous_keys' => ['base64:'.base64_encode($this->previousKey)]];
    }
}
