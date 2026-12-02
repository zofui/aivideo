<?php
declare(strict_types = 1);

namespace App\Server\Com;

use Hyperf\Config\Annotation\Value;
use Hyperf\Di\Annotation\Inject;
use Hyperf\WebSocketServer\Sender;
use App\Common\Util;

class WsServer {

    #[Inject]
    protected Sender $sender;

    #[Inject]
    protected Util $util;

    
    /**
     * 保活心跳时间,秒
     */
    #[Value("websocket_heartbeat")]
    public $heartbeat;

    /**
     * 关闭
     */
    public function close(int $fd)
    {
        go(function () use ($fd) {
            $this->sender->disconnect($fd);
        });
        return true;
    }

    /**
     * 发消息
     */
    public function send(int $fd,string $msgId,array $data):bool
    {
        $json = [
            'msgId' => $msgId,
            'data' => $data,
        ];
        $rs = $this->sender->push($fd,json_encode($json,JSON_UNESCAPED_UNICODE));
        return $rs;
    }


    /**
     * 获取fd
     */
    public function getFd(int|string $uniacid,string $type,string|int $id):int
    {
        $cache = $this->util->getCache($uniacid,'id2fd:'.$type.'_'.$id);
        if(!empty($cache)){
            return $cache;
        }
        return 0;
    }


    /**
     * 删除绑定
     */
    public function deleteBind(int|string $fd):bool
    {
        $cache = $this->util->getCache('wsfd','fd2id:'.$fd);
        if(!empty($cache)){
            $this->util->deleteCache($cache['uniacid'],'id2fd:'.$cache['type'].'_'.$cache['id']);
            $this->util->deleteCache('wsfd','fd2id:'.$fd);
        }
        return true;
    }


    /**
     * 绑定
     */
    public function bind(int|string $uniacid,string $type,string|int $id,int $fd):bool
    {
        $this->util->setCache($uniacid,'id2fd:'.$type.'_'.$id,$fd,$this->heartbeat);
        $cache = [
            'type' => $type,
            'id' => $id,
            'uniacid' => $uniacid,
        ];
        $this->util->setCache('wsfd','fd2id:'.$fd,$cache,$this->heartbeat);
        return true;
    }

}