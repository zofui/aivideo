<?php

namespace App\Server\Aivideo;

use App\Server\Aivideo\VideoParams;

class CaseData
{
    

    public static function getSort(): array
    {
        return [
            ['name' => '文字生成', 'product_type' => 'image'],
            ['name' => '涂鸦编辑', 'product_type' => 'image'],
            ['name' => '多图融合', 'product_type' => 'image'],
            ['name' => '涂鸦编辑', 'product_type' => 'image'],
            ['name' => '图层分离', 'product_type' => 'image'],
            ['name' => '参考生成', 'product_type' => 'video'],
            ['name' => '视频编辑', 'product_type' => 'video'],
            ['name' => '视频延长', 'product_type' => 'video'],
            ['name' => '首尾帧', 'product_type' => 'video'],

            ['name' => '文本生成', 'product_type' => 'audio'],
            ['name' => '参考生成', 'product_type' => 'audio'],
            ['name' => '时间控制', 'product_type' => 'audio'],
        ];
    }

    public static function get(): array
    {
        return array_merge(self::imageData(), self::videoData());
    }

    public static function imageData(): array
    {
        return [
            [
                'title' => '根据手绘草图对图像进行编辑',
                'prompt' => '根据手绘草图对图像进行编辑。在左下角标记区域添加一叠真实的杂志或艺术画册，并在右侧标记区域添加一个带杯碟的陶瓷杯咖啡。移除所有草图线条。保持构图不变。让新添加的物体自然融入原有场景中。',
                'product_type' => VideoParams::PRODUCT_TYPE_IMAGE,
                'mode' => VideoParams::IMAGE_MODE_CREATEIMG,
                'category_name' => '涂鸦编辑',
                'asset' => [
                    'https://p11-ark-web-imagex.byteimg.com/tos-cn-i-pbbg71lup3/LM-STH-hahK/ljhwZthlaukjlkulzlp/ark/seedream/5-0-pro/01-doodle-edit.png~tplv-pbbg71lup3-ark-mini-v1:q75.image',
                ],
            ],
            [
                'title' => '融合三张图',
                'prompt' => '图一中的女生手中拿着图二中的饮料，带着图三的墨镜，背景保持不变，人物的比例协调一点',
                'product_type' => VideoParams::PRODUCT_TYPE_IMAGE,
                'mode' => VideoParams::IMAGE_MODE_CREATEIMG,
                'category_name' => '多图融合',
                'asset' => [
                    'https://lf3-static.bytednsdoc.com/obj/eden-cn/LM-STH-hahK/ljhwZthlaukjlkulzlp/ark/seedream/5-0-pro/02-multi-image-fusion.png',
                ],
            ],
            [
                'title' => '根据手绘草图对图像进行编辑',
                'prompt' => '根据左侧拼图中的标记对应关系进行编辑：将上方图中标注的两个物品，分别替换到下方人物手中相同标记的位置。',
                'product_type' => VideoParams::PRODUCT_TYPE_IMAGE,
                'mode' => VideoParams::IMAGE_MODE_CREATEIMG,
                'category_name' => '涂鸦编辑',
                'asset' => [
                    'https://lf3-static.bytednsdoc.com/obj/eden-cn/LM-STH-hahK/ljhwZthlaukjlkulzlp/ark/seedream/5-0-pro/03-doodle-edit.png',
                ],
            ],
            [
                'title' => '精确图层分离',
                'prompt' => '对输入图进行精确图层分离，识别并独立拆分标题文字、辅助文案、主体鹦鹉与装饰元素。手动对指定文字图层和元素位置进行调整，保持原始画面风格、光影、色调和杂志封面质感不变。',
                'product_type' => VideoParams::PRODUCT_TYPE_IMAGE,
                'mode' => VideoParams::IMAGE_MODE_SPLITIMG,
                'category_name' => '图层分离',
                'asset' => [
                    'https://lf3-static.bytednsdoc.com/obj/eden-cn/LM-STH-hahK/ljhwZthlaukjlkulzlp/ark/seedream/5-0-pro/04-layer-separation.png',
                ],
            ],
            [
                'title' => '精确图层编辑',
                'prompt' => '以图一为主图，仅修改棋子材质、人物发型和耳饰：
棋子修改
将人物手中拿着的米白色小兵，以及棋盘右侧的绿色国王，统一改为深棕色皮革材质。完整保留两个棋子原有的造型、尺寸、位置和姿态：小兵仍被手指捏住，国王仍直立在棋盘原位置。去除原来的针织和绿色材质，替换为细腻的深棕色荔枝纹皮革，加入自然的皮革接缝、轻微褶皱、柔和高光与真实阴影，呈现手工包覆的高级皮具质感。不要改变棋子的轮廓，也不要移动或增加棋子。
发型修
将男士原本的金色中长波浪卷发，替换为图二同款的霓虹荧光绿色超短圆寸。头发紧贴头部轮廓，侧面修剪整齐，保留真实的短发绒毛、发根密度和头皮过渡。发色严格参考图二的高饱和亮绿色，不保留原来的金色卷发，不改变人物头型、发际线和面部轮廓。
耳饰修改
在人物画面中可见的耳朵上加入图二同款金色与珍珠耳饰组合：耳轮上方佩戴厚实的抛光金色耳骨夹，中部佩戴由金色连接件固定的单颗白色圆形珍珠耳坠，耳垂佩戴具有不规则有机轮廓的厚重金色圆环。耳饰保持真实比例，呈现抛光黄金的金属反光与珍珠的柔和光泽，并自然贴合耳部结构。只在实际可见的耳朵上添加，不要强行增加被遮挡的另一侧耳饰。
除以上部分外，图一其他内容全部保持不变：人物身份、面部五官、表情、胡须、黄色墨镜、绿黄撞色耳机、粉色毛绒外套、身体姿势、手部动作、手指结构和肤色保持不变；棋盘、左侧黑色棋子、蓝天白云、绿色建筑、绿色地面、低角度超广角透视、构图、画面比例、景深、光线和整体色彩均不得改变。不要改变人物脸型，不要增加手指或棋子，不要让耳饰悬浮，不要出现头发边缘溢出、皮革穿模、结构变形或多余装饰。',
                'product_type' => VideoParams::PRODUCT_TYPE_IMAGE,
                'mode' => VideoParams::IMAGE_MODE_CREATEIMG,
                'category_name' => '涂鸦编辑',
                'asset' => [
                    'https://lf3-static.bytednsdoc.com/obj/eden-cn/LM-STH-hahK/ljhwZthlaukjlkulzlp/ark/seedream/5-5/01-precise-edit-input-1.png',
                    'https://lf3-static.bytednsdoc.com/obj/eden-cn/LM-STH-hahK/ljhwZthlaukjlkulzlp/ark/seedream/5-5/01-precise-edit-input-2.png'
                ],
            ],
            [
                'title' => '刺绣贴布款复古贴纸',
                'prompt' => '刺绣贴布款复古贴纸，透明背景。每一枚贴布都极度写实地还原了真实刺绣工艺，具有密实立体的浮雕感，边缘一圈厚实的米白色锁边刺绣；部分元素（星星、口袋等）还表现出真实丹宁牛仔布纹理 + 黄色双明线缝迹。图案均为少女心经典元素：爱心、雏菊、樱桃、彩虹、泰迪熊、蝴蝶等；文字包含黑色手写花体草书“Good VIBES”“By Cecy Papper”。',
                'product_type' => VideoParams::PRODUCT_TYPE_IMAGE,
                'mode' => VideoParams::IMAGE_MODE_CREATEIMG,
                'category_name' => '文字生成',
                'asset' => [],
                'result' => [
                    'https://p11-ark-web-imagex.byteimg.com/tos-cn-i-pbbg71lup3/LM-STH-hahK/ljhwZthlaukjlkulzlp/ark/seedream/5-5/02-rgba-output.png~tplv-pbbg71lup3-ark-mini-v1:q75.avis',
                ],
            ],
            [
                'title' => '极繁主义赛博朋克风海报',
                'prompt' => '极繁主义赛博朋克风海报，丝网印刷质感，巨大哈士奇头部戴着数码太阳镜与科幻耳机',
                'product_type' => VideoParams::PRODUCT_TYPE_IMAGE,
                'mode' => VideoParams::IMAGE_MODE_CREATEIMG,
                'category_name' => '文字生成',
                'asset' => [],
                'result' => [
                    'https://p11-ark-web-imagex.byteimg.com/tos-cn-i-pbbg71lup3/LM-STH-hahK/ljhwZthlaukjlkulzlp/ark/seedream/5-5/03-small-text-output.png~tplv-pbbg71lup3-ark-mini-v1:q75.avis',
                ],
            ]
        ];
    }

    public static function videoData(): array
    {
        return 
        [
            [
                'title' => '魂斗罗像素打斗',
                'prompt' => '参考<<<video_1_1>>>的人物动作和镜头语言，生成<<<image_1_2>>>和<<<image_2_3>>>的打斗场面，打斗背景是<<<image_3_4>>>，打斗的过程模仿《魂斗罗》像素游戏，背景音乐是<<<voice_1_5>>>中的音乐，随着打斗动作还有打斗音效。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/ad4f4e0afea5417dad85d08476ff76cf~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/30_7.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/30_1.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/2908da24c3d942a3ba11f498231df475~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/54df71d4756a49e3bc830d77525859b5~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/c58f3066ce054e4cbac9d818aac0e4df~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/30_5.mp3',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/30_7.mp4',
                ],
            ],
            [
                'title' => '马上有福木刻版画拉镜头',
                'prompt' => '参考<<<image_1_1>>>的版画风格，镜头从 "马上有福" 藏书票的局部细节开始，随后缓缓向后拉远，完整展现黑白木刻风格的骏马。随着镜头拉开，骏马开始流畅地迈步前行，鬃毛与鞍鞯随之轻微摆动，背景的牡丹花纹随画面放大而逐渐清晰。整个过程保持着版画的高对比度黑白块面与密集排线肌理，营造出传统艺术在动态中复活的视觉体验。0-2秒：特写，聚焦木刻版画中骏马的眼睛与鬃毛细节，黑白高对比，密集排线纹理清晰可见。2-5秒：拉镜头，从局部逐渐拉远，完整展现骏马的头部与牡丹花，线条硬朗，块面分明。5-8秒：继续拉远，露出整匹骏马与波浪形边框，骏马开始缓慢迈步，四肢呈现交替运动的流畅动画，鬃毛与鞍鞯随步伐轻微摆动。拉到全景，完整显示 "马上有福" 字样，骏马持续行走，背景的平行排线随镜头移动产生轻微的视差效果，画面渐暗结束。整体参考<<<video_1_2>>>的拉镜头运镜，画面中除了"马上有福"四字无其他文字。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/7f77349e17594b7f9dc6db7f8ad8fec9~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/31_4.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/4ee27b7cb17c4efda0d90a3499d2d4ce~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/31_2.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/31_4.mp4',
                ],
            ],
            [
                'title' => '第一视角苹果果茶广告',
                'prompt' => '全程使用<<<video_1_1>>>的第一视角构图，全程使用<<<voice_1_2>>>作为背景音乐。第一人称视角果茶宣传广告，seedance牌「苹苹安安」苹果果茶限定款；首帧为<<<image_1_3>>>，你的手摘下一颗带晨露的阿克苏红苹果，轻脆的苹果碰撞声；2-4 秒：快速切镜，你的手将苹果块投入雪克杯，加入冰块与茶底，用力摇晃，冰块碰撞声与摇晃声卡点轻快鼓点，背景音：「鲜切现摇」；4-6 秒：第一人称成品特写，分层果茶倒入透明杯，你的手轻挤奶盖在顶部铺展，在杯身贴上粉红包标，镜头拉近看奶盖与果茶的分层纹理；6-8 秒：第一人称手持举杯，你将<<<image_2_4>>>中的果茶举到镜头前（模拟递到观众面前的视角），杯身标签清晰可见，背景音「来一口鲜爽」，尾帧定格为<<<image_2_4>>>。背景声音统一为女生音色。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/98bd6efc7fae440ca63fea999bcfa9ec~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/32_6.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/32_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/32_2.mp3',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/b27af7b6bd674a468a0b48c76bcb4304~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/3b1aadbec59740d6a7baec3f886c58cf~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/32_6.mp4',
                ],
            ],
            [
                'title' => '鱼眼猫眼小猫拜年',
                'prompt' => '固定镜头，中央鱼眼镜头透过圆形孔洞向下窥视，参考<<<video_1_1>>>的鱼眼镜头，一只穿着红色新年衣服的可爱小猫看向镜头，嘴角带笑。背景是深黄色墙面、黑白波点地砖的复古走廊，暖黄壁灯点缀其间，镜头畸变带来的空间收拢感鱼眼镜头，场景模仿门上猫眼，动作参考<<<video_2_2>>>，小猫看着镜头，说"新年好！开门，seedance来啦！"',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/7ad9adb0a57644aeacd360aece7af518~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/33_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/33_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/33_2.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/33_4.mp4',
                ],
            ],
            [
                'title' => '古建筑八角天井仰拍',
                'prompt' => '参考<<<video_1_1>>>中的旋转运镜，生成从中国古建筑内部向上仰拍的天井。深邃的八角形木质穹顶结构布满了繁复的木雕细节，层叠的梁架与精巧的垂花雕刻在明暗对比中尽显古朴厚重的质感。穹顶中央的开口将澄澈的蓝天与白云框入其中，天空中飞过一群鸟，参考<<<video_2_2>>>，营造出一种连接天地、静谧悠远的中式美学氛围。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/b03064e3453a4a6b88681d6030acad32~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/34_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/34_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/34_2.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/34_4.mp4',
                ],
            ],
            [
                'title' => '科技园区第一视角俯冲',
                'prompt' => '参考<<<video_1_1>>>的运镜，以<<<image_1_2>>>为首帧做一个科技园区的概念视频，以图中的高楼为视觉中心，同为第一视角俯冲，体现出<<<image_1_2>>>中园区的科技感',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/94b7c5c2e84b48bc837be9310bb6178f~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/35_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/35_1.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/d65128ffc5264fada3c16f79f0ffe73b~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/35_4.mp4',
                ],
            ],
            [
                'title' => '8秒复仇主题智性博弈动漫',
                'prompt' => '8秒智性博弈式战斗动漫片段，贴合复仇主题。0-3秒：<<<image_1_1>>>中女主转身坐下，转镜头，女主下了一步棋子，并说"你输了"，参考<<<image_2_2>>>的分镜画面，女主声音参考<<<voice_1_3>>>中的御姐音色，背景参考<<<image_3_4>>>。3-4秒：快速摇镜头，转向对面特写<<<image_4_5>>>中的男人面部，男人说："怎么会！"，参考<<<image_5_6>>>的分镜画面，男人咬牙切齿，对结果很不满。4-6秒：切镜头，俯拍，女人下了一步棋，对面的人们惊叹，参考<<<image_6_7>>>的分镜画面。6-8秒：镜头迅速向下摇，画面黑屏转场，后画面渐亮，昏暗室内，女人看着窗外月色静静地说"我们走着瞧"，参考<<<image_7_8>>>的分镜画面。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/c00644f014e24deeb508938aef1521ea~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/36_10.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/b01a33b3663b42378763bcf3332db987~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/f5e3efbba76d48e591a54a1bb353ecff~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/36_3.mp3',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/b3ab4cf755454fc596d66526b0d3103a~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/aa75c509bf064863b7243805da97b03f~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/ca1cbb6394e149d2b09fd74294ee68e8~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/55e3493f58124564b3427997d7fa554f~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/ac367472a0b64af6a9ad227a4a4ad509~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/36_10.mp4',
                ],
            ],
            [
                'title' => '奶油画风霸总甜宠短剧',
                'prompt' => '清新奶油画风短剧，轻快吉他卡点快切，奶油白主色 + 蜜桃粉高光，画面柔和无特效，靠表情传情。0-2 秒：快切 2 镜「<<<image_1_1>>>中的霸总不小心撞到穿着<<<image_2_2>>>的衣服的<<<image_3_3>>>中的女主（两人错愕对视）+ 霸总扯下自己的西装外套披在女主身上（手部特写）」，背景吉他声起，咖啡杯掉落 / 衣服摩擦的轻柔音效；2-6 秒：快切 3 镜「女主穿霸总外套低头偷笑（脸颊泛红特写）+ 霸总看着女主背影嘴角微扬，说"我们一起走吧"参考<<<voice_1_4>>>（侧颜） + 两人在雨夜共撑一把黑伞，指尖相触快速收回（近景）」，雨天背景为<<<image_4_5>>>，每镜卡点轻鼓重拍，配雨滴落地 / 伞骨撑开的音效，画面带轻微柔雾质感；6-8 秒：慢放两人对视笑眼，画面右下角出现<<<image_5_6>>>的文字部分，左下角小字「NEW EP DAILY」，背景飘淡粉色花瓣（极简），BGM 落温柔尾音，画面定格两人同框侧脸。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/b62956c31a03493b9c178b610772d610~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/37_8.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/d41ce2e407c843a88267fd23375d422d~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/32c8b7c9ce7f44e0aafda2f982a3f35c~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/d6f9ce913b3047ea900d298d2ec70ccc~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/37_4.mp3',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/42e989fba7d14616b21358ba0fdd27a7~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/148f344c3839413cb99c63731fae4bc9~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/37_8.mp4',
                ],
            ],
            [
                'title' => '飞机舷窗外云朵变冰淇淋',
                'prompt' => '以<<<image_1_1>>>为首帧，画面放大至飞机舷窗外，一团团云朵缓缓飘至画面中，其中一朵为彩色糖豆点缀的云朵，始终在画面中居中，然后缓缓变形为<<<image_2_2>>>中的冰淇淋，镜头推远回到机舱内，坐在窗边的<<<image_3_3>>>中的角色伸手从窗外拿进冰淇淋，吃了一口，嘴巴上沾满奶油，脸上洋溢出甜蜜的笑容，此时视频配音为<<<voice_1_4>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/781bdc07744b463d89255d09f51878b8~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/38_6.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/c9e9c1204b714d61a927c8b628083fef~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/ccd81189b9184a37a9fd26853a889fde~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/da290e93af114e95bdd17b3a7e0b7d18~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/38_4.mp3',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/38_6.mp4',
                ],
            ],
            [
                'title' => '礼盒香水替换为面霜',
                'prompt' => '将<<<video_1_1>>>礼盒中的香水替换成<<<image_1_2>>>中的面霜，运镜不变',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/97bcda234ea448259a25b2d5ef847ed9~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/39_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/39_1.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/f0ea2da1bb1e4391b003998321002e38~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/39_4.mp4',
                ],
            ],
            [
                'title' => '眼镜电商模特换成欧美人',
                'prompt' => '将眼镜电商带货<<<video_1_1>>>中的模特换成欧美人，参考<<<image_1_2>>>，语言改成英语，人物动作和运镜不变',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/de5c1e79b494437b9b3cee07d576efb7~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/40_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/40_1.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/f2c5468260f24492a56d42b8222ebf31~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/40_4.mp4',
                ],
            ],
            [
                'title' => '背景环绕花艺与桃子',
                'prompt' => '8秒视频，<<<video_1_1>>>的背景改为周围环绕橙红色针垫花、黄色黄金球花、白色满天星与绿色枝叶，右下角点缀半颗新鲜桃子，柔和的暖光营造慵懒精致的氛围，色彩层次丰富，细节细腻，充满高级感与复古情调',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/2ef7887734e047a9ac1471b36ab25c4c~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/41_3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/41_1.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/41_3.mp4',
                ],
            ],
            [
                'title' => '左侧后方加入弹吉他男人',
                'prompt' => '在<<<video_1_1>>>的左侧后方位置加入<<<image_1_2>>>中弹吉他的男人，背景音乐加入吉他的声音',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/2fd9c0fc4b0c4b4786368140bb201198~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/42_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/42_1.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/45dc45e62c124520becfcbbb15776eba~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/42_4.mp4',
                ],
            ],
            [
                'title' => '删除镜头前路人',
                'prompt' => '删除<<<video_1_1>>>镜头前走过去的路人，视频运镜等不改变',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/104b5354236b4fe8bbd261baeae239bf~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/43_3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/43_1.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/43_3.mp4',
                ],
            ],
            [
                'title' => '模特走秀换装',
                'prompt' => '将<<<video_1_1>>>中模特走秀穿着的衣服换成<<<image_1_2>>>中的衣服',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/10ad3c13d9bc449ab2d97696cec4e4d7~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/44_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/44_1.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/c9153247e897459b89dd7fde6dd550e3~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/44_4.mp4',
                ],
            ],
            [
                'title' => '去除镜面穿帮并替换背景音',
                'prompt' => '去除<<<video_1_1>>>中镜子内和人物旁的摄像穿帮部分，并将<<<video_1_1>>>中的背景音替换成<<<voice_1_2>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/2c23cdfd20874b0793fcd873dc549c83~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/45_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/45_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/45_2.mp3',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/45_4.mp4',
                ],
            ],
            [
                'title' => '房子外立面刷蓝配雪天',
                'prompt' => '将<<<video_1_1>>>中的房子外立面墙壁刷成蓝色，天气和光线参考<<<image_1_2>>>的雪天',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/bf27d800782f416aada5877e18c04686~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/46_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/46_1.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/0b53a6054156421ca6d78e57dd8e4be3~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/46_4.mp4',
                ],
            ],
            [
                'title' => '背后俯拍双演员唱seedance',
                'prompt' => '将<<<video_1_1>>>的拍摄角度改为从两个演员的背后俯拍，唱词为"seedance"，人物特征不改变，背景是坐满人的观众席',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/f152c1a991d7425f88203ca24af8407a~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/47_3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/47_1.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/47_3.mp4',
                ],
            ],
            [
                'title' => '10秒新年一镜到底延长',
                'prompt' => '延长<<<video_1_1>>>，10秒一镜到底运镜，全程无剪辑断点，新年喜庆氛围感拉满；开篇<<<video_1_1>>>画面，自然衔接慢拉镜头匀速穿过厨房门，顺滑过渡到客厅，一对夫妻正在客厅门口贴福字，镜头无缝摇移至贴窗花的客厅窗户处，紧接着慢推镜头从窗户向外穿出，流畅衔接孩子们在室外空地上放烟花的场景；全程运镜丝滑连贯、速度均匀不卡顿，画面融入红灯笼等新年元素，烘托浓厚过年氛围；背景音乐参考<<<voice_1_2>>>，背景语音为："新春快乐，阖家幸福，马年吉祥"，整体保证一镜到底的视觉连贯性、沉浸感，年味与氛围感双重拉满，人物比例符合现实世界物理规律。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/135447fe30a0465ca8901e6c01624170~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/48_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/48_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/48_2.mp3',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/48_4.mp4',
                ],
            ],
            [
                'title' => '15秒艺术展厅温情延长',
                'prompt' => '向后延长<<<video_1_1>>>；时长：15 秒；风格：治愈温情、氛围感拉满，慢镜头 + 柔和光影，暖调滤镜；3-4 秒：全景拉远，明亮的艺术展厅，白色展墙挂满油画，柔和顶光洒在画布上，展厅人来人往轻声赞叹。5-7 秒：中景跟拍，长大的女主（气质温婉）身着简约长裙，抬手轻扶画布边角，侧脸浅笑，目光温柔注视自己的作品（特写）。8-9 秒：近景，女主接过观众递来的鲜花，眉眼弯弯致谢。10-15 秒：全景俯拍，女主站在展厅中央，身后是满墙画作，身前是微笑的观众，光斑环绕，画面定格。音效：背景音乐为<<<voice_1_2>>>，开头转场时带细碎光斑音效，无台词；光影 / 色调：整体暖白 + 奶油黄调，展厅光影柔和无硬阴影，画布上的色彩饱和度适中，回忆镜头偏暖黄柔光，当下镜头明亮通透。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/5d7411680b57441aa77cb87d3c01055c~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/49_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/49_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/49_2.mp3',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/49_4.mp4',
                ],
            ],
            [
                'title' => '11秒汽车驶向沙漠绿洲',
                'prompt' => '将<<<video_1_1>>>向后延长，11秒视频，汽车丝滑行驶到一片沙漠绿洲，背景音乐使用<<<voice_1_2>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/3f1a421d3ce24edca33586eada8e9304~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/50_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/50_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/50_2.mp3',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/50_4.mp4',
                ],
            ],
            [
                'title' => '80年代东北烟火家庭温情',
                'prompt' => '向前延长<<<video_1_1>>>。核心：80 年代东北市井烟火 + 家庭温情，粗粝真实细腻不煽情，靠烟火细节 + 家人微互动造情感共鸣；画面：暖黄胶片复古质感，焦糖棕 / 柿红 / 米白主色，轻微胶片颗粒 + 老录像带柔影；音效：怀旧东北手风琴 / 唢呐轻调纯乐 + 生活原生声 BGM；字幕：简约白色宋体小字，无特效；光影：东北平房窗沿暖黄自然光（70% 亮度）+100 瓦钨丝灯辅光（40% 亮度），自然软阴影、高光柔化，浅景深突出人物；运镜：定焦 35-70mm，慢推（0.8x）+ 轻晃手持跟拍（1x）+ 卡点慢切（每镜 2-3 秒），还原东北老房子生活肌理。全程字幕：左下极小字「东北的暖，藏在烟火里」。0-1 秒【烟火开篇】：慢推微距近景 35mm，老木炕桌旁红双喜搪瓷缸冒热气，糙手捏铁勺搅白糖碴，旁摆大花瓷碗、铁皮糖盒，背景糊年画的墙、房梁干辣椒串，暖光漫洒；2-3 秒【温情卡点①】：轻晃手持跟拍 50mm，灶台旁妈妈蓝白格围裙贴玉米饼子，回头笑迎扑来的碎花棉服 + 雷锋帽孩子，背景铁皮炉、窗沿冻梨冻柿子，阳光洒斑驳暖影；无字幕；4-5 秒【温情卡点②】：近景 50mm，一家人围炕桌，爷爷抿搪瓷酒盅夹酸菜白肉给孩子，孩子递咬过的玉米饼给奶奶，炕桌摆酸菜炖粉条、大碴子粥，炕头叠花格棉被；背景音乐使用<<<voice_1_2>>>；6-8 秒最后接<<<video_1_1>>>。细节要求：精准复刻 80 年代东北平房 / 筒子楼家居，配齐黑铁皮炉、大铁锅灶台、搪瓷盆等年代道具，东北家常吃食全出镜；人物穿搭贴合年代与东北气候，妈妈蓝白格围裙、孩子雷锋帽棉手闷子、老人前进帽、爸爸中山装 / 劳动布外套，均带轻微做旧感；全程无煽情哭戏，靠夹菜、相拥、唠嗑、炕头相伴等微互动凸显「粗粝生活里的温柔，烟火日子里的热乎」。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/dabe2d86bc7842979713687f27315b79~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/51_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/51_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/51_2.mp3',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/51_4.mp4',
                ],
            ],
            [
                'title' => '12秒爱死机暗黑赛博科幻',
                'prompt' => '向前延长<<<video_1_1>>>，12秒科幻短片，纯正《爱・死亡与机器人》暗黑赛博科幻风格，粗粝工业质感 + 赛博朋克霓虹撞色，冷调青灰基底 + 猩红 / 电光紫高光，动态镜头高速推拉 + 卡点快切 + 微距特写，重金属电子乐 + 机械轰鸣 / 能量爆破原生音效，无字幕靠画面张力造科幻冲击，3D 建模硬朗棱角 + 细腻纹理，光影明暗强烈对比，融合废土科幻、机械朋克、克苏鲁式未知感，适配科幻动画短片预告 / 科幻内容种草。0-3 秒 开篇悬念・废土科幻基底，高速慢推广角，荒芜星际废土旷野，巨型破损机械战甲残骸斜插焦土，锈迹斑驳的金属表面映着紫蓝色星云，地表裂谷渗着猩红熔岩光，远处悬浮着半毁的环形空间站，重金属电子乐低频起调，搭配战甲金属吱呀的共振声，画面带轻微颗粒感，突出粗粝废土质感。3-7 秒 冲突升级・卡点快切 4 镜（每镜 1 秒）微距特写：机械义眼瞳孔收缩，电光紫光效闪过，金属眼睫齿轮转动，背景是赛博舱体的霓虹管线；高速跟拍：人形生化体从战甲残骸中跃起，流线型机械躯体带蓝色能量流光，脚掌蹬碎焦土，碎石飞溅；俯拍广角：废土地表裂开巨缝，巨型机械触须带着猩红吸盘破土而出，触须金属节段反射霓虹光；怼脸特写：生化体眼部亮起战斗红光，嘴角勾起冷冽弧度，机械手臂弹出锋利能量刃，刃面映出触须逼近的虚影；每镜卡点电子乐重鼓点，叠加机械变形、能量充能的尖锐音效，镜头轻微晃动增强冲击感。7-12 秒 高潮定格・科幻视觉冲击，前 3 秒高速推拉镜头，生化体持能量刃跃起，与机械触须猛烈碰撞，能量爆破炸开青蓝 + 猩红炫光，金属碎片与能量波向镜头飞溅，战甲残骸的金属板被冲击波掀飞；最后接<<<video_1_1>>>，画面质感：复刻《爱・死亡与机器人》的3D 写实建模 + 手绘质感叠加，金属锈迹、机械纹理、能量光效细腻，粗粝不粗糙，硬核不杂乱；色彩光影：青灰 / 炭黑为基底，猩红、电光紫、电光蓝做撞色高光，明暗对比强烈，无柔光，靠硬光打造工业科幻的冷峻感；镜头节奏：快慢极致反差，高速镜头造冲击，慢放镜头留细节，卡点精准贴合音效，12 秒内完成「悬念 - 冲突 - 高潮」，符合科幻短片的快节奏审美；科幻元素：融合机械战甲、生化体、星际废土、能量武器、巨型机械生物，贴合《爱・死亡与机器人》的多元科幻内核，兼具硬核机械与未知科幻感。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/138dabf87a094a168883134125f393c5~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/53_3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/53_1.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/53_3.mp4',
                ],
            ],
            [
                'title' => '奶萌橘猫三段式新年奔跑',
                'prompt' => '核心要求：15 秒电影质感短视频，分 3 个核心场景无缝叙事衔接，以一只奶萌小橘猫全程跑动为视觉主线，从森系秘境→年味古镇→暖居新年，最终跃入小朋友怀中，整体采用电影级运镜 + 光影叙事，色调由冷渐暖层层递进，氛围感拉满，画质 4K/60 帧、HDR 高动态、胶片颗粒感，背景音乐为轻国风管弦乐，节奏贴合镜头动线，无字幕无台词，纯视觉叙事。整体基础设定：主角为一只巴掌大奶橘猫（黄白相间、蓬松短毛、圆眼灵动，跑起来小短腿颠动、尾巴轻扬，毛发纹理清晰有光影质感），全程作为唯一视觉焦点，镜头始终跟拍橘猫（肩背视角 / 侧面跟拍为主），场景转场通过橘猫动线自然衔接，无硬切，整体影调：森林冷调柔光→古镇暖红侧光→屋内暖黄柔光，画面有浅景深电影感，背景虚化突出主体，细节真实有层次。<<<video_1_1>>>（0-5秒），转场：橘猫跑至森林尽头的青石板路，前爪踏上石板的瞬间，镜头向前推近橘猫爪子，画面光影从冷青渐暖，石板路延伸向远方，自然过渡至<<<video_2_2>>>（5-10秒）。转场：橘猫跑至古镇巷口朱红木门旁，用脑袋轻蹭铜质门环，镜头特写门环与橘猫脑袋的触碰瞬间，门环轻响，镜头随橘猫推开门的动作向内切，画面瞬间被屋内暖光铺满。接<<<video_3_3>>>（10-13秒），结尾高光（13-15 秒）：橘猫跑至画面中央的小朋友脚边，镜头慢动作推近，橘猫纵身一跃，小朋友笑着抬手，掌心迎向橘猫，指尖触碰橘猫的瞬间，镜头切至中景特写，小朋友将橘猫抱入怀中，脸颊轻贴橘猫蓬松毛发，橘猫蹭了蹭小朋友下巴，小朋友眉眼带笑，背景家人的模糊身影与暖光形成温馨画框；此时背景音乐轻柔高潮，画面渐暗至暖黄柔光定格，淡淡金色光斑（散景效果）环绕画面，胶片颗粒感轻微加重，氛围感拉满，背景音乐由舒缓变为喜庆。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/e45fe1b95d334c05b55914508f5b7211~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/55_5.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/55_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/55_2.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/55_3.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/55_5.mp4',
                ],
            ],
            [
                'title' => '按画风为音乐生成MV',
                'prompt' => '参考<<<image_1_1>>>的画面画风，为<<<voice_1_2>>>生成一个音乐MV',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/5fc93a51466249d098a08b6b64e77da5~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/14_3.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/e9e9a94f843e456e805b9f601d152e2c~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/14_2.wav',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/14_3.mp4',
                ],
            ],
            [
                'title' => '韩剧小餐馆吃面甜宠',
                'prompt' => '韩剧生活氛围感短片，温馨自然、轻松甜感、真实日常风格。场景设定在温暖小餐馆内，暖黄色灯光，木质桌椅，窗外傍晚柔光洒入，人群轻微虚化，环境有生活气息与烟火感。镜头1：中远景慢推镜头，餐馆整体环境，人声与碗筷声作为环境音。<<<image_1_1>>>女生与<<<image_2_2>>>男生面对面坐在桌旁，气氛轻松。镜头2：桌面对拍中景，两人聊天微笑。热气腾腾的面碗在前景，画面浅景深，背景柔焦。镜头3：近景特写女生低头吃面，动作参考<<<video_1_3>>>，突然狼吞虎咽大口吸面，脸颊鼓鼓，真实可爱。镜头4：面条晃动、汤汁飞溅一点点，嘴角沾到油渍。轻微慢动作，增加喜剧感。镜头5：半身特写，女生抬头发现男生在看她，愣住，害羞微笑，眼神闪躲。镜头6：男生温柔靠近，轻轻用纸巾替她擦嘴，动作自然细腻，说：“천천히 먹어. 아무도 안 뺏어.”。镜头7：两人对视微笑，气氛安静甜蜜。镜头缓慢拉远，餐馆灯光温暖包围，画面淡出。整体风格：韩剧剧照质感、自然手持跟拍、柔光滤镜、浅景深、暖色调、真实生活感、轻微慢动作、情绪细腻、电影级构图、4K高细节。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/41f7c8a5463242fd87e384d6ca6d2e34~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/1_4.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/0792c62c114a498fbf6a9b3a5fdacb69~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/9e245b7ffc634185a9cb38891cd6b996~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/1_2.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/1_4.mp4',
                ],
            ],
            [
                'title' => '3D老人与男孩拥抱恢复彩色',
                'prompt' => '3D动画电影风格叙事短片，温暖夕阳草地或老街广场场景，环境为柔和彩色自然光。<<<image_1_1>>>中的老人独自站在画面中央，全身黑白灰色（monochrome grayscale），与彩色环境形成强烈对比。远景建立后镜头缓慢推进。<<<image_2_2>>>中的男孩从画面一侧走入，彩色、有生命力，小心翼翼看向老人轻声说“Papa?”，然后慢慢靠近。随后男孩突然跑过去抱住老人，进入慢动作，拥抱动作参考<<<video_1_3>>>。两人拥抱时，从接触处开始老人身体颜色从灰色逐渐扩散恢复彩色（smooth warm color transition），从头到脚变回正常色彩。最后两人相拥，中景停顿，男孩眼角含泪说“I missed you so much”，夕阳暖光包围，画面淡出。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/b10f9586b4fe4b9a9ed3d90cdd98fcb6~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/3_4.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/d7c0d24184c84dd185759256f67ab397~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/c9b850c94ec3443ba1edf3af5786dae6~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/3_1.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/3_4.mp4',
                ],
            ],
            [
                'title' => '户外徒步登山鞋广告',
                'prompt' => '电影感户外徒步广告片。以<<<image_1_1>>>的群山与空旷山脊为超大全景开场，金色晨雾弥漫，镜头缓慢向前推进。切到<<<image_2_2>>>中的男人，穿着<<<image_3_3>>>的登山鞋，大步走在山径上，跟拍镜头随行，风吹动衣物与草丛，自然真实。侧脸特写，浅景深，脸上微微出汗，边缘逆光勾勒轮廓。登山鞋踩入草地与水坑的微距慢动作特写，草叶被压弯，水溅起，镜头轻微环绕展示鞋子多角度细节。最后切到山脊侧面大全景长镜头，人物沿山脊前行，剪影映衬天空。最后画面渐隐黑幕，画面中间出现小字slogan“Step Beyond Limits”',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/d1ce3a5ad2fc4700acb352bdd080d579~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/4_4.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/e645ab35797042b58f2bb46579e30a8c~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/bcea06e2d85b4339bc8cdcc1dddce6f7~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/d79c115355aa41ccaa083bfd39c13d7d~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/4_4.mp4',
                ],
            ],
            [
                'title' => '第一视角厨房烘焙苹果派',
                'prompt' => '第一视角厨房烘焙 vlog，轻微广角，沉浸式手持感，全程不出现人脸，只看到双手与手臂，视角参考<<<image_1_1>>>。镜头1：俯视视角，双手在厨房岛台翻开菜谱书，书页内容为<<<image_2_2>>>，晨光洒入，轻微晃动记录感。镜头2：镜头垂直向下，双手在撒面粉的台面揉面、按压、折叠，面粉飞散，近景质感细节。镜头3：双手将准备好的生苹果派举到镜头前展示，苹果派参考<<<image_3_3>>>。镜头4：黑屏字幕倒计时，“200°C 30mins”。镜头5：恢复第一视角，双手端起刚出炉冒热气的苹果派，金黄酥皮，暖光氛围。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/9377036c605145b1a2f77ee62081e5c8~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/5_4.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/c4db5b6c3e4f4d08b1e487c67df01b49~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/cb693895c1b54b4c8b4f2c352c8e1235~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/4f1666cfbeb04084a6cae84577b24c62~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/5_4.mp4',
                ],
            ],
            [
                'title' => '女战士与装甲战象史诗战场',
                'prompt' => '史诗级电影感战场视频。场景设定在广阔的古代战场沙漠，风格参考<<<image_4_4>>>，士兵穿着参考<<<image_3_3>>>。尘土飞扬的风掠过地面，天空阴云翻涌，低角度落日光线洒下，整体氛围厚重而压迫。开场为超远景大全景镜头，缓缓展现整齐列阵的大规模军队。队伍最前方矗立着一头巨大的<<<image_2_2>>>中的装甲战象，<<<image_1_1>>>中的女战士端坐在象背之上，神情平静而威严，具有统领全军的气场。镜头从远处缓慢推进（推轨/推进镜头），旗帜随风飘动，尘土在空气中漂浮，士兵轻微移动，营造真实战前氛围。切至中景，女战士目视前方，头发与披风被风吹动，画面沉稳有力量。低机位仰拍战象迈步向前，脚步落地震起沙尘，地面微微震动，气势磅礴。最后切到高空航拍大全景，镜头拉远，整支军队在沙漠战场上绵延铺展开来，规模宏大震撼。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_REFERENCE,
                'category_name' => '参考生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/77c5336add7d4748b5b64f9295a692a2~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/6_5.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/3e99a459a3af4c97921af7bc00b3c542~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/df48adb0d5f9460493591a31a8cfaf08~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/0468ccfe722d4b2aa4e67773860a688e~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/06f7f1e2aeca4913b3847216b12d9d57~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/reference/6_5.mp4',
                ],
            ],
            [
                'title' => '女主播场景说开唱词',
                'prompt' => '<<<image_1_1>>>中的女主播在图片<<<image_2_2>>>的场景中说开唱词，台词为<<<voice_1_3>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/d7ca0a79952847a8b5e103ecb412d8f2~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/15_4.mp4',
                'asset' => [
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/e416d709453e4c978bbb0bdb4178d918~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/71116b5af9004765989cfaad4145a23b~tplv-51fv3nh8ci-avif-cp:q90.webp',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/15_3.mp3',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/15_4.mp4',
                ],
            ],
            [
                'title' => '狗粮包装袋统一替换',
                'prompt' => '将<<<video_1_1>>>中所有出现的狗粮包装袋统一替换为<<<image_1_2>>>中的新包装样式。自动识别并跟踪视频内每一帧中的所有狗粮袋（包括前景、中景、远景、不同角度、运动状态、遮挡状态），对其进行完整替换。新包装需严格匹配原始位置、大小、透视角度、光影方向、运动轨迹与遮挡关系，实现自然贴合与真实融合。仅替换包装外观（图案/颜色/品牌/造型），保持原有动作、人物、环境、镜头运动、节奏与其他所有元素完全不变。禁止改变背景、构图、光线、景深、摄像机运动或新增/删除物体。整体效果真实自然、无穿帮、无漂移、无闪烁、无风格变化。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/0b9057276d69453299c621f708373c42~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/16_3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/16_1.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/816604ba996c4a8cbbe3e6c7311c5ed7~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/16_3.mp4',
                ],
            ],
            [
                'title' => '猫换狮子卧女孩腿上',
                'prompt' => '把<<<video_1_1>>>中的猫换成<<<image_1_2>>>中的狮子，侧躺在女孩腿上，温柔地跟女孩互动',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/afb3b03175ac4879ab8d3203a742138c~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/8_3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/8_1.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/0db2897b45734389a46a674c277c10dc~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/8_3.mp4',
                ],
            ],
            [
                'title' => '修复花火大会动漫色彩',
                'prompt' => '<<<video_1_1>>>是一段日本花火大会的动漫片段，帮我修复视频的色彩',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/925b5be95a1f482e935d152620ee8f48~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/12_2.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/12_1.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/12_2.mp4',
                ],
            ],
            [
                'title' => '旧相机翻新为全新相机',
                'prompt' => '以<<<video_1_1>>>中的相机为参考，复制相同的外观设计、尺寸比例、颜色和材质，生成一个一模一样但全新的相机。机身干净光滑，没有任何划痕、磨损或使用痕迹。除机身变新外，不改变镜头位置、构图、光线、背景和拍摄角度。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/9e93897de609473a9f942f0e7de72730~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/17_2.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/17_1.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/edit/17_2.mp4',
                ],
            ],
            [
                'title' => '补全毛毛虫变蝶蛹前置镜头',
                'prompt' => '结合<<<video_1_1>>>，补全视频前置镜头，毛毛虫变成蝶蛹，画面风格保持一致',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/3457d06bd0a14c1bb22daa1832c5c037~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/18_2.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/18_1.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/18_2.mp4',
                ],
            ],
            [
                'title' => '生成视频前半部分故事情节',
                'prompt' => '生成<<<video_1_1>>>的前半部分故事情节',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/c3c696dd2f3f4373babc1000027c5da2~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/19_2.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/vlm/mudwp41acd4278f05132c-asset-repair-19_1-30fps.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/19_2.mp4',
                ],
            ],
            [
                'title' => '叶子视角飞越北极熊四季变迁',
                'prompt' => '续写<<<video_1_1>>>，镜头逐渐切换到叶子的第一视角，紧贴叶子的运动轨迹，跟随它在空中向前滑行，运动平滑而沉浸，伴随着细微的风感与自然的加速、减速变化。随着叶子不断飞行，环境逐步过渡到北极，下方是一望无际的冰原与冷蓝色的海洋，一只北极熊正平稳而缓慢地行走在漂浮的浮冰上，真实而安静，身体始终保持不变。当叶子从侧面掠过北极熊的瞬间，画面从一侧开始发生渐进式的季节变化，冰川柔和地融化为土地，寒冷的海水转变为流淌的河流，覆雪的地面变得肥沃，大树与春季植被自然生长而出，整个变化过程连续、有机，没有任何生硬切换，而北极熊本身始终未发生形态改变，静静伫立在不断变化的环境中。随后镜头缓缓拉近，聚焦北极熊的面部，最终进入极近距离的眼部特写，它的眼睛微微变亮，倒映出绿色的景象与温暖的光线，神情从平静转为温柔的惊喜与希望，传达出一种克制而真切的震撼感，整体氛围表现为一片叶子将春天带到了北极，安静、富有情感且充满希望。画面光影要有电影感。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/b5935aaf57e2455d90a0c93c0994f753~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/21_2.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/vlm/mudwp41ccde754fc12679-asset-repair-21_1-30fps.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/21_2.mp4',
                ],
            ],
            [
                'title' => '狮子子弹时间扑羚羊',
                'prompt' => '续写<<<video_1_1>>>，狮子突然加速冲刺、压低身体蓄力起跳，猛然跃向空中扑向羚羊。在狮子腾空瞬间进入子弹时间（bullet time slow motion），时间几乎静止：尘土颗粒悬浮在空气中，鬃毛与四肢定格展开。镜头360度环绕狮子与羚羊一圈，从侧面到正面再到背面，展示力量与张力的动态雕塑感。随后时间恢复正常速度，动物继续向前奔跑，镜头拉远至超大全景，草原再次恢复宁静辽阔。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/822de4fca4084fa2ba0ad251727c3615~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/22_2.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/vlm/mudwp4127eac46051c53f-asset-repair-22_1-30fps.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/22_2.mp4',
                ],
            ],
            [
                'title' => '日语台词续写带字幕',
                'prompt' => '续写<<<video_1_1>>>后续发生的故事，如果有台词，人物应该讲日语，下方要有对应的字幕',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/1cf3e1d78c66464692ad9e0ba4531804~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/24_2.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/24_1.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/24_2.mp4',
                ],
            ],
            [
                'title' => '小孩画恐龙全过程',
                'prompt' => '以<<<video_1_1>>>为开头，<<<video_2_2>>>为结尾，生成这个小孩子画恐龙的全过程，可以有分镜',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/1d1925cad79848c594a89ba2d6992c11~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/25_3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/vlm/mudwpg5id0455faafdc98-asset-repair-25_1-30fps.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/vlm/mudvrk72321492949ab96-asset-repair-tpl-f370edd7-30fps.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/25_3.mp4',
                ],
            ],
            [
                'title' => '拱形窗进美术馆入画',
                'prompt' => '<<<video_1_1>>>中的拱形窗户打开，进入美术馆室内，接<<<video_2_2>>>，之后镜头进入画内，接<<<video_3_3>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/a771bcfc7d5e419aa9382e33fc779699~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/23_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/23_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/23_2.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/23_3.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/23_4.mp4',
                ],
            ],
            [
                'title' => '女孩插花过程',
                'prompt' => '从<<<video_1_1>>>到<<<video_2_2>>>，生成这个女孩插花过程的视频',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/b80678cbf9d4402da64d83675e5885ae~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/27_3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/vlm/mudwpg5ed007e240a0e31-asset-repair-27_1-30fps.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/27_2.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/27_3.mp4',
                ],
            ],
            [
                'title' => '橘猫三段式新年奔跑轨道补全',
                'prompt' => '核心要求：15 秒电影质感短视频，分 3 个核心场景无缝叙事衔接，以一只奶萌小橘猫全程跑动为视觉主线，从森系秘境→年味古镇→暖居新年，最终跃入小朋友怀中，整体采用电影级运镜 + 光影叙事，色调由冷渐暖层层递进，氛围感拉满，画质 4K/60 帧、HDR 高动态、胶片颗粒感，背景音乐为轻国风管弦乐，节奏贴合镜头动线，无字幕无台词，纯视觉叙事。整体基础设定：主角为一只巴掌大奶橘猫（黄白相间、蓬松短毛、圆眼灵动，跑起来小短腿颠动、尾巴轻扬，毛发纹理清晰有光影质感），全程作为唯一视觉焦点，镜头始终跟拍橘猫（肩背视角 / 侧面跟拍为主），场景转场通过橘猫动线自然衔接，无硬切，整体影调：森林冷调柔光→古镇暖红侧光→屋内暖黄柔光，画面有浅景深电影感，背景虚化突出主体，细节真实有层次。<<<video_1_1>>>（0-5秒），转场：橘猫跑至森林尽头的青石板路，前爪踏上石板的瞬间，镜头向前推近橘猫爪子，画面光影从冷青渐暖，石板路延伸向远方，自然过渡至<<<video_2_2>>>（5-10秒）。转场：橘猫跑至古镇巷口朱红木门旁，用脑袋轻蹭铜质门环，镜头特写门环与橘猫脑袋的触碰瞬间，门环轻响，镜头随橘猫推开门的动作向内切，画面瞬间被屋内暖光铺满。接<<<video_3_3>>>（10-13秒），结尾高光（13-15 秒）：橘猫跑至画面中央的小朋友脚边，镜头慢动作推近，橘猫纵身一跃，小朋友笑着抬手，掌心迎向橘猫，指尖触碰橘猫的瞬间，镜头切至中景特写，小朋友将橘猫抱入怀中，脸颊轻贴橘猫蓬松毛发，橘猫蹭了蹭小朋友下巴，小朋友眉眼带笑，背景家人的模糊身影与暖光形成温馨画框；此时背景音乐轻柔高潮，画面渐暗至暖黄柔光定格，淡淡金色光斑（散景效果）环绕画面，胶片颗粒感轻微加重，氛围感拉满，背景音乐由舒缓变为喜庆。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '轨道补全',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/ca0f83a5f2f746a19761b9a53979d621~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_1_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_1_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_1_2.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_1_3.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_1_4.mp4',
                ],
            ],
            [
                'title' => '国风渐变融合转场灯笼剪纸',
                'prompt' => '时长：15s；背景音乐：轻柔国风纯音，古筝 + 琵琶轻奏，节奏随画面递进微扬，无旁白；<<<video_1_1>>>灯笼光影处渐融，<<<video_2_2>>>剪纸画面淡入渐变，壁画与剪纸马形轮廓完美重合，接<<<video_3_3>>>。细节要求：转场：所有元素切换均为渐变融合转场，无切镜，画面衔接丝滑如流水，无卡顿感；动态：所有动态均为慢节奏柔动，无快速画面，契合高级氛围感',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '轨道补全',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/72147d0ee65047f7ab98b2210101cd6c~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_2_4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_2_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_2_2.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_2_3.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_2_4.mp4',
                ],
            ],
            [
                'title' => '8秒马年红包产品展示前序',
                'prompt' => '向前延长<<<video_1_1>>>，8 秒超清马年红包产品展示视频，画面简洁高级，电影级运镜，暖金红国风色调，柔和柔光打光，无杂乱背景；0-2 秒：俯拍慢推，3 款烫金浮雕马年红包整齐摆放在浅米纹纸背景上，红包烫金骏马纹样细腻有光泽，鎏金纹路反光自然；2-5 秒：手持轻晃红包，纸张质感挺括，边角平整，镜头微跟拍，光影随动作渐变，搭配轻微金属碰撞的清脆音效；5-7 秒：特写红包烫金细节，骏马线条流畅，国风祥云纹路环绕，镜头轻聚焦；最后接<<<video_1_1>>>，背景音乐为<<<voice_1_2>>>。无人物，无多余元素，氛围感拉满，适配电商产品展示',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '前序生成',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/06b84320f16642fbabfe4a68b00645d3~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_3_3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_3_1.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_3_2.mp3',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/timeline/cn_3_3.mp4',
                ],
            ],
            [
                'title' => '连帽衫替换并改2D3D漫画风',
                'prompt' => '根据背景音乐的节奏点，要把 <<<video_1_1>>> 中的休闲连帽衫替换成 <<<image_1_2>>> ，并且整个画面画风修改为2D-3D混合漫画渲染，高饱和撞色对比，半粗黑漫画描边，阴影用网点纸纹理表现，手绘线条颗粒感，分镜式破碎边缘，动态速度线点缀，轻微RGB色彩错位印刷故障感，所有材质用平涂+渐变块表现明暗，无写实光影，赛博朋克元素（霓虹、全息、义体、浮空建筑）均为漫画平涂质感，金属/荧光材质用网点+高光块表现反光',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/25c89cf4410f454da4c260e7722645a0~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-01__result01__KdCnbv.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-01__ref01__video1__VL2Qbc.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/43fc904b8aef4bcb8d1c496e11eab835~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-01__result01__KdCnbv.mp4',
                ],
            ],
            [
                'title' => '船长换成机械人2D手绘风',
                'prompt' => '保持原视频中人物说话的节奏和情感，要把 <<<video_1_1>>> 中的船长替换成 <<<image_1_2>>> 的机械人，动画风格，2D手绘逐帧质感，水彩+丙烯厚涂结合的柔和笔触，色彩柔和高饱和低对比，空气通透充满呼吸感，阳光穿过空气形成暖金色丁达尔光，可见细微的金粉尘粒/花粉/水汽悬浮，线条柔软无尖锐棱角，所有物体边缘带轻微手绘笔触感，无完美平滑边缘，整体充满温暖治愈的人文气息，细节充满生活化的磨损痕迹，机械/食物/自然均带柔软的温度感',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/6c94494240ec47f491dac0e8a94a8ca2~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-02__result01__KRr3b3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-02__ref01__video1__R4FQbb.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/5f28d4df9d7740f09656e9d81d2a44fe~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-02__result01__KRr3b3.mp4',
                ],
            ],
            [
                'title' => '银酒杯换中式陶瓷新中式风格',
                'prompt' => '要把视频里 <<<video_1_1>>> 的银质酒杯成 <<<image_1_2>>> 具有中式风格的陶瓷器皿，环境改为当代新中式美学风格，无传统水墨泼墨、无诗词题字、无写意留白式意象化表达，所有东方元素自然融入当代生活化场景，不堆砌雕花/龙凤/古风符号，低饱和莫兰迪国风配色（炭黑/天青/赭石/米白/松绿为主），无艳俗撞色，线条流畅清晰，动态自然符合日常逻辑',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/1aef092b9ef44579b25026d7cbd67edd~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-03__result01__WROYb2.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-03__ref01__video1__Gw7hbf.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/2d70c2f97173409aac1b630e613bba85~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-03__result01__WROYb2.mp4',
                ],
            ],
            [
                'title' => '摊煎饼改3D粘土动画风',
                'prompt' => '彻底改变画面质感，要把视频中 <<<video_1_1>>> 摊煎饼替换成具有手工捏制纹理、色彩明快的 3D 粘土动画风格。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/cdc09dae5c3f49df953e44189b04359d~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-04__result01__XpIhbd.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-04__ref01__video1__Ay2Fbl.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-04__result01__XpIhbd.mp4',
                ],
            ],
            [
                'title' => '风景天空改油画风抽帧效果',
                'prompt' => '赋予画面艺术生命力，要把 <<<video_1_1>>> 真实拍摄的风景视频天空替换成具有强烈旋转笔触和厚堆颜料感的油画风格，画面抽帧效果',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/aeacc65d2e7c4b8da6e4d51993a919d1~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-05__result01__CFzib3.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-05__ref01__video1__FQWWbq.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-01-05__result01__CFzib3.mp4',
                ],
            ],
            [
                'title' => '街景改末世废墟长满绿植',
                'prompt' => '复刻的 <<<video_1_1>>> 全部运镜轨迹、街道路网布局、所有建筑/商铺/公共设施/物体的位置、轮廓、占地面积、镜头高度/角度/焦距，完全不改动原有空间结构，无新增建筑、无删除原有物体、无道路偏移、无任何运镜变化，仅将所有物体的外观状态修改为末世废墟，长满绿植效果',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/5c47c6e595d344d9b998242c87dfcab0~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-01__result01__PRDdbZ.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-01__ref01__video1__Aqxjbm.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/3739580527bf482394cabcb7b8b45a4b~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-01__result01__PRDdbZ.mp4',
                ],
            ],
            [
                'title' => '夏季树林换极寒冬季景观',
                'prompt' => '保持镜头运镜不变，要把画面中 <<<video_1_1>>> 的葱郁夏季树林替换成 <<<image_1_2>>> 银装素裹、枝头挂满冰晶的极寒冬季景观。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/542a66bf37094348b9364f6b5dd425a4~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-02__result01__AflHbV.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-02__ref01__video1__BhA0b7.mp4',
                    'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/2a8acd3a0c8747c8bb752650fb99aa81~tplv-51fv3nh8ci-avif-cp:q90.webp',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-02__result01__AflHbV.mp4',
                ],
            ],
            [
                'title' => '香水左到右扫光丁达尔效应',
                'prompt' => '保持<<<video_1_1>>>香水主体不变，氛围感不变，产品级光线，将光线运动修改为，从左到右扫光，丁达尔效应',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/7fa4b0b3bf7a4c7792e544a6e1fb7195~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-03__result01__OHVEbO.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-03__ref01__video1__Hch5bw.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-03__ref02__video2__AdoDbY.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-02-03__result01__OHVEbO.mp4',
                ],
            ],
            [
                'title' => '改为第一视角剧烈手持晃动',
                'prompt' => '保持视频画面内容，要把 <<<video_1_1>>> 变为第一视角，剧烈晃动的手持摄影，无稳定器，边跑边拍，剧烈摇摆，呼吸感强烈',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/811e10bbd8e24af9860ca7897d135628~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-03-01__result01__WKn9b4.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-03-01__ref01__video1__V952bO.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-03-01__result01__WKn9b4.mp4',
                ],
            ],
            [
                'title' => '无人机运镜改FPV穿越机视角',
                'prompt' => '保持原有的高空俯瞰轨迹，要把 <<<video_1_1>>> 中平缓滑行的普通无人机运镜转换成带有大幅度侧倾、快速俯冲翻转的 FPV 穿越机竞技视角。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EDIT,
                'category_name' => '视频编辑',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/0fa3ed019b7c46f5ab8ea84a33d8f20a~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-03-02__result01__IhllbG.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-03-02__ref01__video1__HKk7b5.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-edit-03-02__result01__IhllbG.mp4',
                ],
            ],
            [
                'title' => '延时摄影入夜花店梦幻',
                'prompt' => '向后延长<<<video_1_1>>>:继续延时摄影的风格，固定镜头，女生依旧在店里摆弄花草，进入黑夜，店内花朵在窗外昏黄的灯光和星光下显得十分梦幻。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/40bb4ecf5a3a4f4b8f11029378ba8834~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-04-01__result01__QP1NbZ.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-04-01__ref01__video1__VTXab2.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-04-01__result01__QP1NbZ.mp4',
                ],
            ],
            [
                'title' => '白衣黑衣剑客交锋定格',
                'prompt' => '向后延长<<<video_1_1>>>，二人纵身交锋，剑影交错，白衣旋身避招、反手刺击，黑衣横剑格挡、顺势横扫，竹叶/碎尘飞溅，双剑精准相撞，二人对视发力，眉头紧蹙，镜头定格交锋瞬间，张力拉满。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/7209efa5fb5b4b25a75b2f99608799b5~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-04-02__result01__AVESbx.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-04-02__ref01__video1__JBhPbo.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-04-02__result01__AVESbx.mp4',
                ],
            ],
            [
                'title' => '窗外变春天特写女生惊讶',
                'prompt' => '向后延长<<<video_1_1>>>:窗外景色丝滑变为春天，阳光明媚，画面变为暖色调，特写女生面部惊讶表情。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/c125c5adc8394d66b48ae7ea4f8faf5e~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-04-03__result01__D6yIbJ.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-04-03__ref01__video1__EJz0by.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-04-03__result01__D6yIbJ.mp4',
                ],
            ],
            [
                'title' => '香水喷后瞬息全宇宙10风格闪变',
                'prompt' => '向前延长<<<video_1_1>>>:\n画面：人物居于画面中间，喷了一下手中的香水，随即闭上双眼，自然衔接，随着镜头的高速切换，场景的风格不断变化，如同进入不同的平行宇宙，每一秒都展现香水的魅力，但人物不变，在画面中央拿着香水闭着眼，喷出的香水水雾逐渐散开。\n“瞬息全宇宙”同花朵盛放场景10风格闪变（总计3秒，仍保持慢镜头与旋转运镜连续；每种约0.3秒）： 1) 像素风 8/16-bit 2) 美漫线稿+网点阴影 3) 油画笔触肌理（莫兰迪色调高级灰） 4) 木头积木模型质感 5) 黏土定格质感（轻微顿挫但镜头轨迹连续） 6) 水彩晕染（通透留白，冷雾更柔） 7) 赛博霓虹边缘泛光（蓝边缘电光） 8) low-poly几何切面（雾与管线几何化） 9) 黑白胶片 noir（高反差颗粒） 10) 抽象表现主义色块（但人物轮廓清晰可辨），最终接<<<video_1_1>>>。过渡硬性：人物位置、姿势、镜头角度、旋转速度完全一致；人物风格也跟着变换，只改变渲染规则与材质风格，确保画面连贯不跳戏。回归超写实+速度恢复正常：慢镜头“咔”回实时；旋转运镜在0.2s内平滑停止，改为稳定跟随下落（follow down），保持中心锁定。\n镜头：高速切换镜头，迅速变换同一场景的不同风格，镜头在光影与色彩之间切换，展现出科技与自然的和谐交融。\n特效/光效：色彩如油画般柔和。\n音乐：快节奏音乐持续进行，节奏渐快，配合镜头变化，带动情绪的高涨，音乐带来强烈的宏大感，增强画面的震撼与动感。\n视频风格：（快速镜头切换带来紧张感与震撼感，色彩对比强烈，利用快速的节奏和炫目的光效，展现科技与自然的完美交融。） 画面不断切换与变换，通过光效与音乐的配合，打造出一个既酷又高级的未来感场景。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/34719931d7374ea4be9aa75c331dc2f0~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-05-01__result01__BoUkbY.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-05-01__ref01__video1__M1eabx.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-05-01__result01__BoUkbY.mp4',
                ],
            ],
            [
                'title' => '车后上方俯拍推镜入后车窗',
                'prompt' => '向前延长<<<video_1_1>>>:镜头位于这辆车的正后上方俯拍，推镜头，镜头从车辆后车窗推进，接<<<video_1_1>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/70e1fbe9f52b4cafb5339f9639829c33~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-05-02__result01__H0nzbZ.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-05-02__ref01__video1__IYmxbl.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-05-02__result01__H0nzbZ.mp4',
                ],
            ],
            [
                'title' => '胡同灰瓦屋顶跑酷跳下',
                'prompt' => '向前延长<<<video_1_1>>>:人物在胡同灰瓦屋面跑酷，一镜到底，最终跳下屋顶接<<<video_1_1>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/1a8d982e1693408395eb14d383b82029~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-05-03__result01__CjLWbO.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-05-03__ref01__video1__YeyJb4.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-05-03__result01__CjLWbO.mp4',
                ],
            ],
            [
                'title' => '化妆步骤快切接成品',
                'prompt' => '<<<video_1_1>>>中的人物化妆，涂粉底、修容、眼影、裸色口红几个步骤快速切镜头，接<<<video_2_2>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/447bb10b1c3c48dabbb2547ae8eb02ad~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-01__result01__QIGKb0.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-01__ref01__video1__NUuybh.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-01__ref02__video2__APttbS.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-01__result01__QIGKb0.mp4',
                ],
            ],
            [
                'title' => '纸飞机羽毛飘散变白鸽',
                'prompt' => '<<<video_1_1>>>中的纸飞机上冒出很多白色羽毛，白色羽毛逐渐飘散，变成一只白色的鸽子出现，接<<<video_2_2>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/31203927417d4fdda2aab9173bfa55c6~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-02__result01__WO2Hbe.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-02__ref01__video1__EGWfbK.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-02__ref02__video2__Ix64bo.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-02__result01__WO2Hbe.mp4',
                ],
            ],
            [
                'title' => '一镜到底包花出店送花',
                'prompt' => '一镜到底，<<<video_1_1>>>中包花的人拿着花走出店，接<<<video_2_2>>>，<<<video_2_2>>>中的人拿着花送给另一个人，接<<<video_3_3>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/387fcbfe0f2b4b0b83ff9b4ca11fe1c8~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-03__result01__JDeDbc.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-03__ref01__video1__PtTkby.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-03__ref02__video2__P54Hbm.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-03__ref03__video3__PLDVbi.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-03__result01__JDeDbc.mp4',
                ],
            ],
            [
                'title' => '小狗成长vlog三段长大',
                'prompt' => '宠物成长vlog，<<<video_1_1>>>中的小狗走着走着长大了，自然过渡到<<<video_2_2>>>，<<<video_2_2>>>中的小狗走着走着又长大了，接<<<video_3_3>>>',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_EXTEND,
                'category_name' => '视频延长',
                'cover_url' => 'https://p11-ark-imagex.byteimg.com/tos-cn-i-51fv3nh8ci/e4ece3e0834c4080a5ffe157de6bc2ea~tplv-51fv3nh8ci-avif-cp:q90.avif',
                'video_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-04__result01__KY0QbX.mp4',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-04__ref01__video1__S3mYbo.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-04__ref02__video2__Sl6Kbp.mp4',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-04__ref03__video3__SPMIbv.mp4',
                ],
                'result' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/templates/reference/media/tpl-doc-20260408150656-timeline-06-04__result01__KY0QbX.mp4',
                ],
            ],
            [
                'title' => '水果魔法手势果汁入瓶',
                'prompt' => '一段俏皮可爱的卡通风格视频。画面一中的水果眨了眨眼。画面二的空玻璃瓶从一侧滑入，停在水果面前。水果做了个简单的魔法手势——顿时星光闪烁，果汁直接出现在瓶内，全程没有瓶盖，色彩严格依照画面二的设定。随着瓶子灌满，它逐渐变大并移至画面中央。水果跑出画面，最终镜头定格在画面二的瓶身上。伴随轻快的旁白：“鲜果现榨，一口清甜。”旁白必须在视频结束前完整播报。需包含轻柔的眨眼声、魔法闪耀音效、轻盈的灌装声、玻璃轻碰声以及快速的跑步音效。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_FRAME,
                'category_name' => '首尾帧',
                'cover_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/seedance-1-5-pro/FruitTwo3-firstFrame.png',
                'video_url' => '',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/seedance-1-5-pro/FruitTwo3-firstFrame.png',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/seedance-1-5-pro/FruitTwo3-lastFrame.png',
                ],
                'result' => [
                    '',
                ],
            ],
            [
                'title' => '毕业典礼镜头缓慢推移',
                'prompt' => '镜头缓慢推移，丝滑过渡',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_FRAME,
                'category_name' => '首尾帧',
                'cover_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/1-1.jpeg',
                'video_url' => '',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/1-1.jpeg',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/1-2.jpeg',
                ],
                'result' => [
                    '',
                ],
            ],
            [
                'title' => '少女变形为狼镜头拉远',
                'prompt' => '少女低头，抬头时，身体变形，毛发膨胀，变身成为狼，镜头拉远',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_FRAME,
                'category_name' => '首尾帧',
                'cover_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/2-1.jpeg',
                'video_url' => '',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/2-1.jpeg',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/2-2.jpeg',
                ],
                'result' => [
                    '',
                ],
            ],
            [
                'title' => '鱼缸游动推进过渡海边',
                'prompt' => '鱼儿在鱼缸中来回游动，镜头缓缓推进，穿过鱼缸，过渡到海边。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_FRAME,
                'category_name' => '首尾帧',
                'cover_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/4-1.jpeg',
                'video_url' => '',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/4-1.jpeg',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/4-2.jpeg',
                ],
                'result' => [
                    '',
                ],
            ],
            [
                'title' => '女人转身雾气遮镜换装',
                'prompt' => '女人快速转身，雾气遮住镜头，换成另一套服装。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_FRAME,
                'category_name' => '首尾帧',
                'cover_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/3-1.jpeg',
                'video_url' => '',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/3-1.jpeg',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/3-2.jpeg',
                ],
                'result' => [
                    '',
                ],
            ],
            [
                'title' => '小鸟落草地花朵随风摇曳',
                'prompt' => '飞来一只小鸟落在草地上，周围的花朵随着微风轻轻摇曳。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_FRAME,
                'category_name' => '首尾帧',
                'cover_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/6-1.jpeg',
                'video_url' => '',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/6-1.jpeg',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/6-2.jpeg',
                ],
                'result' => [
                    '',
                ],
            ],
            [
                'title' => '侠客抽剑环绕转巨龙交锋',
                'prompt' => '镜头快速拉近到侠客的面部特写。侠客抽剑出鞘，寒光一闪。镜头环绕侠客旋转，随后迅速拉远，画面切换至腾空而起的巨龙。侠客与巨龙激烈交锋，动作紧凑，节奏疾速。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_FRAME,
                'category_name' => '首尾帧',
                'cover_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/7-1.jpeg',
                'video_url' => '',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/7-1.jpeg',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/7-2.jpeg',
                ],
                'result' => [
                    '',
                ],
            ],
            [
                'title' => '城市天际线白天到日落延时',
                'prompt' => '城市天际线从白天过渡到日落，延时摄影。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_FRAME,
                'category_name' => '首尾帧',
                'cover_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/8-1.jpeg',
                'video_url' => '',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/8-1.jpeg',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/8-2.jpeg',
                ],
                'result' => [
                    '',
                ],
            ],
            [
                'title' => 'FPV视角动态穿梭时空跃迁',
                'prompt' => 'FPV视角动态穿梭，无缝衔接展现时空跃迁。',
                'product_type' => VideoParams::PRODUCT_TYPE_VIDEO,
                'mode' => VideoParams::VIDEO_MODE_FRAME,
                'category_name' => '首尾帧',
                'cover_url' => 'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/5-1.jpeg',
                'video_url' => '',
                'asset' => [
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/5-1.jpeg',
                    'https://ark-common-storage-prod-cn-beijing.tos-cn-beijing.volces.com/presets/experience/gen_video/5-2.jpeg',
                ],
                'result' => [
                    '',
                ],
            ],
        ];
    }

}