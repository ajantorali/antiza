<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Helpers\Url;
use App\Services\CredentialVault;
use App\Services\Totp;
use Throwable;

final class PlatformSuperAdminAuthController extends Controller
{
    private const EMAIL = 'superadmin@mrantorali.com';

    public function loginForm(): void
    {
        if ($this->validAdminSession()) $this->redirect('/super-admin');
        $this->render('auth/super-admin-login',['error'=>null]);
    }

    public function login(): void
    {
        if (!Csrf::valid($_POST['_csrf_token']??null)) {$this->render('auth/super-admin-login',['error'=>'Session expired. Please reload and try again.']);return;}
        $email=strtolower(trim((string)($_POST['email']??'')));$password=(string)($_POST['password']??'');$code=trim((string)($_POST['totp_code']??''));
        if ($email!==self::EMAIL) {$this->failedLogin(null);return;}
        $this->db->beginTransaction();
        try {
            $query=$this->db->prepare('SELECT * FROM platform_super_admins WHERE email=:email LIMIT 1 FOR UPDATE');$query->execute(['email'=>self::EMAIL]);$admin=$query->fetch();
            if (!$admin || (int)$admin['totp_enabled']!==1 || ($admin['locked_until']!==null && strtotime($admin['locked_until'].' UTC')>time()) || !password_verify($password,(string)$admin['password_hash'])) {
                if($admin)$this->recordFailedAttempt((int)$admin['id'],(int)$admin['failed_attempts']);$this->db->commit();$this->genericLoginError();return;
            }
            $credentials=CredentialVault::decrypt((string)$admin['totp_secret_encrypted']);$secret=(string)($credentials['totp_secret']??'');
            if (!Totp::verify($secret,$code)) {$this->recordFailedAttempt((int)$admin['id'],(int)$admin['failed_attempts']);$this->db->commit();$this->genericLoginError();return;}
            $this->db->prepare('UPDATE platform_super_admins SET failed_attempts=0,locked_until=NULL,last_login_at=UTC_TIMESTAMP() WHERE id=:id')->execute(['id'=>$admin['id']]);$this->db->commit();
            session_regenerate_id(true);unset($_SESSION['user_id'],$_SESSION['active_business_id']);$_SESSION['super_admin_id']=(int)$admin['id'];$_SESSION['super_admin_email']=self::EMAIL;$_SESSION['_csrf_token']=bin2hex(random_bytes(32));$this->redirect('/super-admin');
        } catch(Throwable $error) {if($this->db->inTransaction())$this->db->rollBack();throw $error;}
    }

    public function setupForm(): void
    {
        $pendingId=filter_var($_SESSION['pending_super_admin_setup_id']??null,FILTER_VALIDATE_INT);
        if($pendingId!==false&&$pendingId!==null){$admin=$this->pendingAdmin((int)$pendingId);if($admin){$secret=$this->secretFrom($admin);$this->render('auth/super-admin-setup',['step'=>'totp','email'=>self::EMAIL,'secret'=>$secret,'otpauth'=>Totp::uri(self::EMAIL,$secret),'companyName'=>$_SESSION['pending_platform_company_name']??'Antiza','error'=>null]);return;}}
        $existing=$this->adminRecord();if($existing&&(int)$existing['totp_enabled']===1){$this->redirect('/super-admin/login');}
        $companyName = $this->platformCompanyName();
        $this->render('auth/super-admin-setup',['step'=>'password','email'=>self::EMAIL,'companyName'=>$companyName,'restarting'=>(bool)$existing,'error'=>null]);
    }

    public function setup(): void
    {
        if(!Csrf::valid($_POST['_csrf_token']??null)){$this->setupError('Session expired. Please reload and try again.');return;}
        $pendingId=filter_var($_SESSION['pending_super_admin_setup_id']??null,FILTER_VALIDATE_INT);
        if($pendingId!==false&&$pendingId!==null){$admin=$this->pendingAdmin((int)$pendingId);if(!$admin)$this->setupError('Setup session expired. Start setup again.');$secret=$this->secretFrom($admin);$code=trim((string)($_POST['totp_code']??''));if(!Totp::verify($secret,$code)){$this->render('auth/super-admin-setup',['step'=>'totp','email'=>self::EMAIL,'secret'=>$secret,'otpauth'=>Totp::uri(self::EMAIL,$secret),'companyName'=>$_SESSION['pending_platform_company_name']??'Antiza','error'=>'That verification code did not match. Try the current 6-digit code.']);return;}$companyName=(string)($_SESSION['pending_platform_company_name']??'Antiza');$this->db->prepare('INSERT INTO platform_settings (setting_key,setting_value) VALUES ("company_name",:value) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute(['value'=>$companyName]);$this->db->prepare('UPDATE platform_super_admins SET totp_enabled=1 WHERE id=:id AND totp_enabled=0')->execute(['id'=>$pendingId]);unset($_SESSION['pending_super_admin_setup_id'],$_SESSION['pending_platform_company_name']);session_regenerate_id(true);$_SESSION['_csrf_token']=bin2hex(random_bytes(32));$_SESSION['_flash_success']='Super Admin security setup complete. Sign in with your password and authenticator code.';$this->redirect('/super-admin/login');}
        $setupKey=(string)(getenv('PLATFORM_SUPERADMIN_SETUP_KEY')?:'');$provided=(string)($_POST['setup_key']??'');
        if($setupKey===''||!hash_equals($setupKey,$provided)){$this->setupError('The one-time setup key is incorrect.');return;}
        $existing=$this->adminRecord();if($existing&&(int)$existing['totp_enabled']===1){$this->redirect('/super-admin/login');}
        $password=(string)($_POST['password']??'');$confirm=(string)($_POST['password_confirmation']??'');$companyName=trim((string)($_POST['company_name']??''));
        if(strlen($password)<14||strlen($password)>200||!hash_equals($password,$confirm)||mb_strlen($companyName)<2||mb_strlen($companyName)>190){$this->render('auth/super-admin-setup',['step'=>'password','email'=>self::EMAIL,'companyName'=>$companyName?:'Antiza','error'=>'Enter a company name and use a password of at least 14 characters, then confirm it exactly.']);return;}
        $secret=Totp::newSecret();$encrypted=CredentialVault::encrypt(['totp_secret'=>$secret]);
        try{if($existing){$this->db->prepare('UPDATE platform_super_admins SET password_hash=:password,totp_secret_encrypted=:secret,failed_attempts=0,locked_until=NULL WHERE id=:id AND totp_enabled=0')->execute(['password'=>password_hash($password,PASSWORD_DEFAULT),'secret'=>$encrypted,'id'=>$existing['id']]);$id=(int)$existing['id'];}else{$insert=$this->db->prepare('INSERT INTO platform_super_admins (email,password_hash,totp_secret_encrypted) VALUES (:email,:password,:secret)');$insert->execute(['email'=>self::EMAIL,'password'=>password_hash($password,PASSWORD_DEFAULT),'secret'=>$encrypted]);$id=(int)$this->db->lastInsertId();}session_regenerate_id(true);unset($_SESSION['user_id'],$_SESSION['active_business_id']);$_SESSION['pending_super_admin_setup_id']=$id;$_SESSION['pending_platform_company_name']=$companyName;$_SESSION['_csrf_token']=bin2hex(random_bytes(32));$this->render('auth/super-admin-setup',['step'=>'totp','email'=>self::EMAIL,'secret'=>$secret,'otpauth'=>Totp::uri(self::EMAIL,$secret),'companyName'=>$companyName,'error'=>null]);}catch(Throwable $error){if((string)$error->getCode()==='23000'){$this->redirect('/super-admin/login');}throw $error;}
    }

    public function logout(): void
    {
        if(!Csrf::valid($_POST['_csrf_token']??null)){http_response_code(419);Response::html('Session expired. Please sign in again.',419);return;}
        unset($_SESSION['super_admin_id'],$_SESSION['super_admin_email'],$_SESSION['pending_super_admin_setup_id']);session_regenerate_id(true);$_SESSION['_csrf_token']=bin2hex(random_bytes(32));$this->redirect('/super-admin/login');
    }

    private function validAdminSession(): bool
    {
        $id=filter_var($_SESSION['super_admin_id']??null,FILTER_VALIDATE_INT);if($id===false||$id===null)return false;$q=$this->db->prepare('SELECT id FROM platform_super_admins WHERE id=:id AND email=:email AND totp_enabled=1 LIMIT 1');$q->execute(['id'=>$id,'email'=>self::EMAIL]);if(!$q->fetchColumn()){unset($_SESSION['super_admin_id'],$_SESSION['super_admin_email']);return false;}return true;
    }

    private function platformCompanyName(): string
    {
        $query = $this->db->prepare('SELECT setting_value FROM platform_settings WHERE setting_key="company_name" LIMIT 1');
        $query->execute();
        $name = $query->fetchColumn();
        return is_string($name) && trim($name) !== '' ? $name : 'Antiza';
    }
    private function adminExists(): bool {$q=$this->db->prepare('SELECT 1 FROM platform_super_admins WHERE email=:email LIMIT 1');$q->execute(['email'=>self::EMAIL]);return(bool)$q->fetchColumn();}
    private function adminRecord(): ?array {$q=$this->db->prepare('SELECT * FROM platform_super_admins WHERE email=:email LIMIT 1');$q->execute(['email'=>self::EMAIL]);$row=$q->fetch();return$row?:null;}
    private function pendingAdmin(int $id): ?array {$q=$this->db->prepare('SELECT * FROM platform_super_admins WHERE id=:id AND email=:email AND totp_enabled=0 LIMIT 1');$q->execute(['id'=>$id,'email'=>self::EMAIL]);$r=$q->fetch();return$r?:null;}
    private function secretFrom(array $admin): string {$data=CredentialVault::decrypt((string)$admin['totp_secret_encrypted']);return(string)($data['totp_secret']??'');}
    private function recordFailedAttempt(int $id,int $failed): void {$next=$failed+1;$this->db->prepare('UPDATE platform_super_admins SET failed_attempts=:attempts,locked_until=IF(:lock_attempts>=5,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),locked_until) WHERE id=:id')->execute(['attempts'=>$next,'lock_attempts'=>$next,'id'=>$id]);}
    private function failedLogin(?int $id): void {if($id!==null)$this->recordFailedAttempt($id,0);$this->genericLoginError();}
    private function genericLoginError(): never {usleep(250000);$this->render('auth/super-admin-login',['error'=>'Email, password, or authenticator code is incorrect.']);exit;}
    private function setupError(string $message): never {$this->render('auth/super-admin-setup',['step'=>'password','email'=>self::EMAIL,'error'=>$message]);exit;}
}
