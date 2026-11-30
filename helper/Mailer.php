<?php

require_once __DIR__ . '/../vendor/PHPMailer/Exception.php';
require_once __DIR__ . '/../vendor/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/../vendor/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class Mailer
{
    private $mailer;
    private $configurado = true;

    public function __construct()
    {
        $this->mailer = new PHPMailer(true);

        $cfg = @parse_ini_file(__DIR__ . '/../config/config.ini');
        $cfg = is_array($cfg) ? $cfg : [];

        $host = trim((string) ($cfg['smtp_host'] ?? 'sandbox.smtp.mailtrap.io'));
        // InfinityFree bloquea el puerto 2525; SMTP saliente debe ir por 587 con STARTTLS.
        $port = (int) ($cfg['smtp_port'] ?? 587);
        $user = trim((string) ($cfg['smtp_user'] ?? ''));
        $pass = (string) ($cfg['smtp_pass'] ?? '');
        $secure = trim((string) ($cfg['smtp_secure'] ?? 'tls'));
        $from = trim((string) ($cfg['smtp_from'] ?? 'no-reply@trivianight.com'));
        $fromName = trim((string) ($cfg['smtp_from_name'] ?? 'Trivia Night'));

        $this->mailer->isSMTP();

        /*agregado temportal */
        $this->mailer->SMTPDebug = 0;
        $this->mailer->Debugoutput = function ($str, $level) {
            error_log("SMTP DEBUG [$level]: $str");
        };

        // Configuración SMTP (sin secretos en el código: se leen de config.ini)
        $this->mailer->Host = $host;
        $this->mailer->SMTPAuth = ($user !== '');
        $this->mailer->Username = $user;
        $this->mailer->Password = $pass;
        $this->mailer->SMTPSecure = ($secure === 'ssl')
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $this->mailer->Port = $port > 0 ? $port : 587;
        // PHPMailer viene con Timeout = 300 (5 min) por defecto; con un puerto
        // bloqueado eso se ve como "carga infinita". Limitamos la espera.
        $this->mailer->Timeout = 10;

        // Configuración general
        $this->mailer->CharSet = 'UTF-8';
        if ($from !== '') {
            $this->mailer->setFrom($from, $fromName !== '' ? $fromName : 'Trivia Night');
        }

        if ($user === '' || $pass === '') {
            $this->configurado = false;
            error_log('Mailer: faltan credenciales SMTP en config/config.ini (smtp_user/smtp_pass).');
        }
    }

    public function enviar($destinatario, $asunto, $mensaje)
    {
        if (!$this->configurado) {
            error_log('Mailer: no configurado, no se envía el correo.');
            return false;
        }

        try {
            $this->mailer->clearAddresses();

            $this->mailer->addAddress($destinatario);
            $this->mailer->isHTML(true);

            $this->mailer->Subject = $asunto;
            $this->mailer->Body = $mensaje;

            $this->mailer->AltBody = strip_tags($mensaje);

            $this->mailer->send();

            return true;

        } catch (Exception $e) {
            error_log('Error enviando correo: ' . $e->getMessage());
            /*agregado temporal*/
            error_log('Error enviando correo: ' . $this->mailer->ErrorInfo);
            return false;
        }
    }
}