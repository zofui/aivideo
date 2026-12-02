<?php
declare(strict_types=1);

namespace Ws\Controller;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Contract\OnCloseInterface;
use Hyperf\Contract\OnMessageInterface;
use Hyperf\Contract\OnOpenInterface;
use Hyperf\Engine\WebSocket\Frame;
use Hyperf\Engine\WebSocket\Response;
use Hyperf\WebSocketServer\Context;

use Hyperf\Contract\SessionInterface;

use App\Server\Com\WsServer;

class AppController implements OnMessageInterface, OnOpenInterface, OnCloseInterface
{

    #[Inject]
    protected SessionInterface $session;

    #[Inject]
    protected WsServer $wsServer;

    
    public function onMessage($server, $frame): void
    {
        
        $fd = $frame->fd;
        $uid = Context::get('uid');
        $uniacid = Context::get('uniacid');
        $uniacid = intval($uniacid);

        $response = (new Response($server))->init($frame);
        if($frame->data === 'ping') {
            $this->wsServer->bind($uniacid,'app',$uid,$fd);
            $response->push(new Frame(payloadData: 'ping'));
            return;
        }

        // 业务逻辑
        
        
        $response->push(new Frame(payloadData: 'Rec21v: ' . $frame->data));
    }


    public function onClose($server, int $fd, int $reactorId): void
    {
        //var_dump('closed',$fd);
        $this->wsServer->deleteBind($fd);
    }


    public function onOpen($server, $request): void
    {
        //var_dump($request->fd);
        //var_dump($this->session->all());
        $uniacid = $this->session->get('uniacid',0);
        $uniacid = intval($uniacid);
        $user = $this->session->get('userinfo');


        $this->wsServer->bind($uniacid,'app',$user['id'],$request->fd);

        Context::set('uid', $user['id']);
        Context::set('uniacid', $uniacid);

        $response = (new Response($server))->init($request);
        $response->push(new Frame(payloadData: 'Opened'));
    }
}