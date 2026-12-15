<?php
// includes/mailer.php — PHPMailer SMTP Engine & Invitation Manager for LabaMetric

require_once __DIR__ . '/env.php';

// Load Composer autoload if exists
if (file_exists(dirname(__DIR__) . '/vendor/autoload.php')) {
    require_once dirname(__DIR__) . '/vendor/autoload.php';
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\SMTP;

/**
 * Deteksi URL aplikasi dinamis jika APP_URL tidak ditentukan
 */
function getAppBaseUrl(): string {
    $configuredUrl = env('APP_URL');
    if (!empty($configuredUrl)) {
        return rtrim($configuredUrl, '/');
    }

    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? 80) == 443 ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    $scriptDir = str_replace('\\', '/', $scriptDir);
    $scriptDir = rtrim($scriptDir, '/');
    // Jika dipanggil dari halaman dalam folder pages/, kembali ke root aplikasi
    $scriptDir = preg_replace('~/pages$~', '', $scriptDir);
    return $protocol . $host . $scriptDir;
}

/**
 * Buat tautan penerimaan undangan dari raw token
 */
function buildInvitationUrl(string $rawToken): string {
    $baseUrl = getAppBaseUrl();
    return $baseUrl . '/accept_invitation.php?token=' . urlencode($rawToken);
}

/**
 * Kirim email undangan sungguhan menggunakan PHPMailer & SMTP
 * 
 * @param array $data [
 *   'to_email'         => 'karyawan@example.com',
 *   'company_name'     => 'PT Usaha Maju',
 *   'inviter_name'     => 'Budi Santoso',
 *   'role_name'        => 'Manager Cabang',
 *   'branch_name'      => 'Cabang Bekasi',
 *   'token'            => 'raw_random_token',
 *   'expires_at'       => '2026-10-25 10:00:00'
 * ]
 * @return array [
 *   'sent'    => bool,
 *   'status'  => 'Sent' | 'Failed' | 'Not Configured',
 *   'message' => string,
 *   'link'    => string
 * ]
 */
function sendInvitationEmail(array $data): array {
    $toEmail     = filter_var(trim($data['to_email'] ?? ''), FILTER_VALIDATE_EMAIL);
    if (!$toEmail) {
        return [
            'sent'    => false,
            'status'  => 'Failed',
            'message' => 'Alamat email penerima tidak valid.',
            'link'    => ''
        ];
    }

    $companyName = htmlspecialchars($data['company_name'] ?? 'Perusahaan', ENT_QUOTES, 'UTF-8');
    $inviterName = htmlspecialchars($data['inviter_name'] ?? 'Owner', ENT_QUOTES, 'UTF-8');
    $roleName    = htmlspecialchars($data['role_name'] ?? 'Anggota', ENT_QUOTES, 'UTF-8');
    $branchName  = !empty($data['branch_name']) ? htmlspecialchars($data['branch_name'], ENT_QUOTES, 'UTF-8') : 'Toko Utama';
    $rawToken    = $data['token'] ?? '';
    $expiresAt   = htmlspecialchars($data['expires_at'] ?? '7 hari ke depan', ENT_QUOTES, 'UTF-8');
    $inviteUrl   = buildInvitationUrl($rawToken);

    // Ambil konfigurasi SMTP dari .env
    $smtpHost     = trim((string)env('SMTP_HOST', ''));
    $smtpPort     = (int)env('SMTP_PORT', 587);
    $smtpSecure   = trim((string)env('SMTP_SECURE', 'tls'));
    $smtpAuth     = (bool)env('SMTP_AUTH', true);
    $smtpUser     = trim((string)env('SMTP_USER', ''));
    $smtpPass     = trim((string)env('SMTP_PASS', ''));
    $fromEmail    = trim((string)env('SMTP_FROM_EMAIL', 'noreply@labametric.id'));
    $fromName     = trim((string)env('SMTP_FROM_NAME', 'LabaMetric Notifications'));

    // 1. Cek apakah SMTP dikonfigurasi
    if (empty($smtpHost)) {
        return [
            'sent'    => false,
            'status'  => 'Not Configured',
            'message' => 'Layanan SMTP email belum dikonfigurasi pada file .env. Undangan berhasil dicatat dalam sistem dan dapat dikirim ulang setelah SMTP diaktifkan.',
            'link'    => $inviteUrl
        ];
    }

    // 2. Persiapkan template HTML email yang responsif dan elegan
    $subject = "Undangan Bergabung ke $companyName — LabaMetric";
    $bodyHtml = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Undangan Bergabung ke $companyName</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #FAF8F5; color: #2A2623; margin: 0; padding: 32px 16px;">
  <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width: 580px; margin: 0 auto; background-color: #FFFFFF; border-radius: 12px; border: 1px solid #E6E1DA; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);">
    <tr>
      <td style="background-color: #1E3A5F; padding: 28px 32px; text-align: left;">
        <span style="font-size: 22px; font-weight: 800; color: #FFFFFF; letter-spacing: -0.02em;">LabaMetric</span>
        <div style="font-size: 13px; color: #C8D3E1; margin-top: 4px;">Sistem Manajemen Keuangan & Operasional UMKM</div>
      </td>
    </tr>
    <tr>
      <td style="padding: 32px;">
        <h2 style="font-size: 20px; font-weight: 700; color: #1E1B18; margin: 0 0 16px;">Undangan Bergabung Tim</h2>
        <p style="font-size: 15px; line-height: 1.6; color: #5A5348; margin: 0 0 20px;">
          Halo,<br>
          <strong>$inviterName</strong> mengundang Anda untuk bergabung ke dalam tim manajemen keuangan <strong>$companyName</strong> pada platform LabaMetric.
        </p>

        <div style="background-color: #F1EEE9; border-radius: 8px; padding: 18px 20px; margin: 0 0 24px; border-left: 4px solid #1E3A5F;">
          <table width="100%" border="0" cellspacing="0" cellpadding="4" style="font-size: 14px;">
            <tr>
              <td width="38%" style="color: #625B51;">Perusahaan:</td>
              <td style="color: #1E1B18; font-weight: 600;">$companyName</td>
            </tr>
            <tr>
              <td style="color: #625B51;">Hak Akses:</td>
              <td style="color: #1E3A5F; font-weight: 600;">$roleName</td>
            </tr>
            <tr>
              <td style="color: #625B51;">Toko:</td>
              <td style="color: #1E1B18; font-weight: 600;">$branchName</td>
            </tr>
            <tr>
              <td style="color: #625B51;">Masa Berlaku:</td>
              <td style="color: #9A5A05; font-weight: 600;">$expiresAt</td>
            </tr>
          </table>
        </div>

        <p style="font-size: 14px; line-height: 1.5; color: #5A5348; margin: 0 0 24px;">
          Silakan klik tombol di bawah untuk melihat rincian undangan dan mengonfirmasi penerimaan:
        </p>

        <div style="text-align: center; margin: 30px 0;">
          <a href="$inviteUrl" target="_blank" style="background-color: #1E3A5F; color: #FFFFFF; display: inline-block; padding: 13px 32px; font-size: 15px; font-weight: 600; text-decoration: none; border-radius: 8px; box-shadow: 0 2px 4px rgba(30, 58, 95, 0.2);">
            Terima Undangan
          </a>
        </div>

        <p style="font-size: 12px; color: #7D766C; line-height: 1.5; margin: 24px 0 0; word-break: break-all;">
          Jika tombol tidak dapat diklik, salin tautan berikut ke peramban Anda:<br>
          <a href="$inviteUrl" style="color: #1E3A5F;">$inviteUrl</a>
        </p>
      </td>
    </tr>
    <tr>
      <td style="background-color: #FAF8F5; padding: 18px 32px; font-size: 12px; color: #7D766C; border-top: 1px solid #E6E1DA; text-align: center;">
        Undangan ini hanya ditujukan untuk <strong>$toEmail</strong>. Jika Anda merasa salah menerima email ini, silakan abaikan.
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

    $altBody = "Undangan Bergabung ke $companyName — LabaMetric\n\n"
             . "$inviterName mengundang Anda untuk bergabung sebagai $roleName ($branchName).\n\n"
             . "Buka tautan berikut untuk menerima undangan:\n$inviteUrl\n\n"
             . "Undangan berlaku sampai $expiresAt.";

    // 3. Eksekusi pengiriman menggunakan PHPMailer
    if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        return [
            'sent'    => false,
            'status'  => 'Failed',
            'message' => 'Library PHPMailer tidak ditemukan di sistem.',
            'link'    => $inviteUrl
        ];
    }

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->SMTPAuth   = $smtpAuth;
        if ($smtpAuth) {
            $mail->Username = $smtpUser;
            $mail->Password = $smtpPass;
        }
        
        if (strtolower($smtpSecure) === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif (strtolower($smtpSecure) === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }

        $mail->Port       = $smtpPort;
        $mail->Timeout    = 10;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($toEmail);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $bodyHtml;
        $mail->AltBody = $altBody;

        $sent = $mail->send();

        if ($sent) {
            return [
                'sent'    => true,
                'status'  => 'Sent',
                'message' => "Email undangan berhasil dikirim via SMTP ke $toEmail.",
                'link'    => $inviteUrl
            ];
        } else {
            return [
                'sent'    => false,
                'status'  => 'Failed',
                'message' => "Pengiriman email gagal: " . strip_tags($mail->ErrorInfo),
                'link'    => $inviteUrl
            ];
        }
    } catch (PHPMailerException $e) {
        return [
            'sent'    => false,
            'status'  => 'Failed',
            'message' => "Gagal mengirim email via SMTP: " . strip_tags($e->getMessage()),
            'link'    => $inviteUrl
        ];
    } catch (\Throwable $e) {
        return [
            'sent'    => false,
            'status'  => 'Failed',
            'message' => "Terjadi kesalahan saat memproses email: " . strip_tags($e->getMessage()),
            'link'    => $inviteUrl
        ];
    }
}
