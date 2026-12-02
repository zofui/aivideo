<?php

namespace App\Server\Aivideo;


use App\Common\StatusCode;
use App\Model\Aivideo\AiworkChat;
use App\Model\Aivideo\AiworkChatResult;
use App\Model\Aivideo\AiworkTask;

use App\Server\Aivideo\VideoParams;

class ChatServer
{
    


    /**
     * 查询对话列表
     */
    public function getChats(
        int|string $uniacid,
        int|string $workspaceId,
        string $productType = ''
    ): array
    {
        $query = AiworkChat::where('uniacid',intval($uniacid));
        if(!empty($workspaceId)){
            $query->where('workspace_id',intval($workspaceId));
        }
        if($productType !== ''){
            $query->where('product_type',$productType);
        }else{
            $query->where('product_type','<>',VideoParams::PRODUCT_TYPE_BATCH);
        }
        $rows = $query->orderBy('updated_at','desc')->orderBy('id','desc')->limit(20)->get()->toArray();
        $list = [];
        foreach($rows as $row){
            $list[] = [
                'id' => intval($row['id']),
                'workspace_id' => intval($row['workspace_id']),
                'product_type' => (string)($row['product_type'] ?? 'chat'),
                'title' => (string)($row['title'] ?? ''),
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_at' => (string)($row['updated_at'] ?? ''),
            ];
        }
        return [
            'list' => $list,
            'total' => count($list),
        ];
    }



    public function createChat(
        int|string $uniacid,
        int|string $adminid,
        int|string $workspaceId,
        string $productType,
        string $title
    ): int {
        $id = AiworkChat::insertGetId([
            'uniacid' => intval($uniacid),
            'adminid' => intval($adminid),
            'workspace_id' => intval($workspaceId),
            'product_type' => $productType,
            'title' => mb_substr(trim($title),0,100) ?: '新对话',
        ]);
        if(empty($id)){
            StatusCode::ERR('创建对话失败');
        }

        if($productType == VideoParams::PRODUCT_TYPE_BATCH){
            AiworkChat::where('id', $id)->where('uniacid', intval($uniacid))->update([
                'batch_data' => json_encode([
                    'version' => VideoParams::BATCH_DATA_VERSION,
                    'common_config' => [],
                    'viewport' => [],
                    'submit_token' => '',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            ]);
        }
        $this->touchChat($uniacid, $id);

        return intval($id);
    }




    public function getChat(int|string $uniacid,int|string $chatid): array
    {
        $chat = AiworkChat::where('id',intval($chatid))
            ->where('uniacid',intval($uniacid))
            ->first();
        if(empty($chat['id'])){
            StatusCode::ERR('对话不存在');
        }
        return $chat->toArray();
    }


    public function getChatHistory(int|string $uniacid,int|string $chatid,int $limit=20): array
    {
        if(empty($chatid)){
            return [];
        }
        $rows = AiworkTask::where('uniacid',intval($uniacid))
            ->where('chatid',intval($chatid))
            ->where('product_id',VideoParams::PRODUCT_TYPE_CHAT)
            ->where('status','done')
            ->orderBy('id','desc')
            ->limit($limit)
            ->get()
            ->toArray();
        $rows = array_reverse($rows);
        $taskIds = array_column($rows,'id');
        $chatResults = [];
        if($taskIds !== []){
            foreach(AiworkChatResult::where('uniacid',intval($uniacid))
                ->whereIn('taskid',$taskIds)
                ->get()
                ->toArray() as $chatResult){
                $chatResults[intval($chatResult['taskid'])] = $chatResult;
            }
        }
        foreach($rows as &$row){
            $chatResult = $chatResults[intval($row['id'] ?? 0)] ?? null;
            if($chatResult !== null){
                $row['chat_result'] = $chatResult;
            }
        }
        unset($row);
        return $rows;
    }


    public function touchChat(int|string $uniacid,int|string $chatid): void
    {
        if(empty($chatid)){
            return;
        }
        AiworkChat::where('id',intval($chatid))
            ->where('uniacid',intval($uniacid))
            ->update(['updated_at' => date('Y-m-d H:i:s')]);
    }

    
    public function updateChat(int|string $uniacid,int|string $chatid,array $data): void
    {
        if(empty($chatid)){
            return;
        }
        AiworkChat::where('id',intval($chatid))
            ->where('uniacid',intval($uniacid))
            ->update($data);
    }

}