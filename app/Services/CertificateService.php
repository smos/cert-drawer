<?php

namespace App\Services;

use Exception;
use App\Models\Certificate;
use Illuminate\Support\Facades\Storage;

class CertificateService
{
    public function generateCsr(array $dn, array $altNames = [])
    {
        $configContent = $this->getOpenSslConfig($dn, $altNames);
        return $this->generateCsrWithConfig($configContent, $dn);
    }

    public function generateCsrWithConfig(string $configContent, array $dn = [])
    {
        $tmpConfigFile = tempnam(sys_get_temp_dir(), 'openssl_conf_');
        $tmpKeyFile = tempnam(sys_get_temp_dir(), 'openssl_key_');
        $tmpCsrFile = tempnam(sys_get_temp_dir(), 'openssl_csr_');
        
        file_put_contents($tmpConfigFile, $configContent);

        // Use CLI openssl as it's much more reliable with custom configs than PHP's openssl_csr_new
        // -nodes means no password on the private key
        $cmd = "openssl req -new -newkey rsa:4096 -nodes -keyout " . escapeshellarg($tmpKeyFile) . 
               " -out " . escapeshellarg($tmpCsrFile) . " -config " . escapeshellarg($tmpConfigFile) . " 2>&1";
        
        $output = shell_exec($cmd);
        
        $csrOut = (file_exists($tmpCsrFile) && filesize($tmpCsrFile) > 0) ? file_get_contents($tmpCsrFile) : null;
        $keyOut = (file_exists($tmpKeyFile) && filesize($tmpKeyFile) > 0) ? file_get_contents($tmpKeyFile) : null;

        unlink($tmpConfigFile);
        if (file_exists($tmpKeyFile)) unlink($tmpKeyFile);
        if (file_exists($tmpCsrFile)) unlink($tmpCsrFile);

        if (!$csrOut || !$keyOut) {
            throw new Exception("OpenSSL CSR generation failed. Output: " . $output);
        }

        return [
            'csr' => $csrOut,
            'private_key' => $keyOut,
        ];
    }

    public function generateSelfSignedCert(array $dn, int $days = 3650)
    {
        $configArgs = [
            "digest_alg" => "sha256",
            "private_key_bits" => 4096,
            "private_key_type" => OPENSSL_KEYTYPE_RSA,
        ];

        $privKey = openssl_pkey_new($configArgs);
        
        $tmpConfigFile = tempnam(sys_get_temp_dir(), 'openssl_');
        $configContent = "[ req ]
distinguished_name = req_distinguished_name
x509_extensions = v3_ca
prompt = no

[ req_distinguished_name ]
C = " . ($dn['countryName'] ?? 'NL') . "
ST = " . ($dn['stateOrProvinceName'] ?? 'State') . "
L = " . ($dn['localityName'] ?? 'Locality') . "
O = " . ($dn['organizationName'] ?? 'Organization') . "
OU = " . ($dn['organizationalUnitName'] ?? 'OU') . "
CN = " . ($dn['commonName'] ?? 'Root CA') . "

[ v3_ca ]
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid:always,issuer
basicConstraints = critical, CA:true
keyUsage = critical, digitalSignature, cRLSign, keyCertSign
";
        file_put_contents($tmpConfigFile, $configContent);

        $csr = openssl_csr_new($dn, $privKey, [
            "digest_alg" => "sha256",
            "config" => $tmpConfigFile,
        ]);

        $x509 = openssl_csr_sign($csr, null, $privKey, $days, [
            "digest_alg" => "sha256",
            "config" => $tmpConfigFile,
            "x509_extensions" => "v3_ca",
        ]);

        openssl_x509_export($x509, $certOut, true);
        openssl_pkey_export($privKey, $keyOut);
        
        unlink($tmpConfigFile);

        return [
            'certificate' => $certOut,
            'private_key' => $keyOut,
        ];
    }

    public function ensurePem(string $data): string
    {
        if (str_contains($data, '-----BEGIN CERTIFICATE-----')) {
            return $data;
        }

        // Try to wrap it as PEM and see if OpenSSL can read it
        $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($data), 64) . "-----END CERTIFICATE-----\n";
        
        if (@openssl_x509_read($pem)) {
            return $pem;
        }

        return $data;
    }

    public function ensureCsrPem(string $data): string
    {
        $data = trim($data);
        if (str_contains($data, '-----BEGIN CERTIFICATE REQUEST-----') || str_contains($data, '-----BEGIN NEW CERTIFICATE REQUEST-----')) {
            return $data;
        }

        // Try to wrap it as PEM if it's not already
        $pem = "-----BEGIN CERTIFICATE REQUEST-----\n" . chunk_split(base64_encode($data), 64) . "-----END CERTIFICATE REQUEST-----\n";
        
        if (@openssl_csr_get_subject($pem)) {
            return $pem;
        }

        return $data;
    }

    public function isValidCsr(string $csr): bool
    {
        $pem = $this->ensureCsrPem($csr);
        // Also check if it's potentially double-wrapped or corrupted
        if (substr_count($pem, '-----BEGIN') > 1) {
            return false;
        }
        return @openssl_csr_get_subject($pem) !== false;
    }

    public function cleanCsr(string $csr): string
    {
        // Try to find content between the first BEGIN and last END
        if (preg_match('/-----BEGIN [^-]+-----(.*?)-----END [^-]+-----/s', $csr, $matches)) {
            $content = trim($matches[1]);
            // Strip any nested headers that might be inside
            $content = preg_replace('/-----BEGIN [^-]+-----/', '', $content);
            $content = preg_replace('/-----END [^-]+-----/', '', $content);
            $content = trim($content);
            
            // Re-wrap in a clean standard header
            return "-----BEGIN CERTIFICATE REQUEST-----\n" . $content . "\n-----END CERTIFICATE REQUEST-----";
        }
        
        return $this->ensureCsrPem($csr);
    }

    public function extractCsrBase64(string $csr): string
    {
        // Extract content between any BEGIN/END headers, ignoring junk outside
        if (preg_match('/-----BEGIN [^-]+-----(.*?)-----END [^-]+-----/s', $csr, $matches)) {
            $content = $matches[1];
            // Also strip any nested headers (like double-header case)
            $content = preg_replace('/-----BEGIN [^-]+-----/', '', $content);
            $content = preg_replace('/-----END [^-]+-----/', '', $content);
            return trim(str_replace(["\n", "\r", " ", "\t"], '', $content));
        }

        // Fallback for cases without headers (if any)
        $clean = preg_replace('/-----BEGIN (?:NEW )?CERTIFICATE REQUEST-----/', '', $csr);
        $clean = preg_replace('/-----END (?:NEW )?CERTIFICATE REQUEST-----/', '', $clean);
        return trim(str_replace(["\n", "\r", " ", "\t"], '', $clean));
    }

    public function signCsr(string $csrPem, string $issuerCertPem, string $issuerKeyPem, int $days = 365, bool $isCa = false, array $altNames = [])
    {
        $csrPem = $this->ensureCsrPem($csrPem);
        $issuerCertPem = $this->ensurePem($issuerCertPem);
        $privKey = openssl_pkey_get_private($issuerKeyPem);
        $issuerCert = openssl_x509_read($issuerCertPem);

        $tmpConfigFile = tempnam(sys_get_temp_dir(), 'openssl_');
        $configContent = "[ req ]
distinguished_name = req_distinguished_name
x509_extensions = " . ($isCa ? "v3_ca" : "v3_req") . "

[ req_distinguished_name ]

[ v3_ca ]
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid:always,issuer
basicConstraints = critical, CA:true
keyUsage = critical, digitalSignature, cRLSign, keyCertSign

[ v3_req ]
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid:always,issuer
basicConstraints = CA:FALSE
keyUsage = critical, digitalSignature, keyEncipherment
subjectAltName = @alt_names

[ alt_names ]
";
        if (empty($altNames)) {
            $configContent .= "DNS.1 = certkast.local\n";
        } else {
            foreach ($altNames as $i => $name) {
                if (filter_var($name, FILTER_VALIDATE_IP)) {
                    $configContent .= "IP." . ($i + 1) . " = " . $name . "\n";
                } else {
                    $configContent .= "DNS." . ($i + 1) . " = " . $name . "\n";
                }
            }
        }
        
        file_put_contents($tmpConfigFile, $configContent);

        $x509 = openssl_csr_sign($csrPem, $issuerCert, $privKey, $days, [
            "digest_alg" => "sha256",
            "config" => $tmpConfigFile,
            "x509_extensions" => $isCa ? "v3_ca" : "v3_req",
        ], rand(10000, 999999));

        openssl_x509_export($x509, $certOut, true);
        unlink($tmpConfigFile);

        return $certOut;
    }

    public function saveSslConfig(string $path, array $dn, array $altNames = [])
    {
        $config = $this->getOpenSslConfig($dn, $altNames);
        Storage::disk('local')->put($path . "/ssl.conf", $config);
        return $config;
    }

    public function extractDnFromCert(array $info)
    {
        return [
            "countryName" => $info['subject']['C'] ?? '',
            "stateOrProvinceName" => $info['subject']['ST'] ?? '',
            "localityName" => $info['subject']['L'] ?? '',
            "organizationName" => $info['subject']['O'] ?? '',
            "organizationalUnitName" => $info['subject']['OU'] ?? '',
            "commonName" => $info['subject']['CN'] ?? '',
        ];
    }

    public function extractSansFromCert($info)
    {
        if (!is_array($info)) {
            return [];
        }
        $sans = [];
        if (isset($info['extensions']['subjectAltName'])) {
            $parts = explode(',', $info['extensions']['subjectAltName']);
            foreach ($parts as $part) {
                $sans[] = trim(str_replace(['DNS:', 'IP Address:'], '', $part));
            }
        }
        return $sans;
    }

    public function getOpenSslConfig(array $dn, array $altNames)
    {
        $sanitize = function($val) {
            return str_replace(["\r", "\n", "[", "]"], '', $val);
        };

        $config = "[ req ]
default_bits        = 4096
distinguished_name = req_distinguished_name
req_extensions     = req_ext
prompt             = no

[ req_distinguished_name ]
";

        if (!empty($dn['countryName'])) {
            $config .= "C  = " . substr($sanitize($dn['countryName']), 0, 2) . "\n";
        }
        if (!empty($dn['stateOrProvinceName'])) {
            $config .= "ST = " . $sanitize($dn['stateOrProvinceName']) . "\n";
        }
        if (!empty($dn['localityName'])) {
            $config .= "L  = " . $sanitize($dn['localityName']) . "\n";
        }
        if (!empty($dn['organizationName'])) {
            $config .= "O  = " . $sanitize($dn['organizationName']) . "\n";
        }
        if (!empty($dn['organizationalUnitName'])) {
            $config .= "OU = " . $sanitize($dn['organizationalUnitName']) . "\n";
        }
        $config .= "CN = " . $sanitize($dn['commonName'] ?? 'localhost') . "\n";

        $config .= "
[ req_ext ]
subjectAltName = @alt_names

[alt_names]
";
        if (empty($altNames)) {
            $altNames[] = $dn['commonName'] ?? 'localhost';
        }

        $dnsCount = 1;
        $ipCount = 1;
        foreach ($altNames as $name) {
            $name = $sanitize($name);
            if (filter_var($name, FILTER_VALIDATE_IP)) {
                $config .= "IP." . ($ipCount++) . " = " . $name . "\n";
            } else {
                $config .= "DNS." . ($dnsCount++) . " = " . $name . "\n";
            }
        }

        return $config;
    }

    public function generatePfx(string $cert, string $privateKey, string $password, array $chain = [])
    {
        $cert = $this->ensurePem($cert);
        $chain = array_map([$this, 'ensurePem'], $chain);
        if (openssl_pkcs12_export($cert, $pfxOut, $privateKey, $password, ['extracerts' => $chain])) {
            return $pfxOut;
        }

        throw new Exception("Failed to generate PFX: " . openssl_error_string());
    }

    public function generateLegacyPfx(string $cert, string $privateKey, string $password, array $chain = [])
    {
        return $this->exportCompatiblePfx($cert, $privateKey, $password, $chain);
    }

    /**
     * Export a PKCS#12 (.pfx) bundle compatible with both legacy Windows Server
     * (2012 R2 / 2016) and modern Windows Server (2022 / 2025).
     *
     * Uses PBE-SHA1-3DES for both key and cert bags plus SHA-1 MAC, which works
     * under OpenSSL 3's default provider (no -legacy RC2 fallback required).
     * Passphrase is supplied via a 0600 temp file to avoid exposing it in /proc.
     */
    public function exportCompatiblePfx(string $cert, string $privateKey, string $password, array $chain = []): string
    {
        $cert = $this->ensurePem($cert);
        $chain = array_values(array_filter(array_map(function ($pem) {
            return is_string($pem) && trim($pem) !== '' ? $this->ensurePem($pem) : null;
        }, $chain)));

        $tmpDir = sys_get_temp_dir();
        $tmpCert = tempnam($tmpDir, 'pfx_leaf_');
        $tmpKey = tempnam($tmpDir, 'pfx_key_');
        $tmpPfx = tempnam($tmpDir, 'pfx_out_');
        $tmpPass = tempnam($tmpDir, 'pfx_pw_');
        $tmpChain = null;

        try {
            @chmod($tmpCert, 0600);
            @chmod($tmpKey, 0600);
            @chmod($tmpPfx, 0600);
            @chmod($tmpPass, 0600);

            file_put_contents($tmpCert, $cert);
            file_put_contents($tmpKey, $privateKey);
            file_put_contents($tmpPass, $password);

            $cmd = 'openssl pkcs12 -export'
                . ' -out ' . escapeshellarg($tmpPfx)
                . ' -inkey ' . escapeshellarg($tmpKey)
                . ' -in ' . escapeshellarg($tmpCert);

            if (!empty($chain)) {
                $tmpChain = tempnam($tmpDir, 'pfx_chain_');
                @chmod($tmpChain, 0600);
                file_put_contents($tmpChain, implode("\n", $chain) . "\n");
                $cmd .= ' -certfile ' . escapeshellarg($tmpChain);
            }

            $cmd .= ' -passout file:' . escapeshellarg($tmpPass)
                . ' -macalg sha1 -keypbe PBE-SHA1-3DES -certpbe PBE-SHA1-3DES 2>&1';

            $output = shell_exec($cmd);

            if (file_exists($tmpPfx) && filesize($tmpPfx) > 0) {
                $pfxData = file_get_contents($tmpPfx);
                if ($pfxData !== false && $pfxData !== '') {
                    return $pfxData;
                }
            }

            throw new Exception('Failed to generate compatible PFX: ' . trim((string) $output));
        } finally {
            foreach ([$tmpPass, $tmpKey] as $sensitiveFile) {
                if ($sensitiveFile && file_exists($sensitiveFile)) {
                    $size = @filesize($sensitiveFile);
                    if ($size > 0) {
                        @file_put_contents($sensitiveFile, str_repeat("\0", $size));
                    }
                    @unlink($sensitiveFile);
                }
            }
            foreach ([$tmpCert, $tmpChain, $tmpPfx] as $file) {
                if ($file && file_exists($file)) {
                    @unlink($file);
                }
            }
        }
    }

    /**
     * Extract canonical RFC 4514 Subject and Issuer DNs using OpenSSL.
     *
     * @return array{subject: string, issuer: string}
     */
    public function extractRfc4514Dns(string $certPem): array
    {
        $certPem = $this->ensurePem($certPem);
        $tmpCert = tempnam(sys_get_temp_dir(), 'dn_cert_');

        try {
            @chmod($tmpCert, 0600);
            file_put_contents($tmpCert, $certPem);
            $cmd = 'openssl x509 -in ' . escapeshellarg($tmpCert) . ' -noout -subject -issuer -nameopt RFC2253,sep_comma_plus_space 2>&1';
            $output = (string) shell_exec($cmd);

            $subject = '';
            $issuer = '';
            foreach (preg_split('/\r?\n/', trim($output)) as $line) {
                if (str_starts_with($line, 'subject=')) {
                    $subject = trim(substr($line, strlen('subject=')));
                } elseif (str_starts_with($line, 'issuer=')) {
                    $issuer = trim(substr($line, strlen('issuer=')));
                }
            }

            if ($subject === '' || $issuer === '') {
                $info = $this->getCertInfo($certPem);
                if ($subject === '' && isset($info['subject'])) {
                    $subject = $this->formatDnArrayReverse($info['subject']);
                }
                if ($issuer === '' && isset($info['issuer'])) {
                    $issuer = $this->formatDnArrayReverse($info['issuer']);
                }
            }

            return ['subject' => $subject, 'issuer' => $issuer];
        } finally {
            if ($tmpCert && file_exists($tmpCert)) {
                @unlink($tmpCert);
            }
        }
    }

    protected function formatDnArrayReverse(array $dn): string
    {
        $parts = [];
        foreach (array_reverse($dn, true) as $key => $val) {
            if (is_array($val)) {
                foreach (array_reverse($val) as $sub) {
                    $parts[] = "{$key}={$sub}";
                }
            } else {
                $parts[] = "{$key}={$val}";
            }
        }

        return implode(', ', $parts);
    }

    /**
     * Build API metadata envelope for a certificate (without private key material).
     *
     * @param  array<int, string>  $intermediateChain
     * @return array{metadata: array<string, mixed>, etag: string}
     */
    public function extractCertificateMetadata(Certificate $cert, array $intermediateChain = []): array
    {
        $certPem = $this->ensurePem((string) $cert->certificate);
        $info = $this->getCertInfo($certPem);
        if (!$info) {
            throw new Exception('Unable to parse certificate PEM.');
        }

        $sha1Raw = $cert->thumbprint_sha1 ?: $this->extractThumbprint($certPem, 'sha1');
        $sha256Raw = $cert->thumbprint_sha256 ?: $this->extractThumbprint($certPem, 'sha256');
        $thumbprint = strtoupper(str_replace(':', '', (string) $sha1Raw));
        $thumbprintSha256 = strtolower(str_replace(':', '', (string) $sha256Raw));

        $serialHex = '';
        if (!empty($info['serialNumberHex'])) {
            $serialHex = strtoupper(str_replace(':', '', (string) $info['serialNumberHex']));
        } elseif (!empty($cert->serial_number)) {
            $serialHex = strtoupper(str_replace(':', '', (string) $cert->serial_number));
        }

        $dns = $this->extractRfc4514Dns($certPem);

        // Extract DNS SANs specifically
        $sans = [];
        if (!empty($info['extensions']['subjectAltName'])) {
            $parts = explode(',', $info['extensions']['subjectAltName']);
            foreach ($parts as $part) {
                $trimmed = trim($part);
                if (stripos($trimmed, 'DNS:') === 0) {
                    $sans[] = trim(substr($trimmed, 4));
                }
            }
        }
        $sans = array_values(array_unique($sans));

        $notBefore = isset($info['validFrom_time_t'])
            ? \Carbon\Carbon::createFromTimestampUTC((int) $info['validFrom_time_t'])->toIso8601String()
            : null;
        $notAfter = isset($info['validTo_time_t'])
            ? \Carbon\Carbon::createFromTimestampUTC((int) $info['validTo_time_t'])->toIso8601String()
            : null;

        $keyAlgorithm = 'Unknown';
        $keySize = null;
        $pubKey = @openssl_pkey_get_public($certPem);
        if ($pubKey) {
            $details = openssl_pkey_get_details($pubKey);
            if (is_array($details)) {
                $keySize = $details['bits'] ?? null;
                $type = $details['type'] ?? null;
                $keyAlgorithm = match ($type) {
                    OPENSSL_KEYTYPE_RSA => 'RSA',
                    OPENSSL_KEYTYPE_EC => 'EC',
                    OPENSSL_KEYTYPE_DSA => 'DSA',
                    OPENSSL_KEYTYPE_DH => 'DH',
                    default => 'Unknown',
                };
            }
        }

        $versionTime = $cert->updated_at ?? $cert->created_at ?? now();
        $version = $versionTime->copy()->utc()->toIso8601String();

        // Include intermediate chain thumbprints in ETag so chain fixes invalidate polling caches
        $chainHashes = [];
        foreach ($intermediateChain as $chainPem) {
            $fp = $this->extractThumbprint($chainPem, 'sha256');
            if ($fp) {
                $chainHashes[] = strtolower(str_replace(':', '', $fp));
            }
        }
        $etag = '"' . hash('sha256', $thumbprintSha256 . '|' . implode(',', $chainHashes)) . '"';

        return [
            'metadata' => [
                'domain' => $cert->domain->name,
                'version' => $version,
                'thumbprint' => $thumbprint,
                'serial_number' => $serialHex,
                'subject' => $dns['subject'],
                'issuer' => $dns['issuer'],
                'sans' => $sans,
                'not_before' => $notBefore,
                'not_after' => $notAfter,
                'key_algorithm' => $keyAlgorithm,
                'key_size' => $keySize,
            ],
            'etag' => $etag,
        ];
    }

    public function parsePfx(string $pfxData, string $password)
    {
        // Try native first
        if (openssl_pkcs12_read($pfxData, $certs, $password)) {
            return [
                'cert' => $certs['cert'],
                'private_key' => $certs['pkey'],
                'chain' => $certs['extracerts'] ?? [],
                'info' => openssl_x509_parse($certs['cert']),
            ];
        }

        // Fallback to CLI for legacy PFX formats (OpenSSL 3.0 incompatibility)
        $tmpPfx = tempnam(sys_get_temp_dir(), 'pfx_');
        file_put_contents($tmpPfx, $pfxData);
        
        $tmpPem = tempnam(sys_get_temp_dir(), 'pem_');
        $cmd = "openssl pkcs12 -in " . escapeshellarg($tmpPfx) . " -out " . escapeshellarg($tmpPem) . " -nodes -passin pass:" . escapeshellarg($password) . " -legacy 2>&1";
        $output = shell_exec($cmd);
        
        if (file_exists($tmpPem) && $pemData = file_get_contents($tmpPem)) {
            unlink($tmpPfx);
            unlink($tmpPem);
            
            // Separate private key and certs
            preg_match('/-----BEGIN PRIVATE KEY-----.*?-----END PRIVATE KEY-----/s', $pemData, $keyMatch);
            preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pemData, $certMatches);
            
            if (!empty($keyMatch) && !empty($certMatches[0])) {
                return [
                    'cert' => $certMatches[0][0],
                    'private_key' => $keyMatch[0],
                    'chain' => array_slice($certMatches[0], 1),
                    'info' => openssl_x509_parse($certMatches[0][0]),
                ];
            }
        }

        unlink($tmpPfx);
        if (file_exists($tmpPem)) unlink($tmpPem);

        throw new Exception("Failed to parse PFX: " . openssl_error_string() . " | CLI Output: " . $output);
    }

    public function getCertInfo(string $certPem)
    {
        $certPem = $this->ensurePem($certPem);
        return @openssl_x509_parse($certPem);
    }

    public function getCertInfoFromCsr(string $csrPem)
    {
        $csrPem = $this->ensureCsrPem($csrPem);
        return @openssl_csr_get_subject($csrPem, false);
    }

    public function generateRenewalCsr(Certificate $oldCert)
    {
        $info = $this->getCertInfo($oldCert->certificate);
        if (!$info) {
            // Fallback to CSR info if certificate itself is unparseable for some reason
            $info = $this->getCertInfoFromCsr($oldCert->csr);
        }

        $dn = $this->extractDnFromCert($info);
        $sans = $this->extractSansFromCert($info);

        return $this->generateCsr($dn, $sans);
    }

    public function extractSansFromCsr(string $csrPem)
    {
        $csrPem = $this->ensureCsrPem($csrPem);
        $tmp = tempnam(sys_get_temp_dir(), 'csr_');
        file_put_contents($tmp, $csrPem);
        
        $cmd = "openssl req -in " . escapeshellarg($tmp) . " -noout -text 2>&1";
        $output = shell_exec($cmd);
        unlink($tmp);

        $sans = [];
        if (preg_match('/Subject Alternative Name:.*?\n\s*(.*?)\n/s', $output, $matches)) {
            $parts = explode(',', $matches[1]);
            foreach ($parts as $part) {
                $sans[] = trim(str_replace(['DNS:', 'IP Address:'], '', $part));
            }
        }
        return $sans;
    }

    public function extractThumbprint(string $certPem, string $algo = 'sha1')
    {
        $certPem = $this->ensurePem($certPem);
        $res = @openssl_x509_read($certPem);
        if (!$res) return null;
        
        return openssl_x509_fingerprint($res, $algo);
    }

    public function extractPublicKey(string $pem)
    {
        if (str_contains($pem, '-----BEGIN CERTIFICATE REQUEST-----')) {
            $res = openssl_csr_get_public_key($pem);
        } else {
            $res = openssl_pkey_get_public($pem);
        }

        if (!$res) return null;

        $details = openssl_pkey_get_details($res);
        return $details['key'] ?? null;
    }

    public function comparePublicKeys(string $pem1, string $pem2): bool
    {
        $pub1 = $this->extractPublicKey($pem1);
        $pub2 = $this->extractPublicKey($pem2);

        if (!$pub1 || !$pub2) return false;

        return trim($pub1) === trim($pub2);
    }

    public function extractSerialNumber(string $certPem)
    {
        $info = $this->getCertInfo($certPem);
        return $info['serialNumber'] ?? null;
    }

    public function extractIssuer(string $certPem)
    {
        $info = $this->getCertInfo($certPem);
        return $info['issuer']['CN'] ?? $info['issuer']['commonName'] ?? 'Unknown';
    }

    public function extractSubjectKeyIdentifier(string $certPem)
    {
        $certPem = $this->ensurePem($certPem);
        $info = $this->getCertInfo($certPem);
        $skid = $info['extensions']['subjectKeyIdentifier'] ?? null;
        if ($skid) {
            return strtolower(str_replace([':', ' '], '', $skid));
        }
        return null;
    }

    public function extractAuthorityKeyIdentifier(string $certPem)
    {
        $certPem = $this->ensurePem($certPem);
        $info = $this->getCertInfo($certPem);
        $akid = $info['extensions']['authorityKeyIdentifier'] ?? null;
        if ($akid) {
            // Usually looks like "keyid:XX:XX..."
            if (preg_match('/keyid:([0-9A-Fa-f: ]+)/', $akid, $matches)) {
                return strtolower(str_replace([':', ' '], '', $matches[1]));
            }
        }
        return null;
    }

    public function extractFullSubjectDn(string $certPem)
    {
        $certPem = $this->ensurePem($certPem);
        $info = $this->getCertInfo($certPem);
        return $info ? json_encode($info['subject']) : null;
    }

    public function extractFullIssuerDn(string $certPem)
    {
        $certPem = $this->ensurePem($certPem);
        $info = $this->getCertInfo($certPem);
        return $info ? json_encode($info['issuer']) : null;
    }

    public function extractAiaUrl(string $certPem): ?string
    {
        $info = $this->getCertInfo($certPem);
        $aia = $info['extensions']['authorityInfoAccess'] ?? null;
        if ($aia && preg_match('/CA Issuers - URI:(http[s]?:\/\/[^\s\n]+)/', $aia, $matches)) {
            return $matches[1];
        }
        return null;
    }

    public function derToPem(string $derData): string
    {
        if (str_contains($derData, '-----BEGIN CERTIFICATE-----')) {
            return $derData;
        }

        $tmpDer = tempnam(sys_get_temp_dir(), 'cert_der_');
        file_put_contents($tmpDer, $derData);
        
        $cmd = "openssl x509 -inform DER -in " . escapeshellarg($tmpDer) . " -outform PEM 2>&1";
        $pem = shell_exec($cmd);
        
        if (file_exists($tmpDer)) unlink($tmpDer);

        if ($pem && str_contains($pem, '-----BEGIN CERTIFICATE-----')) {
            return $pem;
        }

        return $this->ensurePem($derData);
    }

    public function isSafePublicUrl(?string $url): bool
    {
        if (empty($url)) {
            return false;
        }

        $parsed = parse_url($url);
        if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }

        // Only allow standard http / https schemes
        $scheme = strtolower($parsed['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower($parsed['host']);

        // Block loopback and cloud metadata hostnames
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || $host === 'metadata.google.internal') {
            return false;
        }

        // Allow explicitly configured internal PKI/ADCS endpoint host
        $isTrustedInternalPkiHost = false;
        try {
            $adcsEndpoint = \App\Models\Setting::where('key', 'adcs_endpoint')->value('value');
            if ($adcsEndpoint) {
                $pkiHost = parse_url($adcsEndpoint, PHP_URL_HOST);
                if ($pkiHost && strtolower($pkiHost) === $host) {
                    $isTrustedInternalPkiHost = true;
                }
            }
        } catch (\Exception $e) {
            // Ignored if DB is unavailable
        }

        // Resolve host to IPs
        $ips = $this->resolveHostIps($host);
        if (empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            // Always block loopback (127.0.0.0/8), cloud metadata (169.254.0.0/16), and zero-net (0.0.0.0/8)
            if (str_starts_with($ip, '127.') || str_starts_with($ip, '169.254.') || str_starts_with($ip, '0.')) {
                return false;
            }

            // Check IPv6 loopback / unique local / link local
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $lower = strtolower($ip);
                if ($lower === '::1' || str_starts_with($lower, 'fe80:') || str_starts_with($lower, 'fc') || str_starts_with($lower, 'fd')) {
                    return false;
                }
            }

            // If this host is the explicitly trusted internal PKI host, permit private IP resolution
            if ($isTrustedInternalPkiHost) {
                continue;
            }

            // Check IPv4 private and reserved ranges for all other hosts
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    public function resolveHostIps(string $host): array
    {
        return filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
    }

    public function downloadAndImportIssuer(\App\Models\Certificate $cert): ?\App\Models\Certificate
    {
        $url = $this->extractAiaUrl($cert->certificate);
        if (!$url || !$this->isSafePublicUrl($url)) {
            return null;
        }

        try {
            $response = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->timeout(10)
                ->get($url);
            if (!$response->successful()) return null;

            $pem = $this->derToPem($response->body());
            $info = $this->getCertInfo($pem);
            if (!$info) return null;

            $commonName = $info['subject']['CN'] ?? 'Unknown CA';
            $issuerName = $info['issuer']['CN'] ?? 'Unknown Issuer';
            $thumbprint = $this->extractThumbprint($pem, 'sha256');

            // Check if already exists by thumbprint
            $existing = \App\Models\Certificate::where('thumbprint_sha256', $thumbprint)->first();
            if ($existing) return $existing;

            // Create a pseudo-domain for this CA if it doesn't exist
            $domain = \App\Models\Domain::firstOrCreate(['name' => $commonName], [
                'dns_monitored' => false,
                'cert_monitored' => false,
            ]);

            $caCert = $domain->certificates()->create([
                'certificate' => $pem,
                'is_ca' => true,
                'status' => 'issued',
                'request_type' => 'manual',
                'issuer' => $issuerName,
                'expiry_date' => isset($info['validTo_time_t']) ? date('Y-m-d H:i:s', $info['validTo_time_t']) : null,
                'thumbprint_sha1' => $this->extractThumbprint($pem, 'sha1'),
                'thumbprint_sha256' => $thumbprint,
                'serial_number' => $info['serialNumber'] ?? null,
            ]);

            // Recursively try to link/download its issuer
            $caCert->linkIssuer();

            return $caCert;
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Failed to download issuer for {$cert->id}: " . $e->getMessage());
            return null;
        }
    }

    public function getChain(\App\Models\Certificate $cert, $includeRoot = true): array
    {
        $chain = [];
        $curr = $cert;
        $safety = 0;

        while ($curr && $curr->issuer_certificate_id && $safety < 20) {
            $safety++;
            $issuer = \App\Models\Certificate::find($curr->issuer_certificate_id);
            if (!$issuer || !$issuer->certificate) break;

            $chain[] = $issuer->certificate;

            // Stop if it's a self-signed root (AKI/SKI match, or DN equality fallback)
            $akid = $this->extractAuthorityKeyIdentifier($issuer->certificate);
            $skid = $this->extractSubjectKeyIdentifier($issuer->certificate);
            $isSelfSigned = ($akid && $skid && $akid === $skid);
            if (!$isSelfSigned && (!$akid || !$skid)) {
                $subDn = $this->extractFullSubjectDn($issuer->certificate);
                $issDn = $this->extractFullIssuerDn($issuer->certificate);
                $isSelfSigned = ($subDn && $issDn && $subDn === $issDn);
            }
            if ($isSelfSigned) {
                if (!$includeRoot) array_pop($chain);
                break;
            }

            $curr = $issuer;
        }

        return $chain;
    }

    public function findIssuer(\App\Models\Certificate $cert, $cas)
    {
        $akid = $this->extractAuthorityKeyIdentifier($cert->certificate);
        if ($akid) {
            $match = $cas->filter(function($ca) use ($akid) {
                return $this->extractSubjectKeyIdentifier($ca->certificate) === $akid;
            })->first();
            if ($match) return $match;
        }

        // Fallback to Full DN matching
        $issuerDn = $this->extractFullIssuerDn($cert->certificate);
        return $cas->filter(function($ca) use ($issuerDn) {
            return $this->extractFullSubjectDn($ca->certificate) === $issuerDn;
        })->first();
    }
}
