<?php

namespace App\Contracts;

interface StorageDriver
{
    /**
     * 上传文件
     * 
     * @param string $path 存储路径
     * @param \Illuminate\Http\UploadedFile|string $file 文件对象或路径
     * @return array ['path' => '', 'size' => 0, 'hash' => '']
     */
    public function upload(string $path, $file): array;
    
    /**
     * 删除文件
     * 
     * @param string $path 存储路径
     * @return bool
     */
    public function delete(string $path): bool;
    
    /**
     * 批量删除文件
     * 
     * @param array $paths
     * @return bool
     */
    public function deleteMultiple(array $paths): bool;
    
    /**
     * 获取文件访问URL
     * 
     * @param string $path 存储路径
     * @param int $expires 过期时间(秒)，0表示永久
     * @return string
     */
    public function getUrl(string $path, int $expires = 3600): string;
    
    /**
     * 获取文件内容
     * 
     * @param string $path
     * @return string
     */
    public function get(string $path): string;
    
    /**
     * 获取文件流
     * 
     * @param string $path
     * @return resource
     */
    public function readStream(string $path);
    
    /**
     * 检查文件是否存在
     * 
     * @param string $path
     * @return bool
     */
    public function exists(string $path): bool;
    
    /**
     * 获取文件大小
     * 
     * @param string $path
     * @return int
     */
    public function size(string $path): int;
    
    /**
     * 复制文件
     * 
     * @param string $from
     * @param string $to
     * @return bool
     */
    public function copy(string $from, string $to): bool;
    
    /**
     * 移动文件
     * 
     * @param string $from
     * @param string $to
     * @return bool
     */
    public function move(string $from, string $to): bool;
    
    /**
     * 获取驱动名称
     * 
     * @return string
     */
    public function getDriverName(): string;
}
