<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class HisenseDiscoveryTest extends TestCase
{
    private const DEVICE = ['Host' => '192.0.2.10', 'Name' => 'TV', 'Protocol' => 3290, 'Addresses' => ['00:11:22:33:44:55', 'AA:BB:CC:DD:EE:FF']];

    private int $instanceID;

    protected function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/fixtures/ClientSocketStub/library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        $this->instanceID = IPS_CreateInstance($this->moduleID('HisenseDiscovery'));
        parent::setUp();
    }

    public function testDescriptionOfHisenseTVIsParsed(): void
    {
        $this->assertSame(
            ['Name' => 'TV & Test', 'Protocol' => 3290, 'Addresses' => ['00:11:22:33:44:55', 'AA:BB:CC:DD:EE:FF']],
            $this->call('parseDescription', $this->description('his'))
        );
    }

    public function testOtherDevicesAreIgnored(): void
    {
        $this->assertNull($this->call('parseDescription', $this->description('other')));
        $this->assertNull($this->call('parseDescription', '<root><device><friendlyName>Box</friendlyName></device></root>'));
        $this->assertNull($this->call('parseDescription', '<root'));
    }

    public function testNewTVCanBeCreated(): void
    {
        $row = $this->row(self::DEVICE);
        $this->assertSame(0, $row['instanceID']);
        $this->assertSame(['Host' => '192.0.2.10', 'MACAddress' => '00:11:22:33:44:55'], $row['create'][0]['configuration']);
    }

    public function testOlderTVCanBeCreated(): void
    {
        $this->assertArrayHasKey('create', $this->row(['Protocol' => 2000] + self::DEVICE));
    }

    public function testExistingInstanceIsFoundByHostOrAddress(): void
    {
        $tvID = IPS_CreateInstance($this->moduleID('HisenseTV'));
        IPS_SetProperty($tvID, 'Host', '192.0.2.99');
        $this->assertSame(0, $this->row(self::DEVICE)['instanceID']);

        IPS_SetProperty($tvID, 'MACAddress', 'aa-bb-cc-dd-ee-ff');
        IPS_ApplyChanges($tvID);
        $this->assertSame($tvID, $this->row(self::DEVICE)['instanceID']);

        IPS_SetProperty($tvID, 'MACAddress', '');
        IPS_SetProperty($tvID, 'Host', '192.0.2.10');
        IPS_ApplyChanges($tvID);
        $row = $this->row(self::DEVICE);
        $this->assertSame($tvID, $row['instanceID']);
        $this->assertSame('', $row['create'][0]['configuration']['MACAddress']);
    }

    private function moduleID(string $module): string
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../' . $module . '/module.json'), true)['id'];
    }

    private function row(array $device): array
    {
        $this->call('SetBuffer', 'Devices', json_encode([$device]));
        return $this->call('buildValues')[0];
    }

    //Die Suche selbst braucht ein Netzwerk, deshalb prüft der Test ihre Bausteine direkt.
    private function call(string $method, mixed ...$arguments): mixed
    {
        $module = IPS\InstanceManager::getInstanceInterface($this->instanceID);
        return (new ReflectionMethod($module, $method))->invoke($module, ...$arguments);
    }

    private function description(string $brand): string
    {
        return '<?xml version="1.0"?><root xmlns="urn:schemas-upnp-org:device-1-0"><device><friendlyName>TV &amp; Test</friendlyName>'
            . "<modelDescription>#CAP#\nmac=001122334455\nmacWifi=aabbccddeeff\nmacEthernet=001122334455\ntransport_protocol=3290\nbrand=" . $brand
            . "\n</modelDescription></device></root>";
    }
}
