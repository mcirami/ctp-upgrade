<?php
namespace Illuminate\Support\Facades {
    class Cache {
        public static array $values = [];
        public static bool $broken = false;
        public static function store($name) { if (self::$broken) throw new \RuntimeException('cache unavailable'); return new self; }
        public function lock($key, $seconds) { return $this; }
        public function block($seconds, $callback) { return $callback(); }
        public function get($key) { return self::$values[$key] ?? null; }
        public function put($key, $value, $ttl) { self::$values[$key] = $value; }
        public function add($key, $value, $ttl) { if (isset(self::$values[$key])) return false; self::$values[$key] = $value; return true; }
    }
    class Http {
        public static array $result = [];
        public static bool $broken = false;
        public static int $calls = 0;
        public static function asForm() { return new self; }
        public function timeout($seconds) { return $this; }
        public function post($url, $body) { self::$calls++; if (self::$broken) throw new \RuntimeException('verification unavailable'); if ($url !== 'https://challenges.cloudflare.com/turnstile/v0/siteverify' || ($body['secret'] ?? '') !== 'fixture-secret') throw new \RuntimeException('Wrong verification request'); return $this; }
        public function successful() { return true; }
        public function json() { return self::$result; }
    }
}
namespace LeadMax\TrackYourStats\Database {
    class DatabaseConnection { public static function getInstance(){return $GLOBALS['signup_db'];} }
    class FakeDB {
        public array $inserts = [];
        public bool $existing = false;
        public function prepare($sql){return new FakeStatement($sql,$this);}
        public function lastInsertId(){return '500001';}
    }
    class FakeStatement {
        public array $params = [];
        public function __construct(public string $sql, public FakeDB $db){}
        public function bindParam($name, &$value){$this->params[$name] = &$value;}
        public function execute(){if(str_contains($this->sql,'INSERT INTO rep'))$this->db->inserts[]=array_map(fn($v)=>$v,$this->params);return true;}
        public function rowCount(){return $this->db->existing ? 1 : 0;}
        public function fetchAll($mode){return [];}
    }
}
namespace LeadMax\TrackYourStats\User { class Create { public static function activateAffiliate(...$args){throw new \RuntimeException('Public signup attempted activation');} } }
namespace {
    function config($key,$default=null){return $GLOBALS['signup_config'][$key]??$default;}
    $root = $argv[1] ?? dirname(__DIR__,2);
    require $root.'/src/User/SignupProtection.php';
    require $root.'/src/User/AffiliateSignUp.php';
    use LeadMax\TrackYourStats\User\AffiliateSignUp;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\Http;
    $count=0;
    function resetSignup():void {
        $GLOBALS['signup_config']=['signup.enabled'=>true,'signup.site_key'=>'fixture-site','signup.secret_key'=>'fixture-secret','signup.hostnames'=>['stats.moneylovers.com']];
        $GLOBALS['signup_db']=new \LeadMax\TrackYourStats\Database\FakeDB;
        Cache::$values=[];Cache::$broken=false;Http::$broken=false;Http::$calls=0;
        Http::$result=['success'=>true,'hostname'=>'stats.moneylovers.com','action'=>'affiliate_signup'];
        $_SERVER=['REQUEST_METHOD'=>'POST','REMOTE_ADDR'=>'192.0.2.10','HTTP_HOST'=>'stats.moneylovers.com'];
        $_POST=['signup_token'=>str_repeat('a',64),'website'=>'','cf-turnstile-response'=>'fixture-human-token','tys_first_name'=>'Example','tys_last_name'=>'Person','tys_username'=>'example-person','tys_email'=>'person@example.com','tys_password'=>'Example-Password-123','tys_confirm_password'=>'Example-Password-123'];
        $_SESSION=['signup_forms'=>[str_repeat('a',64)=>time()-10]];
    }
    function expectSignup(string $label,callable $mutate,string $expected):void {
        resetSignup();$mutate();$signup=new AffiliateSignUp;
        if($signup->getResult()!==$expected)throw new \RuntimeException($label.': expected '.$expected.' got '.$signup->getResult());
        if($expected!=='SUCCESS'&&$GLOBALS['signup_db']->inserts)throw new \RuntimeException($label.': rejected request wrote an account');
        if($expected==='SUCCESS') {
            $rows=$GLOBALS['signup_db']->inserts;
            if(count($rows)!==1||(int)$rows[0][':status']!==0||(int)$rows[0][':mid']!==1)throw new \RuntimeException($label.': account was not pending under root approval');
        }
        $GLOBALS['count']++;
    }
    expectSignup('network closed',fn()=> $GLOBALS['signup_config']['signup.enabled']=false,'REGISTRATION_CLOSED');
    expectSignup('closed despite manager/status fields',function(){$GLOBALS['signup_config']['signup.enabled']=false;$_POST['mid']='2';$_POST['status']='1';},'REGISTRATION_CLOSED');
    expectSignup('missing secret',fn()=> $GLOBALS['signup_config']['signup.secret_key']='','SIGNUP_UNAVAILABLE');
    expectSignup('wrong method',fn()=> $_SERVER['REQUEST_METHOD']='GET','INVALID_REQUEST');
    expectSignup('wrong host',fn()=> $_SERVER['HTTP_HOST']='tracking.example.com','INVALID_REQUEST');
    expectSignup('invalid IP',fn()=> $_SERVER['REMOTE_ADDR']='not-an-ip','INVALID_REQUEST');
    expectSignup('missing form nonce',function(){unset($_POST['signup_token']);},'INVALID_REQUEST');
    expectSignup('expired form nonce',fn()=> $_SESSION['signup_forms'][str_repeat('a',64)]=time()-3601,'INVALID_REQUEST');
    expectSignup('too-fast submission',fn()=> $_SESSION['signup_forms'][str_repeat('a',64)]=time(),'INVALID_REQUEST');
    expectSignup('honeypot populated',fn()=> $_POST['website']='https://bot.example','HUMAN_CHECK_FAILED');
    expectSignup('array input',fn()=> $_POST['tys_username']=['bad'],'INVALID_REQUEST');
    expectSignup('oversized password',fn()=> $_POST['tys_password']=str_repeat('x',73),'INVALID_REQUEST');
    expectSignup('HTML in applicant data',fn()=> $_POST['tys_first_name']='<img src=x onerror=alert(1)>','INVALID_REQUEST');
    expectSignup('attribute markup in applicant data',fn()=> $_POST['tys_first_name']='Example" autofocus onfocus=alert(1)','INVALID_REQUEST');
    expectSignup('missing human token',function(){unset($_POST['cf-turnstile-response']);},'HUMAN_CHECK_FAILED');
    expectSignup('oversized human token',fn()=> $_POST['cf-turnstile-response']=str_repeat('x',2049),'HUMAN_CHECK_FAILED');
    expectSignup('invalid human token',fn()=> Http::$result=['success'=>false],'HUMAN_CHECK_FAILED');
    expectSignup('wrong verified hostname',fn()=> Http::$result['hostname']='other.example','HUMAN_CHECK_FAILED');
    expectSignup('wrong verified action',fn()=> Http::$result['action']='contact','HUMAN_CHECK_FAILED');
    expectSignup('verification outage',fn()=> Http::$broken=true,'SIGNUP_UNAVAILABLE');
    expectSignup('cache outage',fn()=> Cache::$broken=true,'SIGNUP_UNAVAILABLE');
    expectSignup('IP limit',fn()=> Cache::$values['signup:rate:ip:'.hash('sha256','192.0.2.10')]=['count'=>10,'until'=>time()+900],'RATE_LIMITED');
    expectSignup('network application limit',fn()=> Cache::$values['signup:rate:verified-applications']=['count'=>60,'until'=>time()+3600],'RATE_LIMITED');
    expectSignup('invalid required fields',fn()=> $_POST['tys_email']='invalid','INVALID_EMAIL');
    expectSignup('existing account',fn()=> $GLOBALS['signup_db']->existing=true,'USERNAME_OR_EMAIL_EXISTS');
    expectSignup('valid application',fn()=> null,'SUCCESS');
    expectSignup('submitted activation and role ignored',function(){$_POST['mid']='2';$_POST['status']='1';$_POST['is_god']='1';},'SUCCESS');
    resetSignup();$signup=new AffiliateSignUp;$second=new AffiliateSignUp;if($second->getResult()!=='INVALID_REQUEST'||count($GLOBALS['signup_db']->inserts)!==1||Http::$calls!==1)throw new \RuntimeException('Form replay permitted');$count++;
    resetSignup();$signup=new AffiliateSignUp;$_POST['signup_token']=str_repeat('b',64);$_SESSION['signup_forms'][str_repeat('b',64)]=time()-10;$second=new AffiliateSignUp;if($second->getResult()!=='HUMAN_CHECK_FAILED'||count($GLOBALS['signup_db']->inserts)!==1)throw new \RuntimeException('Human token replay permitted');$count++;
    resetSignup();$signup=(new \ReflectionClass(AffiliateSignUp::class))->newInstanceWithoutConstructor();if($signup->registerUser()!==false||$GLOBALS['signup_db']->inserts)throw new \RuntimeException('Direct registration bypass permitted');$count++;
    echo 'Passed '.$count." signup protection cases\n";
}
