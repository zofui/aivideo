<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AbstractController;
use App\Middleware\AdminAuth;
use App\Middleware\UniacidAuth;
use App\Server\Aivideo\AssetServer;
use App\Server\Aivideo\AiworkServer;
use App\Server\Aivideo\CanvasServer;
use App\Server\Aivideo\TaskServer;
use App\Server\Aivideo\VideoParams;
use App\Server\Aivideo\VoiceServer;
use App\Server\Aivideo\ChatServer;


use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\RequestMapping;
use App\Annotation\Avalidate;

/**
 * AI 工作台
 */
#[Middleware(UniacidAuth::class, 100)]
#[Middleware(AdminAuth::class, 90)]
#[Controller(prefix: '/admin/aiwork/')]
class AiworkController extends AbstractController
{
    #[Inject()]
    protected AiworkServer $aiworkServer;

    #[Inject()]
    protected TaskServer $taskServer;

    #[Inject()]
    protected ChatServer $chatServer;

    #[Inject()]
    protected AssetServer $assetServer;

    #[Inject()]
    protected VoiceServer $voiceServer;

    #[Inject()]
    protected CanvasServer $canvasServer;

    /**
     * 工作台初始化数据
     */
    
    #[RequestMapping(path: 'index', methods: 'post')]
    public function index()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $adminid = intval($admin['id'] ?? 0);
        $workspace_id = $this->request->input('workspace_id', 0);
        $modal_id = $this->request->input('modal_id', 0);
        $version_id = $this->request->input('version_id', 0);
        $product_id = trim((string)$this->request->input('product_id', ''));
        if($product_id === ''){
            $product_id = $this->aiworkServer->getPreferredProduct($uniacid,$adminid);
        }

        $injectData = [
            'workspace_id' => $workspace_id,
            'modal_id' => $modal_id,
            'version_id' => $version_id,
            'product_id' => $product_id,
            'adminid' => $adminid,
        ];

        $data = $this->aiworkServer->index($uniacid,$injectData);
        return $this->Success($data,'success');
    }

    /**
     * 音色列表试听
     */
    #[RequestMapping(path: 'voice-preview', methods: 'post')]
    #[Avalidate(rules:[
        ['name' => 'speaker', 'rule' => 'required','message'=>'请选择音色'],
    ])]
    public function voicePreview()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->aiworkServer->previewVoice(
            $uniacid,
            [
                'speaker' => $this->request->input('speaker', ''),
                'modal_id' => $this->request->input('modal_id', 0),
                'version_id' => $this->request->input('version_id', 0),
            ],
            intval($admin['id'] ?? 0)
        );
        return $this->Success($data, 'success');
    }

    /**
     * 音色模板列表
     */
    #[RequestMapping(path: 'voice-templates', methods: 'post')]
    public function voiceTemplates(): array
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->voiceServer->templateVoices(
            $this->request->all(),
            $uniacid,
            intval($admin['id'] ?? 0)
        );
        return $this->Success($data, 'success');
    }

    /**
     * 收藏或取消收藏音色
     */
    #[RequestMapping(path: 'voice-favorite', methods: 'post')]
    #[Avalidate(rules:[
        ['name' => 'voice_id', 'rule' => 'required|integer', 'message' => '音色编号不正确'],
    ])]
    public function voiceFavorite(): array
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->voiceServer->toggleFavorite(
            $uniacid,
            intval($admin['id'] ?? 0),
            intval($this->request->input('voice_id', 0))
        );
        return $this->Success($data, $data['is_favorite'] ? '已收藏' : '已取消收藏');
    }

    /**
     * 创建自定义音色预设
     */
    #[RequestMapping(path: 'voice-create', methods: 'post')]
    #[Avalidate(rules:[
        ['name' => 'name', 'rule' => 'required','message'=>'请填写音色名称'],
    ])]
    public function voiceCreate()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->voiceServer->createUserVoice(
            $uniacid,
            intval($admin['id'] ?? 0),
            [
                'name' => $this->request->input('name', ''),
                'description' => $this->request->input('description', ''),
                'speaker' => $this->request->input('speaker', ''),
                'gender' => $this->request->input('gender', ''),
                'age_group' => $this->request->input('age_group', ''),
                'audio_path' => $this->request->input('audio_path', ''),
                'audio_url' => $this->request->input('audio_url', ''),
            ]
        );
        return $this->Success($data, '音色已创建');
    }


    /**
     * 使用产品偏好设置
     */
    #[RequestMapping(path: 'preference', methods: 'post')]
    #[Avalidate(rules:[
        ['name' => 'product_id', 'rule' => 'required|in:chat,image,audio,speech,video','message'=>'产品类型不正确'],
    ])]
    public function preference()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->aiworkServer->savePreferredProduct(
            $uniacid,
            intval($admin['id'] ?? 0),
            (string)$this->request->input('product_id', '')
        );
        return $this->Success($data,'已保存默认产品');
    }


    #[RequestMapping(path: 'create', methods: 'post')]
    #[Avalidate(rules:[
        ['name' => 'info', 'rule' => 'json','message'=>'任务信息不正确'],
    ])]
    public function create()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $adminid = intval($admin['id'] ?? 0);
        $info = $this->request->input('info', '');
        $pagetype = $this->request->input('pagetype', 'single');

        $data = $this->aiworkServer->create($uniacid,$adminid,$info,$pagetype);
        return $this->Success($data,'任务已提交');
    }

    /**
     * 任务列表及状态轮询
     */
    #[RequestMapping(path: 'tasks', methods: 'post')]
    public function tasks()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->taskServer->getTasks($uniacid,[
            'workspace_id' => $this->request->input('workspace_id', 0),
            'id' => $this->request->input('id', 0),
            'status' => $this->request->input('status', ''),
            'product_id' => $this->request->input('product_id', ''),
            'chatid' => $this->request->input('chatid', 0),
            'canvas_id' => $this->request->input('canvas_id', 0),
            'canvas_node_id' => $this->request->input('canvas_node_id', 0),
            'pagenum' => $this->request->input('pagenum', 1),
            'pagesize' => $this->request->input('pagesize', 50),
        ]);
        return $this->Success($data,'success');
    }

    /**
     * 删除失败任务
     */
    #[RequestMapping(path: 'delete', methods: 'post')]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'required|integer','message'=>'任务编号不正确'],
    ])]
    public function delete()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->taskServer->deleteTask(
            $uniacid,
            intval($this->request->input('id', 0))
        );
        return $this->Success($data,'任务已删除');
    }


    /**
     * 当前管理员的对话会话列表
     */
    #[RequestMapping(path: 'chats', methods: 'post')]
    public function chats()
    {
        $uniacid = $this->session->get('uniacid');
        $admin = $this->session->get('admin', []);
        $data = $this->chatServer->getChats(
            $uniacid,
            $this->request->input('workspace_id', 0),
            (string)$this->request->input('product_id', '')
        );
        return $this->Success($data,'success');
    }

    /**
     * 已转换的 AI 资源资产
     */
    #[RequestMapping(path: 'assets', methods: 'post')]
    public function assets()
    {
        $uniacid = $this->session->get('uniacid');
        $data = $this->assetServer->list($uniacid, [
            'type' => $this->request->input('type', ''),
            'pagenum' => $this->request->input('pagenum', 1),
            'pagesize' => $this->request->input('pagesize', 20),
        ]);
        return $this->Success($data, 'success');
    }


}
