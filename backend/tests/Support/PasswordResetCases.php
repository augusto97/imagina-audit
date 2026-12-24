<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;

/**
 * Contraseña olvidada. Los mismos casos corren en SQLite y en MySQL/MariaDB
 * (se usa junto a FeatureCases, que prepara la base y la bandeja de salida).
 */
trait PasswordResetCases
{
    private function client(string $email = 'ana@cliente.test', bool $active = true): int
    {
        $this->db->execute(
            'INSERT INTO users (email, password_hash, name, is_active) VALUES (?, ?, ?, ?)',
            [$email, password_hash('la-de-siempre', PASSWORD_BCRYPT, ['cost' => 4]), 'Ana Ruiz', $active ? 1 : 0]
        );
        return (int) $this->db->lastInsertId();
    }

    private function panel(string $email = 'jefe@ejemplo.test'): void
    {
        $this->db->setting('admin_email', $email);
        $this->db->setting('admin_password_hash', password_hash('panel-de-siempre', PASSWORD_BCRYPT, ['cost' => 4]));
    }

    /** Clave del último enlace enviado a esa dirección. */
    private function tokenSentTo(string $email): string
    {
        $mails = $this->sentTo($email);
        $this->assertNotEmpty($mails, "no se envió nada a $email");
        $this->assertSame(1, preg_match('/#([0-9a-f]{64})\s/', end($mails)['payload'], $m), 'el correo lleva el enlace');
        return $m[1];
    }

    private function userHash(int $id): string
    {
        return (string) $this->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$id]);
    }

    #[Test]
    public function a_client_recovers_the_password_with_a_single_use_link(): void
    {
        $id = $this->client();
        PasswordReset::send(' Ana@Cliente.test ');
        $token = $this->tokenSentTo('ana@cliente.test');

        $mail = $this->sentTo('ana@cliente.test')[0];
        $this->assertSame('Cambia tu contraseña de Agencia Prueba', $mail['subject']);
        $this->assertStringContainsString("https://audit.ejemplo.test/reset-password#$token\n", $mail['payload']);
        $this->assertStringContainsString('Hola, Ana Ruiz:', $mail['payload']);
        $this->assertStringContainsString('tu cuenta en Agencia Prueba', $mail['payload']);
        $this->assertStringNotContainsString('{{', $mail['payload'], 'sin huecos por rellenar');
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [$token]), 'la clave no se guarda tal cual');
        $this->assertSame('', $this->db->scalar('SELECT payload FROM outbox'), 'ni queda en la bandeja una vez enviada');

        $this->assertSame('ana@cliente.test', PasswordReset::find($token)['email']);
        $this->assertSame($id, PasswordReset::complete($token, 'una-nueva-larga')['id']);
        $this->assertTrue(password_verify('una-nueva-larga', $this->userHash($id)));

        $this->assertNull(PasswordReset::find($token), 'sirve una sola vez');
        $this->assertNull(PasswordReset::complete($token, 'otra-distinta-1'));
        $this->assertTrue(password_verify('una-nueva-larga', $this->userHash($id)));
    }

    #[Test]
    public function the_panel_link_goes_to_the_recovery_email_and_changes_only_the_panel(): void
    {
        $id = $this->client();
        $before = $this->userHash($id);
        $this->panel();
        PasswordReset::send(null);
        $token = $this->tokenSentTo('jefe@ejemplo.test');
        $this->assertCount(1, $this->sent, 'ni al equipo ni a los clientes');
        $this->assertStringContainsString("https://audit.ejemplo.test/admin/reset-password#$token", $this->sent[0]['payload']);
        $this->assertStringContainsString('el panel de Agencia Prueba', $this->sent[0]['payload']);

        $this->assertNull(PasswordReset::complete($token, 'panel-nueva-larga')['id']);
        $this->assertTrue(password_verify('panel-nueva-larga', Auth::passwordHash()));
        $this->assertSame($before, $this->userHash($id));
    }

    #[Test]
    public function nothing_is_sent_when_there_is_no_active_account_or_recovery_email(): void
    {
        $this->client('baja@cliente.test', false);
        PasswordReset::send('nadie@cliente.test');
        PasswordReset::send('baja@cliente.test');
        PasswordReset::send(null);
        $this->assertSame([], $this->sent);
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM password_resets'));
        // El correo de avisos lo puede leer todo el equipo: no sirve para entrar al panel.
        $this->assertSame('', PasswordReset::adminEmail());

        $this->assertTrue(PasswordReset::canSend());
        $this->db->execute("DELETE FROM settings WHERE `key` = 'app_url'");
        $this->assertFalse(PasswordReset::canSend(), 'sin dirección pública no hay enlace que enviar');
    }

    #[Test]
    public function a_link_stops_working_when_it_expires_or_the_account_changes(): void
    {
        $id = $this->client();
        $fresh = function () use ($id): string {
            PasswordReset::send('ana@cliente.test');
            $token = $this->tokenSentTo('ana@cliente.test');
            $this->assertNotNull(PasswordReset::find($token));
            return $token;
        };

        $token = $fresh();
        $this->db->execute('UPDATE password_resets SET expires_at = ?', [date('Y-m-d H:i:s', time() - 1)]);
        $this->assertNull(PasswordReset::find($token), 'caducado');
        $this->assertSame(1, PasswordReset::prune());

        $token = $fresh();
        $this->db->execute('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash('puesta-por-el-admin', PASSWORD_BCRYPT, ['cost' => 4]), $id]);
        $this->assertNull(PasswordReset::find($token), 'la contraseña cambió por otro lado');

        $token = $fresh();
        $this->db->execute('UPDATE users SET is_active = 0 WHERE id = ?', [$id]);
        $this->assertNull(PasswordReset::complete($token, 'una-nueva-larga'), 'cuenta desactivada');
        $this->db->execute('UPDATE users SET is_active = 1, email = ? WHERE id = ?', ['nuevo@cliente.test', $id]);
        $this->assertNull(PasswordReset::find($token), 'la cuenta ya es de otro correo');

        foreach ([null, '', 'x', str_repeat('a', 64), ['a'], strtoupper($token)] as $bad) {
            $this->assertNull(PasswordReset::find($bad));
        }
        $this->db->execute('DELETE FROM users WHERE id = ?', [$id]);
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM password_resets'), 'se borran con la cuenta');
    }

    #[Test]
    public function using_one_link_cancels_the_others_of_that_account(): void
    {
        $id = $this->client();
        $this->client('beto@cliente.test');
        PasswordReset::send('ana@cliente.test');
        $first = $this->tokenSentTo('ana@cliente.test');
        PasswordReset::send('ana@cliente.test');
        $second = $this->tokenSentTo('ana@cliente.test');
        PasswordReset::send('beto@cliente.test');
        $other = $this->tokenSentTo('beto@cliente.test');

        $this->assertNotNull(PasswordReset::find($first), 'quien pulsa dos veces puede usar cualquiera de los dos correos');
        $this->assertSame($id, PasswordReset::complete($second, 'una-nueva-larga')['id']);
        $this->assertNull(PasswordReset::find($first));
        $this->assertNotNull(PasswordReset::find($other), 'los de otras cuentas siguen');
    }

    #[Test]
    public function a_link_that_could_not_be_sent_in_time_is_not_sent_later(): void
    {
        $this->client();
        $this->sendError = 'SMTP caído';
        PasswordReset::send('ana@cliente.test');
        $due = fn() => $this->db->execute('UPDATE outbox SET next_attempt_at = ?', [date('Y-m-d H:i:s', time() - 1)]);
        $this->assertSame('pending', Outbox::problems()[0]['status'], 'se reintenta mientras sirva');
        $due();
        Outbox::flush();
        $this->assertSame('pending', Outbox::problems()[0]['status']);

        $this->db->execute('UPDATE outbox SET expires_at = ?', [date('Y-m-d H:i:s', time() - 1)]);
        $this->sendError = null;
        Translator::setLang('en'); // quien lo dispara navega en inglés; el admin, en español
        $due();
        Outbox::flush();
        $this->assertSame([], $this->sent, 'un enlace caducado no se envía');
        $problem = Outbox::problems()[0];
        $this->assertSame(['failed', 'Este correo llevaba un enlace que ya caducó. Hay que pedir otro.'], [$problem['status'], $problem['error']]);
        $this->assertFalse(Outbox::sendNow($problem['id'])['ok'], 'tampoco a mano');
    }

    #[Test]
    public function the_owner_is_told_that_the_password_changed(): void
    {
        $id = $this->client();
        PasswordReset::notifyChanged($id);
        $mail = $this->sentTo('ana@cliente.test')[0];
        $this->assertSame('Tu contraseña de Agencia Prueba cambió', $mail['subject']);
        $this->assertStringNotContainsString('{{', $mail['payload']);
        $this->panel();
        Translator::setLang('en');
        PasswordReset::notifyChanged(null);
        $this->assertSame('Your Agencia Prueba password was changed', $this->sentTo('jefe@ejemplo.test')[0]['subject']);
    }

    #[Test]
    public function changing_the_password_from_the_account_needs_the_current_one(): void
    {
        $id = $this->client();
        $this->assertFalse(UserAuth::changePassword($id, 'no-es-esta', 'una-nueva-larga'));
        $this->assertTrue(password_verify('la-de-siempre', $this->userHash($id)));
        $this->assertFalse(UserAuth::changePassword($id + 99, 'la-de-siempre', 'una-nueva-larga'));
    }
}
