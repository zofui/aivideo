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
//use Hyperf\HttpServer\Contract\RequestInterface;

use App\Server\Com\WsServer;

class AdminController implements OnMessageInterface, OnOpenInterface, OnCloseInterface
{

    #[Inject]
    protected SessionInterface $session;

    #[Inject]
    protected WsServer $wsServer;

    //#[Inject]
    //protected RequestInterface $RequestInterface;
    
    public function onMessage($server, $frame): void
    {
        
        $fd = $frame->fd;
        $aid = Context::get('aid');
        $uniacid = Context::get('uniacid');

        $response = (new Response($server))->init($frame);
        if($frame->data === 'ping') {
            if(!empty($aid)){
                $this->wsServer->bind($uniacid,'admin',$aid,$fd);
            }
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
        //var_dump('实际请求路径:', $this->RequestInterface->getUri());
        
        $uniacid = $this->session->get('uniacid',0);
        $admin = $this->session->get('admin');

        if(!empty($admin['id'])){
            $this->wsServer->bind($uniacid,'admin',$admin['id'],$request->fd);
            Context::set('aid', $admin['id']);
            Context::set('uniacid', $uniacid);
        }

        $response = (new Response($server))->init($request);
        $response->push(new Frame(payloadData: 'Opened'));
    }
}