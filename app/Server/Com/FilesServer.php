<?php

declare(strict_types = 1);

namespace App\Server\Com;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Annotation\Avalidate;

use App\Model\File\File as Files;
use App\Model\File\Filesort;

use App\Server\Remote\AliServer;
use App\Server\Remote\TenServer;
use App\Server\Settings\SettingServer;
use App\Server\Site\AdminServer;

use App\Common\StatusCode;
use App\Common\Util;

use Hyperf\HttpMessage\Upload\UploadedFile;

class FilesServer
{

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected AdminServer $adminServer;

    #[Inject()]
    protected StorageUsageServer $storageUsageServer;

    #[Inject()]
    protected Util $Util;

    public $apsort = [
        ['name'=>'用户头像','key'=>'headimg'],
        ['name'=>'订单数据','key'=>'order'],
        ['name'=>'店铺图片','key'=>'shopimg'],
    ];

    
    /**
     * 修改文件分类
     */
    public function changeSort($adminid,$uniacid,$id,$sortid){
        $this->checkAuth($adminid,$uniacid);
        $file = $this->getFile($uniacid,$id);
        if(!$file['id']){
            statusCode::ERR('文件不存在');
        }
        if($file['uniacid'] != $uniacid){
            statusCode::ERR('无权限处理');
        }
        Files::where('uniacid',$uniacid)->where('id',$id)->update(['sortid'=>$sortid]);
        return [];
    }


    /**
     * 删除文件
     */
    #[Avalidate(rules:[
        ['name' => 'id','key' =>0, 'rule' => 'integer','message'=>'id不正确'],
    ])]
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "files:#{id}")]
    public function delete($adminid,$uniacid,$id){

        if(!empty($adminid)){
            $this->checkAuth($adminid,$uniacid);
        }

        $file = $this->getFile($uniacid,$id);
        if(!$file['id']){
            statusCode::ERR('文件不存在');
        }
        if($file['uniacid'] != $uniacid){
            statusCode::ERR('无权限处理');
        }
        $local = BASE_PATH . $file['path'];
        if(is_file($local)){
            unlink($local);
        }

        if($file['usetype'] == 1){
            $tar_uniacid = $uniacid;
            $config = $this->settingServer->getSet($uniacid,'appset');
        }else{
            $tar_uniacid = 0;
            $config = $this->settingServer->getSet(0,'siteset');
        }

        // 删除阿里云文件
        if($config['oss']['status'] == 1){
            AliServer::delete($tar_uniacid,$file['path']);
        }elseif($config['oss']['status'] == 3){
            TenServer::delete($tar_uniacid,$file['path']);
        }

        $rs = Files::where('id',$file['id'])->delete();

        if($rs && $file['uniacid'] > 0){
            $this->storageUsageServer->removeFileUsage(
                intval($uniacid),
                intval($file['usetype'] ?? 0),
                intval($file['size'] ?? 0)
            );
        }
        return [];
    }

    /**
     * 查询文件
     */
    #[Avalidate(rules:[
        ['name' => 'id','key' =>0, 'rule' => 'integer','message'=>'id不正确'],
    ])]
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:files:#{id}",ttl:86400)]
    public function getFile($uniacid,$id){
        $file = Files::find($id);
        if(!empty($file['id'])){
            return $file->toArray();
        }
        return false;
    }

    /**
     * 通过filekey获取文件信息
     * @param $path filekey
     * @return array
     */
    public function getFileByPath($path){
        $file = Files::where('filekey',md5($path))->first();
        if(!empty($file['id'])){
            return $file->toArray();
        }
        return false;
    }


    /**
     * 文件列表
     * 
     */
    public function getImagesList($adminid,$uniacid,$all){

        $this->checkAuth($adminid,$uniacid);
        $data = [
            'page' => !empty($all['pagenum']) ? intval($all['pagenum']) : 1,
            'num' => !empty($all['pagesize']) ? intval($all['pagesize']) : 24,
            'sortid' => !empty($all['sortid']) ? $all['sortid'] : 0,
            'type' => !empty($all['type']) ? $all['type'] : 'image',
            'uniacid' => $uniacid,
            'ufrom' => !empty($all['client']) ? $all['client'] : 0,
        ];
        $query = Files::where('uniacid',$uniacid)->orderBy('created_at', 'desc');
        if (!empty($data['name'])){
            $query->where('name', $data['name']);
        }
        
        if ($data['type'] == 1 || $data['type'] == 'image'){
            $query->where('type', 0);
        }
        if ($data['type'] == 2 || $data['type'] == 'video'){
            $query->where('type', 1);
        }
        if ($data['type'] == 3 || $data['type'] == 'voice'){
            $query->where('type', 2);
        }
        if ($data['type'] == 4 || $data['type'] == 'other'){
            $query->where('type', 3);
        }
        if ($data['ufrom'] == 1 || empty($data['ufrom'])){
            $query->where('ufrom', 0);
        }
        if ($data['ufrom'] == 2){
            $query->where('ufrom', 1);
        }
        if ($data['sortid'] > 0){
            $query->where('sortid', $data['sortid']);
        }
 
        $rs = $query->paginate($data['num'],['*'],'page',$data['page'])->toArray();
        $list = [];
        if($rs['data']){
            foreach ($rs['data'] as $k => $v) {
                $list[] = $this->structData($v);
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }



    /**
     * 通过链接上传文件
     * @param $adminid 管理员id
     * @param $uniacid 应用id
     * @param $url 文件链接
     * @param $type 文件类型
     * @param $sortid 分类id
     * @return array
     */
    #[Avalidate(rules:[
        ['name' => 'adminid','key' =>0, 'rule' => 'integer','message'=>'管理员id不正确'],
        ['name' => 'url','key' =>2, 'rule' => 'required','message'=>'链接不正确'],
        ['name' => 'type','key' =>3, 'rule' => 'in:image,video,audio,other,voice','message'=>'类型不正确'],
    ])]
    public function uploaderByUrl($adminid,$uniacid,$url,$type,$sortid=0){

        if(is_file($url)){
            $tempFile = $url;
            $fileName = basename($url);
            if(function_exists('mime_content_type')){
                $mimeType = mime_content_type($url);
            }else{
                $mimeType = $this->get_file_mime($tempFile);
            }
        }else{
            $response = $this->Util->httpGet($url);   
            if(empty($response['status'])){
                statusCode::ERR($response['message']);
            }
            if(empty($response['content'])){
                statusCode::ERR('文件无内容');
            }
    
            $path = parse_url($url, PHP_URL_PATH);
            $fileName = basename($path);
            
            if (!preg_match('/\.\w+$/', $fileName)) {
                $fileName .= '.jpg'; // 默认使用jpg扩展名
            }
    
            $tempFile = tempnam(sys_get_temp_dir(), Util::generateRandomString(8));
            if (!$tempFile) {
                statusCode::ERR('无法创建临时文件');
            }
    
            file_put_contents($tempFile, $response['content']);
    
            if(!empty($response['header']['Content-Type'][0])){
                $mimeType = $response['header']['Content-Type'][0];
            }else{
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $tempFile);
                finfo_close($finfo);
            }
        }

        $file = new UploadedFile(
            $tempFile,
            filesize($tempFile),
            UPLOAD_ERR_OK,
            $fileName,
            $mimeType,
        );
        return $this->uploader('admin',$adminid,$uniacid,$type,['file'=>$file],$sortid);
    }


    /**
     * 上传文件
     * @param $from 来源类型
     * @param $adminid 管理员id
     * @param $uniacid 应用id
     * @param $type 文件类型
     * @param $files 文件数据
     * @param $sortid 分类id
     * @return ['fileinfo' => $fileinfo]
     */
    #[Avalidate(rules:[
        ['name' => 'from','key' =>0, 'rule' => 'in:admin,user','message'=>'来源类型不正确'],
        ['name' => 'adminid','key' =>1, 'rule' => 'integer','message'=>'管理员id不正确'],
        ['name' => 'type','key' =>3, 'rule' => 'in:image,video,voice,other,audio','message'=>'类型不正确'],
    ])]
    public function uploader($from,$adminid,$uniacid,$type,$files,$sortid=0){

        // 用户上传
        $ufrom = 1;
        $uniacid = intval($uniacid);
        $uniacid = $uniacid > 0 ? $uniacid : 0;

        // 管理员上传
        if($from == 'admin'){
            $this->checkAuth($adminid,$uniacid);
            $ufrom = 0;
        }

        if(!$files['file']){
            statusCode::ERR('无文件数据');
        }
        $err = $files['file']->getError();
        if(!empty($err)){
            statusCode::ERR('错误'.$err);
        }

        $sizebit = $files['file']->getSize();
        $size = ceil($sizebit/1024);

        // 0使用站点的 1使用应用的
        $usetype = 0;
        $osstype = 0;
        $appConfig = [];

        if($uniacid > 0){
            $appConfig = SettingServer::getSet($uniacid,'appset') ?? [];
            $appOss = is_array($appConfig['oss'] ?? null) ? $appConfig['oss'] : [];
            $useOwn = array_key_exists('use_own_cos', $appOss)
                ? !empty($appOss['use_own_cos'])
                : (int)($appOss['status'] ?? 0) !== 0;
            if($useOwn && in_array((int)($appOss['status'] ?? 0), [1,3], true)){
                $usetype = 1;
                $osstype = (int)$appOss['status'];
            }
        }else{
            $usetype = 0;
        }

        if($usetype == 1){
            $config = $appConfig;
            if($osstype === 3){
                foreach(['tenarea','tenbucket','tenid','tensecret','tenurl'] as $key){
                    if(trim((string)($config['oss'][$key] ?? '')) === ''){
                        statusCode::ERR('应用腾讯云COS配置不完整，请先在应用中设置');
                    }
                }
            }
        }else{
            $config = $this->settingServer->getSettings(0,'siteset');
            if($config['oss']['status'] == 1){
                $osstype = 1;
            }elseif($config['oss']['status'] == 3){
                $osstype = 3;
            }

            if($uniacid > 0){
                // 检验文件使用量
                $this->storageUsageServer->assertPlatformFileUploadAllowed($uniacid, intval($size));
            }
        }


        $name = $files['file']->getClientFilename();
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $ext = strtolower($ext);
        
        $mediatype = $files['file']->getClientMediaType();
        if($type == 'image'){
            $mtype = 0;
            // 类型检测
            if(!in_array($mediatype,array('image/png','image/jpg','image/jpeg','image/gif','image/bmp','image/tif'))){
                statusCode::ERR('文件类型不允许上传');
            }
            if(!in_array($ext,array('png','jpg','jpeg','gif','bmp','tif'))){
                statusCode::ERR('文件扩展名不允许上传');
            }
            // 尺寸检查
            if($size <= 0){
                statusCode::ERR('文件大小错误');
            }
            if($config['oss']['images_maxsize'] > 0){
                $maxsize = $config['oss']['images_maxsize']*1024;
                if($size > $maxsize) {
                    statusCode::ERR('文件太大了，最大支持'.$config['oss']['images_maxsize'].'M');
                }
            }

        }elseif($type == 'video'){
            $mtype = 1;
            // 类型检测
            if(!in_array($mediatype,array('video/mp4','video/mov','video/avi'))){
                statusCode::ERR('文件类型不允许上传');
            }
            if(!in_array($ext,array('mp4','mov','avi'))){
                statusCode::ERR('文件扩展名不允许上传');
            }
            // 尺寸检查
            if($size <= 0){
                statusCode::ERR('文件大小错误');
            }
            if($config['oss']['video_maxsize'] > 0){
                $maxsize = $config['oss']['video_maxsize']*1024;
                if($size > $maxsize) {
                    statusCode::ERR('文件太大了，最大支持'.$config['oss']['video_maxsize'].'M');
                }
            }

        }elseif($type == 'voice' || $type == 'audio'){
            $mtype = 2;
            // 类型检测
            if(!in_array($mediatype,array('audio/mpeg','audio/mp3','audio/wav','audio/ogg'))){
                statusCode::ERR('文件类型不允许上传');
            }
            if(!in_array($ext,array('mp3','wav','ogg'))){
                statusCode::ERR('文件扩展名不允许上传');
            }
            // 尺寸检查
            if($size <= 0){
                statusCode::ERR('文件大小错误');
            }
            if($config['oss']['audio_maxsize'] > 0){
                $maxsize = $config['oss']['audio_maxsize']*1024;
                if($size > $maxsize) {
                    statusCode::ERR('文件太大了，最大支持'.$config['oss']['audio_maxsize'].'M');
                }
            }
        }elseif($type == 'other'){
            $mtype = 3;
            if($config['oss']['video_maxsize'] > 0){
                $maxsize = $config['oss']['video_maxsize']*1024;
                if($size > $maxsize) {
                    statusCode::ERR('文件太大了，最大支持'.$config['oss']['video_maxsize'].'M');
                }
            }
            if(!in_array($ext,array('pdf','txt','doc','docx','xls','xlsx','csv','ppt','pptx'))){
                statusCode::ERR('文件类型不允许上传');
            }
        }

        $path = self::createFileName($uniacid,$name,$type);

        $dir = BASE_PATH.$path['path'];
        if( !self::Makedirs($dir) ){
            statusCode::ERR('目录创建失败');
        }
        
        $configuni = $usetype == 1 ? $uniacid : 0;
        
        // 保存文件
        if($osstype == 1){
            AliServer::upload($configuni,$files['file'],trim($path['fullpath'],'/'));
        }elseif($osstype == 3){
            TenServer::upload($configuni,$files['file'],trim($path['fullpath'],'/'));
        }else{
            $target = BASE_PATH.$path['fullpath'];
            $stream = $files['file']->getStream();
            if(method_exists($stream, 'rewind')){
                $stream->rewind();
            }
            $output = fopen($target, 'wb');
            if(!$output || stream_copy_to_stream($stream, $output) === false){
                statusCode::ERR('文件保存失败');
            }
            fclose($output);
        }

        // 文件名称
        $indata = [
            'uniacid' => intval($uniacid),
            'path' => $path['fullpath'],
            'filekey' => $path['filekey'],
            'sortid' => intval($sortid),
            'type' => $mtype,
            'name' => $name,
            'adminid' => $adminid,
            'ufrom' => $ufrom,
            'size' => $size,
            'usetype' => $usetype,
        ];
        if($ufrom == 0){
            $indata['sortid'] = intval($sortid);
        }elseif($ufrom == 1){
            $indata['apsort'] = !empty($sortid) ? $sortid : '';
        }

        $indata['id'] = Files::insertGetId($indata);
        $fileinfo = self::structData($indata);

        // 增加文件储存量
        if($indata['id'] && $uniacid > 0){
            $this->storageUsageServer->addFileUsage(
                intval($uniacid),
                intval($usetype),
                intval($size)
            );
        }

        return [
            'fileinfo' => $fileinfo,
        ];
    }

    /**
     * 添加文件分类
     * @param $adminid 管理员id
     * @param $uniacid 应用id
     * 
     */
    public function addSort($adminid,$uniacid,$data) : array
    {
        $indata = [
            'name' => $data['name'],
            'uniacid' => $uniacid,
            'pid' => $data['pid'],
            'number' => $data['number'],
        ];
        $this->checkAuth($adminid,$uniacid);

        if($data['id'] > 0){
            $sort = Filesort::find($data['id']);
            if(empty($sort['id'])){
                statusCode::ERR('分类不存在');
            }
            if( $indata['uniacid'] > 0 && $sort['uniacid'] != $indata['uniacid']){
                statusCode::ERR('无权限编辑');
            }

            Filesort::where('id',$data['id'])->update($indata);
            $id = $data['id'];
        }else{
            $id = Filesort::insertGetId($indata);
        }
        $this->deleteSortCache($uniacid);

        return [
            'id' => $id,
        ];
    }


    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:filesort",ttl:864000)]
    public function getAllsort($adminid,$uniacid)
    {
        $this->checkAuth($adminid,$uniacid);
        $query = Filesort::where('uniacid',$uniacid)->where('pid',0)->orderBy('number', 'desc')->get();
        if(!empty($query)){
            $rs = $query->toArray();
        }else{
            $rs = [];
        }
        $list = [
            ['name'=>'全部','id'=>0,'pid'=>0],
        ];
        foreach ($rs as $v) {
            $item = [
                'id' => $v['id'],
                'pid' => 0,
                'name' => $v['name'],
                'number' => $v['number'],
                'down' => [],
            ];
            $query = Filesort::where('uniacid',$uniacid)->where('pid',$v['id'])->orderBy('number', 'desc')->get();
            if(!empty($query)){
                $drs = $query->toArray();
            }else{
                $drs = [];
            }
            if(!empty($drs)){
                foreach ($drs as $vv) {
                    $item['down'][] = [
                        'id' => $vv['id'],
                        'name' => $vv['name'],
                        'pid' => $v['id'],
                        'number' => $vv['number'],
                    ];
                }
            }
            $list[] = $item;
        }
        return $list;
    }

    /**
     * 删除分类
     */
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:filesort")]
    public function deleteSort($adminid,$uniacid,$id):array
    {
        $this->checkAuth($adminid,$uniacid);

        $sort = Filesort::find($id);
        if(empty($sort['id'])){
            statusCode::ERR('分类不存在');
        }
        if( $uniacid > 0 && $sort['uniacid'] != $uniacid){
            statusCode::ERR('无权限删除');
        }
        $sort->delete();
        if($sort['pid'] <= 0){
            Filesort::where('pid',$sort['id'])->delete();
        }
        return [];
    }


    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:filesort")]
    public function deleteSortCache($uniacid){
        return $uniacid;
    }

    public function checkAuth($adminid,$uniacid){
        if(empty($uniacid)){
            $admin = $this->adminServer->getAdmin($adminid);
            if($admin['type'] != $this->adminServer::$superAdmin){
                statusCode::ERR('无上传权限');
            }
        }
    }

    /**
     * 创建文件名
     * @param $uniacid 应用id
     * @param $name 文件名
     * @param $type 文件类型
     * @return array
     * filekey的作用是根据路径查找到对应的数据
     */
    public static function createFileName($uniacid,$name,$type){

        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $ext = strtolower($ext);
        
        $uniacid = intval($uniacid);

        $path = "/attachment/{$uniacid}/{$type}s/" . date('Y/m/');

        do {
            $filename = Util::generateRandomString(30) . '.' . $ext;
            $fullpath = $path.$filename;
            $filekey = md5($fullpath);
        } while (self::file_exists($filekey));

        return [
            'path' => $path,
            'fullpath' => $fullpath,
            'filename' => $filename,
            'filekey' => $filekey,
        ];
    }
    
    public static function Makedirs($dir){
        if (!is_dir($dir)) {
            mkdir($dir,0755,true);
        }
        return is_dir($dir);
    }

    
    // 此方法先不用
    public static function file_exists($key){
        //$img = Files::where(['filekey'=>$key])->first();
        //return isset($img['id']) && $img['id'] > 0 ? true : false;
        return false;
    }

    public static function structData($indata){

        $data = [
            'id' => $indata['id'],
            'path' => $indata['path'] ?? '',
            'name' => $indata['name'] ?? '',
            'url' => Util::tomedia($indata['uniacid'],$indata['path'],'',(int)($indata['usetype'] ?? 0)),
            'type' => intval($indata['type']),
            'size' => intval($indata['size'] ?? 0),
            'isact' => 0,
        ];
        return $data;
    }

    /**
     * 零依赖获取文件 MIME 类型（不需要 fileinfo）
     * @param string $filePath 文件路径
     * @return string
     */
    function get_file_mime(string $filePath): string
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        
        $mimes = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'bmp'  => 'image/bmp',
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls'  => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'zip'  => 'application/zip',
            'rar'  => 'application/vnd.rar',
            'txt'  => 'text/plain',
            'mp3'  => 'audio/mpeg',
            'mp4'  => 'video/mp4',
        ];

        return $mimes[$ext] ?? 'application/octet-stream';
    }
    
}
