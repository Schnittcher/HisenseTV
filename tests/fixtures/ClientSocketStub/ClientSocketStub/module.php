<?php

declare(strict_types=1);

/**
 * Client Socket für Tests: gleiche Modul-ID und Eigenschaften wie in Symcon, merkt sich die gesendeten Bytes.
 */
class ClientSocketStub extends IPSModule
{
    public static string $sent = '';
    public static int $applied = 0;

    public function Create()
    {
        parent::Create();
        foreach (['Open' => false, 'UseSSL' => false, 'VerifyPeer' => true, 'VerifyHost' => true, 'UseCertificate' => false] as $name => $default) {
            $this->RegisterPropertyBoolean($name, $default);
        }
        foreach (['Host', 'Certificate', 'PrivateKey', 'Password'] as $name) {
            $this->RegisterPropertyString($name, '');
        }
        $this->RegisterPropertyInteger('Port', 0);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        self::$applied++;
        $this->SetStatus($this->ReadPropertyBoolean('Open') ? 102 : 104);
    }

    public function ForwardData($JSONString)
    {
        self::$sent .= hex2bin(json_decode($JSONString, true)['Buffer']);
        return '';
    }
}
