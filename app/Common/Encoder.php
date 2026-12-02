<?php

declare(strict_types = 1);

namespace App\Common;

use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Common\StatusCode;
use PhpParser\Node\Name;

class Encoder
{
    private $base;
    private $key = '123456741852963';
    private $chars = '123456789abcdefghijkmnpqrstuvwxyz';
    private $shuffledChars;
    private $keyHash;
    private $charPosMap; // 预生成字符-位置映射表（优化解密查找）

    public function __construct() {
        $this->base = strlen($this->chars);
        $this->keyHash = md5($this->key);
        $this->shuffledChars = $this->shuffleWithKey($this->chars, $this->key);
        // 预生成字符到位置的映射（核心优化：将strpos的O(n)变为O(1)）
        $this->charPosMap = array_flip(str_split($this->shuffledChars));
    }

    /**
     * 基于密钥打乱字符集
     */
    private function shuffleWithKey($str, $key) {
        $strArr = str_split($str);
        $hash = sha1($key);
        $len = count($strArr);

        for ($round = 0; $round < 3; $round++) {
            for ($i = 0; $i < $len; $i++) {
                $pos = hexdec(substr($hash, ($i + $round * 10) % 40, 2)) % $len;
                // 交换位置
                list($strArr[$i], $strArr[$pos]) = array($strArr[$pos], $strArr[$i]);
            }
        }
        return implode('', $strArr);
    }

    /**
     * 数值混淆（加密前处理）
     */
    private function mixNumber($num) {
        $a = hexdec(substr($this->keyHash, 0, 8)) % 1000 + 1000;
        $b = hexdec(substr($this->keyHash, 8, 8)) % 9999 + 1;
        
        $mixed = ($num * $a + $b) % 99999999;
        $mixed = $mixed ^ hexdec(substr($this->keyHash, 16, 8));
        return $mixed;
    }

    /**
     * 数值还原（解密后处理）
     */
    private function unmixNumber($mixed) {
        $a = hexdec(substr($this->keyHash, 0, 8)) % 1000 + 1000;
        $b = hexdec(substr($this->keyHash, 8, 8)) % 9999 + 1;
        
        $mixed = $mixed ^ hexdec(substr($this->keyHash, 16, 8));
        $invA = $this->modInverse($a, 99999999);
        return (($mixed - $b + 99999999) % 99999999) * $invA % 99999999;
    }

    /**
     * 优化的逆元计算（使用扩展欧几里得算法替代暴力循环）
     */
    private function modInverse($a, $mod) {
        static $cache = []; // 缓存逆元结果，避免重复计算
        $key = $a . '_' . $mod;
        
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        
        $m0 = $mod;
        $y = 0;
        $x = 1;
        
        if ($mod == 1) {
            $cache[$key] = 0;
            return 0;
        }
        
        while ($a > 1) {
            $q = (int)($a / $mod);
            $t = $mod;
            
            $mod = $a % $mod;
            $a = $t;
            $t = $y;
            
            $y = $x - $q * $y;
            $x = $t;
        }
        
        // 确保x为正数
        if ($x < 0) {
            $x += $m0;
        }
        
        $cache[$key] = $x;
        return $x;
    }

    /**
     * 加密数字为6-8位字符串
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "encodeuni:#{num}",ttl:720000)]
    public function encode($num) {
        if (!is_numeric($num) || $num < 0 || $num > 99999999) {
            StatusCode::ERR('加密失败，仅支持0-99999999的数字');
        }
        $num = (int)$num;
        $mixed = $this->mixNumber($num);
        $result = '';
        
        do {
            $result = $this->shuffledChars[$mixed % $this->base] . $result;
            $mixed = (int)($mixed / $this->base);
        } while ($mixed > 0);
        
        // 确保至少6位
        $len = strlen($result);
        if ($len < 6) {
            $result = str_pad($result, 6, $this->shuffledChars[0], STR_PAD_LEFT);
        }
        $this->delcache($num);
        return $this->permuteChars($result);
    }

    
    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "encodeuni:#{num}")]
    public function delcache($num) {}

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "decodeuni:#{str}")]
    public function deldecache($str) {}

    /**
     * 解密字符串为数字
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "decodeuni:#{str}",ttl:720000)]
    public function decode($str) {
        // 还原字符顺序
        $str = $this->unpermuteChars($str);
        
        // 移除补位字符
        $str = ltrim($str, $this->shuffledChars[0]);
        if ($str === '') {
            $str = $this->shuffledChars[0];
        }
        
        $mixed = 0;
        $strLen = strlen($str);
        
        // 使用预生成的映射表快速查找字符位置（核心优化点）
        for ($i = 0; $i < $strLen; $i++) {
            $char = $str[$i];
            // 直接从映射表获取位置，替代strpos
            if (!isset($this->charPosMap[$char])) {
                StatusCode::ERR('解密失败，包含无效字符');
            }
            $pos = $this->charPosMap[$char];
            $mixed = $mixed * $this->base + $pos;
        }
        $this->deldecache($str);
        return $this->unmixNumber($mixed);
    }



    /**
     * 字符位置置换（优化：使用数组切片替代循环位移）
     */
    private function permuteChars($str) {
        $arr = str_split($str);
        $len = count($arr);
        $hashPos = hexdec(substr($this->keyHash, 24, 4)) % $len;
        $shift = hexdec(substr($this->keyHash, 28, 2)) % ($len - 1) + 1;
        
        // 用数组切片实现循环右移（替代多次pop/unshift）
        $arr = array_merge(
            array_slice($arr, -$shift),  // 取末尾$shift个元素
            array_slice($arr, 0, $len - $shift)  // 取前面剩余元素
        );
        
        // 交换特定位置字符
        $swapPos = ($hashPos + 3) % $len;
        list($arr[$hashPos], $arr[$swapPos]) = array($arr[$swapPos], $arr[$hashPos]);
        
        return implode('', $arr);
    }

    /**
     * 还原字符位置（优化：使用数组切片替代循环位移）
     */
    private function unpermuteChars($str) {
        $arr = str_split($str);
        $len = count($arr);
        $hashPos = hexdec(substr($this->keyHash, 24, 4)) % $len;
        $shift = hexdec(substr($this->keyHash, 28, 2)) % ($len - 1) + 1;
        
        // 先还原交换的字符
        $swapPos = ($hashPos + 3) % $len;
        list($arr[$hashPos], $arr[$swapPos]) = array($arr[$swapPos], $arr[$hashPos]);
        
        // 用数组切片实现循环左移（替代多次shift/push）
        $arr = array_merge(
            array_slice($arr, $shift),  // 取$shift位置后的元素
            array_slice($arr, 0, $shift)  // 取前面$shift个元素
        );
        
        return implode('', $arr);
    }
}