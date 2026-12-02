<?php
declare(strict_types=1);

namespace App\Common;

use App\Common\Encoder;
use App\Server\Settings\SettingServer;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Guzzle\ClientFactory;

use Hyperf\Contract\ConfigInterface;
use Hyperf\Cache\CacheManager;
use Hyperf\Contract\ContainerInterface;

use Hyperf\Context\Context;
use Psr\Http\Message\ServerRequestInterface;
use Hyperf\Config\Annotation\Value;

class Util
{

    #[Inject()]
    protected ClientFactory $clientFactory;
    
    #[Inject()]
    protected ServerRequestInterface $request;

    #[Inject()]
    protected CacheManager $cache;

    #[Inject()]
    protected ConfigInterface $config;

    #[Inject]
    protected ContainerInterface $container;
    
    #[Value("secretkey")]
    public static $secretkey;

    public function getEncoder(){
        return $this->container->get(Encoder::class);
    }

    public function getSettings(){
        return $this->container->get(SettingServer::class);
    }


    public function uniacidEncode($uniacid)
    {   
        return $this->getEncoder()->encode($uniacid);
    }

    public function uniacidDecode($str)
    {   
        return $this->getEncoder()->decode($str);
    }

    /**
     * 分享参数
     */
    public function structShareData($uniacid,$options) : array
    {   
        $appset = settingServer::getSet($uniacid,'appset');
        $path = $options['path'] ? $options['path'] : '';
        if(!empty($path) && !empty($options['query'])){
            $path .= '?'.$options['query'];
        }
        $data = [
            'title' => !empty($options['title']) ? $options['title'] : ($appset['sharetitle'] ?? '分享标题'),
            'desc' => !empty($options['desc']) ? $options['desc'] : ($appset['sharedesc'] ?? '分享描述'),
            'imageUrl' => !empty($options['img']) ? $options['img'] : ($appset['shareimg_url'] ?? ''),
            'query' => $options['query'] ?? '',
            'path' => $path,
        ];
        if(!empty($options['link'])){
            $data['link'] = $options['link'];
        }else{
            $data['link'] = $this->appH5Url($uniacid,'',$options['path'].'?'.$data['query']);
        }
        return $data;
    }


    /**
     * 获取客户端信息
     */
    public function getIp()
    {
        $clientIp = '127.0.0.1';
        if(Context::has(ServerRequestInterface::class)){
            $forwardedFor = $this->request->getHeaderLine('X-Forwarded-For');
            if ($forwardedFor) {
                $ips = explode(',', $forwardedFor);
                $clientIp = trim($ips[0]);
            } else {
                $realIp = $this->request->getHeaderLine('X-Real-IP');
                if ($realIp) {
                    $clientIp = $realIp;
                } else {
                    $clientIp = $this->request->getServerParams()['remote_addr'] ?? '127.0.0.1';
                }
            }
        }
        return $clientIp;
    }



    /**
     * 聚合链接二维码的入口
     * 用来生成聚合二维码链接
     * @param $uniacid
     * @param $controller 控制器，不带后面的platid，例：/merge/muchpay
     * @param $query 跳转的路径和参数
     * 为什么不用固定的/merge/muchpay，因为可能有其他的入口/merge/index、/merge/shopinfo等
     */
    public function ctrH5Url($uniacid,$controller='',$query='')
    {
        $controller = rtrim($controller,'/');
        $action = $this->getEncoder()->encode($uniacid);
        return $this->h5UrlIn('',$query,$controller.'/'.$action);
    }

    /**
     * 用在后端生成前端入口链接
     * 生成app入口的h5页面链接
     * @param $uniacid
     * @param $path #后面的路径和参数
     * @param $query 301跳转携带的路径和参数
     */
    public function appH5Url($uniacid,$path='',$query='')
    {
        $action = $this->getEncoder()->encode($uniacid);
        return $this->h5UrlIn($path,$query,'/app/'.$action);
    }

    
    /**
     * 统一生成h5链接
     * @param $uniacid
     * @param $path #后面的路径和参数
     * @param $query 拦截后301跳转携带的路径和参数
     * @param $controller 对应的控制器，/app/xxx、/merge/muchpay/xxx
     */
    private function h5UrlIn($path='',$query='',$controller='')
    {
        $urlinfo = $this->requestUrl();

        $url = $urlinfo['uri'].$controller;
        if(!empty($query)){
            $url .= '?query='. base64_encode($query);
        }
        if(!empty($path)){
            $url .= '#'. $path;
        }
        return $url;
    }


    public function webUrl($path='')
    {
        $url = $this->requestUrl();
        return $url['uri'].'/web'. $path;
    }

    public function appApiUrl($path='')
    {
        $url = $this->requestUrl();
        return $url['uri']. $path;
    }

    /**
     * 请求url
     * 不能用gethost、getScheme，否则取到的是127.0.0.1
     * 这里要解决没有request的情况
     */
    public function requestUrl()
    {
        if(Context::has(ServerRequestInterface::class)){
            $host = $this->request->getHeaderLine('X-Forwarded-Host') ?: $this->request->getHeaderLine('host');
            // 从 X-Forwarded-Proto 获取真实协议
            $scheme = $this->request->getHeaderLine('X-Forwarded-Proto') ?: 'http';
            $scheme = strtolower($scheme) === 'https' ? 'https' : 'http';
            $uri = $this->request->getUri();
            
            $query = $uri->getQuery();
            $path = $uri->getPath();
    
            $fullurl = $scheme . '://' . $host;
            if(!empty($path)){
                $fullurl .= $path;
            }
            if(!empty($query)){
                $fullurl .= '?'.$query;
            }
            
            return [
                'host' => $host,
                'scheme' => $scheme,
                'uri' => $scheme . '://' . $host,
                'query' => $query,
                'path' => $path,
                'fullurl' => $fullurl,
            ];

        }else{
            $set = $this->getSettings()->getSettings(0,'siteset');
            $h5url = !empty($set['h5url']) ? $set['h5url'] : '';
            if(!empty($h5url)){
                $urlParts = parse_url($h5url);
                $host = $urlParts['host'] ?? '';
                $scheme = $urlParts['scheme'] ?? '';
            }else{
                $host = '';
                $scheme = '';
            }
            return [
                'host' => $host,
                'scheme' => $scheme,
                'uri' => $h5url,
                'query' => '',
                'path' => '',
                'fullurl' => $h5url,
            ];
        }
    }
    
    
    /**
     * @param string $url
     * @param array $data
     */
    public function httpGet(string $url,$data=[],$headers=[],$auth=[]){
        $options = [];
        if($headers){
            $options['headers'] = $headers;
        }
        if($auth){
            $options['auth'] = $auth;
        }
        if(!empty($data['isjson']) || !empty($data['json'])){
            $options['json'] = $data['data'] ?? $data['json'];
        }elseif(!empty($data['isbody']) || !empty($data['body'])){
            $options['body'] = $data['body'] ?? $data['data'];
        }elseif(!empty($data['ismulti'])){
            $options['multipart'] = $data['data'] ?? $data['data'];
        }elseif(!empty($data)){
            $options['query'] = $data['data'];
        }
        $rs = $this->http('get',$url,$options);
        return $rs;
    }


    /**
     * @param string $url
     * @param array $data
     */
    public function httpPost(string $url,$data,$headers=[],$auth=[]){
        $options = [];
        if(!empty($headers)){
            $options['headers'] = $headers;
        }
        if($auth){
            $options['auth'] = $auth;
        }
        if(!empty($data['isjson']) || !empty($data['json'])){
            $options['json'] = !empty($data['json']) ? $data['json'] : $data['data'];
        }elseif(!empty($data['isbody']) || !empty($data['body'])){
            $options['body'] = !empty($data['body']) ? $data['body'] : $data['data'];
        }elseif(!empty($data['ismulti'])){
            $options['multipart'] = $data['data'];
        }else{
            $options['form_params'] = $data['data'];
        }
        $rs = $this->http('post',$url,$options);
        return $rs;
    }

    /**
     * @param Array $options
     * @param string $url
     * @param string $type
     * @return mixed
     */
    public function http(string $type,string $url,Array $options) : Array{
        try { 
            $client = $this->clientFactory->create([
                'debug' => false,
            ]);
            if(strtolower($type) == 'get'){
                $response = $client->get($url,$options);
            }elseif(strtolower($type) == 'post'){
                $response = $client->post($url,$options);
            }elseif(strtolower($type) == 'put'){
                $response = $client->put($url,$options);
            }
            return [
                'status' => true,
                'content' => $response->getBody()->getContents(),
                'header' => $response->getHeaders(),
            ];
        } catch (\GuzzleHttp\Exception\RequestException $e) {
            return [
                'status' => false,
                'content' => $e->getResponse()->getBody()->getContents(),
                'message' => $e->getMessage(),
            ];
        }
    }


    /**
     * 清理缓存
     * @param string $key
     * @param $name 缓存实例名，不传使用默认的
     */
    public function deleteCache(int|string $uniacid,string $key){
        $driver = $this->cache->getDriver();
        return $driver->delete(CACHE_PREFIX.$uniacid.':'.$key);
    }


    /**
     * 查询缓存
     * @param string $key
     * @param $name 缓存实例名，不传使用默认的
     */
    public function getCache(int|string $uniacid,string $key){
        $driver = $this->cache->getDriver();
        return $driver->get(CACHE_PREFIX.$uniacid.':'.$key);
    }

    /**
     * 查询缓存
     * @param string $key
     * @param $name 缓存实例名，不传使用默认的
     */
    public function setCache(int|string $uniacid,string $key,$value,$ttl){

        //$config = $this->config->get('cache');
        //var_dump($config);
        $driver = $this->cache->getDriver();
        return $driver->set(CACHE_PREFIX.$uniacid.':'.$key,$value,$ttl);
    }

    /**
     * 清空指定前缀缓存
     * 例清理应用所有缓存：$uniacid.':'
     */
    public function clearCache(string $key){
        $driver = $this->cache->getDriver();
        return $driver->clearPrefix($key);
    }
    


    public static function tomedia($uniacid,$path,$pre='',$usetype=null): string
    {   
        if(empty($path) || !is_string($path)){
            return '';
        }
        $uniacid = $uniacid > 0 ? $uniacid : 0;
        if($uniacid > 0 ){
            $appConfig = settingServer::getSet($uniacid,'appset');
            $oss = is_array($appConfig['oss'] ?? null) ? $appConfig['oss'] : [];
            $useApp = $usetype === 1;
            if($usetype === null){
                $useApp = array_key_exists('use_own_cos', $oss)
                    ? !empty($oss['use_own_cos'])
                    : !empty($oss['status']);
            }
            if(!$useApp || empty($oss['status'])){
                $config = settingServer::getSet(0,'siteset');
            }else{
                $config = $appConfig;
            }
        }else{
            $config = settingServer::getSet(0,'siteset');
        }

        $t = strtolower($path);
        if ((substr($t, 0, 7) == 'http://') || (substr($t, 0, 8) == 'https://') || (substr($t, 0, 2) == '//')) {
            return $path;
        }

        $url = '';

        if(!empty($pre) || empty($config['oss'])){
            $url = $pre;
        }elseif($config['oss']['status'] == 0){
            $url = $config['oss']['uri'] ? $config['oss']['uri'] : '';
        }elseif($config['oss']['status'] == 1){
            $url = $config['oss']['aliurl'] ? $config['oss']['aliurl'] : '';
        }elseif($config['oss']['status'] == 2){
            $url = '';
        }elseif($config['oss']['status'] == 3){
            $url = $config['oss']['tenurl'] ? $config['oss']['tenurl'] : '';
        }
        return $url.$path;
    }

    
    /**
     * 格式化时间
     */
    public static function formatTime(string|int $time){
        $timestamp = is_string($time) ? strtotime($time) : $time;
        if ($timestamp === false) {
            return '';
        }
    
        $now = time();
        $diff = $now - $timestamp;
    
        // 未来时间处理
        if ($diff < 0) {
            $diff = abs($diff);
            if ($diff < 60) {
                return $diff . '秒后';
            } elseif ($diff < 3600) {
                return floor($diff / 60) . '分钟后';
            } elseif ($diff < 86400) {
                return floor($diff / 3600) . '小时后';
            } elseif ($diff < 2592000) {
                return floor($diff / 86400) . '天后';
            } else {
                return date('Y-m-d H:i:s', $timestamp);
            }
        }
    
        // 过去时间处理
        if ($diff < 60) {
            return '刚刚';
        } elseif ($diff < 3600) {
            return floor($diff / 60) . '分钟前';
        } elseif ($diff < 86400) {
            return floor($diff / 3600) . '小时前';
        } elseif ($diff < 2592000) { // 30天内
            return floor($diff / 86400) . '天前';
        } elseif ($diff < 31536000) { // 1年内
            return floor($diff / 2592000) . '个月前';
        } else {
            return floor($diff / 31536000) . '年前';
        }
    }

    /**
     * Generate a random string.
     *
     * @param int $length Length of the string to generate.
     * @param int $type 1数字 2小写字母 3大写字母 其他混合
     * @return string Generated random string.
     */
    public static function generateRandomString(int $length,$type=0): string
    {
        if($type == 1){
            $characters = '0123456789';
        }elseif($type == 2){
            $characters = 'abcdefghijklmnopqrstuvwxyz';
        }elseif($type == 3){
            $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        }else{
            $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        }
        $charactersLength = strlen($characters);
        $randomString = '';

        for ($i = 0; $i < $length; $i++) {
            $randomString .= $characters[random_int(0, $charactersLength - 1)];
        }

        return $randomString;
    }


	static function checktel($tel){
		if(
            preg_match("/^1[3456789]{1}\d{9}$/",$tel) 
            || preg_match("/^0[3|4|5|6|7|8|9]\d{8}$/",$tel) 
            || preg_match("/^([5|6|8|9])\d{7}$/",$tel) 
            || preg_match("/^9[0-9]{9}$/",$tel) 
            || preg_match("/^[6]([8|6])\d{5}$/",$tel) 
        ){
		    return true;
		}
		return false;
	}


    /**
     * 将详情里的图片转真实地址
     */
	static function structDetail($uniacid,$content){
		if(empty($content) || !is_string($content)){
            return $content;
        }
        return preg_replace_callback('/<img[^>]+>/i', function($matches) use($uniacid) {
            $imgTag = $matches[0];
            $pair = ['atype' => null, 'asrc' => null]; // 固定1对1结构
            
            // 1. 提取data-atype（存在则赋值）
            if (preg_match('/data-atype="([^"]*)"/i', $imgTag, $atypeMatch)) {
                $pair['atype'] = $atypeMatch[1];
            }
            
            // 2. 提取data-asrc（存在则赋值并替换src）
            if (preg_match('/data-asrc="([^"]*)"/i', $imgTag, $asrcMatch)) {

                $data_atype = !empty($pair['atype']) ? $pair['atype'] : 0;
                $url = self::tomedia($data_atype == 1 ? 0 : $uniacid,$asrcMatch[1]);
                
                $pair['asrc'] = $asrcMatch[1];
                $imgTag = preg_replace('/src="[^"]*"/i', 'src="' . $url . '"', $imgTag);
            }
            
            // 3. 移除两个自定义属性
            $imgTag = preg_replace('/\s+data-(atype|asrc)="[^"]*"/i', '', $imgTag);
            
            // 4. 存入1对1关联数据（即使某个属性为空，也保留完整结构）
            $imagePairs[] = $pair;  
            return $imgTag;
            
        }, $content);
	}


	static function getPlatefrom($from){
		$platefrom = 'unknow';
        if($from == 'mp-weixin'){
            $platefrom = '微信小程序';
        }elseif($from == 'mp-alipay'){
            $platefrom = '支付宝小程序';
        }elseif($from == 'h5' || $from == 'web'){
            $platefrom = '手机网页';
        }elseif($from == 'wxh5'){
            $platefrom = '微信h5';
        }elseif($from == 'mp-toutiao'){
            $platefrom = '抖音小程序';
        }
        return $platefrom;
	}
    

    /**
     * 解密函数
     */
    public static function decrypt($ciphertext,$password='') {
        if(empty($ciphertext)){
            return false;
        }
        if(empty($password)){
            $password = self::$secretkey;
        }
        // 解码Base64
        $ciphertext = base64_decode($ciphertext);
        $salt = substr($ciphertext, 8, 8);
        $ciphertext = substr($ciphertext, 16);
        
        // 使用OpenSSL兼容的密钥派生函数
        $keyIV = self::OpenSSLKDF($password, $salt, 32, 16);
        $key = $keyIV['key'];
        $iv = $keyIV['iv'];
        // 解密
        $decrypted = openssl_decrypt(
            $ciphertext,
            'aes-256-cbc',
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );
        
        if ($decrypted === false) {
            // 获取错误信息
            $errors = [];
            while ($msg = openssl_error_string()) {
                $errors[] = $msg;
            }
            //throw new RuntimeException('解密失败: ' . implode('; ', $errors));
        }
        return $decrypted;
    }
    
    /**
     * 加密
     */
    public static function encrypt($plaintext,$password = '') {
        if(empty($plaintext)){
            return false;
        }
        if(empty($password)){
            $password = self::$secretkey;
        }
        // 生成随机盐值
        $salt = openssl_random_pseudo_bytes(8);
        // 使用OpenSSL兼容的密钥派生函数
        $keyIV = self::OpenSSLKDF($password, $salt, 32, 16);
        $key = $keyIV['key'];
        $iv = $keyIV['iv'];
        // 加密
        $ciphertext = openssl_encrypt(
            $plaintext,
            'aes-256-cbc',
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );
        // 拼接格式：Salted__ + 盐值 + 密文
        $encrypted = "Salted__" . $salt . $ciphertext;
        // Base64编码
        return base64_encode($encrypted);
    }


    static function OpenSSLKDF($password, $salt, $keyLength, $ivLength) {
        $key = '';
        $iv = '';
        $preHash = '';
        while (strlen($key) < $keyLength || strlen($iv) < $ivLength) {
            $preHash = hash('sha256', $preHash . $password . $salt, true);
            $key .= $preHash;
            
            if (strlen($key) >= $keyLength) {
                // 提取IV
                $iv = substr($preHash, $keyLength - strlen($key));
                if (strlen($iv) > $ivLength) {
                    $iv = substr($iv, 0, $ivLength);
                }
            }
        }
        return [
            'key' => substr($key, 0, $keyLength),
            'iv' => substr($iv, 0, $ivLength)
        ];
    }

    /**
     * 格式化数字
     */
    static function formatNumber($number) {
        if(empty($number)){
            return 0;
        }
        $number = (float) $number;
        if ( abs($number) >= 10000) {
            $value = $number / 10000;
            return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . '万';
        }
        return number_format($number);
    }

    static function array2xml($arr, $level = 1) {
        $s = $level == 1 ? "<xml>" : '';
        foreach ($arr as $k => $v) {
            if (is_numeric($k)) {
                $k = $v['TagName'];
                unset($v['TagName']);
            }
            if (!is_array($v)) {
                $s .= "<{$k}>" . (!is_numeric($v) ? '<![CDATA[' : '') . $v . (!is_numeric($v) ? ']]>' : '') . "</{$k}>";
            } else {
                $s .= "<{$k}>" . self::array2xml($v, $level + 1) . "</{$k}>";
            }
        }
        $s = preg_replace("/([\x01-\x08\x0b-\x0c\x0e-\x1f])+/", ' ', $s);
        return $level == 1 ? $s . "</xml>" : $s;
    }
    
    static function xml2array($xml) {
        if (empty($xml)) {
            return array();
        }
        $res = array();
        $xmlobj = self::isimplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        if($xmlobj instanceof \SimpleXMLElement) {
            $res = json_decode(json_encode($xmlobj), true);
            if (is_array($res)) {
                return $res;
            } else {
                return '';
            }
        } else {
            return $res;
        }
    }

    static function isimplexml_load_string($string, $class_name = 'SimpleXMLElement', $options = 0, $ns = '', $is_prefix = false) {
        libxml_set_external_entity_loader(function () {
            return false;
        });
        if (preg_match('/(\<\!DOCTYPE|\<\!ENTITY)/i', $string)) {
            return false;
        }
        return simplexml_load_string($string, $class_name, $options, $ns, $is_prefix);
    }



}
