<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/HisenseMQTT.php';
require_once __DIR__ . '/../libs/HisenseCredentials.php';

//Steuert einen Hisense-Fernseher mit VIDAA OS über dessen eigenen MQTT-Broker. Die Verbindung (TLS, bei neueren
//Fernsehern mit Client-Zertifikat) stellt der Client Socket bereit, MQTT und Kopplung übernimmt das Modul.
class HisenseTV extends IPSModuleStrict
{
    private const SOCKET_MODULE_ID = '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}';
    private const SOCKET_SEND_ID = '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}';

    private const PORT = 36669;
    private const KEEPALIVE = 60;
    //Abstand der Prüfung und der MQTT-Pings (Sekunden)
    private const CHECK_INTERVAL = 20;
    //Ohne Antwort in dieser Zeit (Sekunden) gilt der Fernseher als ausgeschaltet
    private const SILENCE_LIMIT = 50;
    private const CONNECT_LIMIT = 15;
    //So lange (Sekunden) wird der Fernseher geweckt und ein Ziel für ihn vorgemerkt
    private const WAKE_LIMIT = 90;
    private const WAKE_INTERVAL = 5;
    private const WAKE_PORTS = [33129, 9];
    //So lange (Sekunden) darf das schrittweise Einstellen der Lautstärke dauern
    private const VOLUME_LIMIT = 20;

    private const STATE_CLOSED = 'closed';
    private const STATE_CONNECTING = 'connecting';
    private const STATE_OPEN = 'open';
    private const STATE_PAIRED = 'paired';

    private const STATUS_CERTIFICATE = 201;
    private const STATUS_NOT_PAIRED = 202;
    private const STATUS_REJECTED = 203;
    private const STATUS_CERTIFICATE_MISSING = 204;
    private const STATUS_SOCKET = 205;

    //Am Statusthema erkennt das Modul die Kopplung: Nur gekoppelte Geräte dürfen es abonnieren.
    private const PACKET_STATE = 100;

    //Der Anschluss der Gerätebeschreibung hängt von der VIDAA-Version ab.
    private const DESCRIPTION_PORTS = [18400, 38400];

    private const SOURCE_TV = 'TV';
    //Ältere Fernseher verwenden Nummern. Die Tabelle gilt nur, solange der Fernseher keine eigene Liste geliefert hat.
    private const OLD_SOURCES = ['TV' => '0', 'AV' => '1', 'COMPONENT' => '2', 'HDMI1' => '3', 'HDMI2' => '4', 'HDMI3' => '5', 'HDMI4' => '6'];
    //Pausen (Millisekunden) zwischen Befehlen, die der Fernseher nacheinander verarbeiten muss
    private const DELAY_AFTER_POWER_ON = 3000;
    private const DELAY_AFTER_SOURCE = 3000;
    private const DELAY_AFTER_TARGET = 1000;
    private const DELAY_DIGIT = 300;
    private const DELAY_CHARACTER = 200;
    private const MAX_TEXT = 200;
    private const MAX_SLEEP = 180;

    //Die Adressen der App-Symbole kommen vom Fernseher. Geladen wird nur vom Server des Herstellers.
    private const ICON_URL = '~https://(?:[a-z0-9-]+\.)+vidaahub\.com/[^\s"]+$~i';
    private const ICON_SIZE = 64;
    private const ICON_BATCH = 8;
    private const ICON_INTERVAL = 500;
    private const MAX_ICON_BYTES = 500000;

    //Schritte der Warteschlange, die das Modul selbst ausführt
    private const SERVICE_MODULE = 'module';

    private const BROADCAST = '/remoteapp/mobile/broadcast/';

    private const KEYS = [
        'KEY_UP'            => 'Up',
        'KEY_DOWN'          => 'Down',
        'KEY_LEFT'          => 'Left',
        'KEY_RIGHT'         => 'Right',
        'KEY_OK'            => 'OK',
        'KEY_RETURNS'       => 'Back',
        'KEY_HOME'          => 'Home',
        'KEY_MENU'          => 'Menu',
        'KEY_EXIT'          => 'Exit',
        'KEY_VOLUMEUP'      => 'Volume up',
        'KEY_VOLUMEDOWN'    => 'Volume down',
        'KEY_MUTE'          => 'Mute',
        'KEY_CHANNELUP'     => 'Channel up',
        'KEY_CHANNELDOWN'   => 'Channel down',
        'KEY_PLAY'          => 'Play',
        'KEY_PAUSE'         => 'Pause',
        'KEY_STOP'          => 'Stop',
        'KEY_FORWARDS'      => 'Fast forward',
        'KEY_BACKS'         => 'Rewind',
        'KEY_SUBTITLE'      => 'Subtitles',
        'KEY_OK_LONG_PRESS' => 'OK (long press)',
        'KEY_CHANNELDOT'    => 'Dot',
        'KEY_ZOOMIN'        => 'Zoom in',
        'KEY_ZOOMOUT'       => 'Zoom out',
        'KEY_RED'           => 'Red',
        'KEY_GREEN'         => 'Green',
        'KEY_YELLOW'        => 'Yellow',
        'KEY_BLUE'          => 'Blue'
    ];

    private const STATES = [
        'off'             => 'Off',
        'on'              => 'On',
        'fake_sleep_0'    => 'Standby',
        'fake_sleep_1'    => 'Waking up',
        'remote_launcher' => 'Home screen',
        'remote_setting'  => 'Settings',
        'livetv'          => 'Live TV',
        'sourceswitch'    => 'External input',
        'app'             => 'App'
    ];

    public function Create(): void
    {
        //Never delete this line!
        parent::Create();

        $this->RegisterPropertyString('Host', '');
        $this->RegisterPropertyString('MACAddress', '');
        $this->RegisterPropertyString('Certificate', '');
        $this->RegisterPropertyString('PrivateKey', '');
        $this->RegisterPropertyBoolean('UseTLS', true);
        $this->RegisterPropertyString('Channels', '[]');
        $this->RegisterPropertyString('Scenes', '[]');
        $this->RegisterPropertyString('AppList', '[]');
        $this->RegisterPropertyString('SourceList', '[]');
        $this->RegisterPropertyBoolean('AppIcons', true);

        $this->RegisterAttributeString('UUID', '');
        $this->RegisterAttributeString('Token', '{}');
        $this->RegisterAttributeString('Login', '{}');
        $this->RegisterAttributeString('DeviceInfo', '{}');
        $this->RegisterAttributeString('Sources', '[]');
        $this->RegisterAttributeString('Apps', '[]');
        $this->RegisterAttributeString('Icons', '{}');
        $this->RegisterAttributeInteger('SleepUntil', 0);

        $this->RegisterTimer('CheckConnection', 0, 'HISENSE_CheckConnection($_IPS[\'TARGET\']);');
        $this->RegisterTimer('Queue', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'RunQueue\', \'\');');
        $this->RegisterTimer('Sleep', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'CheckSleepTimer\', \'\');');
        $this->RegisterTimer('Icons', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'LoadIcons\', \'\');');

        //Den Vollbildtyp gibt es erst ab Symcon 9.1, der Wert 1 steht für eine HTML-Kachel.
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN : 1);
    }

    public function ApplyChanges(): void
    {
        //Never delete this line!
        parent::ApplyChanges();

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
        $this->maintainVariables();
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;
        }

        $this->checkSleepTimer();
        $this->updateTile();
        $this->scheduleIcons();

        if ($this->ReadAttributeString('UUID') === '') {
            $this->WriteAttributeString('UUID', HisenseCredentials::createUUID());
        }

        $parentID = $this->getParentID();
        foreach ($this->GetMessageList() as $senderID => $messages) {
            if ($senderID !== $parentID && in_array(IM_CHANGESTATUS, $messages, true)) {
                $this->UnregisterMessage($senderID, IM_CHANGESTATUS);
            }
        }
        if ($parentID > 0) {
            $this->RegisterMessage($parentID, IM_CHANGESTATUS);
        }

        $this->SetBuffer('Attempt', '');
        $status = $this->checkConfiguration();
        if ($status === IS_ACTIVE && !$this->isParentConfigured()) {
            $status = self::STATUS_SOCKET;
        }
        $this->UpdateFormField('ParentSetup', 'visible', $status === self::STATUS_SOCKET);
        if ($status !== IS_ACTIVE) {
            $this->SetTimerInterval('CheckConnection', 0);
            $this->SetStatus($status);
            $this->Reconnect();
            return;
        }

        $this->SetTimerInterval('CheckConnection', self::CHECK_INTERVAL * 1000);
        //Bis der Fernseher antwortet, zeigt der Status den zuletzt bekannten Stand der Kopplung.
        $this->SetStatus($this->getLogin()['Paired'] || isset($this->getToken()['refreshtoken']) ? IS_ACTIVE : self::STATUS_NOT_PAIRED);
        if ($this->getState() === self::STATE_CLOSED && $this->isParentActive()) {
            //Nach dem Neuladen des Moduls ist unbekannt, ob die offene Verbindung schon angemeldet war. In dem Fall
            //trennt der Fernseher sie wegen der zweiten Anmeldung, und der Client Socket verbindet sich neu.
            $this->RegisterOnceTimer('Login', 'IPS_RequestAction($_IPS[\'TARGET\'], \'Login\', \'\');');
        }
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === IPS_KERNELMESSAGE && $Data[0] === KR_READY) {
            $this->ApplyChanges();
            return;
        }
        if ($Message === IM_CHANGESTATUS && $SenderID === $this->getParentID()) {
            $this->SendDebug('Socket status', (string) $Data[0], 0);
            if ($Data[0] === IS_ACTIVE && $this->GetStatus() === self::STATUS_SOCKET) {
                //Der Benutzer hat den Client Socket inzwischen selbst angepasst.
                if ($this->isParentConfigured()) {
                    $this->ApplyChanges();
                }
            } elseif ($Data[0] === IS_ACTIVE) {
                $this->login();
            } else {
                $this->setOffline();
            }
            $this->updateTile();
        }
    }

    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'require', 'moduleIDs' => [self::SOCKET_MODULE_ID]]);
    }

    public function GetConfigurationForParent(): string
    {
        $tls = $this->ReadPropertyBoolean('UseTLS');
        return json_encode([
            'Open'           => $this->checkConfiguration() === IS_ACTIVE,
            'Host'           => trim($this->ReadPropertyString('Host')),
            'Port'           => self::PORT,
            'UseSSL'         => $tls,
            //Der Fernseher hat ein selbst signiertes Zertifikat für 127.0.0.1, eine Prüfung ist nicht möglich.
            'VerifyPeer'     => false,
            'VerifyHost'     => false,
            'UseCertificate' => $tls && $this->ReadPropertyString('Certificate') !== '',
            'Certificate'    => $this->ReadPropertyString('Certificate'),
            'PrivateKey'     => $this->ReadPropertyString('PrivateKey'),
            'Password'       => ''
        ]);
    }

    public function GetConfigurationForm(): string
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        foreach ($form['actions'] as &$element) {
            if (($element['name'] ?? '') === 'PairingInfo') {
                $element['caption'] = match ($this->getState()) {
                    self::STATE_PAIRED => $this->Translate('Connected and paired'),
                    self::STATE_OPEN   => $this->Translate('Connected, but not paired yet'),
                    default            => $this->Translate('Not connected. Is the TV switched on?')
                };
            }
        }
        unset($element);
        $form['actions'][0]['visible'] = $this->GetStatus() === self::STATUS_SOCKET;
        $this->fillLists($form['elements']);
        return json_encode($form);
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'Power':
                $this->SetPower((bool) $Value);
                break;
            case 'Volume':
                $this->SetVolume((int) $Value);
                break;
            case 'Mute':
                $this->SetMute((bool) $Value);
                break;
            case 'Source':
                $this->SetSource((string) $Value);
                break;
            case 'App':
                $this->LaunchApp((string) $Value);
                break;
            case 'Key':
                $this->SendKey((string) $Value);
                break;
            case 'Favorite':
                $this->SetChannel((string) $Value);
                break;
            case 'Scene':
                $this->StartScene((string) $Value);
                break;
            case 'SleepTimer':
                $this->SetSleepTimer((int) $Value);
                break;
            case 'Text':
                //Eingabe aus der Kachel
                $this->SendText((string) $Value);
                break;
            case 'RunQueue':
                $this->runQueue();
                break;
            case 'CheckParent':
                //Aufruf durch den Knopf im Formular, nachdem der Benutzer den Client Socket eingerichtet hat
                $this->ApplyChanges();
                break;
            case 'Login':
                if ($this->getState() === self::STATE_CLOSED && $this->isParentActive()) {
                    $this->login();
                }
                break;
            case 'LoadIcons':
                $this->loadIcons();
                break;
            case 'CheckSleepTimer':
                $this->checkSleepTimer();
                break;
            case 'StepVolume':
                //Interner Aufruf durch den Timer aus SetVolume()
                $this->stepVolume();
                break;
            default:
                throw new InvalidArgumentException('Invalid ident: ' . $Ident);
        }
        $this->updateTile();
    }

    public function GetVisualizationTile(): string
    {
        return file_get_contents(__DIR__ . '/module.html')
            . '<script>handleMessage(' . json_encode($this->iconMessage()) . ');handleMessage(' . json_encode(json_encode($this->tileData())) . ');</script>';
    }

    //Öffentliche Funktionen

    public function StartPairing(): bool
    {
        if (!in_array($this->getState(), [self::STATE_OPEN, self::STATE_PAIRED], true)) {
            if ($this->GetStatus() === self::STATUS_REJECTED) {
                //Nach einem Update des Fernsehers kann ein anderes Verfahren gelten: beim nächsten Versuch neu ermitteln.
                $this->WriteAttributeString('Login', '{}');
            }
            $this->setPairingInfo('Not connected. Is the TV switched on?');
            return false;
        }
        $this->setPairingInfo('Pairing requested, please look at the TV');
        if ($this->getMethod() === HisenseCredentials::STATIC) {
            //Diese Fernseher zeigen die PIN, sobald ein unbekanntes Gerät etwas abfragt.
            return $this->sendCommand('ui_service', 'gettvstate', '');
        }
        return $this->sendCommand('ui_service', 'vidaa_app_connect', ['app_version' => 2, 'connect_result' => 0, 'device_type' => 'Mobile App']);
    }

    public function SendPIN(string $PIN): bool
    {
        $PIN = trim($PIN);
        if (preg_match('/^\d{4}$/', $PIN) !== 1) {
            $this->setPairingInfo('The PIN must have 4 digits');
            return false;
        }
        return $this->sendCommand('ui_service', 'authenticationcode', ['authNum' => $this->getMethod() === HisenseCredentials::MODERN ? $PIN : (int) $PIN]);
    }

    public function SendKey(string $Key): bool
    {
        $Key = strtoupper(trim($Key));
        if (preg_match('/^KEY_[A-Z0-9_]+$/', $Key) !== 1) {
            $this->SendDebug(__FUNCTION__, 'Invalid key: ' . $Key, 0);
            return false;
        }
        return $this->sendCommand('remote_service', 'sendkey', $Key);
    }

    public function SetPower(bool $State): bool
    {
        $connected = $this->getState() === self::STATE_PAIRED;
        //KEY_POWER schaltet nur um. Deshalb wird die Taste nur bei bekanntem Zustand gesendet.
        if ($State) {
            if ($connected && $this->GetValue('Power')) {
                return true;
            }
            //Bleibt der Fernseher aus, weckt ihn CheckConnection() und verbindet neu.
            $this->SetBuffer('WakeUntil', (string) ($this->getTime() + self::WAKE_LIMIT));
            $this->SetTimerInterval('CheckConnection', self::WAKE_INTERVAL * 1000);
            if ($connected && $this->GetValue('State') === 'off') {
                //Ältere Fernseher melden ihren Zustand nicht von selbst. Die Antwort wertet handleState() aus.
                return $this->UpdateLists();
            }
            return $connected ? $this->SendKey('KEY_POWER') : $this->wakeUp();
        }
        $this->endWakeUp();
        $this->SetBuffer('Pending', '');
        $this->clearQueue();
        if (!$connected || !$this->GetValue('Power')) {
            return true;
        }
        return $this->SendKey('KEY_POWER');
    }

    public function SetVolume(int $Volume): bool
    {
        $Volume = max(0, min(100, $Volume));
        if (!$this->sendCommand('platform_service', 'changevolume', (string) $Volume)) {
            return false;
        }
        //Mit externer Soundanlage ignoriert der Fernseher den direkten Wert, dann übernehmen die Tasten.
        $current = $this->GetValue('Volume');
        $this->SetBuffer('VolumeTarget', $Volume === $current ? '' : json_encode(['Target' => $Volume, 'Up' => $Volume > $current, 'Until' => $this->getTime() + self::VOLUME_LIMIT]));
        $this->RegisterOnceTimer('StepVolume', 'IPS_Sleep(1000); IPS_RequestAction($_IPS[\'TARGET\'], \'StepVolume\', \'\');');
        return true;
    }

    public function SetMute(bool $Mute): bool
    {
        if ($this->GetValue('Mute') === $Mute) {
            return true;
        }
        if (!$this->SendKey('KEY_MUTE')) {
            return false;
        }
        //Nicht jeder Fernseher meldet die Stummschaltung zurück. Eine Meldung überschreibt diesen Wert.
        $this->SetValue('Mute', $Mute);
        return true;
    }

    public function SetSource(string $Source): bool
    {
        foreach ($this->getList('Sources') as $source) {
            foreach (['sourceid', 'sourcename', 'displayname', 'displayname2'] as $field) {
                if ($Source !== '' && strcasecmp((string) ($source[$field] ?? ''), $Source) === 0) {
                    return $this->openTarget('Source', (string) $source['sourceid']);
                }
            }
        }
        if ($this->getList('Sources') === [] && $this->getMethod() !== HisenseCredentials::MODERN && isset(self::OLD_SOURCES[strtoupper($Source)])) {
            return $this->openTarget('Source', self::OLD_SOURCES[strtoupper($Source)]);
        }
        $this->SendDebug(__FUNCTION__, 'Unknown source: ' . $Source, 0);
        return false;
    }

    public function LaunchApp(string $App): bool
    {
        foreach ($this->getList('Apps') as $app) {
            if ($App !== '' && strcasecmp($app['name'], $App) === 0) {
                return $this->openTarget('App', $app['name']);
            }
        }
        $this->SendDebug(__FUNCTION__, 'Unknown app: ' . $App, 0);
        return false;
    }

    //Erlaubt sind die Sendernummer und der Name aus der Favoritenliste.
    public function SetChannel(string $Channel): bool
    {
        $Channel = trim($Channel);
        foreach ($this->getChannels() as $number => $name) {
            if ($Channel !== '' && strcasecmp($name, $Channel) === 0) {
                $Channel = (string) $number;
                break;
            }
        }
        if (preg_match('/^\d{1,5}$/', $Channel) !== 1) {
            $this->SendDebug(__FUNCTION__, 'Unknown channel: ' . $Channel, 0);
            return false;
        }
        return $this->openTarget('Channel', $Channel);
    }

    //Schaltet den Fernseher bei Bedarf ein und stellt Ziel, Lautstärke und Ausschalttimer der Szene ein.
    public function StartScene(string $Scene): bool
    {
        foreach (array_keys($this->getScenes()) as $name) {
            if (strcasecmp((string) $name, trim($Scene)) === 0) {
                return $this->openTarget('Scene', (string) $name);
            }
        }
        $this->SendDebug(__FUNCTION__, 'Unknown scene: ' . $Scene, 0);
        return false;
    }

    //Tippt in das Textfeld, das am Fernseher gerade ausgewählt ist. \n bestätigt die Eingabe, \x08 löscht ein Zeichen.
    public function SendText(string $Text): bool
    {
        if ($Text === '' || mb_strlen($Text) > self::MAX_TEXT || !$this->GetValue('Power') || $this->getState() !== self::STATE_PAIRED) {
            return false;
        }
        $steps = [];
        foreach (mb_str_split(str_replace("\r", '', $Text)) as $character) {
            $token = match ($character) {
                ' '     => 'SPACE',
                "\n"    => 'ENTER',
                "\x08"  => 'BACKSPACE',
                default => $character
            };
            $steps[] = $this->step(self::DELAY_CHARACTER, 'remote_service', 'input', 'Lit_' . $token);
        }
        $this->enqueue($steps);
        return true;
    }

    //Schaltet den Fernseher nach der angegebenen Zeit aus. 0 bricht den Timer ab.
    public function SetSleepTimer(int $Minutes): bool
    {
        if ($Minutes > 0 && !$this->GetValue('Power')) {
            return false;
        }
        $Minutes = max(0, min(self::MAX_SLEEP, $Minutes));
        $this->WriteAttributeInteger('SleepUntil', $Minutes > 0 ? $this->getTime() + $Minutes * 60 : 0);
        $this->checkSleepTimer();
        return true;
    }

    public function UpdateLists(): bool
    {
        $this->SetBuffer('ListsOutdated', '');
        $commands = [['ui_service', 'sourcelist'], ['ui_service', 'applist'], ['platform_service', 'getdeviceinfo']];
        $method = $this->getMethod();
        //Bei LEGACY öffnet die Abfrage von Zustand und Lautstärke auch nach der Kopplung einen PIN-Dialog.
        if ($method !== HisenseCredentials::LEGACY) {
            $commands[] = ['platform_service', 'getvolume'];
        }
        //MODERN meldet den Zustand nach jeder Anmeldung von selbst.
        if ($method !== HisenseCredentials::MODERN) {
            $commands[] = ['platform_service', 'gettvinfo'];
            if ($method !== HisenseCredentials::LEGACY) {
                $commands[] = ['ui_service', 'gettvstate'];
            }
        }
        foreach ($commands as [$service, $action]) {
            if (!$this->sendCommand($service, $action, '')) {
                return false;
            }
        }
        return true;
    }

    //Wird vom Timer aufgerufen: hält die Verbindung offen, erkennt Stillstand und erneuert das Token.
    public function CheckConnection(): void
    {
        $age = $this->getTime() - (int) $this->GetBuffer('StateSince');
        if ($this->GetBuffer('WakeUntil') !== '') {
            if ($this->getTime() < (int) $this->GetBuffer('WakeUntil')) {
                if ($this->getState() === self::STATE_CLOSED) {
                    $this->wakeUp();
                    $this->reopenParent();
                } elseif ($age >= self::CONNECT_LIMIT) {
                    $this->Reconnect();
                }
                return;
            }
            $this->endWakeUp();
        }
        if ($this->ReadPropertyString('Certificate') === '' && $this->getState() === self::STATE_CLOSED) {
            //Ohne Zertifikat kommt zu neueren Fernsehern keine Verbindung zustande, der Grund gehört in den Status.
            $this->detectProtocol();
            if ($this->checkConfiguration() !== IS_ACTIVE) {
                $this->ApplyChanges();
                return;
            }
        }
        if (!$this->isParentActive()) {
            return;
        }
        switch ($this->getState()) {
            case self::STATE_OPEN:
            case self::STATE_PAIRED:
                if ($this->getTime() - (int) $this->GetBuffer('LastReceive') >= self::SILENCE_LIMIT) {
                    $this->SendDebug(__FUNCTION__, 'No answer from the TV, reconnecting', 0);
                    $this->Reconnect();
                    return;
                }
                $this->sendBytes(HisenseMQTT::ping());
                if ($this->GetBuffer('ListsOutdated') === '1' && $this->getState() === self::STATE_PAIRED) {
                    $this->UpdateLists();
                }
                $this->refreshToken();
                break;
            default:
                if ($age >= self::CONNECT_LIMIT) {
                    $this->Reconnect();
                }
        }
    }

    //Meldet sich ab, worauf der Fernseher die Verbindung trennt. Der Client Socket verbindet sich innerhalb einer Minute
    //von selbst neu, seine Statusmeldung löst dann die Anmeldung aus.
    public function Reconnect(): void
    {
        $this->sendBytes(HisenseMQTT::disconnect());
        $this->setOffline();
    }

    public function ReceiveData(string $JSONString): string
    {
        $data = json_decode($JSONString, true);
        $bytes = hex2bin((string) ($data['Buffer'] ?? ''));
        //Nach dem Abmelden können noch Reste der alten Verbindung eintreffen. Sie sagen nichts über den Fernseher aus.
        if ($bytes === false || $bytes === '' || $this->getState() === self::STATE_CLOSED) {
            return '';
        }
        $this->SetBuffer('LastReceive', (string) $this->getTime());
        $buffer = (string) hex2bin($this->GetBuffer('Rx')) . $bytes;
        try {
            $packets = HisenseMQTT::parse($buffer);
        } catch (UnexpectedValueException $e) {
            $this->SendDebug(__FUNCTION__, $e->getMessage(), 0);
            $this->SetBuffer('Rx', '');
            $this->RegisterOnceTimer('Reconnect', 'HISENSE_Reconnect($_IPS[\'TARGET\']);');
            return '';
        }
        $this->SetBuffer('Rx', bin2hex($buffer));
        foreach ($packets as $packet) {
            if ($this->getState() === self::STATE_CLOSED) {
                break;
            }
            $this->handlePacket($packet);
        }
        $this->updateTile();
        return '';
    }

    //Eigene Methode, weil die Symcon-Stubs in den Tests eine Zeitquelle des Moduls verlangen
    protected function getTime(): int
    {
        return time();
    }

    //MQTT

    private function login(): void
    {
        if ($this->checkConfiguration() !== IS_ACTIVE) {
            return;
        }
        $this->SetBuffer('Rx', '');
        $this->SetBuffer('LastReceive', (string) $this->getTime());
        $this->setState(self::STATE_CONNECTING);
        $this->detectProtocol();
        $attempts = $this->loginAttempts();
        $attempt = $attempts[(int) $this->GetBuffer('Attempt')] ?? $attempts[0];
        $this->SetBuffer('Method', $attempt['Method']);
        $this->SetBuffer('Username', $attempt['Username']);
        $this->SendDebug(__FUNCTION__, $attempt['Method'] . ($attempt['Token'] ? ' with token' : ''), 0);
        $clientID = $this->getClientID();
        if ($attempt['Method'] === HisenseCredentials::STATIC) {
            //Freigegeben ist hier die Kennung in den Themen. Die der Verbindung muss nur eindeutig sein.
            $clientID .= '_' . bin2hex(random_bytes(4));
        }
        $this->sendBytes(HisenseMQTT::connect($clientID, $attempt['Username'], $attempt['Password'], self::KEEPALIVE));
    }

    //Anmeldungen, die nacheinander versucht werden. Ein gekoppelter Fernseher behält sein Verfahren.
    private function loginAttempts(): array
    {
        $login = $this->getLogin();
        $methods = HisenseCredentials::methods($login['Protocol']);
        if ($login['Method'] !== '') {
            $methods = $login['Paired'] ? [$login['Method']] : array_values(array_unique(array_merge([$login['Method']], $methods)));
        }
        $token = $this->getToken();
        $time = $this->getTime();
        $attempts = [];
        foreach ($methods as $method) {
            //LEGACY und MIDDLE melden sich nach der Kopplung mit dem Token an. MODERN braucht das nicht.
            if (in_array($method, [HisenseCredentials::LEGACY, HisenseCredentials::MIDDLE], true) && ($token['method'] ?? '') === $method) {
                $attempts[] = ['Method' => $method, 'Token' => true, 'Username' => $token['username'], 'Password' => $token['accesstoken']];
            }
            $attempts[] = [
                'Method'   => $method,
                'Token'    => false,
                'Username' => HisenseCredentials::username($method, $time),
                'Password' => HisenseCredentials::password($method, $time)
            ];
        }
        return $attempts;
    }

    //Liest die Protokollversion einmalig aus der Gerätebeschreibung des Fernsehers.
    private function detectProtocol(): void
    {
        $host = trim($this->ReadPropertyString('Host'));
        if ($this->getLogin()['Protocol'] > 0 || $host === '') {
            return;
        }
        foreach (self::DESCRIPTION_PORTS as $port) {
            $context = stream_context_create(['http' => ['timeout' => 2]]);
            $description = @file_get_contents('http://' . $host . ':' . $port . '/MediaServer/rendererdevicedesc.xml', false, $context);
            if ($description !== false && preg_match('/transport_protocol[=:>]\s*(\d+)/i', $description, $match) === 1) {
                $this->SendDebug(__FUNCTION__, $match[1], 0);
                $this->updateLogin(['Protocol' => (int) $match[1]]);
                return;
            }
        }
        $this->SendDebug(__FUNCTION__, 'Protocol version unknown', 0);
    }

    private function handlePacket(array $Packet): void
    {
        switch ($Packet['Type']) {
            case HisenseMQTT::CONNACK:
                $code = ord($Packet['Body'][1] ?? "\xFF");
                $this->SendDebug('CONNACK', (string) $code, 0);
                if ($code !== 0) {
                    $this->setState(self::STATE_CLOSED);
                    $next = (int) $this->GetBuffer('Attempt') + 1;
                    //4 und 5: Zugangsdaten abgelehnt. Vielleicht passt ein anderes Verfahren.
                    if (in_array($code, [4, 5], true) && $next < count($this->loginAttempts())) {
                        $this->SetBuffer('Attempt', (string) $next);
                        $this->RegisterOnceTimer('Reconnect', 'HISENSE_Reconnect($_IPS[\'TARGET\']);');
                        return;
                    }
                    $this->SetBuffer('Attempt', '');
                    $this->SetStatus(self::STATUS_REJECTED);
                    return;
                }
                $this->SetBuffer('Attempt', '');
                if ($this->getLogin()['Method'] !== $this->getMethod()) {
                    $this->updateLogin(['Method' => $this->getMethod(), 'Paired' => false]);
                }
                $this->setState(self::STATE_OPEN);
                $this->subscribe();
                break;
            case HisenseMQTT::SUBACK:
                if (unpack('n', $Packet['Body'])[1] === self::PACKET_STATE) {
                    $granted = ord($Packet['Body'][2] ?? "\x80") < 0x80;
                    //Nur bei MODERN ist belegt, dass die Freigabe des Themas die Kopplung anzeigt.
                    $this->handlePermission(match ($this->getMethod()) {
                        HisenseCredentials::MODERN => $granted,
                        HisenseCredentials::STATIC => $this->getLogin()['Paired'],
                        default                    => $granted && isset($this->getToken()['refreshtoken'])
                    });
                }
                break;
            case HisenseMQTT::PUBLISH:
                $message = HisenseMQTT::parsePublish($Packet['Flags'], $Packet['Body']);
                if ($message === null) {
                    return;
                }
                if ($message['PacketID'] > 0) {
                    $this->sendBytes(HisenseMQTT::puback($message['PacketID']));
                }
                $this->handleMessage($message['Topic'], $message['Payload']);
                break;
        }
    }

    //Sammelabonnements (#) lehnt der Fernseher ab, deshalb wird jedes Thema einzeln abonniert.
    private function subscribe(): void
    {
        $client = '/remoteapp/mobile/' . $this->getClientID() . '/';
        $topics = [
            $client . 'ui_service/data/authentication',
            $client . 'ui_service/data/authenticationcode',
            $client . 'ui_service/data/vidaa_app_connect',
            $client . 'ui_service/data/tokenissuance',
            $client . 'platform_service/data/tokenissuance',
            $client . 'ui_service/data/sourcelist',
            $client . 'ui_service/data/applist',
            $client . 'platform_service/data/getdeviceinfo',
            self::BROADCAST . 'platform_service/actions/volumechange',
            self::BROADCAST . 'platform_service/actions/tvsleep',
            self::BROADCAST . 'platform_service/actions/sourceinsert',
            self::BROADCAST . 'ui_service/actions/sourcechange',
            self::BROADCAST . 'ui_service/actions/applistverchange'
        ];
        if ($this->getMethod() !== HisenseCredentials::MODERN) {
            //Ältere Fernseher antworten zum Teil auf eigenen Themen.
            array_push($topics, $client . 'ui_service/data/state', $client . 'platform_service/data/gettvinfo', self::BROADCAST . 'ui_service/volume');
        }
        $bytes = '';
        foreach ($topics as $index => $topic) {
            $bytes .= HisenseMQTT::subscribe($index + 1, $topic);
        }
        $this->sendBytes($bytes . HisenseMQTT::subscribe(self::PACKET_STATE, self::BROADCAST . 'ui_service/state'));
    }

    private function handlePermission(bool $Granted): void
    {
        $this->SendDebug(__FUNCTION__, $Granted ? 'paired' : 'not paired', 0);
        if ($Granted) {
            $this->SetBuffer('RetryPermission', '');
            if (!$this->getLogin()['Paired']) {
                $this->updateLogin(['Paired' => true]);
            }
            $this->setState(self::STATE_PAIRED);
            $this->SetStatus(IS_ACTIVE);
            $this->setPairingInfo('Connected and paired');
            $this->UpdateLists();
            $this->refreshToken();
            return;
        }
        $this->setState(self::STATE_OPEN);
        $this->endWakeUp();
        if ($this->GetBuffer('RetryPermission') === 'token') {
            //Die Freigabe nach dem Koppeln gilt erst nach einer neuen Verbindung.
            $this->SetBuffer('RetryPermission', 'done');
            $this->RegisterOnceTimer('Reconnect', 'HISENSE_Reconnect($_IPS[\'TARGET\']);');
            return;
        }
        $token = $this->getToken();
        if (isset($token['refreshtoken']) && $this->GetBuffer('RetryPermission') === '') {
            $this->SetBuffer('RetryPermission', 'refresh');
            $this->requestToken($token['refreshtoken']);
        }
        $this->SetStatus(self::STATUS_NOT_PAIRED);
        $this->setPairingInfo('Connected, but not paired yet');
    }

    private function handleMessage(string $Topic, string $Payload): void
    {
        $data = json_decode($Payload, true);
        $name = substr($Topic, (int) strrpos($Topic, '/') + 1);
        //Tokens gehören nicht in die Debug-Ausgabe.
        $this->SendDebug('Receive ' . $name, $name === 'tokenissuance' ? '***' : $Payload, 0);
        switch ($name) {
            case 'authentication':
                $this->handlePINRequest();
                break;
            case 'authenticationcode':
                if ((int) ($data['result'] ?? 0) === 1) {
                    if ($this->getMethod() !== HisenseCredentials::STATIC) {
                        $this->requestToken('');
                    }
                    $this->sendCommand('ui_service', 'authenticationcodeclose', '');
                    if ($this->getMethod() === HisenseCredentials::STATIC) {
                        //Hier ist die angenommene PIN bereits die Kopplung, ein Token gibt es nicht.
                        $this->handlePermission(true);
                    }
                } else {
                    $this->setPairingInfo('The TV rejected the PIN');
                }
                break;
            case 'vidaa_app_connect':
                if ((int) ($data['connect_result'] ?? 0) === 1 && $this->getState() === self::STATE_PAIRED) {
                    $this->setPairingInfo('Connected and paired');
                }
                break;
            case 'tokenissuance':
                $this->handleToken(is_array($data) ? $data : []);
                break;
            case 'sourcelist':
                $this->handleSources(is_array($data) ? $data : []);
                break;
            case 'applist':
                $this->handleApps(is_array($data) ? $data : []);
                break;
            case 'getdeviceinfo':
                if (is_array($data)) {
                    $this->WriteAttributeString('DeviceInfo', json_encode(array_intersect_key($data, array_flip(['eth0', 'wlan0', 'ip', 'netmask', 'tv_name']))));
                }
                break;
            case 'gettvinfo':
                //Nur als Ersatz, solange der Fernseher seinen Zustand noch nicht gemeldet hat
                if (isset($data['fake_sleep_state']) && $this->GetValue('State') === 'off') {
                    $this->handleState(['statetype' => (string) $data['fake_sleep_state'] === '0' ? 'fake_sleep_0' : 'on']);
                }
                break;
            case 'volume':
            case 'volumechange':
                $this->handleVolume(is_array($data) ? $data : []);
                break;
            case 'tvsleep':
                //Der Fernseher geht in den tiefen Schlaf und nimmt über diese Verbindung nichts mehr an. Bliebe sie offen,
                //würde er beim nächsten Aufwecken kurz antworten und sie dann trennen, ein gewähltes Ziel ginge verloren.
                $this->Reconnect();
                $this->SetSleepTimer(0);
                break;
            case 'state':
                $this->handleState(is_array($data) ? $data : []);
                break;
            case 'sourceinsert':
            case 'sourcechange':
            case 'applistverchange':
                //Diese Meldungen kommen beim Einschalten in Serie, die Listen liest deshalb erst der Timer neu ein.
                $this->SetBuffer('ListsOutdated', '1');
                break;
        }
    }

    private function handlePINRequest(): void
    {
        $this->setPairingInfo('The TV shows a PIN. Please enter it within 60 seconds.');
        if ($this->getMethod() === HisenseCredentials::STATIC && $this->getLogin()['Paired']) {
            //Der Fernseher kennt das Modul nicht mehr. Weitere Abfragen würden die PIN immer wieder einblenden.
            $this->updateLogin(['Paired' => false]);
            $this->setState(self::STATE_OPEN);
            $this->SetStatus(self::STATUS_NOT_PAIRED);
        }
    }

    private function handleToken(array $Token): void
    {
        if (empty($Token['accesstoken']) || empty($Token['refreshtoken'])) {
            return;
        }
        $method = $this->getMethod();
        $this->WriteAttributeString('Token', json_encode([
            'method'       => $method,
            'username'     => $this->GetBuffer('Username'),
            'accesstoken'  => (string) $Token['accesstoken'],
            'refreshtoken' => (string) $Token['refreshtoken'],
            'received'     => $this->getTime(),
            'days'         => max(1, (int) ($Token['accesstoken_duration_day'] ?? 1))
        ]));
        if ($this->getState() !== self::STATE_PAIRED) {
            $this->setPairingInfo('PIN accepted, connecting. This can take up to one minute.');
            if ($method !== HisenseCredentials::MODERN) {
                //Antworten sendet der Fernseher erst in einer neuen Verbindung, die sich mit dem Token anmeldet.
                $this->SetBuffer('RetryPermission', 'done');
                $this->RegisterOnceTimer('Reconnect', 'HISENSE_Reconnect($_IPS[\'TARGET\']);');
                return;
            }
            $this->SetBuffer('RetryPermission', 'token');
            $this->subscribe();
        }
    }

    private function handleSources(array $Sources): void
    {
        $list = [];
        foreach ($Sources as $source) {
            if (is_array($source) && isset($source['sourceid'])) {
                $list[] = array_intersect_key($source, array_flip(['sourceid', 'sourcename', 'displayname', 'displayname2']));
            }
        }
        //Der Fernseher ändert die Reihenfolge je nach Signal, die Auswahl soll aber gleich bleiben.
        usort($list, fn (array $a, array $b): int => strcmp((string) $a['sourceid'], (string) $b['sourceid']));
        $this->storeList('Sources', $list);
    }

    private function handleApps(array $Apps): void
    {
        $list = [];
        foreach ($Apps as $app) {
            if (is_array($app) && ($app['name'] ?? '') !== '') {
                $icon = preg_match(self::ICON_URL, (string) ($app['httpIcon'] ?? ''), $match) === 1 ? $match[0] : '';
                $list[] = ['appId' => (string) ($app['appId'] ?? ''), 'name' => (string) $app['name'], 'url' => (string) ($app['url'] ?? ''), 'icon' => $icon];
            }
        }
        $this->storeList('Apps', $list);
        $this->SetBuffer('IconsFailed', '');
        $this->scheduleIcons();
    }

    private function storeList(string $Name, array $List): void
    {
        $json = json_encode($List);
        if ($List !== [] && $this->ReadAttributeString($Name) !== $json) {
            $this->WriteAttributeString($Name, $json);
            $this->maintainVariables();
        }
    }

    private function handleVolume(array $Data): void
    {
        $volume = $Data['volume_value'] ?? $Data['volume'] ?? $Data['value'] ?? null;
        if (!is_numeric($volume)) {
            return;
        }
        //Typ 0 und 1 sind Lautstärken (Lautsprecher oder externe Anlage), Typ 2 ist die Stummschaltung.
        if ((int) ($Data['volume_type'] ?? 0) === 2) {
            $this->SetValue('Mute', (int) $volume === 1);
        } else {
            $this->SetValue('Volume', max(0, min(100, (int) $volume)));
            if ($this->GetBuffer('VolumeStepping') === '1') {
                $this->stepVolume();
            }
        }
    }

    //Nähert sich der gewünschten Lautstärke mit den Tasten. Der nächste Schritt folgt erst nach einer Rückmeldung
    //des Fernsehers und nur in die anfangs gewählte Richtung, damit die Lautstärke nicht davonläuft oder pendelt.
    private function stepVolume(): void
    {
        $job = json_decode($this->GetBuffer('VolumeTarget'), true);
        $current = $this->GetValue('Volume');
        if (!is_array($job) || $this->getTime() > $job['Until'] || ($job['Up'] ? $current >= $job['Target'] : $current <= $job['Target'])) {
            $this->SetBuffer('VolumeTarget', '');
            $this->SetBuffer('VolumeStepping', '');
            return;
        }
        $this->SetBuffer('VolumeStepping', '1');
        $this->SendKey($job['Up'] ? 'KEY_VOLUMEUP' : 'KEY_VOLUMEDOWN');
    }

    private function handleState(array $Data): void
    {
        $state = (string) ($Data['statetype'] ?? '');
        if ($state === '') {
            return;
        }
        if ($state === 'authentication') {
            $this->handlePINRequest();
            return;
        }
        if ($state === 'sourceswitch' && (string) ($Data['sourceid'] ?? '') === $this->getTVSourceID()) {
            //Beim Fernsehen meldet der Fernseher wenige Sekunden nach jedem Umschalten nur noch die Quelle ohne Sender.
            $state = 'livetv';
            if ($this->GetValue('State') === 'livetv') {
                $Data['channel_name'] = $this->GetValue('Channel');
                $Data['channel_num'] = $this->getChannels() === [] ? '' : $this->GetValue('Favorite');
            }
        }
        $this->SetValue('State', $state);
        $this->SetValue('Power', $state !== 'fake_sleep_0');
        $this->SetValue('Source', in_array($state, ['sourceswitch', 'livetv'], true) ? (string) ($Data['sourceid'] ?? '') : '');
        $this->SetValue('App', $state === 'app' ? $this->findAppName($Data) : '');
        $this->SetValue('Channel', $state === 'livetv' ? (string) ($Data['channel_name'] ?? '') : '');
        if ($this->getChannels() !== []) {
            $number = $state === 'livetv' ? (string) ($Data['channel_num'] ?? '') : '';
            $this->SetValue('Favorite', isset($this->getChannels()[$number]) ? $number : '');
        }
        if ($state === 'fake_sleep_0') {
            $this->SetSleepTimer(0);
        }

        if ($this->getTime() < (int) $this->GetBuffer('WakeUntil')) {
            $this->endWakeUp();
            //Wake-on-LAN hat nur das Netzwerk geweckt, der Bildschirm ist noch aus.
            if ($state === 'fake_sleep_0') {
                $this->SendKey('KEY_POWER');
            }
        }
        if (!str_starts_with($state, 'fake_sleep')) {
            $this->openPending();
        }
    }

    //Öffnet eine Quelle, eine App oder einen Sender. Ein ausgeschalteter Fernseher wird vorher eingeschaltet.
    private function openTarget(string $Type, string $Value): bool
    {
        if ($this->getState() === self::STATE_PAIRED && $this->GetValue('Power') && $this->GetValue('State') !== 'fake_sleep_1') {
            $this->SetBuffer('Pending', '');
            $this->clearQueue();
            $this->enqueue($this->targetSteps($Type, $Value));
            return true;
        }
        $this->SetBuffer('Pending', json_encode(['Type' => $Type, 'Value' => $Value, 'Until' => $this->getTime() + self::WAKE_LIMIT]));
        return $this->SetPower(true);
    }

    private function openPending(): void
    {
        $pending = json_decode($this->GetBuffer('Pending'), true);
        $this->SetBuffer('Pending', '');
        if (is_array($pending) && $this->getTime() <= $pending['Until']) {
            $steps = $this->targetSteps($pending['Type'], $pending['Value']);
            if ($steps !== []) {
                //Direkt nach dem Einschalten nimmt der Fernseher noch keine Auswahl an.
                $steps[0]['Delay'] = self::DELAY_AFTER_POWER_ON;
                $this->enqueue($steps);
            }
        }
    }

    private function targetSteps(string $Type, string $Value): array
    {
        switch ($Type) {
            case 'Source':
                return [$this->step(0, 'ui_service', 'changesource', ['sourceid' => $Value])];
            case 'App':
                foreach ($this->getList('Apps') as $app) {
                    if ($app['name'] === $Value) {
                        return [$this->step(0, 'ui_service', 'launchapp', array_diff_key($app, ['icon' => '']))];
                    }
                }
                return [];
            case 'Scene':
                return $this->sceneSteps($this->getScenes()[$Value] ?? []);
            default:
                $steps = [];
                $delay = 0;
                if ($this->GetValue('State') !== 'livetv') {
                    $steps[] = $this->step(0, 'ui_service', 'changesource', ['sourceid' => $this->getTVSourceID()]);
                    $delay = self::DELAY_AFTER_SOURCE;
                }
                foreach (str_split($Value) as $digit) {
                    $steps[] = $this->step($delay, 'remote_service', 'sendkey', 'KEY_' . $digit);
                    $delay = self::DELAY_DIGIT;
                }
                $steps[] = $this->step(self::DELAY_DIGIT, 'remote_service', 'sendkey', 'KEY_OK');
                return $steps;
        }
    }

    private function sceneSteps(array $Scene): array
    {
        if ($Scene === []) {
            return [];
        }
        //Das Ziel steht als "Art|Wert" in der Konfiguration, ohne Angabe bleibt das Programm unverändert.
        [$type, $value] = array_pad(explode('|', $Scene['Target'], 2), 2, '');
        $steps = $value === '' ? [] : $this->targetSteps($type, $value);
        if ($Scene['Volume'] >= 0) {
            $steps[] = $this->step(self::DELAY_AFTER_TARGET, self::SERVICE_MODULE, 'SetVolume', (string) $Scene['Volume']);
        }
        if ($Scene['SleepTimer'] > 0) {
            $steps[] = $this->step(0, self::SERVICE_MODULE, 'SetSleepTimer', (string) $Scene['SleepTimer']);
        }
        return $steps;
    }

    //Warteschlange für Befehle, zwischen denen der Fernseher Zeit braucht. Der Timer statt einer Pause im Skript
    //hält den Empfang währenddessen frei.

    private function step(int $Delay, string $Service, string $Action, array|string $Payload): array
    {
        return ['Delay' => $Delay, 'Service' => $Service, 'Action' => $Action, 'Payload' => $Payload];
    }

    private function enqueue(array $Steps): void
    {
        $queue = json_decode($this->GetBuffer('Queue'), true) ?: [];
        $running = $queue !== [];
        $this->SetBuffer('Queue', json_encode(array_merge($queue, $Steps)));
        if (!$running) {
            $this->scheduleQueue();
        }
    }

    private function clearQueue(): void
    {
        $this->SetBuffer('Queue', '');
        $this->SetTimerInterval('Queue', 0);
    }

    private function runQueue(): void
    {
        $queue = json_decode($this->GetBuffer('Queue'), true) ?: [];
        $step = array_shift($queue);
        $this->SetBuffer('Queue', $queue === [] ? '' : json_encode($queue));
        if ($step === null || !$this->runStep($step)) {
            $this->clearQueue();
            return;
        }
        $this->scheduleQueue();
    }

    private function runStep(array $Step): bool
    {
        if ($Step['Service'] !== self::SERVICE_MODULE) {
            return $this->sendCommand($Step['Service'], $Step['Action'], $Step['Payload']);
        }
        return $Step['Action'] === 'SetVolume' ? $this->SetVolume((int) $Step['Payload']) : $this->SetSleepTimer((int) $Step['Payload']);
    }

    private function scheduleQueue(): void
    {
        $queue = json_decode($this->GetBuffer('Queue'), true) ?: [];
        if ($queue === []) {
            $this->SetTimerInterval('Queue', 0);
        } elseif ($queue[0]['Delay'] === 0) {
            $this->runQueue();
        } else {
            $this->SetTimerInterval('Queue', $queue[0]['Delay']);
        }
    }

    private function checkSleepTimer(): void
    {
        $until = $this->ReadAttributeInteger('SleepUntil');
        $remaining = max(0, $until - $this->getTime());
        if ($until > 0 && $remaining === 0) {
            $this->WriteAttributeInteger('SleepUntil', 0);
            $this->SetPower(false);
        }
        $this->SetValue('SleepTimer', (int) ceil($remaining / 60));
        //Jede Minute für die Restzeit, zuletzt genau zum Ablauf
        $this->SetTimerInterval('Sleep', $remaining === 0 ? 0 : ((($remaining - 1) % 60) + 1) * 1000);
    }

    //Der Fernseher meldet Apps in anderer Schreibweise als in seiner Liste (youtube statt YouTube).
    private function findAppName(array $Data): string
    {
        $name = (string) ($Data['name'] ?? '');
        $appID = (string) ($Data['appId'] ?? '');
        foreach ($this->getList('Apps') as $app) {
            if (($appID !== '' && $app['appId'] === $appID) || strcasecmp($app['name'], $name) === 0) {
                return $app['name'];
            }
        }
        return $name;
    }

    private function requestToken(string $RefreshToken): void
    {
        $this->publish('/remoteapp/tv/platform_service/' . $this->getClientID() . '/data/gettoken', json_encode(['refreshtoken' => $RefreshToken]), true);
    }

    //Das Zugriffstoken gilt je nach Fernseher nur wenige Tage. Erneuert wird nach der halben Laufzeit.
    private function refreshToken(): void
    {
        $token = $this->getToken();
        if ($this->getState() !== self::STATE_PAIRED || !isset($token['refreshtoken'])) {
            return;
        }
        $due = (int) $token['received'] + (int) $token['days'] * 43200;
        if ($this->getTime() < $due || $this->getTime() - (int) $this->GetBuffer('LastRefresh') < 3600) {
            return;
        }
        $this->SetBuffer('LastRefresh', (string) $this->getTime());
        $this->requestToken($token['refreshtoken']);
    }

    private function sendCommand(string $Service, string $Action, array|string $Payload): bool
    {
        if (!in_array($this->getState(), [self::STATE_OPEN, self::STATE_PAIRED], true)) {
            $this->SendDebug(__FUNCTION__, 'Not connected: ' . $Action, 0);
            return false;
        }
        if (is_array($Payload)) {
            $Payload = json_encode($Payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        return $this->publish('/remoteapp/tv/' . $Service . '/' . $this->getClientID() . '/actions/' . $Action, $Payload, $Action === 'authenticationcode');
    }

    private function publish(string $Topic, string $Payload, bool $Secret): bool
    {
        $this->SendDebug('Send ' . substr($Topic, (int) strrpos($Topic, '/') + 1), $Secret ? '***' : $Payload, 0);
        return $this->sendBytes(HisenseMQTT::publish($Topic, $Payload));
    }

    private function sendBytes(string $Bytes): bool
    {
        if (!$this->isParentActive()) {
            return false;
        }
        $this->SendDataToParent(json_encode(['DataID' => self::SOCKET_SEND_ID, 'Buffer' => bin2hex($Bytes)]));
        return true;
    }

    //Zustand

    private function setOffline(): void
    {
        $this->setState(self::STATE_CLOSED);
        $this->SetBuffer('Rx', '');
        $this->SetBuffer('VolumeTarget', '');
        $this->SetBuffer('VolumeStepping', '');
        $this->SetValue('Power', false);
        $this->SetValue('State', 'off');
        $this->SetValue('Source', '');
        $this->SetValue('App', '');
        $this->SetValue('Channel', '');
    }

    private function getState(): string
    {
        $state = $this->GetBuffer('State');
        return $state === '' ? self::STATE_CLOSED : $state;
    }

    private function setState(string $State): void
    {
        $this->SetBuffer('State', $State);
        $this->SetBuffer('StateSince', (string) $this->getTime());
    }

    private function setPairingInfo(string $Text): void
    {
        $this->UpdateFormField('PairingInfo', 'caption', $this->Translate($Text));
    }

    private function getToken(): array
    {
        return json_decode($this->ReadAttributeString('Token'), true) ?: [];
    }

    private function getList(string $Name): array
    {
        return json_decode($this->ReadAttributeString($Name), true) ?: [];
    }

    //Favoritenliste als Sendernummer => Name
    private function getChannels(): array
    {
        $channels = [];
        foreach (json_decode($this->ReadPropertyString('Channels'), true) ?: [] as $channel) {
            $number = (int) ($channel['Number'] ?? 0);
            if ($number > 0) {
                $name = trim((string) ($channel['Name'] ?? ''));
                $channels[$number] = $name === '' ? (string) $number : $name;
            }
        }
        return $channels;
    }

    private function getScenes(): array
    {
        $scenes = [];
        foreach (json_decode($this->ReadPropertyString('Scenes'), true) ?: [] as $scene) {
            $name = trim((string) ($scene['Name'] ?? ''));
            if ($name !== '') {
                $scenes[$name] ??= ['Target' => (string) ($scene['Target'] ?? ''), 'Volume' => (int) ($scene['Volume'] ?? -1), 'SleepTimer' => (int) ($scene['SleepTimer'] ?? 0)];
            }
        }
        return $scenes;
    }

    private function sceneCaptions(): array
    {
        $names = array_map(strval(...), array_keys($this->getScenes()));
        return array_combine($names, $names);
    }

    //Bringt die Einträge (Wert => Beschriftung) in die Reihenfolge der Konfiguration. Was der Fernseher neu meldet,
    //steht am Ende und ist sichtbar.
    private function arrange(string $Property, array $Captions): array
    {
        $rows = [];
        foreach (json_decode($this->ReadPropertyString($Property), true) ?: [] as $row) {
            $id = (string) ($row['ID'] ?? '');
            //Solange der Fernseher keine Liste geliefert hat, bleibt die gespeicherte Auswahl erhalten.
            if ($id !== '' && ($Captions === [] || isset($Captions[$id]))) {
                $rows[$id] = ['ID' => $id, 'Name' => $Captions[$id] ?? $id, 'Visible' => (bool) ($row['Visible'] ?? true)];
            }
        }
        foreach ($Captions as $id => $caption) {
            $rows[$id] ??= ['ID' => (string) $id, 'Name' => $caption, 'Visible' => true];
        }
        return array_values($rows);
    }

    private function visible(string $Property, array $Captions): array
    {
        return array_column(array_filter($Captions === [] ? [] : $this->arrange($Property, $Captions), fn (array $row): bool => $row['Visible']), 'Name', 'ID');
    }

    private function visibleApps(): array
    {
        return $this->visible('AppList', $this->appCaptions());
    }

    private function visibleSources(): array
    {
        return $this->visible('SourceList', $this->sourceCaptions());
    }

    private function appCaptions(): array
    {
        return array_column($this->getList('Apps'), 'name', 'name');
    }

    //Füllt die Listen der Konfiguration mit dem, was der Fernseher gemeldet hat
    private function fillLists(array &$Elements): void
    {
        foreach ($Elements as &$element) {
            switch ($element['name'] ?? '') {
                case 'AppList':
                    $element['values'] = $this->arrange('AppList', $this->appCaptions());
                    break;
                case 'SourceList':
                    $element['values'] = $this->arrange('SourceList', $this->sourceCaptions());
                    break;
                case 'Scenes':
                    foreach ($element['columns'] as &$column) {
                        if ($column['name'] === 'Target') {
                            $column['edit']['options'] = array_merge($column['edit']['options'], $this->targetOptions());
                        }
                    }
                    unset($column);
                    break;
            }
            if (isset($element['items'])) {
                $this->fillLists($element['items']);
            }
        }
    }

    private function targetOptions(): array
    {
        $options = [];
        foreach (['Source' => $this->visibleSources(), 'Channel' => $this->getChannels(), 'App' => $this->visibleApps()] as $type => $captions) {
            foreach ($captions as $value => $caption) {
                $options[$type . '|' . $value] = ['caption' => $this->targetCaption($type) . ': ' . $caption, 'value' => $type . '|' . $value];
            }
        }
        //Ein gewähltes Ziel, das der Fernseher nicht mehr meldet oder das ausgeblendet ist, bleibt auswählbar.
        foreach ($this->getScenes() as $scene) {
            [$type, $value] = array_pad(explode('|', $scene['Target'], 2), 2, '');
            if ($value !== '') {
                $options[$scene['Target']] ??= ['caption' => $this->targetCaption($type) . ': ' . $value, 'value' => $scene['Target']];
            }
        }
        return array_values($options);
    }

    private function targetCaption(string $Type): string
    {
        return match ($Type) {
            'Source' => $this->Translate('Source'),
            'App'    => $this->Translate('App'),
            default  => $this->Translate('Channel')
        };
    }

    //Ältere Fernseher führen den Fernsehempfang unter einer Nummer.
    private function getTVSourceID(): string
    {
        foreach ($this->getList('Sources') as $source) {
            if (in_array(self::SOURCE_TV, [$source['sourceid'], $source['sourcename'] ?? ''], true)) {
                return (string) $source['sourceid'];
            }
        }
        return $this->getMethod() === HisenseCredentials::MODERN ? self::SOURCE_TV : self::OLD_SOURCES[self::SOURCE_TV];
    }

    private function getClientID(): string
    {
        return HisenseCredentials::clientID($this->getMethod(), $this->ReadAttributeString('UUID'));
    }

    //Verfahren der laufenden Verbindung
    private function getMethod(): string
    {
        $method = $this->GetBuffer('Method');
        return $method === '' ? HisenseCredentials::MODERN : $method;
    }

    //Protokollversion, Anmeldeverfahren und Kopplung. Die Angaben gelten nur für den Host, bei dem sie ermittelt wurden.
    private function getLogin(): array
    {
        $host = trim($this->ReadPropertyString('Host'));
        $login = json_decode($this->ReadAttributeString('Login'), true) ?: [];
        return (($login['Host'] ?? '') === $host ? $login : []) + ['Host' => $host, 'Protocol' => 0, 'Method' => '', 'Paired' => false];
    }

    private function updateLogin(array $Changes): void
    {
        $this->WriteAttributeString('Login', json_encode($Changes + $this->getLogin()));
    }

    private function checkConfiguration(): int
    {
        $certificate = (string) base64_decode($this->ReadPropertyString('Certificate'), true);
        $key = (string) base64_decode($this->ReadPropertyString('PrivateKey'), true);
        if (trim($this->ReadPropertyString('Host')) === '') {
            return IS_INACTIVE;
        }
        if ($certificate === '' && $key === '') {
            return $this->getLogin()['Protocol'] >= HisenseCredentials::PROTOCOL_MODERN ? self::STATUS_CERTIFICATE_MISSING : IS_ACTIVE;
        }
        return @openssl_x509_check_private_key($certificate, $key) ? IS_ACTIVE : self::STATUS_CERTIFICATE;
    }

    //Übergeordnete Instanz

    private function getParentID(): int
    {
        return (int) (IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0);
    }

    private function isParentActive(): bool
    {
        $parentID = $this->getParentID();
        return $parentID > 0 && IPS_GetInstance($parentID)['InstanceStatus'] === IS_ACTIVE;
    }

    //Der Client Socket gehört dem Benutzer. Weicht er ab, richtet ihn erst der Knopf im Formular ein.
    private function isParentConfigured(): bool
    {
        $parentID = $this->getParentID();
        if ($parentID <= 0) {
            return false;
        }
        $required = json_decode($this->GetConfigurationForParent(), true);
        return array_intersect_key(json_decode(IPS_GetConfiguration($parentID), true), $required) == $required;
    }

    /**
     * Abweichung von Store-Richtlinie 13 (nach Richtlinie 7), nur während des Aufweckens:
     * Der Benutzer hat das Einschalten ausgelöst. Der Client Socket versucht es nach Fehlversuchen aber nur noch in
     * Abständen von mehreren Minuten, und eine andere Möglichkeit, ihn sofort neu zu verbinden, gibt es nicht.
     * Es wird keine Eigenschaft geändert. Hat der Benutzer den Client Socket geschlossen, verändert oder nicht
     * übernommene Änderungen darin, bleibt er unberührt.
     */
    private function reopenParent(): void
    {
        $parentID = $this->getParentID();
        if (!$this->isParentConfigured() || IPS_HasChanges($parentID)) {
            return;
        }
        $this->sendBytes(HisenseMQTT::disconnect());
        //Solange der Fernseher noch startet, meldet der Client Socket einen Fehler. Das ist hier der Normalfall.
        @IPS_ApplyChanges($parentID);
    }

    private function endWakeUp(): void
    {
        $this->SetBuffer('WakeUntil', '');
        $this->SetTimerInterval('CheckConnection', self::CHECK_INTERVAL * 1000);
    }

    //Entspricht dem Verfahren der VIDAA-App: eigener Port, 6 Nullbytes am Ende und mehrere Wiederholungen.
    //Der übliche Port 9 allein weckt nicht jeden Fernseher.
    private function wakeUp(): bool
    {
        $info = json_decode($this->ReadAttributeString('DeviceInfo'), true) ?: [];
        $packets = [];
        foreach ([$this->ReadPropertyString('MACAddress'), $info['eth0'] ?? '', $info['wlan0'] ?? ''] as $address) {
            $mac = preg_replace('/[^0-9a-f]/', '', strtolower((string) $address));
            if (strlen($mac) === 12) {
                $packets[$mac] = str_repeat("\xFF", 6) . str_repeat(hex2bin($mac), 16) . str_repeat("\x00", 6);
            }
        }
        //Die Netzadresse erreicht den Fernseher auch über einen Router, sofern dieser sie weiterleitet.
        $broadcasts = ['255.255.255.255'];
        $ip = ip2long((string) ($info['ip'] ?? ''));
        $mask = ip2long((string) ($info['netmask'] ?? ''));
        if ($ip !== false && $mask !== false) {
            $broadcasts[] = long2ip(($ip & $mask) | (~$mask & 0xFFFFFFFF));
        }
        $sockets = [];
        foreach ($broadcasts as $broadcast) {
            foreach (self::WAKE_PORTS as $port) {
                $context = stream_context_create(['socket' => ['so_broadcast' => true]]);
                $socket = @stream_socket_client('udp://' . $broadcast . ':' . $port, $code, $error, 2, STREAM_CLIENT_CONNECT, $context);
                if ($socket !== false) {
                    $sockets[] = $socket;
                }
            }
        }
        $sent = false;
        for ($i = 0; $i < 5 && $packets !== []; $i++) {
            foreach ($sockets as $socket) {
                foreach ($packets as $packet) {
                    $sent = @fwrite($socket, $packet) === strlen($packet) || $sent;
                }
            }
            IPS_Sleep(100);
        }
        array_map('fclose', $sockets);
        $this->SendDebug(__FUNCTION__, $sent ? 'Magic packet sent to ' . implode(', ', $broadcasts) : 'No magic packet sent, MAC address unknown', 0);
        return $sent;
    }

    //Variablen

    private function maintainVariables(): void
    {
        $sources = $this->visibleSources();
        $apps = $this->visibleApps();
        $channels = $this->getChannels();
        $scenes = $this->sceneCaptions();

        $this->MaintainVariable('Power', $this->Translate('Power'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH, 'USAGE_TYPE' => 0], 10, true);
        $this->MaintainVariable('State', $this->Translate('State'), VARIABLETYPE_STRING, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'OPTIONS'      => $this->options(array_map(fn (string $text): string => $this->Translate($text), self::STATES), 'ColorValue')
        ], 20, true);
        $this->MaintainVariable('Volume', $this->Translate('Volume'), VARIABLETYPE_INTEGER, [
            'PRESENTATION' => VARIABLE_PRESENTATION_SLIDER, 'MIN' => 0, 'MAX' => 100, 'STEP_SIZE' => 1, 'USAGE_TYPE' => 3
        ], 30, true);
        $this->MaintainVariable('Mute', $this->Translate('Mute'), VARIABLETYPE_BOOLEAN, [
            'PRESENTATION' => VARIABLE_PRESENTATION_SWITCH, 'USAGE_TYPE' => 1, 'USE_ICON_FALSE' => true, 'ICON_FALSE' => 'volume', 'ICON_TRUE' => 'volume-xmark'
        ], 40, true);
        $this->MaintainVariable('Source', $this->Translate('Source'), VARIABLETYPE_STRING, $this->enumeration($sources, 'hdmi-port'), 50, true);
        $this->MaintainVariable('App', $this->Translate('App'), VARIABLETYPE_STRING, $this->enumeration($apps, 'grid-2'), 60, true);
        $this->MaintainVariable('Channel', $this->Translate('Channel'), VARIABLETYPE_STRING, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON' => 'tv'], 70, true);

        $keys = array_map(fn (string $text): string => $this->Translate($text), self::KEYS);
        foreach (range(0, 9) as $digit) {
            $keys['KEY_' . $digit] = (string) $digit;
        }
        $this->MaintainVariable('Key', $this->Translate('Key'), VARIABLETYPE_STRING, $this->enumeration($keys, 'gamepad'), 80, true);

        $this->MaintainVariable('Favorite', $this->Translate('Favorite channel'), VARIABLETYPE_STRING, $this->enumeration($channels, 'star'), 75, $channels !== []);
        $this->MaintainVariable('Scene', $this->Translate('Scene'), VARIABLETYPE_STRING, $this->enumeration($scenes, 'clapperboard-play'), 85, $scenes !== []);
        $this->MaintainVariable('SleepTimer', $this->Translate('Sleep timer'), VARIABLETYPE_INTEGER, [
            'PRESENTATION' => VARIABLE_PRESENTATION_SLIDER, 'MIN' => 0, 'MAX' => self::MAX_SLEEP, 'STEP_SIZE' => 5, 'SUFFIX' => ' min', 'ICON' => 'clock'
        ], 90, true);

        foreach (['Power', 'Volume', 'Mute', 'Source', 'App', 'Key', 'SleepTimer'] as $ident) {
            $this->EnableAction($ident);
        }
        if ($channels !== []) {
            $this->EnableAction('Favorite');
        }
        if ($scenes !== []) {
            $this->EnableAction('Scene');
        }
    }

    private function sourceCaptions(): array
    {
        $sources = [];
        foreach ($this->getList('Sources') as $source) {
            $caption = (string) ($source['displayname'] ?? $source['sourceid']);
            if (($source['displayname2'] ?? '') !== '') {
                $caption = $source['displayname2'] . ' (' . $caption . ')';
            }
            $sources[(string) $source['sourceid']] = $caption;
        }
        return $sources;
    }

    //App-Symbole

    private function scheduleIcons(): void
    {
        if (!$this->ReadPropertyBoolean('AppIcons')) {
            $this->SetTimerInterval('Icons', 0);
            if ($this->getList('Icons') !== []) {
                $this->WriteAttributeString('Icons', '{}');
                $this->UpdateVisualizationValue($this->iconMessage());
            }
        } elseif ($this->missingIcons() !== []) {
            $this->SetTimerInterval('Icons', self::ICON_INTERVAL);
        }
    }

    //Symbole sichtbarer Apps, die noch nicht geladen sind (Name => Adresse)
    private function missingIcons(): array
    {
        $icons = $this->getList('Icons');
        $failed = json_decode($this->GetBuffer('IconsFailed'), true) ?: [];
        $visible = $this->visibleApps();
        $missing = [];
        foreach ($this->getList('Apps') as $app) {
            $url = $app['icon'] ?? '';
            if ($url !== '' && isset($visible[$app['name']]) && ($icons[$app['name']]['URL'] ?? '') !== $url && !in_array($url, $failed, true)) {
                $missing[$app['name']] = $url;
            }
        }
        return $missing;
    }

    //Lädt die Symbole in kleinen Gruppen, damit der Empfang nicht lange blockiert ist.
    private function loadIcons(): void
    {
        $batch = array_slice($this->missingIcons(), 0, self::ICON_BATCH, true);
        if ($batch !== []) {
            $failed = json_decode($this->GetBuffer('IconsFailed'), true) ?: [];
            $icons = array_intersect_key($this->getList('Icons'), $this->appCaptions());
            foreach ($this->download($batch) as $name => $content) {
                $image = $this->shrinkIcon($content);
                if ($image === '') {
                    $failed[] = $batch[$name];
                } else {
                    $icons[$name] = ['URL' => $batch[$name], 'Image' => $image];
                }
            }
            $this->WriteAttributeString('Icons', json_encode((object) $icons));
            $this->SetBuffer('IconsFailed', json_encode($failed));
        }
        if ($this->missingIcons() === []) {
            $this->SetTimerInterval('Icons', 0);
            $this->UpdateVisualizationValue($this->iconMessage());
        }
    }

    private function download(array $URLs): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($URLs as $name => $url) {
            $handles[$name] = curl_init($url);
            curl_setopt_array($handles[$name], [
                CURLOPT_RETURNTRANSFER   => true,
                CURLOPT_FAILONERROR      => true,
                CURLOPT_PROTOCOLS_STR    => 'https',
                CURLOPT_CONNECTTIMEOUT   => 3,
                CURLOPT_TIMEOUT          => 5,
                CURLOPT_NOPROGRESS       => false,
                CURLOPT_XFERINFOFUNCTION => fn (CurlHandle $handle, int $total, int $loaded): int => $loaded > self::MAX_ICON_BYTES ? 1 : 0
            ]);
            curl_multi_add_handle($multi, $handles[$name]);
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 0.5);
            }
        } while ($running > 0 && $status === CURLM_OK);
        return array_map(fn (CurlHandle $handle): string => (string) curl_multi_getcontent($handle), $handles);
    }

    private function shrinkIcon(string $Content): string
    {
        $size = $Content === '' ? false : @getimagesizefromstring($Content);
        if ($size === false || max($size[0], $size[1]) > 1024) {
            return '';
        }
        $image = @imagecreatefromstring($Content);
        if ($image === false) {
            return '';
        }
        imagepalettetotruecolor($image);
        $image = imagescale($image, self::ICON_SIZE, self::ICON_SIZE);
        imagesavealpha($image, true);
        ob_start();
        imagewebp($image, null, 80);
        return 'data:image/webp;base64,' . base64_encode((string) ob_get_clean());
    }

    //Kachel

    //Die Symbole gehen getrennt an die Kachel, weil sie groß sind und sich selten ändern.
    private function iconMessage(): string
    {
        return json_encode(['icons' => (object) array_map(fn (array $icon): string => $icon['Image'], $this->getList('Icons'))]);
    }

    private function updateTile(): void
    {
        $json = json_encode($this->tileData());
        if ($this->GetBuffer('TileHash') !== md5($json)) {
            $this->SetBuffer('TileHash', md5($json));
            $this->UpdateVisualizationValue($json);
        }
    }

    private function tileData(): array
    {
        $pairs = fn (array $options): array => array_map(fn (int|string $value, string $caption): array => [(string) $value, $caption], array_keys($options), $options);
        $state = $this->GetValue('State');
        $sources = $this->sourceCaptions();
        $info = json_decode($this->ReadAttributeString('DeviceInfo'), true) ?: [];
        return [
            'name'     => (string) ($info['tv_name'] ?? ''),
            'paired'   => $this->GetStatus() === IS_ACTIVE,
            'power'    => $this->GetValue('Power'),
            'state'    => $this->Translate(self::STATES[$state] ?? ($state === '' ? 'Off' : $state)),
            'volume'   => $this->GetValue('Volume'),
            'mute'     => $this->GetValue('Mute'),
            'source'   => $this->GetValue('Source'),
            'input'    => $sources[$this->GetValue('Source')] ?? '',
            'app'      => $this->GetValue('App'),
            'channel'  => $this->GetValue('Channel'),
            'favorite' => $this->getChannels() === [] ? '' : $this->GetValue('Favorite'),
            'sleep'    => $this->GetValue('SleepTimer'),
            'sources'  => $pairs($this->visibleSources()),
            'apps'     => $pairs($this->visibleApps()),
            'scenes'   => $pairs($this->sceneCaptions()),
            'channels' => $pairs($this->getChannels()),
            'texts'    => [
                'Remote'     => $this->Translate('Remote'),
                'Scenes'     => $this->Translate('Scenes'),
                'Apps'       => $this->Translate('Apps'),
                'Sources'    => $this->Translate('Sources'),
                'Channels'   => $this->Translate('Channels'),
                'More'       => $this->Translate('More'),
                'Off'        => $this->Translate('Off'),
                'Not paired' => $this->Translate('Not paired'),
                'Sleep'      => $this->Translate('Sleep timer'),
                'Text'       => $this->Translate('Text for the TV'),
                'Send'       => $this->Translate('Send')
            ]
        ];
    }

    private function enumeration(array $Options, string $Icon): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION, 'ICON' => $Icon, 'OPTIONS' => $this->options($Options, 'Color')];
    }

    //Aufzählung und Wertanzeige nutzen unterschiedliche Schlüssel für die Farbe (Color und ColorValue).
    private function options(array $Options, string $ColorKey): string
    {
        $list = [];
        foreach ($Options as $value => $caption) {
            $option = ['Value' => (string) $value, 'Caption' => $caption, 'IconActive' => false, 'IconValue' => '', $ColorKey => -1];
            if ($ColorKey === 'ColorValue') {
                $option['ColorActive'] = false;
            }
            $list[] = $option;
        }
        return json_encode($list);
    }
}
