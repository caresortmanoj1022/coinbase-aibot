<?php

namespace Tests\Feature;

use App\Models\ExchangeConnection;
use App\Models\User;
use App\Services\Security\KeyVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class KeyVaultTest extends TestCase
{
    use RefreshDatabase;

    private const PEM = "-----BEGIN EC PRIVATE KEY-----\nMHcCAQEEIBsecretsecretsecret\n-----END EC PRIVATE KEY-----";

    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keyFile = tempnam(sys_get_temp_dir(), 'kv');
        file_put_contents($this->keyFile, KeyVault::newKey()."\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    private function useVault(?string $file): void
    {
        $this->app->instance(KeyVault::class, new KeyVault($file));
    }

    private function connection(): ExchangeConnection
    {
        $user = User::create(['name' => 'O', 'email' => 'o@example.com', 'password' => 'secret-password', 'role' => 'owner']);

        return ExchangeConnection::create(['user_id' => $user->id, 'venue' => 'coinbase', 'key_name' => 'organizations/x/apiKeys/abcd',
            'private_key' => self::PEM, 'permissions' => ['can_view' => true], 'verified_at' => now()]);
    }

    private function raw(): string
    {
        return DB::table('exchange_connections')->value('private_key');
    }

    public function test_with_a_key_file_the_stored_key_needs_that_file_not_the_app_key(): void
    {
        $this->useVault($this->keyFile);
        $this->connection();
        $raw = $this->raw();
        $this->assertStringStartsWith(KeyVault::PREFIX, $raw);
        $this->assertStringNotContainsString('secretsecret', $raw);
        $this->assertSame(self::PEM, ExchangeConnection::coinbase()->private_key);

        // A copy of the database plus the app key (what a backup holds) cannot read it.
        $this->expectException(\Throwable::class);
        Crypt::decryptString(substr($raw, strlen(KeyVault::PREFIX)));
    }

    public function test_a_missing_key_file_gives_a_clear_message(): void
    {
        $this->useVault($this->keyFile);
        $this->connection();
        $this->useVault(sys_get_temp_dir().'/no-such-key-file');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Reconnect the Coinbase key');
        ExchangeConnection::coinbase()->private_key;
    }

    public function test_keys_saved_before_the_key_file_existed_are_read_and_moved_over(): void
    {
        $this->useVault(null);                  // as on the test server: app key only
        $this->connection();
        $this->assertStringStartsNotWith(KeyVault::PREFIX, $this->raw());

        $this->useVault($this->keyFile);
        $this->assertSame(self::PEM, ExchangeConnection::coinbase()->private_key);
        $this->artisan('exchange:reencrypt')->expectsOutputToContain('Re-encrypted: 1')->assertExitCode(0);
        $this->assertStringStartsWith(KeyVault::PREFIX, $this->raw());
        $this->assertSame(self::PEM, ExchangeConnection::coinbase()->private_key);
        $this->artisan('exchange:reencrypt')->expectsOutputToContain('Re-encrypted: 0');
    }
}
