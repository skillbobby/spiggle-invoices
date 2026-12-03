<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class email
{
	public $format;

	public $notes;

	public $file_location;
	public $attachment;
	#ublic $module;
	public $id;
	public $start_date;
	public $end_date;
	public $biller_id;
	public $customer_id;
	public $domain_id;

	function send()
	{
		global $config;

		if (in_array($this->format, ['invoice', 'cron_invoice', 'reminder'], true) && !empty($this->id)) {
			$domainId = (int) ($this->domain_id ?: domain_id::get());
			$this->notes .= si_email_pay_block((int) $this->id, $domainId);
		}

		$driver = strtolower((string) ($config->email->driver ?? 'smtp'));
		if ($driver === 'mailjinny') {
			require_once __DIR__ . '/email/MailjinnyTransport.php';
			$error = MailjinnyTransport::send($this, $config);
			if ($error !== '') {
				return $error;
			}
			return $this->successMessage();
		}
		
		$mail = new PHPMailer(true);

		try {
			// Server settings. Port is set even when auth is off so Mailpit on 1025 works.
			if($config->email->use_local_sendmail == false) {
				$mail->isSMTP();
				$mail->Host = $config->email->host;
				$mail->Port = (int) ($config->email->smtpport ?: 25);
				
				if($config->email->smtp_auth == true) {
					$mail->SMTPAuth = true;
					$mail->Username = $config->email->username;
					$mail->Password = $config->email->password;
					
					// Handle SSL/TLS encryption
					if ($config->email->secure == 'ssl') {
						$mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
					} elseif ($config->email->secure == 'tls') {
						$mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
					}
				}
				
				//Custom connection options for self-signed certificates
				$mail->SMTPOptions = array(
					'ssl' => array(
						'verify_peer' => false,
						'verify_peer_name' => false,
						'allow_self_signed' => true
					)
				);
			}

			$mail->isHTML(true);
			$mail->Subject = $this->subject;
			$mail->msgHTML($this->notes);
			$mail->setFrom($this->from, $this->from_friendly);

			$to_addresses = preg_split('/\s*[,;]\s*/', $this->to);
			if (!empty($to_addresses)) {
				foreach ($to_addresses as $to) {
					$mail->addAddress($to);
				}
			}
			if (!empty($this->bcc)) {
				$bcc_addresses = preg_split('/\s*[,;]\s*/', $this->bcc);
				foreach ($bcc_addresses as $bcc) {
					$mail->addBCC($bcc);
				}
			}

			// Add attachments
			if($this->attachment)
			{
				$mail->addAttachment('./tmp/cache/'.$this->attachment);
			}
			
			$mail->send();

		} catch (Exception $e) {
			return 'Mail Protocol Exception: ' . $e->getMessage();
		}

		$attachmentPath = './tmp/cache/' . $this->attachment;
		if (!empty($this->attachment) && is_file($attachmentPath)) {
			unlink($attachmentPath);
		}

		return $this->successMessage();
	}

	private function successMessage(): string
	{
		$message = '';
		switch ($this->format)
		{
			case "invoice":
				{

					// Create success message
					$message  = "<meta http-equiv=\"refresh\" content=\"2;URL=index.php?module=invoices&amp;view=manage\">";
					$message .= "<br />$this->attachment has been emailed";

					break;
				}	
			case "statement":
				{

					// Create success message
					$message  = "<meta http-equiv=\"refresh\" content=\"2;URL=index.php?module=statement&amp;view=index\">";
					$message .= "<br />$this->attachment has been emailed";

					break;
				}	
			case "cron":
				{

					// Create success message
					$message .= "<br />Cron email for today has been sent";

					break;
				}
			case "cron_invoice":
			default:
				{

					// Create success message
					$message .= "$this->attachment has been emailed";

					break;

				}	
		}	



		return $message;
	}

	public function set_subject($type='')
	{

		switch ($type)
		{
			case "invoice_eway":
				{

					$message = "$this->invoice_name ready for automatic credit card payment";

					break;
				}	
			case "invoice_eway_receipt":
				{

					$message = "$this->invoice_name secure credit card payment successful";

					break;
				}	
			case "invoice_receipt":
				{

					$message = "$this->attachment has been emailed";

					break;
				}	
			case "invoice":
			default:
				{

					$message = "$this->attachment from $this->from_friendly";

					break;
				}	
		}    

		return $message;
	}

	public function get_admin_email()
	{

		global $db;
		$domain_id = domain_id::get($this->domain_id);

		$sql = "SELECT u.email 
				FROM ".TB_PREFIX."user u 
					LEFT JOIN ".TB_PREFIX."user_role r 
						ON (u.role_id = r.id) 
				WHERE r.name = 'administrator' 
					AND domain_id = :domain_id 
				LIMIT 1
		";
        $sth  = dbQuery($sql,':domain_id',$domain_id);
 
        return $sth->fetchColumn();

	}

}