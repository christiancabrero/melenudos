<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\MigrationRunner;
use App\Repositories\SettingsRepository;
use App\Services\SettingsService;

final class SettingsTest extends IntegrationTestCase
{
    private SettingsRepository $repo;
    private SettingsService $service;

    protected function setUp(): void
    {
        parent::setUp();
        (new MigrationRunner($this->db, dirname(__DIR__, 2) . '/database/migrations'))->migrate();
        $this->repo = new SettingsRepository($this->db);
        $this->service = new SettingsService($this->repo);
    }

    public function testRepositoryUpsertFindDelete(): void
    {
        $this->assertNull($this->repo->find('x'));
        $this->repo->save('x', 'uno');
        $this->repo->save('x', 'dos');
        $s = $this->repo->find('x');
        $this->assertSame('dos', $s->value);
        $this->assertSame('UTC', $s->updatedAt->getTimezone()->getName());
        $this->assertCount(1, $this->repo->all());
        $this->assertTrue($this->repo->delete('x'));
        $this->assertFalse($this->repo->delete('x'));
    }

    public function testServiceReturnsDefaultsThenStoredValues(): void
    {
        $this->assertFalse($this->service->getBool('registration_enabled'));
        $this->assertSame('Melenudos', $this->service->getString('site_name'));

        $this->service->set('registration_enabled', true);
        $this->service->set('site_name', 'Casa Melenudos');
        $this->assertTrue($this->service->getBool('registration_enabled'));
        $this->assertSame('Casa Melenudos', $this->service->getString('site_name'));
        $this->assertSame('1', $this->repo->find('registration_enabled')->value);

        $this->service->set('registration_enabled', false);
        $this->assertFalse($this->service->getBool('registration_enabled'));

        // Nuevos ajustes: HTTPS y Landing personalizada
        $this->assertFalse($this->service->getBool('force_https'));
        $this->assertFalse($this->service->getBool('custom_landing_enabled'));
        $this->assertSame('pages/landing', $this->service->getString('custom_landing_view'));

        $this->service->set('force_https', true);
        $this->service->set('custom_landing_enabled', true);
        $this->service->set('custom_landing_view', 'pages/custom-promo');
        $this->assertTrue($this->service->getBool('force_https'));
        $this->assertTrue($this->service->getBool('custom_landing_enabled'));
        $this->assertSame('pages/custom-promo', $this->service->getString('custom_landing_view'));
    }

    public function testServiceRejectsUnknownKeysAndWrongTypes(): void
    {
        foreach ([
            fn() => $this->service->get('no_existe'),
            fn() => $this->service->set('no_existe', 'x'),
            fn() => $this->service->set('registration_enabled', 'yes'),
            fn() => $this->service->set('site_name', ''),
        ] as $call) {
            try {
                $call();
                $this->fail('debía lanzar InvalidArgumentException');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
