<?php

declare(strict_types=1);

//Sucht Hisense-Fernseher mit VIDAA OS per UPnP und bietet passende Instanzen zum Anlegen an.
class HisenseDiscovery extends IPSModuleStrict
{
    private const TV_MODULE_ID = '{95AC2B34-4316-49B9-80F6-7CFF7A814B62}';
    private const SOCKET_MODULE_ID = '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}';
    private const SSDP_MODULE_ID = '{FFFFA648-B296-E785-96ED-065F7CEE6F29}';

    private const SEARCH_TARGET = 'urn:schemas-upnp-org:device:MediaRenderer:1';
    private const BRAND = 'his';
    private const PORT = 36669;
    //Mindestabstand zweier Suchen (Sekunden)
    private const SEARCH_INTERVAL = 30;

    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
    }

    public function ApplyChanges(): void
    {
        //Never delete this line!
        parent::ApplyChanges();
    }

    public function GetConfigurationForm(): string
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        //Die Suche dauert mehrere Sekunden. Sie läuft deshalb im Hintergrund und füllt die Liste nach.
        if (time() - (int) $this->GetBuffer('LastSearch') >= self::SEARCH_INTERVAL) {
            $this->SetBuffer('LastSearch', (string) time());
            $this->RegisterOnceTimer('Search', 'IPS_RequestAction($_IPS[\'TARGET\'], \'Search\', \'\');');
        }
        $form['actions'][0]['values'] = $this->buildValues();
        return json_encode($form);
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'Search':
                $this->SetBuffer('Devices', json_encode($this->searchDevices()));
                $this->UpdateFormField('Configurator', 'values', json_encode($this->buildValues()));
                break;
            default:
                throw new InvalidArgumentException('Invalid ident: ' . $Ident);
        }
    }

    private function searchDevices(): array
    {
        $ssdpIDs = IPS_GetInstanceListByModuleID(self::SSDP_MODULE_ID);
        if ($ssdpIDs === []) {
            return [];
        }
        $devices = [];
        //Ein Gerät antwortet mehrfach, deshalb wird jede Adresse nur einmal abgefragt.
        foreach (array_column(YC_SearchDevices($ssdpIDs[0], self::SEARCH_TARGET), 'Location', 'IPv4') as $ip => $location) {
            $description = @file_get_contents($location, false, stream_context_create(['http' => ['timeout' => 3]]));
            $device = $description === false ? null : $this->parseDescription($description);
            $this->SendDebug((string) $ip, $device === null ? 'No Hisense TV' : json_encode($device), 0);
            if ($device !== null) {
                $devices[] = ['Host' => (string) $ip] + $device;
            }
        }
        return $devices;
    }

    //Marke, Protokollversion und MAC-Adressen stehen zeilenweise als Schlüssel=Wert in der Modellbeschreibung.
    private function parseDescription(string $Description): ?array
    {
        $xml = @simplexml_load_string($Description);
        if ($xml === false) {
            return null;
        }
        preg_match_all('/^\s*(\w+)=(.*?)\s*$/m', (string) $xml->device->modelDescription, $matches);
        $info = array_combine($matches[1], $matches[2]);
        if (($info['brand'] ?? '') !== self::BRAND) {
            return null;
        }
        $addresses = [];
        foreach (['mac', 'macEthernet', 'macWifi'] as $key) {
            $address = $this->formatMAC($info[$key] ?? '');
            if ($address !== '') {
                $addresses[] = $address;
            }
        }
        return [
            'Name'      => (string) $xml->device->friendlyName,
            'Protocol'  => (int) ($info['transport_protocol'] ?? 0),
            'Addresses' => array_values(array_unique($addresses))
        ];
    }

    private function buildValues(): array
    {
        $values = [];
        foreach (json_decode($this->GetBuffer('Devices'), true) ?: [] as $device) {
            $instanceID = $this->findInstance($device);
            $address = $device['Addresses'][0] ?? '';
            $values[] = [
                'Host'       => $device['Host'],
                'name'       => $device['Name'],
                'MACAddress' => $address,
                'Protocol'   => $device['Protocol'],
                'instanceID' => $instanceID,
                'create'     => [
                    [
                        'moduleID'      => self::TV_MODULE_ID,
                        'configuration' => [
                            'Host'       => $device['Host'],
                            //Eine bestehende Instanz soll ohne eingetragene MAC-Adresse nicht als abweichend gelten.
                            'MACAddress' => $instanceID > 0 ? IPS_GetProperty($instanceID, 'MACAddress') : $address
                        ]
                    ],
                    [
                        'moduleID'      => self::SOCKET_MODULE_ID,
                        'configuration' => ['Host' => $device['Host'], 'Port' => self::PORT]
                    ]
                ]
            ];
        }
        return $values;
    }

    //Die UPnP-Kennung des Fernsehers wechselt, deshalb zählt zuerst die MAC-Adresse und dann der Host.
    private function findInstance(array $Device): int
    {
        $instanceIDs = IPS_GetInstanceListByModuleID(self::TV_MODULE_ID);
        foreach ($instanceIDs as $instanceID) {
            if (in_array($this->formatMAC(IPS_GetProperty($instanceID, 'MACAddress')), $Device['Addresses'], true)) {
                return $instanceID;
            }
        }
        foreach ($instanceIDs as $instanceID) {
            if (trim(IPS_GetProperty($instanceID, 'Host')) === $Device['Host']) {
                return $instanceID;
            }
        }
        return 0;
    }

    private function formatMAC(string $Address): string
    {
        $address = preg_replace('/[^0-9A-F]/', '', strtoupper($Address));
        return strlen($address) === 12 ? implode(':', str_split($address, 2)) : '';
    }
}
