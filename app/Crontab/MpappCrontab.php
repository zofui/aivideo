<?php

declare(strict_types=1);

namespace App\Crontab;

use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Crontab\Annotation\Crontab;
use Hyperf\Di\Annotation\Inject;

use App\Server\Mpapp\WxappServer;
use App\Server\Mpapp\AliappServer;
use App\Server\Site\MptempServer;
use App\Server\Settings\SettingServer;
use App\Server\Site\RunlogServer;

use App\Model\Mp\MpCommit;

use App\Common\Util;

class MpappCrontab
{
    
    #[Inject()]
    protected WxappServer $wxappServer;

    #[Inject()]
    protected AliappServer $aliappServer;

    #[Inject()]
    protected MptempServer $mptempServer;

    #[Inject()]
    protected SettingServer $settingServer;

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected RunlogServer $runlogServer;

    /**
     * 定期检查状态
     */
    #[Crontab(name:"checkpri",rule: "*/30 * * * * *",enable:true,singleton:true, memo: "更新检测单状态，每30秒执行")]
    public function updateVersion()
    {   
        /*$list = MpCommit::where('status',0)->where('type',$this->wxappServer->wxapp)->limit(10)->get();
        if(!empty($list)){
            $nlist = $list->toArray();
            foreach($nlist as $v){
                if($v['type'] == $this->wxappServer->wxapp){
                    $this->wxappServer->checkPrivacy($v['uniacid']);
                }
            }
        }*/
        $this->runlogServer->setCranbtabLog('checkpri');
    }

    /**
     * 定期同步小程序模板
     */
    #[Crontab(name:"syncTemp",rule: "0 */10 * * * *",enable:true,singleton:true, memo: "定期同步模板，每10分钟执行")]
    public function syncTemp()
    {
        /*$setting = $this->settingServer->getSettings(0,'mptemp');
        if($setting['updatewxapp'] == 1){
            $this->mptempServer->syncAll();
        }*/
        $this->runlogServer->setCranbtabLog('syncTemp');
    }

    /**
     * 定期将微信小程序草稿转模板
     */
    #[Crontab(name:"raftToTemplate",rule: "0 */10 * * * *",enable:true,singleton:true, memo: "微信小程序草稿转模板，每10分钟执行")]
    public function raftToTemplate()
    {
        /*$setting = $this->settingServer->getSettings(0,'mptemp');
        if($setting['drafttowxapp'] == 1){
            $this->mptempServer->raftToTemplate();
            //var_dump('raftToTemplate');
        }*/
        $this->runlogServer->setCranbtabLog('raftToTemplate');
    }
}