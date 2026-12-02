<?php

declare(strict_types = 1);

namespace App\Server\Com;

use Hyperf\Di\Annotation\Inject;
use App\Common\StatusCode;
use App\Common\Util;

use App\Annotation\Avalidate;

use Vartruexuan\HyperfExcel\Excel;
use Vartruexuan\HyperfExcel\Data\Export\ExportConfig;
use Vartruexuan\HyperfExcel\Data\Import\ImportConfig;
use Vartruexuan\HyperfExcel\Data\Export\Column;
use Vartruexuan\HyperfExcel\Data\Export\Sheet;
use Vartruexuan\HyperfExcel\Data\Import\Sheet as importSeet;
use Vartruexuan\HyperfExcel\Data\Import\Column as importColumn;

class ExcelServer
{


    #[Inject]
    protected Excel $excel;


    /**
     * 导出excel
     */
    /*
    $config->setSheets([
        new Sheet([
            'name' => 'sheet1',
            'columns' => [
                new Column([
                    'title' => '用户名',
                    'field' => 'username',
                ]),
                new Column([
                    'title' => '姓名',
                    'field' => 'name',
                ]),
                new Column([
                    'title' => '年龄',
                    'field' => 'age',
                ]),
            ],
            'data' => [
                ['username'=>1,'name'=>2,'age'=>3],
                ['username'=>1,'name'=>2,'age'=>3],
                ['username'=>1,'name'=>2,'age'=>3],
            ],
        ])
    ]);
    */
    public function export($data)
    {
        $config = new ExportConfig();

        if(empty($data['columns'])){
            StatusCode::ERR('数据格式不正确');
        }

        $columns = [];
        foreach($data['columns'] as $v){
            $item = [
                'title' => $v['title'],
                'field' => $v['field'],
                'width' => $v['width'],
                'height' => $v['height'] ?? 20,
            ];
            $columns[] = new Column($item);
        }

        $sheet = [
            new Sheet([
                'name' => 'sheet1',
                'columns' => $columns,
                'data' => $data['data'],
            ])
        ];

        $config->setSheets($sheet);
        $rs = $this->excel->export($config);
        return $rs;
    }
    

    
    public function import($path,$columns,$callback = null)
    {
        $config = new ImportConfig();
        $config->setPath($path);

        $columnslist = [];
        foreach($columns as $v){
            $item = [
                'title' => $v['title'],
                'field' => $v['field'],
                'type' => importColumn::TYPE_STRING,
            ];
            $columnslist[] = new Column($item);
        }

        $sheet = [
            new importSeet([
                'name' => 'sheet1',
                'readType' => 'name',
                'headerIndex' => 1,
                'columns' => $columnslist,
                'callback' => $callback,
            ])
        ];

        $config->setSheets($sheet);
        $config->isAsync = false;
        $rs = $this->excel->import($config);

        $progressRecord = $this->excel->getProgressRecord($rs->token);

        /*
        object(Vartruexuan\HyperfExcel\Progress\ProgressData)#3965 (6) {
        ["total"]=>
        int(10)
        ["progress"]=>
        int(10)
        ["success"]=>
        int(0)
        ["fail"]=>
        int(10)
        ["status"]=>
        int(6)
        ["message"]=>
        string(0) ""
        }
        */
        return [
            'token' => $rs->token,
            'total' => $progressRecord->progress->total,
            'success' => $progressRecord->progress->success,
            'fail' => $progressRecord->progress->fail,
            'progress' => $progressRecord->progress->progress,
        ];
    }


}