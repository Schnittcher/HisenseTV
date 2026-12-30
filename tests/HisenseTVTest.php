<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HisenseTVTest extends TestCase
{
    private const SOCKET_ID = '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}';
    private const STATE_TOPIC = '/remoteapp/mobile/broadcast/ui_service/state';
    private const VOLUME_TOPIC = '/remoteapp/mobile/broadcast/platform_service/actions/volumechange';

    private static string $certificate = '';
    private static string $privateKey = '';

    private int $instanceID;
    private int $socketID;

    //Das Schlüsselpaar entsteht nur für den Testlauf, im Repository liegt keines.
    public static function setUpBeforeClass(): void
    {
        $config = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
        $options = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        $key = openssl_pkey_new($options);
        $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'Test'], $key, $options), null, $key, 1, $options);
        openssl_x509_export($certificate, self::$certificate);
        openssl_pkey_export($key, self::$privateKey, null, $options);
        unlink($config);
    }

    protected function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/fixtures/ClientSocketStub/library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        $this->socketID = IPS_CreateInstance(self::SOCKET_ID);
        ClientSocketStub::$sent = '';
        $this->instanceID = IPS_CreateInstance($this->moduleID());
        IPS_ConnectInstance($this->instanceID, $this->socketID);
        parent::setUp();
    }

    public function testStatusWithoutConfiguration(): void
    {
        IPS_ApplyChanges($this->instanceID);
        $this->assertSame(104, IPS_GetInstance($this->instanceID)['InstanceStatus']);
    }

    public function testStatusWithForeignKey(): void
    {
        $this->configure(['PrivateKey' => base64_encode(self::$certificate)]);
        $this->assertSame(201, IPS_GetInstance($this->instanceID)['InstanceStatus']);
        $this->assertFalse(IPS_GetProperty($this->socketID, 'Open'));
    }

    public function testParentIsConfiguredAndApplyChangesIsRepeatable(): void
    {
        $this->configure();
        $count = count(IPS_GetChildrenIDs($this->instanceID));
        IPS_ApplyChanges($this->instanceID);

        $this->assertCount($count, IPS_GetChildrenIDs($this->instanceID));
        $this->assertSame('192.0.2.10', IPS_GetProperty($this->socketID, 'Host'));
        $this->assertSame(36669, IPS_GetProperty($this->socketID, 'Port'));
        $this->assertTrue(IPS_GetProperty($this->socketID, 'UseSSL'));
        $this->assertTrue(IPS_GetProperty($this->socketID, 'Open'));
    }

    //Store-Richtlinie: Eigenschaften anderer Instanzen ändert nur der Benutzer.
    public function testParentIsOnlyChangedByUser(): void
    {
        $this->configure();
        IPS_SetProperty($this->instanceID, 'Host', '192.0.2.20');
        IPS_ApplyChanges($this->instanceID);
        $this->assertSame('192.0.2.10', IPS_GetProperty($this->socketID, 'Host'));
        $this->assertSame(205, IPS_GetInstance($this->instanceID)['InstanceStatus']);

        $this->setUpParent();
        $this->assertSame('192.0.2.20', IPS_GetProperty($this->socketID, 'Host'));
        $this->assertSame(202, IPS_GetInstance($this->instanceID)['InstanceStatus']);
    }

    public function testNoLoginWhileParentDoesNotMatch(): void
    {
        $this->configure();
        IPS_SetProperty($this->instanceID, 'Host', '192.0.2.20');
        IPS_ApplyChanges($this->instanceID);
        ClientSocketStub::$sent = '';
        $this->module()->MessageSink(0, $this->socketID, IM_CHANGESTATUS, [IS_ACTIVE]);
        $this->assertSame('', ClientSocketStub::$sent);

        //Ohne Knopf: Der Benutzer passt den Client Socket selbst an.
        IPS_SetProperty($this->socketID, 'Host', '192.0.2.20');
        IPS_ApplyChanges($this->socketID);
        $this->module()->MessageSink(0, $this->socketID, IM_CHANGESTATUS, [IS_ACTIVE]);
        $this->assertSame(202, IPS_GetInstance($this->instanceID)['InstanceStatus']);
    }

    //Vereinbarte Ausnahme: Nur beim Aufwecken wird der Client Socket neu geöffnet, ohne Eigenschaften zu ändern.
    public function testParentIsOnlyReopenedWhileWakingUp(): void
    {
        $this->configure();
        $this->module()->Reconnect();
        $configuration = IPS_GetConfiguration($this->socketID);
        ClientSocketStub::$applied = 0;
        $this->module()->CheckConnection();
        $this->assertSame(0, ClientSocketStub::$applied);

        $this->module()->SetPower(true);
        $this->module()->CheckConnection();
        $this->assertSame(1, ClientSocketStub::$applied);
        $this->assertSame($configuration, IPS_GetConfiguration($this->socketID));

        //Vom Benutzer geschlossen: nicht anfassen
        IPS_SetProperty($this->socketID, 'Open', false);
        IPS_ApplyChanges($this->socketID);
        ClientSocketStub::$applied = 0;
        $this->module()->CheckConnection();
        $this->assertSame(0, ClientSocketStub::$applied);
    }

    public function testReconnectClosesSessionWithoutChangingParent(): void
    {
        $this->start();
        ClientSocketStub::$sent = '';
        HISENSE_Reconnect($this->instanceID);
        $this->assertSame("\xE0\x00", ClientSocketStub::$sent);
        $this->assertFalse($this->value('Power'));
        $this->assertTrue(IPS_GetProperty($this->socketID, 'Open'));
    }

    public function testUnpairedTVIsReported(): void
    {
        $this->configure();
        $this->connect(false);
        $this->assertSame(202, IPS_GetInstance($this->instanceID)['InstanceStatus']);
        $this->assertFalse(HISENSE_SendPIN($this->instanceID, '12a4'));

        ClientSocketStub::$sent = '';
        $this->assertTrue(HISENSE_SendPIN($this->instanceID, ' 1234 '));
        $this->assertSame([['authenticationcode', '{"authNum":"1234"}']], $this->sentCommands());
    }

    public function testAllMethodsAreTriedBeforeRejectionIsReported(): void
    {
        $this->configure();
        $logins = [];
        for ($i = 0; $i < 4; $i++) {
            $this->assertNotSame(203, IPS_GetInstance($this->instanceID)['InstanceStatus']);
            $login = $this->login();
            $logins[] = $login['Username'] . ' ' . $login['Password'];
            $this->receive("\x20\x02\x00\x05");
        }
        $this->assertSame(203, IPS_GetInstance($this->instanceID)['InstanceStatus']);
        $this->assertCount(4, array_unique($logins));
        $this->assertSame('hisenseservice multimqttservice', $logins[3]);
    }

    public function testPairedTVKeepsItsMethod(): void
    {
        $this->start();
        $this->login();
        $this->receive("\x20\x02\x00\x05");
        $this->assertSame(203, IPS_GetInstance($this->instanceID)['InstanceStatus']);
    }

    public function testCertificateIsOnlyRequiredByNewerTVs(): void
    {
        $this->configure(['Certificate' => '', 'PrivateKey' => '']);
        $this->assertSame(204, IPS_GetInstance($this->instanceID)['InstanceStatus']);
        $this->assertFalse(IPS_GetProperty($this->socketID, 'Open'));

        $this->configure(['Certificate' => '', 'PrivateKey' => ''], 2000);
        $this->assertTrue(IPS_GetProperty($this->socketID, 'Open'));
        $this->assertTrue(IPS_GetProperty($this->socketID, 'UseSSL'));
        $this->assertFalse(IPS_GetProperty($this->socketID, 'UseCertificate'));

        $this->configure(['Certificate' => ''], 2000);
        $this->assertSame(201, IPS_GetInstance($this->instanceID)['InstanceStatus']);
    }

    public function testEncryptionCanBeDisabled(): void
    {
        $this->configure(['UseTLS' => false], 2000);
        $this->assertFalse(IPS_GetProperty($this->socketID, 'UseSSL'));
        $this->assertFalse(IPS_GetProperty($this->socketID, 'UseCertificate'));
    }

    public function testOldTVIsPairedWithoutToken(): void
    {
        $this->configure(['Certificate' => '', 'PrivateKey' => ''], 2000);
        $login = $this->login();
        $this->assertSame(['hisenseservice', 'multimqttservice'], [$login['Username'], $login['Password']]);

        //Der Fernseher gibt das Thema frei, gekoppelt ist er deshalb noch nicht. Eine Abfrage würde schon die PIN zeigen.
        $this->assertSame([], $this->during(fn () => $this->accept(true)));
        $this->assertSame(202, IPS_GetInstance($this->instanceID)['InstanceStatus']);

        $this->assertSame([['gettvstate', '']], $this->during(fn () => HISENSE_StartPairing($this->instanceID)));
        $this->assertSame([['authenticationcode', '{"authNum":1234}']], $this->during(fn () => HISENSE_SendPIN($this->instanceID, '1234')));
        $commands = array_column($this->during(fn () => $this->publish($this->clientTopic('ui_service/data/authenticationcode'), '{"result":1}')), 0);
        $this->assertContains('authenticationcodeclose', $commands);
        $this->assertContains('gettvstate', $commands);
        $this->assertNotContains('gettoken', $commands);
        $this->assertSame(102, IPS_GetInstance($this->instanceID)['InstanceStatus']);

        //Neue Verbindung: andere Verbindungskennung, gleiche Kennung in den Themen, keine neue PIN nötig
        $again = $this->login();
        $this->assertNotSame($login['ClientID'], $again['ClientID']);
        $this->assertSame(strtok($login['ClientID'], '_'), strtok($again['ClientID'], '_'));
        $this->accept(true);
        $this->assertSame(102, IPS_GetInstance($this->instanceID)['InstanceStatus']);

        //Zeigt der Fernseher wieder eine PIN, kennt er das Modul nicht mehr
        $this->publish($this->clientTopic('ui_service/data/authentication'), '');
        $this->assertSame(202, IPS_GetInstance($this->instanceID)['InstanceStatus']);
    }

    public function testUnknownStateIsQueriedInsteadOfToggled(): void
    {
        $this->pairOldTV();
        $commands = array_column($this->during(fn () => HISENSE_SetPower($this->instanceID, true)), 0);
        $this->assertContains('gettvinfo', $commands);
        $this->assertNotContains('sendkey', $commands);

        $answer = $this->during(fn () => $this->publish($this->clientTopic('platform_service/data/gettvinfo'), '{"fake_sleep_state":"0"}'));
        $this->assertSame([['sendkey', 'KEY_POWER']], $answer);

        $this->state(['statetype' => 'sourceswitch', 'sourceid' => '4']);
        $this->publish($this->clientTopic('platform_service/data/gettvinfo'), '{"fake_sleep_state":"0"}');
        $this->assertTrue($this->value('Power'));
    }

    public function testOldSourceNumbersAreUsedWithoutList(): void
    {
        $this->pairOldTV();
        $this->state(['statetype' => 'remote_launcher']);
        $this->assertSame([['changesource', '{"sourceid":"4"}']], $this->during(fn () => HISENSE_SetSource($this->instanceID, 'hdmi2')));
        $this->assertSame([['changesource', '{"sourceid":"0"}']], $this->during(fn () => HISENSE_SetChannel($this->instanceID, '5')));
    }

    public function testTokenIsUsedForLoginOfMiddleGeneration(): void
    {
        $this->configure([], 3100);
        $first = $this->login();
        $this->assertStringStartsWith('his$', $first['Username']);
        $this->accept(true);
        $this->assertSame(202, IPS_GetInstance($this->instanceID)['InstanceStatus']);
        $this->publish($this->clientTopic('platform_service/data/tokenissuance'), '{"accesstoken":"zugang","refreshtoken":"neu","accesstoken_duration_day":2}');

        $second = $this->login();
        $this->assertSame([$first['Username'], 'zugang'], [$second['Username'], $second['Password']]);
        $commands = array_column($this->during(fn () => $this->accept(true)), 0);
        $this->assertContains('gettvstate', $commands);
        $this->assertSame(102, IPS_GetInstance($this->instanceID)['InstanceStatus']);

        //Ein abgelaufenes Token führt zurück zur berechneten Anmeldung
        $this->login();
        $this->receive("\x20\x02\x00\x05");
        $this->assertNotSame('zugang', $this->login()['Password']);
    }

    public function testLegacyTVIsNotQueriedForStateAndVolume(): void
    {
        $this->configure([], 2500);
        $this->login();
        $this->receive("\x20\x02\x00\x05");
        $this->assertMatchesRegularExpression('/^his\$\d{10}$/', $this->login()['Username']);
        $this->accept(true);
        $this->publish($this->clientTopic('platform_service/data/tokenissuance'), '{"accesstoken":"zugang","refreshtoken":"neu"}');
        $this->login();
        $commands = array_column($this->during(fn () => $this->accept(true)), 0);
        $this->assertContains('sourcelist', $commands);
        $this->assertNotContains('gettvstate', $commands);
        $this->assertNotContains('getvolume', $commands);
    }

    public function testStateUpdatesVariables(): void
    {
        $this->start();
        $this->assertSame(102, IPS_GetInstance($this->instanceID)['InstanceStatus']);
        $this->assertTrue($this->value('Power'));

        $this->state(['statetype' => 'sourceswitch', 'sourceid' => 'HDMI2']);
        $this->assertSame('HDMI2', $this->value('Source'));

        //Der Fernseher meldet Apps in anderer Schreibweise als in seiner Liste
        $this->state(['statetype' => 'app', 'name' => 'videoapp', 'appId' => '3']);
        $this->assertSame('Video App', $this->value('App'));
        $this->assertSame('', $this->value('Source'));

        $this->state(['statetype' => 'fake_sleep_0']);
        $this->assertFalse($this->value('Power'));
        $this->assertSame('', $this->value('App'));
    }

    public function testDeepSleepCountsAsDisconnected(): void
    {
        $this->start();
        $this->publish('/remoteapp/mobile/broadcast/platform_service/actions/tvsleep', '');
        $this->assertFalse($this->value('Power'));
        $this->assertSame('off', $this->value('State'));
        $this->assertFalse(HISENSE_SendKey($this->instanceID, 'KEY_OK'));
    }

    public function testVolumeAndMuteAreDistinguishedByType(): void
    {
        $this->start();
        $this->publish(self::VOLUME_TOPIC, '{"volume_type":1,"volume_value":14}');
        $this->publish(self::VOLUME_TOPIC, '{"volume_type":2,"volume_value":1}');
        $this->assertSame(14, $this->value('Volume'));
        $this->assertTrue($this->value('Mute'));

        $this->assertSame([], $this->during(fn () => HISENSE_SetMute($this->instanceID, true)));
        $this->assertSame([['sendkey', 'KEY_MUTE']], $this->during(fn () => HISENSE_SetMute($this->instanceID, false)));
    }

    public function testPowerKeyIsOnlySentWhenStateDiffers(): void
    {
        $this->start();
        $this->assertSame([], $this->during(fn () => HISENSE_SetPower($this->instanceID, true)));
        $this->assertSame([['sendkey', 'KEY_POWER']], $this->during(fn () => HISENSE_SetPower($this->instanceID, false)));
        $this->state(['statetype' => 'fake_sleep_0']);
        $this->assertSame([], $this->during(fn () => HISENSE_SetPower($this->instanceID, false)));
        $this->assertSame([['sendkey', 'KEY_POWER']], $this->during(fn () => HISENSE_SetPower($this->instanceID, true)));
    }

    #[DataProvider('sourceNames')]
    public function testSourceIsFoundByIDAndName(string $name): void
    {
        $this->start();
        $this->assertSame([['changesource', '{"sourceid":"HDMI2"}']], $this->during(fn () => HISENSE_SetSource($this->instanceID, $name)));
    }

    public static function sourceNames(): array
    {
        return [['HDMI2'], ['hdmi2'], ['Player']];
    }

    public function testUnknownTargetsAreRejected(): void
    {
        $this->start();
        $this->assertFalse(HISENSE_SetSource($this->instanceID, 'HDMI9'));
        $this->assertFalse(HISENSE_SetSource($this->instanceID, ''));
        $this->assertFalse(HISENSE_LaunchApp($this->instanceID, 'Unknown'));
        $this->assertFalse(HISENSE_SetChannel($this->instanceID, 'Unknown'));
        $this->assertFalse(HISENSE_SendKey($this->instanceID, 'POWER'));
    }

    public function testTargetIsOpenedAfterPowerOn(): void
    {
        $this->start();
        $this->state(['statetype' => 'fake_sleep_0']);
        $this->assertSame([['sendkey', 'KEY_POWER']], $this->during(fn () => HISENSE_LaunchApp($this->instanceID, 'Video App')));
        $this->assertSame([], $this->during(fn () => $this->state(['statetype' => 'fake_sleep_1'])));
        $this->assertSame([], $this->during(fn () => $this->state(['statetype' => 'remote_launcher'])));
        $this->assertSame([['launchapp', '{"appId":"3","name":"Video App","url":"video"}']], $this->runQueue());

        //Das Ziel gilt nur für dieses eine Einschalten
        $this->state(['statetype' => 'remote_launcher']);
        $this->assertSame([], $this->runQueue());
    }

    public function testOldConnectionDoesNotEndWakeUp(): void
    {
        $this->start();
        ClientSocketStub::$sent = '';
        $this->publish('/remoteapp/mobile/broadcast/platform_service/actions/tvsleep', '');
        $this->assertStringEndsWith("\xE0\x00", ClientSocketStub::$sent);

        HISENSE_LaunchApp($this->instanceID, 'Video App');
        $this->state(['statetype' => 'livetv']);
        $this->assertFalse($this->value('Power'));
        $this->assertSame([], $this->runQueue());

        $this->connect(true);
        $this->state(['statetype' => 'remote_launcher']);
        $this->assertSame([['launchapp', '{"appId":"3","name":"Video App","url":"video"}']], $this->runQueue());
    }

    public function testPowerOffCancelsPendingTarget(): void
    {
        $this->start();
        $this->state(['statetype' => 'fake_sleep_0']);
        HISENSE_SetSource($this->instanceID, 'HDMI2');
        HISENSE_SetPower($this->instanceID, false);
        $this->state(['statetype' => 'remote_launcher']);
        $this->assertSame([], $this->runQueue());
    }

    public function testChannelIsSelectedByDigits(): void
    {
        $this->start();
        $first = $this->during(fn () => HISENSE_SetChannel($this->instanceID, 'News'));
        $this->assertSame([['changesource', '{"sourceid":"TV"}']], $first);
        $this->assertSame([['sendkey', 'KEY_1'], ['sendkey', 'KEY_2'], ['sendkey', 'KEY_OK']], $this->runQueue());

        $this->state(['statetype' => 'livetv', 'channel_name' => 'News HD', 'channel_num' => '12', 'sourceid' => 'TV']);
        $this->assertSame('12', $this->value('Favorite'));
        $this->assertSame('News HD', $this->value('Channel'));

        //Kurz danach meldet der Fernseher nur noch die Quelle, der Sender bleibt stehen
        $this->state(['statetype' => 'sourceswitch', 'sourceid' => 'TV']);
        $this->assertSame(['livetv', 'News HD', '12'], [$this->value('State'), $this->value('Channel'), $this->value('Favorite')]);
        $this->assertSame([['sendkey', 'KEY_7']], $this->during(fn () => HISENSE_SetChannel($this->instanceID, '7')));
    }

    public function testFavoriteVariableFollowsList(): void
    {
        $this->configure(['Channels' => '[]']);
        $this->assertFalse(@IPS_GetObjectIDByIdent('Favorite', $this->instanceID));
        $this->configure();
        $this->assertNotFalse(@IPS_GetObjectIDByIdent('Favorite', $this->instanceID));
    }

    public function testTextIsSentCharacterByCharacter(): void
    {
        $this->start();
        HISENSE_SendText($this->instanceID, "Aö \n\x08");
        $this->assertSame(
            [['input', 'Lit_A'], ['input', 'Lit_ö'], ['input', 'Lit_SPACE'], ['input', 'Lit_ENTER'], ['input', 'Lit_BACKSPACE']],
            $this->runQueue()
        );
        $this->assertFalse(HISENSE_SendText($this->instanceID, ''));
        $this->assertFalse(HISENSE_SendText($this->instanceID, str_repeat('x', 201)));
    }

    public function testSleepTimer(): void
    {
        $this->start();
        $this->assertTrue(HISENSE_SetSleepTimer($this->instanceID, 30));
        $this->assertSame(30, $this->value('SleepTimer'));
        HISENSE_SetSleepTimer($this->instanceID, 999);
        $this->assertSame(180, $this->value('SleepTimer'));

        //Schaltet jemand den Fernseher vorher aus, ist der Timer erledigt
        $this->state(['statetype' => 'fake_sleep_0']);
        $this->assertSame(0, $this->value('SleepTimer'));
        $this->assertFalse(HISENSE_SetSleepTimer($this->instanceID, 30));
    }

    public function testSceneSetsTargetVolumeAndSleepTimer(): void
    {
        $scenes = [
            ['Name' => 'Movie', 'Target' => 'Source|HDMI2', 'Volume' => 20, 'SleepTimer' => 90],
            ['Name' => '2', 'Target' => 'Channel|12', 'Volume' => -1, 'SleepTimer' => 0],
            ['Name' => 'Gone', 'Target' => 'App|Unknown', 'Volume' => -1, 'SleepTimer' => 0]
        ];
        $this->start(['Scenes' => json_encode($scenes)]);

        $this->assertSame([['changesource', '{"sourceid":"HDMI2"}']], $this->during(fn () => HISENSE_StartScene($this->instanceID, 'movie')));
        $this->assertSame([['changevolume', '20'], ['sendkey', 'KEY_VOLUMEUP']], $this->runQueue());
        $this->assertSame(90, $this->value('SleepTimer'));

        $this->during(fn () => RequestAction(IPS_GetObjectIDByIdent('Scene', $this->instanceID), '2'));
        $this->assertSame([['sendkey', 'KEY_1'], ['sendkey', 'KEY_2'], ['sendkey', 'KEY_OK']], $this->runQueue());
        $this->assertSame([], $this->during(fn () => HISENSE_StartScene($this->instanceID, 'Gone')));
        $this->assertFalse(HISENSE_StartScene($this->instanceID, 'Missing'));
    }

    public function testSceneSwitchesTVOnFirst(): void
    {
        $this->start(['Scenes' => '[{"Name":"Video","Target":"App|Video App","Volume":10,"SleepTimer":0}]']);
        $this->state(['statetype' => 'fake_sleep_0']);
        $this->assertSame([['sendkey', 'KEY_POWER']], $this->during(fn () => HISENSE_StartScene($this->instanceID, 'Video')));
        $this->state(['statetype' => 'remote_launcher']);
        $this->assertSame([['launchapp', '{"appId":"3","name":"Video App","url":"video"}'], ['changevolume', '10'], ['sendkey', 'KEY_VOLUMEUP']], $this->runQueue());
    }

    public function testAppsAndSourcesAreSortedAndHidden(): void
    {
        $this->start([
            'AppList'    => '[{"ID":"Removed","Visible":true},{"ID":"Music","Visible":true},{"ID":"Video App","Visible":false}]',
            'SourceList' => '[{"ID":"TV","Visible":true},{"ID":"HDMI2","Visible":false}]',
            'Scenes'     => '[{"Name":"Old","Target":"App|Removed"}]'
        ]);
        $this->publish($this->clientTopic('ui_service/data/applist'), '[{"appId":"3","name":"Video App","url":"video"},{"appId":"5","name":"New","url":"new"},{"appId":"4","name":"Music","url":"music"}]');

        $this->assertSame(['Music', 'New'], $this->options('App'));
        $this->assertSame(['TV'], $this->options('Source'));
        $this->assertNotSame([], $this->during(fn () => HISENSE_LaunchApp($this->instanceID, 'Video App')));

        $lists = [];
        $form = json_decode(IPS_GetConfigurationForm($this->instanceID), true);
        array_walk($form['elements'], function (array $element) use (&$lists): void
        {
            foreach ($element['items'] ?? [$element] as $item) {
                $lists[$item['name']] = $item;
            }
        });
        $this->assertSame(['Music' => true, 'Video App' => false, 'New' => true], array_column($lists['AppList']['values'], 'Visible', 'ID'));
        $targets = array_column($lists['Scenes']['columns'][1]['edit']['options'], 'value');
        $this->assertSame(['', 'Source|TV', 'Channel|12', 'Channel|7', 'App|Music', 'App|New', 'App|Removed'], $targets);
    }

    //Die Adressen stammen aus dem Netzwerk, geladen wird nur vom Server des Herstellers.
    public function testIconsAreOnlyLoadedFromVendor(): void
    {
        $this->configure();
        $apps = [];
        foreach (['https://img.vidaahub.com/a.png', 'http://img.vidaahub.com/b.png', 'https://example.org/c.png', 'https://vidaahub.com.example.org/d.png', 'https://example.org/?https:/x.vidaahub.com/e.png'] as $i => $url) {
            $apps[] = ['appId' => (string) $i, 'name' => 'App ' . $i, 'url' => 'x', 'httpIcon' => 'data:image/png;base64,iconDownload' . $url];
        }
        $this->connect(true);
        $this->publish($this->clientTopic('ui_service/data/applist'), json_encode($apps));
        $missing = new ReflectionMethod($this->module(), 'missingIcons');
        $this->assertSame(['App 0' => 'https://img.vidaahub.com/a.png'], $missing->invoke($this->module()));
    }

    public function testTileShowsStateWithoutSecrets(): void
    {
        $this->start();
        $this->publish($this->clientTopic('platform_service/data/tokenissuance'), '{"accesstoken":"geheim1","refreshtoken":"geheim2","accesstoken_duration_day":2}');
        $html = $this->module()->GetVisualizationTile();
        $this->assertStringContainsString('Video App', $html);
        $this->assertStringContainsString('News', $html);
        $this->assertStringNotContainsString('geheim', $html);
        $this->assertStringNotContainsString('PRIVATE KEY', $html);
    }

    private function moduleID(): string
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../HisenseTV/module.json'), true)['id'];
    }

    private function module(): object
    {
        return IPS\InstanceManager::getInstanceInterface($this->instanceID);
    }

    //Die Protokollversion wird vorgegeben, damit der Test nicht nach einem echten Fernseher sucht.
    private function configure(array $changes = [], int $protocol = 3290): void
    {
        (new ReflectionMethod($this->module(), 'WriteAttributeString'))->invoke($this->module(), 'Login', json_encode(['Host' => '192.0.2.10', 'Protocol' => $protocol]));
        IPS_SetConfiguration($this->instanceID, json_encode($changes + [
            'Host'        => '192.0.2.10',
            'Certificate' => base64_encode(self::$certificate),
            'PrivateKey'  => base64_encode(self::$privateKey),
            'Channels'    => '[{"Number":12,"Name":"News"},{"Number":7,"Name":""}]'
        ]));
        IPS_ApplyChanges($this->instanceID);
        $this->setUpParent();
    }

    //Entspricht dem Knopf "Verbindung einrichten"
    private function setUpParent(): void
    {
        IPS_SetConfiguration($this->socketID, $this->module()->GetConfigurationForParent());
        IPS_ApplyChanges($this->socketID);
        IPS_RequestAction($this->instanceID, 'CheckParent', '');
    }

    //Öffnet die Verbindung und liefert die gesendeten Zugangsdaten
    private function login(): array
    {
        ClientSocketStub::$sent = '';
        $this->module()->MessageSink(0, $this->socketID, IM_CHANGESTATUS, [IS_ACTIVE]);
        $body = substr(HisenseMQTT::parse(ClientSocketStub::$sent)[0]['Body'], 10);
        $fields = [];
        foreach (['ClientID', 'Username', 'Password'] as $name) {
            $length = unpack('n', $body)[1];
            $fields[$name] = substr($body, 2, $length);
            $body = substr($body, 2 + $length);
        }
        return $fields;
    }

    private function pairOldTV(): void
    {
        $this->configure(['Certificate' => '', 'PrivateKey' => ''], 2000);
        $this->login();
        $this->accept(true);
        $this->publish($this->clientTopic('ui_service/data/authenticationcode'), '{"result":1}');
    }

    private function connect(bool $paired): void
    {
        $this->login();
        $this->accept($paired);
    }

    private function accept(bool $paired): void
    {
        $this->receive("\x20\x02\x00\x00");
        $this->receive("\x90\x03\x00\x64" . ($paired ? "\x00" : "\x80"));
    }

    private function options(string $ident): array
    {
        $presentation = IPS_GetVariable(IPS_GetObjectIDByIdent($ident, $this->instanceID))['VariablePresentation'];
        return array_column(json_decode($presentation['OPTIONS'], true), 'Value');
    }

    private function start(array $changes = []): void
    {
        $this->configure($changes);
        $this->connect(true);
        $this->publish($this->clientTopic('ui_service/data/sourcelist'), '[{"sourceid":"TV","displayname":"TV"},{"sourceid":"HDMI2","displayname":"HDMI2","displayname2":"Player"}]');
        $this->publish($this->clientTopic('ui_service/data/applist'), '[{"appId":"3","name":"Video App","url":"video","storeType":98}]');
        $this->state(['statetype' => 'remote_launcher']);
    }

    private function clientTopic(string $topic): string
    {
        return '/remoteapp/mobile/test/' . $topic;
    }

    private function state(array $data): void
    {
        $this->publish(self::STATE_TOPIC, json_encode($data));
    }

    private function publish(string $topic, string $payload): void
    {
        $this->receive(HisenseMQTT::publish($topic, $payload));
    }

    private function receive(string $bytes): void
    {
        $this->module()->ReceiveData(json_encode(['DataID' => '{018EF6B5-AB94-40C6-AA53-46943E824ACF}', 'Buffer' => bin2hex($bytes)]));
    }

    private function value(string $ident): mixed
    {
        return GetValue(IPS_GetObjectIDByIdent($ident, $this->instanceID));
    }

    private function during(callable $action): array
    {
        ClientSocketStub::$sent = '';
        $action();
        return $this->sentCommands();
    }

    //Die Stubs lösen Timer nicht aus, deshalb arbeitet der Test die Warteschlange selbst ab.
    private function runQueue(): array
    {
        return $this->during(function ()
        {
            for ($i = 0; $i < 20; $i++) {
                IPS_RequestAction($this->instanceID, 'RunQueue', '');
            }
        });
    }

    private function sentCommands(): array
    {
        $commands = [];
        foreach (HisenseMQTT::parse(ClientSocketStub::$sent) as $packet) {
            if ($packet['Type'] === HisenseMQTT::PUBLISH) {
                $message = HisenseMQTT::parsePublish($packet['Flags'], $packet['Body']);
                $commands[] = [basename($message['Topic']), $message['Payload']];
            }
        }
        return $commands;
    }
}
