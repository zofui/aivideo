<?php

declare(strict_types=1);

namespace App\Crontab;

use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Crontab\Annotation\Crontab;
use Hyperf\Di\Annotation\Inject;

//use App\Server\Order\OrderServer;
use App\Server\Site\RunlogServer;

use App\Common\Util;

class OrderCrontab
{
    
    //#[Inject()]
    //protected OrderServer $orderServer;



    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected RunlogServer $runlogServer;



    /**
     * 取消超时的订单
     */
    #[Crontab(name:"cancel",rule: "*/30 * * * * *",enable:true,singleton:true, memo: "取消订单，每30秒执行")]
    public function cancelOrder()
    {   
        /*$cancelpage = $this->util->getCache(0,'cancelpage');
        if(empty($cancelpage) || !is_int($cancelpage)){
            $cancelpage = $this->util->setCache(0,'cancelpage',1,3600);
        }

        $now = date('Y-m-d H:i:s',time());
        $pagesize = 10;
        $offset = ($cancelpage-1) * $pagesize;

        $query = OrderQuetime::where('needcancel',1)->where('canceltime','<',$now)->select('oid','uniacid');
        $query->orderBy('id', 'desc')->offset($offset)->limit($pagesize);
        $list = $query->get()->toArray();

        if(!empty($list)){
            foreach ($list as $v) {
                try{
                    $this->orderServer->cancelOrder($v['uniacid'],$v['oid']);
                }catch(\Exception $e){
                    OrderQuetime::where('oid',$v['oid'])->update(['needcancel'=>2]);
                }
            }
        }

        if(empty($list) || count($list) < $pagesize){
            $this->util->setCache(0,'cancelpage',1,3600);
        }else{
            $this->util->setCache(0,'cancelpage',$cancelpage+1,3600);
        }*/
        $this->runlogServer->setCranbtabLog('cancel');
    }


    /**
     * 删除超时未支付订单
     */
    #[Crontab(name:"delete",rule: "0 0 */2 * * *",enable:true,singleton:true, memo: "删除订单，每2小时执行")]
    public function deleteOrder()
    {   
        /*$time = time() - 90*3600*24;
        $time = date('Y-m-d H:i:s',$time);

        $page = $this->util->getCache(0,'deletepage');
        if(empty($page) || !is_int($page)){
            $page = $this->util->setCache(0,'deletepage',1,3600);
        }
        $pagesize = 10;
        $offset = ($page-1) * $pagesize;

        $query = OrderQuetime::where('needcancel',3)->where('canceltime','<',$time)->select('oid','uniacid');
        $list = $query->orderBy('id', 'desc')->offset($offset)->limit($pagesize)->get()->toArray();
        if(!empty($list)){
            foreach ($list as $v) {
                try{
                    $this->orderServer->deleteOrder($v['uniacid'],$v['oid']);
                }catch(\Exception $e){
                    OrderQuetime::where('oid',$v['oid'])->update(['needcancel'=>2]);
                }
            }
        }

        if(empty($list) || count($list) < $pagesize){
            $this->util->setCache(0,'deletepage',1,3600);
        }else{
            $this->util->setCache(0,'deletepage',$page+1,3600);
        }*/
        $this->runlogServer->setCranbtabLog('delete');
    }


    /**
     * 自动确认收货
     */
    #[Crontab(name:"autocomfirm",rule: "*/30 * * * * *",enable:true,singleton:true, memo: "自动确认收货，每30秒执行")]
    public function autocomfirm()
    {
        /*$now = date('Y-m-d H:i:s',time());
        $query = OrderExpress::where('status',0)
            ->where('autoconfirm','<',$now)
            ->select('oid','uniacid')
            ->limit(50);
        $list = $query->get()->toArray();
        if(!empty($list)){
            foreach ($list as $v) {
                $this->orderServer->getExpress($v['uniacid'],$v['oid']);
            }
        }*/
        $this->runlogServer->setCranbtabLog('autocomfirm');
    }


    /**
     * 自动完成订单
     */
    #[Crontab(name:"autocomplete",rule: "*/30 * * * * *",enable:true,singleton:true, memo: "自动完成订单，每30秒执行")]
    public function autocomplete()
    {
        /*$now = date('Y-m-d H:i:s',time());
        $query = OrderExpress::where('status',1)->where('autocomplete','<',$now)->select('oid','uniacid')->limit(50);
        $list = $query->get()->toArray();
        if(!empty($list)){
            foreach ($list as $v) {
                //$this->mallOrderServer->dealOrder($v['uniacid'],0,$v['oid'],'com');
            }
        }*/
        $this->runlogServer->setCranbtabLog('autocomplete');
    }


}