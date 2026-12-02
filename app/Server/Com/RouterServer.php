<?php

declare(strict_types = 1);

namespace App\Server\Com;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

use App\Server\Site\AdminServer;
use App\Server\Site\AppsServer;
use App\Server\Site\PluginServer;
use App\Common\Edition;


class RouterServer
{


    #[Inject]
    protected ContainerInterface $container;


    /**
     * 使用管理员sever
     * 不使用注入是防止循环注入
     */
    public function getAdminServer(){
        return $this->container->get(AdminServer::class);
    }

    public function getAppsServer(){
        return $this->container->get(AppsServer::class);
    }

    public function getPluginServer(){
        return $this->container->get(PluginServer::class);
    }

    public function isUseRouter(int|string $uniacid,string $plugin_key) : array
    {
        $useRouter = $this->getPluginServer()->appUsePluginAuth($uniacid,$plugin_key);
        if(!empty($useRouter)){
            $usestatus = $this->getPluginServer()->appUsePluginStatus($uniacid,$plugin_key);
            return [
                'status' => true,
                'setmetahidden' => $usestatus['ismenu'] == 1 ? true : false,
            ];
        }
        return [
            'status' => false,
            'hidden' => false,
        ];
    }


    public function getRouter(int|string $uniacid,int|string $adminid) : array
    {
        $admin = $this->getAdminServer()->getAdmin($adminid);

        // 站点管理员路由
        if($admin['type'] == AdminServer::$superAdmin && $admin['usetype'] == 1){
            $data = $this->getSiteRouter($adminid);
        
        // 代理路由
        }elseif($admin['type'] == AdminServer::$agentAdmin && $admin['usetype'] == 1){
            $data = $this->getAgentRouter($adminid);
        
        // 应用管理路由
        }else{
            $data = $this->getAPProuter($uniacid,$adminid);
        }

        return Edition::isStandalone() ? self::filterStandaloneRoutes($data) : $data;
    }

    private static function filterStandaloneRoutes(array $data): array
    {
        $blockedNames = [
            'apps',
            'appsapp',
            'appplugin',
            'appsorder',
            'account',
            'accountlist',
            'accountloginlog',
            'adminlist',
            'adminloginlog',
            'adminoperation',
            'order',
            'orderlist',
            'orderinvoice',
            'setting',
            'settingindex',
            'settingotherset',
            'money',
            'moneyindex',
            'moengenerate',
            'notice',
            'noticelist',
            'noticepub',
            'noticelog',
            'noticeinfo',
            'sitesetpay',
        ];

        $filter = static function (array $routes) use (&$filter, $blockedNames): array {
            $result = [];
            foreach ($routes as $route) {
                if (in_array((string)($route['name'] ?? ''), $blockedNames, true)) {
                    continue;
                }
                $hadChildren = !empty($route['children']) && is_array($route['children']);
                if (!empty($route['children']) && is_array($route['children'])) {
                    $route['children'] = $filter($route['children']);
                }
                if ($hadChildren && empty($route['children']) && ($route['component'] ?? '') === '#') {
                    continue;
                }
                $result[] = $route;
            }
            return $result;
        };

        if (!empty($data['routers']) && is_array($data['routers'])) {
            $data['routers'] = $filter($data['routers']);
        }

        return $data;
    }


    public function getAPProuter(int|string $uniacid,int|string $adminid) : array
    {
        $adminServer = $this->getAdminServer();
        $admin = $adminServer->getAdmin($adminid);

        $data = $this->basicRouter();

        // 需要鉴权的
        $authrouterlist = [
            [
                'plugin_key' => 'plugin_aivideo',
                'router' => self::getAivideo(),
            ]
        ];
        foreach($authrouterlist as $v){
            $useRouter = $this->isUseRouter($uniacid,$v['plugin_key']);
            if($useRouter['status']){
                // 插件可返回单块菜单或多块顶级菜单
                if(isset($v['router'][0])){
                    foreach($v['router'] as $rk => $rval){
                        if(!empty($useRouter['setmetahidden'])){
                            $rval['meta']['hidden'] = false;
                        }
                        $data['routers'][] = $rval;
                    }
                }else{
                    if(!empty($useRouter['setmetahidden'])){
                        $v['router']['meta']['hidden'] = false;
                    }
                    $data['routers'][] = $v['router'];
                }
            }
        }

        return $data;
    }

    
    public static function basicRouter() : array
    {
        $data = array(
            'extendlist' => [],
            'routers' =>  [
                [
                    'path'=>'/panel',
                    'name' => 'panel',
                    'component' => '#',
                    'redirect' => '/panel/index',
                    'meta' => [
                        'title' => '数据看板',
                        'icon' => 'ep:pie-chart',
                    ],
                    'children' => [
                        [
                            'path' => 'index',
                            'name' => 'panelindex',
                            'component' => "pages/Admin/Index/index",
                            'meta' => [
                                'title' => '数据总览',
                                'activeMenu' => '/panel',
                            ]
                        ]
                    ]
                ],
                [
                    'path' => '/message/list',
                    'name' => 'messagelist',
                    'component' => "pages/Admin/Message/index",
                    'redirect' => '',
                    'meta' => [
                        'hidden' => true,
                        'title' => '消息通知'
                    ]
                ],
                [
                    'path' => '/admin',
                    'name' => 'admin',
                    'component' => "pages/Admin/Index/index",
                    'redirect' => '',
                    'meta' => [
                        'hidden' => true,
                        'activeMenu' => '/panel',
                        'title' => ''
                    ]
                ],

            ],
        );
        return $data;
    }
    



    

    /**
     * AI 视频生成平台
     * 功能量较大，拆成多个顶级菜单返回
     */
    public static function getAivideo() : array
    {
        $routers = [];

        //后台入口路由
        $routers[] = [
            'path'=>'/admin',
            'name' => 'adminindex',
            'component' => '#',
            'redirect' => '/panel/index',
            'meta' => [
                'title' => '数据看板',
                'activeMenu' => '/panel',
                'hidden' => true,
            ]
        ];
        $routers[] = [
            'path'=>'/aiwork',
            'name' => 'aiwork',
            'component' => '#',
            'redirect' => '/aiwork/index',
            'meta' => [
                'title' => 'Ai任务台',
                'icon' => 'ep:edit-pen',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'aiworkindex',
                    'component' => "pages/Admin/Aiwork/index",
                    'meta' => [
                        'title' => 'Ai任务台',
                        'activeMenu' => '/aiwork',
                    ]
                ]
            ]
        ];
        $routers[] = [
            'path'=>'/aiworkb',
            'name' => 'aiworkb',
            'component' => '#',
            'redirect' => '/aiworkb/batch',
            'meta' => [
                'title' => 'AI批量站',
                'icon' => 'ep:copy-document',
            ],
            'children' => [
                [
                    'path' => 'batch',
                    'name' => 'aiworkbatch',
                    'component' => "pages/Admin/AiworkBatch/index",
                    'meta' => [
                        'title' => 'AI批量站',
                        'activeMenu' => '/aiworkbatch',
                    ]
                ]
            ]
        ];

        $routers[] = [
            'path'=>'/aiworkf',
            'name' => 'aiworkf',
            'component' => '#',
            'redirect' => '/aiworkf/flow',
            'meta' => [
                'title' => 'Ai工作流',
                'icon' => 'ep:link',
            ],
            'children' => [
                [
                    'path' => 'flow',
                    'name' => 'aiworkflow',
                    'component' => "pages/Admin/AiworkCanvas/index",
                    'meta' => [
                        'title' => 'Ai工作流',
                        'activeMenu' => '/aiworkflow',
                    ]
                ]
            ]
        ];

        $routers[] = [
            'path'=>'/aiworkp',
            'name' => 'aiworkp',
            'component' => '#',
            'redirect' => '/aiworkp/project',
            'meta' => [
                'title' => 'Ai项目组',
                'icon' => 'ep:user-filled',
            ],
            'children' => [
                [
                    'path' => 'project',
                    'name' => 'aiworkproject',
                    'component' => "pages/Admin/AiworkProject/index",
                    'meta' => [
                        'title' => 'Ai项目组',
                        'activeMenu' => '/aiworkp',
                    ]
                ]
            ]
        ];
        
        $routers[] = [
            'path'=>'/assets',
            'name' => 'assets',
            'component' => '#',
            'redirect' => '/assets/index',
            'meta' => [
                'title' => '资产料库',
                'icon' => 'ep:collection',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'assetsindex',
                    'component' => "pages/Admin/Assets/index",
                    'meta' => [
                        'title' => '资产料库',
                        'activeMenu' => '/assets',
                    ]
                ]
            ]
        ];

        $routers[] = [
            'path'=>'/workspace',
            'name' => 'workspace',
            'component' => '#',
            'redirect' => '/workspace/index',
            'meta' => [
                'title' => '工作空间',
                'icon' => 'ep:box',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'workspaceindex',
                    'component' => "pages/Admin/Workspace/index",
                    'meta' => [
                        'title' => '工作空间',
                        'activeMenu' => '/workspace',
                    ]
                ]
            ]
        ];

        $routers[] = [
            'path'=>'/task',
            'name' => 'task',
            'component' => '#',
            'redirect' => '/task/index',
            'meta' => [
                'title' => '任务管理',
                'icon' => 'ep:video-camera',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'taskindex',
                    'component' => "pages/Admin/Task/index",
                    'meta' => [
                        'title' => '任务列表',
                        'activeMenu' => '/task',
                    ]
                ],
                [
                    'path' => 'detail',
                    'name' => 'taskdetail',
                    'component' => "pages/Admin/Task/detail",
                    'meta' => [
                        'title' => '任务详情',
                        'activeMenu' => '/task',
                    ]
                ]
            ]
        ];

        /*$routers[] = [
            'path'=>'/material',
            'name' => 'material',
            'component' => '#',
            'redirect' => '/material/index',
            'meta' => [
                'title' => '素材资料',
                'icon' => 'ep:picture-filled',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'materialindex',
                    'component' => "pages/Admin/Material/index",
                    'meta' => [
                        'title' => '图片素材',
                        'activeMenu' => '/material',
                    ]
                ],
                [
                    'path' => 'sort',
                    'name' => 'materialsort',
                    'component' => "pages/Admin/Material/sort",
                    'meta' => [
                        'title' => '素材分类',
                        'activeMenu' => '/material',
                    ]
                ]
            ]
        ];*/

        $routers[] = [
            'path'=>'/setting',
            'name' => 'setting',
            'component' => '#',
            'redirect' => '/setting/index',
            'meta' => [
                'title' => '模型设置',
                'icon' => 'ep:cpu',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'settingindex',
                    'component' => "pages/Admin/Setting/index",
                    'meta' => [
                        'title' => '模型设置',
                        'activeMenu' => '/setting',
                    ]
                ],
                [
                    'path' => 'other',
                    'name' => 'settingotherset',
                    'component' => "pages/Admin/Setting/other",
                    'meta' => [
                        'title' => '其他设置',
                        'activeMenu' => '/setting',
                    ]
                ]
            ]
        ];

        $routers[] = [
            'path'=>'/money',
            'name' => 'money',
            'component' => '#',
            'redirect' => '/money/index',
            'meta' => [
                'title' => '账户资金',
                'icon' => 'ep:wallet',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'moneyindex',
                    'component' => "pages/Admin/Money/index",
                    'meta' => [
                        'title' => '资金记录',
                        'activeMenu' => '/money',
                    ]
                ],
                [
                    'path' => 'generate',
                    'name' => 'moengenerate',
                    'component' => "pages/Admin/Money/generate",
                    'meta' => [
                        'title' => '充值余额',
                        'activeMenu' => '/money',
                    ]
                ],
            ]
        ];

        return $routers;
    }


    /**
     * 站点管理员路由
     */
    public function getSiteRouter($adminid) : array
    {
        $data = array(
            'extendlist' => [],
            'routers' =>  [
                [
                    'path'=>'/panel',
                    'name' => 'panel',
                    'component' => '#',
                    'redirect' => '/panel/index',
                    'meta' => [
                        'title' => '运营数据',
                        'icon' => 'ep:histogram',
                    ],
                    'children' => [
                        [
                            'path' => 'index',
                            'name' => 'panelindex',
                            'component' => "pages/Site/index/index",
                            'meta' => [
                                'title' => '数据',
                                'icon' => 'ep:histogram',
                                'activeMenu' => '/panel',
                            ]
                        ]
                    ]
                ],
            ],
        );

        //后台入口路由
        $data['routers'][] = [
            'path'=>'/admin',
            'name' => 'adminindex',
            'component' => '#',
            'redirect' => '/panel/index',
            'meta' => [
                'title' => '数据看板1',
                'activeMenu' => '/panel',
                'hidden' => true,
            ]
        ];

        // 产品案例
        $router = [
            'path' => '/case',
            'name' => 'case',
            'component' => '#',
            'redirect' => '/case/index',
            'meta' => [
                'title' => '案例管理',
                'activeMenu' => '/case',
                'icon' => 'ep:collection',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'caseindex',
                    'component' => 'pages/Site/Case/index',
                    'meta' => [
                        'title' => '案例库',
                        'activeMenu' => '/case',
                    ],
                ],
                [
                    'path' => 'category',
                    'name' => 'casecategory',
                    'component' => 'pages/Site/Case/category',
                    'meta' => [
                        'title' => '案例分类',
                        'activeMenu' => '/case',
                    ],
                ],
            ],
        ];
        $data['routers'][] = $router;

        // 图片风格素材库
        $router = [
            'path' => '/image-style',
            'name' => 'imagestyle',
            'component' => '#',
            'redirect' => '/image-style/index',
            'meta' => [
                'title' => '图片风格',
                'activeMenu' => '/image-style',
                'icon' => 'ep:brush',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'imagestyleindex',
                    'component' => 'pages/Site/ImageStyle/index',
                    'meta' => [
                        'title' => '图片风格',
                        'activeMenu' => '/image-style',
                    ],
                ],
                [
                    'path' => 'category',
                    'name' => 'imagestylecategory',
                    'component' => 'pages/Site/ImageStyle/category',
                    'meta' => [
                        'title' => '风格分类',
                        'activeMenu' => '/image-style',
                    ],
                ],
            ],
        ];
        $data['routers'][] = $router;

        // 音色模板与客户端上传音色
        $router = [
            'path' => '/voice',
            'name' => 'voice',
            'component' => '#',
            'redirect' => '/voice/index',
            'meta' => [
                'title' => '音色管理',
                'activeMenu' => '/voice',
                'icon' => 'ep:microphone',
            ],
            'children' => [
                [
                    'path' => 'index',
                    'name' => 'voiceindex',
                    'component' => 'pages/Site/Voice/index',
                    'meta' => [
                        'title' => '音色库',
                        'activeMenu' => '/voice',
                    ],
                ],
                [
                    'path' => 'category',
                    'name' => 'voicecategory',
                    'component' => 'pages/Site/Voice/category',
                    'meta' => [
                        'title' => '音色分类',
                        'activeMenu' => '/voice',
                    ],
                ],
            ],
        ];
        $data['routers'][] = $router;

        // 应用
        $router = [
            'path'=>'/apps',
            'name' => 'apps',
            'component' => '#',
            'redirect' => '/apps/app',
            'meta' => [
                'title' => '应用管理',
                'activeMenu' => '/apps',
                'icon' => 'ep:chrome-filled',
            ],
            'children' => [
                [
                    'path' => 'app',
                    'name' => 'appsapp',
                    'component' => "pages/Site/Apps/app",
                    'meta' => [
                        'title' => '应用列表',
                        'activeMenu' => '/apps'
                    ]
                ],
                [
                    'path'=>'plugin',
                    'name' => 'appplugin',
                    'component' => "pages/Site/Apps/plugin",
                    'meta' => [
                        'title' => '插件功能',
                        'activeMenu' => '/apps'
                    ],
                ]
            ]
        ];
        $data['routers'][] = $router;

        $router = [
            'path'=>'/order',
            'name' => 'order',
            'component' => '#',
            'redirect' => '/order/list',
            'meta' => [
                'title' => '订单发票',
                'activeMenu' => '/order',
                'icon' => 'ep:list',
            ],
            'children' => [
                [
                    'path' => 'list',
                    'name' => 'orderlist',
                    'component' => "pages/Site/Order/list",
                    'meta' => [
                        'title' => '订单列表',
                        'activeMenu' => '/order'
                    ]
                ],
                [
                    'path'=>'invoice',
                    'name' => 'orderinvoice',
                    'component' => "pages/Site/Order/invoice",
                    'meta' => [
                        'title' => '发票管理',
                        'activeMenu' => '/order'
                    ],
                ],
            ]
        ];
        $data['routers'][] = $router;

        // 管理员
        $router = [
            'path'=>'/account',
            'name' => 'account',
            'component' => '#',
            'redirect' => '/account/list',
            'meta' => [
                'title' => '管理账户',
                'activeMenu' => '/account',
                'icon' => 'ep:user-filled',
            ],
            'children' => [
                [
                    'path' => 'list',
                    'name' => 'accountlist',
                    'component' => "pages/Site/Admin/list",
                    'meta' => [
                        'title' => '账户列表',
                        'activeMenu' => '/account'
                    ]
                ],
                [
                    'path'=>'loginlog',
                    'name' => 'accountloginlog',
                    'component' => "pages/Site/Admin/loginlog",
                    'meta' => [
                        'title' => '登录记录',
                        'activeMenu' => '/account'
                    ],
                ],
            ]
        ];
        $data['routers'][] = $router;


        // 更新记录
        $router = [
            'path'=>'/update',
            'name' => 'update',
            'component' => '#',
            'redirect' => '/update/file',
            'meta' => [
                'title' => '站点更新',
                'icon' => 'ep:upload-filled',
                'activeMenu' => '/update'
            ],
            'children' => [
                [
                    'path' => 'log',
                    'name' => 'updatelog',
                    'component' => "pages/Site/Update/log",
                    'meta' => [
                        'title' => '更新记录',
                        'activeMenu' => '/update'
                    ]
                ],
                [
                    'path'=>'file',
                    'name' => 'siteupdatefile',
                    'component' => "pages/Site/Update/file",
                    'meta' => [
                        'title' => '更新文件',
                        'activeMenu' => '/update'
                    ],
                ],
                [
                    'path'=>'file',
                    'name' => 'siteupdatewx',
                    'component' => "pages/Site/Update/wxapp",
                    'meta' => [
                        'title' => '小程序端',
                        'activeMenu' => '/update'
                    ],
                ],
                [
                    'path'=>'file',
                    'name' => 'siteupdategzh',
                    'component' => "pages/Site/Update/gzh",
                    'meta' => [
                        'title' => '公众号端',
                        'activeMenu' => '/update'
                    ],
                ],
            ]
        ];
        $data['routers'][] = $router;


        // 站点设置
        $router = [
            'path'=>'/siteset',
            'name' => 'siteset',
            'component' => '#',
            'redirect' => '/siteset/setting',
            'meta' => [
                'title' => '系统设置',
                'icon' => 'ep:tools',
                'activeMenu' => '/siteset'
            ],
            'children' => [
                [
                    'path' => 'setting',
                    'name' => 'sitesetsetting',
                    'component' => "pages/Site/Siteset/setting",
                    'meta' => [
                        'title' => '参数设置',
                        'activeMenu' => '/siteset'
                    ]
                ],
                [
                    'path' => 'modal',
                    'name' => 'sitemodal',
                    'component' => "pages/Site/Siteset/modal",
                    'meta' => [
                        'title' => '模型设置',
                        'activeMenu' => '/siteset'
                    ]
                ],
                [
                    'path' => 'pay',
                    'name' => 'sitesetpay',
                    'component' => "pages/Site/Siteset/pay",
                    'meta' => [
                        'title' => '支付设置',
                        'activeMenu' => '/siteset'
                    ]
                ],
                [
                    'path'=>'cache',
                    'name' => 'sitesetcache',
                    'component' => "pages/Site/Siteset/cache",
                    'meta' => [
                        'title' => '清理缓存',
                        'activeMenu' => '/siteset'
                    ],
                ]
            ]
        ];
        $data['routers'][] = $router;


        // 站点公告
        $router = [
            'path'=>'/notice',
            'name' => 'notice',
            'component' => '#',
            'redirect' => '/notice/list',
            'meta' => [
                'title' => '通知公告',
                'icon' => 'ep:list',
                'activeMenu' => '/notice'
            ],
            'children' => [
                [
                    'path' => 'list',
                    'name' => 'noticelist',
                    'component' => "pages/Site/Notice/list",
                    'meta' => [
                        'title' => '公告列表',
                        'activeMenu' => '/notice'
                    ]
                ],
                [
                    'path' => 'pub',
                    'name' => 'noticepub',
                    'component' => "pages/Site/Notice/pub",
                    'meta' => [
                        'title' => '发布公告',
                        'activeMenu' => '/notice'
                    ]
                ]
            ]
        ];
        $data['routers'][] = $router;

        // 站点日志
        $router = [
            'path'=>'/sitelog',
            'name' => 'sitelog',
            'component' => '#',
            'redirect' => '/sitelog/list',
            'meta' => [
                'title' => '运行日志',
                'icon' => 'ep:list',
                'activeMenu' => '/sitelog'
            ],
            'children' => [
                [
                    'path' => 'list',
                    'name' => 'siteloglist',
                    'component' => "pages/Site/Sitelog/list",
                    'meta' => [
                        'title' => '运行日志',
                        'activeMenu' => '/sitelog'
                    ]
                ],
                [
                    'path' => 'operation',
                    'name' => 'siteoperation',
                    'component' => "pages/Site/Sitelog/operation",
                    'meta' => [
                        'title' => '操作日志',
                        'activeMenu' => '/sitelog'
                    ]
                ],
                [
                    'path' => 'crantab',
                    'name' => 'sitecrantab',
                    'component' => "pages/Site/Sitelog/crontab",
                    'meta' => [
                        'title' => '定时任务',
                        'activeMenu' => '/sitelog'
                    ]
                ]
            ]
        ];
        $data['routers'][] = $router;
        return $data;
    }


    /**
     * 代理管理员路由
     */
    public function getAgentRouter($adminid) : array
    {
        $data = array(
            'extendlist' => ['apps'],
            'routers' =>  [
                [
                    'path'=>'/',
                    'name' => 'index',
                    'component' => '#',
                    'redirect' => '',
                    'meta' => [
                        'title' => '数据',
                    ],
                    'children' => [
                        [
                            'path' => '/',
                            'name' => 'indexagent',
                            'component' => "pages/agent/index",
                            'meta' => [
                                'title' => '数据',
                                'icon' => 'ep:histogram',
                                'activeMenu' => '/'
                            ]
                        ]
                    ]
                ],
            ],
        );

        $router = [
            'path'=>'/notice',
            'name' => 'notice',
            'component' => '#',
            'redirect' => '/notice/log',
            'meta' => [
                'hidden' => true,
                'title' => '公告',
                'activeMenu' => '/notice'
            ],
            'children' => [
                [
                    'path' => 'log',
                    'name' => 'noticelog',
                    'component' => "pages/notice/log",
                    'meta' => [
                        'title' => '公告列表',
                        'activeMenu' => '/notice/log'
                    ]
                ],
            ]
        ];
        $data['routers'][] = $router;

        $router = [
            'path'=>'/update',
            'name' => 'update',
            'component' => '#',
            'redirect' => '/update/log',
            'meta' => [
                'hidden' => true,
                'title' => '更新记录',
                'activeMenu' => '/update'
            ],
            'children' => [
                [
                    'path' => 'log',
                    'name' => 'updatelog',
                    'component' => "pages/update/log",
                    'meta' => [
                        'title' => '更新记录',
                        'activeMenu' => '/update/log'
                    ]
                ],
            ]
        ];
        $data['routers'][] = $router;

        $router = [
            'path' => '/notice/info',
            'name' => 'noticeinfo',
            'component' => "pages/notice/info",
            'meta' => [
                'hidden' => true,
                'noTagsView' => true,
                'title' => '公告'
            ]
        ];
        $data['routers'][] = $router;
        
        $router = [
            'path'=>'/message',
            'name' => 'message',
            'component' => '#',
            'redirect' => '/message/user',
            'meta' => [
                'hidden' => true,
                'title' => '通知',
                'icon' => 'ep:comment',
                'activeMenu' => '/message'
            ],
            'children' => [
                [
                    'path' => 'log',
                    'name' => 'messagelog',
                    'component' => "pages/message/log",
                    'meta' => [
                        'title' => '我的消息',
                        'activeMenu' => '/message/log'
                    ]
                ],
            ]
        ];
        $data['routers'][] = $router;

        $router = [
            'path'=>'/apps',
            'name' => 'apps',
            'component' => '#',
            'redirect' => '/apps/app',
            'isextend' => true,
            'meta' => [
                'title' => '应用',
                'activeMenu' => '/apps',
                'icon' => 'ep:chrome-filled',
            ],
            'children' => [
                [
                    'path' => 'app',
                    'name' => 'appsapp',
                    'component' => "pages/apps/app",
                    'meta' => [
                        'title' => '应用列表',
                        'activeMenu' => '/apps/app'
                    ]
                ],
                [
                    'path' => 'order',
                    'name' => 'appsorder',
                    'component' => "pages/agent/order",
                    'meta' => [
                        'title' => '订购订单',
                        'activeMenu' => '/apps/order'
                    ]
                ],
            ]
        ];
        $data['routers'][] = $router;

        
        $router = [
            'path'=>'/admin',
            'name' => 'admin',
            'component' => '#',
            'redirect' => '/admin/list',
            'isextend' => true,
            'meta' => [
                'title' => '账户',
                'activeMenu' => '/admin',
                'icon' => 'ep:user-filled',
            ],
            'children' => [
                [
                    'path' => 'list',
                    'name' => 'adminlist',
                    'component' => "pages/admin/list",
                    'meta' => [
                        'title' => '账户列表',
                        'activeMenu' => '/admin/list'
                    ]
                ],
                [
                    'path'=>'loginlog',
                    'name' => 'adminloginlog',
                    'component' => "pages/admin/loginlog",
                    'meta' => [
                        'title' => '登录记录',
                        'activeMenu' => '/admin/loginlog'
                    ],
                ],
                [
                    'path' => 'operation',
                    'name' => 'adminoperation',
                    'component' => "pages/sitelog/operation",
                    'meta' => [
                        'title' => '操作日志',
                        'activeMenu' => '/admin/operation'
                    ]
                ],
            ]
        ];
        $data['routers'][] = $router;
        return $data;
    }

}
