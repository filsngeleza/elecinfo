<?php

namespace Tests\Feature;

use Tests\TestCase;

/** La configuration versionnée du webmail ne contient aucun secret et vise les serveurs OVHcloud en SSL. */
class WebmailConfigTest extends TestCase
{
    public function test_webmail_config_has_no_secret_and_uses_ovh_ssl(): void
    {
        $source = file_get_contents(base_path('webmail/config.inc.php'));

        $this->assertStringNotContainsString("\$config['des_key']", $source);
        $this->assertStringNotContainsString("\$config['db_dsnw']", $source);
        $this->assertStringContainsString("'ssl://ssl0.ovh.net:993'", $source);
        $this->assertStringContainsString("'ssl://ssl0.ovh.net:465'", $source);

        defined('RCUBE_INSTALL_PATH') || define('RCUBE_INSTALL_PATH', '/tmp/roundcube/');
        $config = (static function () {
            include base_path('webmail/config.inc.php');

            return $config;
        })();

        $this->assertSame('Webmail ELECINFO', $config['product_name']);
        $this->assertTrue($config['force_https']);
        $this->assertFalse($config['enable_installer']);
        $this->assertSame('rc_', $config['db_prefix']);
        $this->assertSame('/webmail/assets', $config['assets_path']);
        $this->assertArrayNotHasKey('des_key', $config);
        foreach ($config['skin_logo'] as $path) {
            $this->assertFileExists(base_path('webmail/public/'.substr(basename($path), strlen('elecinfo-'))));
        }
        $this->assertFileExists(base_path('webmail/public/vide.html'));
    }
}
