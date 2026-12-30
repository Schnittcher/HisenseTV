<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../libs/HisenseMQTT.php';
require_once __DIR__ . '/../libs/HisenseCredentials.php';

class HisenseMQTTTest extends TestCase
{
    public function testConnectPacketMatchesSpecification(): void
    {
        $expected = "\x10\x13" . "\x00\x04MQTT\x04\xC2\x00\x3C" . "\x00\x01a" . "\x00\x01b" . "\x00\x01c";
        $this->assertSame($expected, HisenseMQTT::connect('a', 'b', 'c', 60));
    }

    public function testLargePacketIsReassembledFromFragments(): void
    {
        $payload = str_repeat('x', 20000);
        $buffer = '';
        $packets = [];
        foreach (str_split(HisenseMQTT::publish('/a/b', $payload) . HisenseMQTT::ping(), 1000) as $chunk) {
            $buffer .= $chunk;
            $packets = array_merge($packets, HisenseMQTT::parse($buffer));
        }

        $this->assertCount(2, $packets);
        $this->assertSame('', $buffer);
        $this->assertSame(['Topic' => '/a/b', 'Payload' => $payload, 'PacketID' => 0], HisenseMQTT::parsePublish($packets[0]['Flags'], $packets[0]['Body']));
    }

    public function testPublishWithQoSCarriesPacketID(): void
    {
        $this->assertSame(['Topic' => 't', 'Payload' => 'p', 'PacketID' => 7], HisenseMQTT::parsePublish(2, "\x00\x01t\x00\x07p"));
        $this->assertNull(HisenseMQTT::parsePublish(2, "\x00\x01t"));
        $this->assertNull(HisenseMQTT::parsePublish(0, ''));
    }

    public function testInvalidLengthIsRejected(): void
    {
        $buffer = "\x30\xFF\xFF\xFF\xFF\xFF";
        $this->expectException(UnexpectedValueException::class);
        HisenseMQTT::parse($buffer);
    }

    //Vergleichswerte aus der öffentlichen Protokollbeschreibung von pyvidaa
    public function testCredentialsMatchDocumentedExample(): void
    {
        $this->assertSame('56:b8:88:4e:f7:19$his$256DBF_vidaacommon_001', HisenseCredentials::clientID('modern', '56:b8:88:4e:f7:19'));
        $this->assertSame('his$6239759786168176024', HisenseCredentials::username('modern', 1766974704));
        $this->assertSame('C3BA44782E18ABF4892AC44D79A622D2', HisenseCredentials::password('modern', 1766974704));
    }

    public function testOlderMethodsDifferAsDocumented(): void
    {
        $this->assertSame('hisenseservice', HisenseCredentials::username('static', 1766974704));
        $this->assertSame('multimqttservice', HisenseCredentials::password('static', 1766974704));
        $this->assertSame('his$1766974704', HisenseCredentials::username('legacy', 1766974704));
        $this->assertSame('his$6239759786168176024', HisenseCredentials::username('middle', 1766974704));

        //Quersumme 51, letzte Ziffer 1
        $hash = substr(strtoupper(md5('his1h*i&s%e!r^v0i1c9')), 0, 6);
        $expected = strtoupper(md5('1766974704$' . $hash));
        $this->assertSame($expected, HisenseCredentials::password('legacy', 1766974704));
        $this->assertSame($expected, HisenseCredentials::password('middle', 1766974704));
    }

    public function testMethodOrderFollowsProtocolVersion(): void
    {
        $this->assertSame('static', HisenseCredentials::methods(2999)[0]);
        $this->assertSame('middle', HisenseCredentials::methods(3000)[0]);
        $this->assertSame('middle', HisenseCredentials::methods(3289)[0]);
        $this->assertSame('modern', HisenseCredentials::methods(3290)[0]);
        $this->assertSame('modern', HisenseCredentials::methods(0)[0]);
        foreach ([0, 2999, 3000, 3290] as $protocol) {
            $this->assertCount(4, array_unique(HisenseCredentials::methods($protocol)));
        }
    }

    public function testCreatedIdentifierIsLocallyAdministeredUnicastAddress(): void
    {
        $uuid = HisenseCredentials::createUUID();
        $this->assertMatchesRegularExpression('/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/', $uuid);
        $this->assertSame(2, hexdec(substr($uuid, 0, 2)) & 3);
    }
}
