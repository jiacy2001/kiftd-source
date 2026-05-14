<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Services\Storage\StorageManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FileController extends Controller
{
    protected StorageManager $storage;

    public function __construct(StorageManager $storage)
    {
        $this->middleware('auth:sanctum');
        $this->storage = $storage;
    }

    public function index(Request $request)
    {
        $folderId = $request->input('folder_id', 0);
        $userId = Auth::id();

        $query = File::where('user_id', $userId)
            ->where('parent_id', $folderId)
            ->orderBy('is_folder', 'desc')
            ->orderBy('name', 'asc');

        $files = $query->paginate(50);

        return response()->json([
            'success' => true,
            'data' => $files
        ]);
    }

    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:10240000', // 10GB max
            'folder_id' => 'nullable|integer',
        ]);

        $user = Auth::user();
        $file = $request->file('file');
        $folderId = $request->input('folder_id', 0);

        $this->checkStorageQuota($user, $file->getSize());

        $extension = $file->getClientOriginalExtension();
        $fileName = $file->getClientOriginalName();
        $uniqueName = date('YmdHis') . '_' . Str::random(16) . '.' . $extension;
        $storagePath = date('Y/m/d') . '/' . $uniqueName;

        try {
            DB::beginTransaction();

            $result = $this->storage->upload($storagePath, $file);

            $fileRecord = File::create([
                'uuid' => (string) Str::uuid(),
                'name' => $fileName,
                'original_name' => $fileName,
                'mime_type' => $file->getMimeType(),
                'size' => $result['size'],
                'extension' => $extension,
                'hash' => $result['hash'],
                'parent_id' => $folderId,
                'user_id' => $user->id,
                'storage_driver' => $this->storage->getDriverName(),
                'storage_path' => $result['path'],
                'is_folder' => false,
                'constraint_level' => 0,
            ]);

            $this->updateUserStorageUsed($user, $result['size']);

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $fileRecord,
                'message' => 'Upload successful'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Upload failed: ' . $e->getMessage()
            ], 500);
        }
    }

    public function download(Request $request, $id)
    {
        $file = File::where('user_id', Auth::id())->findOrFail($id);

        if ($file->is_folder) {
            return response()->json([
                'success' => false,
                'message' => 'Folders cannot be downloaded'
            ], 400);
        }

        $url = $this->storage->getUrl($file->storage_path, 3600);

        return response()->json([
            'success' => true,
            'data' => [
                'url' => $url,
                'name' => $file->name,
                'size' => $file->size
            ]
        ]);
    }

    public function stream(Request $request, $id)
    {
        $file = File::where('user_id', Auth::id())->findOrFail($id);

        if ($file->is_folder) {
            abort(400, 'Folders cannot be streamed');
        }

        $stream = $this->storage->readStream($file->storage_path);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
        }, 200, [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => 'inline; filename="' . $file->name . '"',
            'Content-Length' => $file->size,
        ]);
    }

    public function delete(Request $request)
    {
        $ids = $request->input('ids', []);
        $userId = Auth::id();

        $files = File::where('user_id', $userId)->whereIn('id', $ids)->get();

        if ($files->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No files found'
            ], 404);
        }

        try {
            DB::beginTransaction();

            $totalSize = 0;
            foreach ($files as $file) {
                $totalSize += $file->size;
                
                if (!$file->is_folder) {
                    $this->storage->delete($file->storage_path);
                } else {
                    $this->deleteFolderRecursively($file);
                }
                
                $file->delete();
            }

            $this->updateUserStorageUsed(Auth::user(), -$totalSize);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Deleted successfully'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Delete failed: ' . $e->getMessage()
            ], 500);
        }
    }

    public function createFolder(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|integer',
        ]);

        $userId = Auth::id();
        $parentId = $request->input('parent_id', 0);
        $name = $request->input('name');

        $exists = File::where('user_id', $userId)
            ->where('parent_id', $parentId)
            ->where('name', $name)
            ->where('is_folder', true)
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'Folder already exists'
            ], 400);
        }

        $folder = File::create([
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'original_name' => $name,
            'mime_type' => 'directory',
            'size' => 0,
            'extension' => '',
            'hash' => '',
            'parent_id' => $parentId,
            'user_id' => $userId,
            'storage_driver' => 'local',
            'storage_path' => '',
            'is_folder' => true,
            'constraint_level' => 0,
        ]);

        return response()->json([
            'success' => true,
            'data' => $folder,
            'message' => 'Folder created'
        ]);
    }

    protected function checkStorageQuota($user, $fileSize)
    {
        $quota = $user->storage_quota ?? 10 * 1024 * 1024 * 1024; // 10GB default
        $used = $user->storage_used ?? 0;

        if ($used + $fileSize > $quota) {
            abort(400, 'Storage quota exceeded');
        }
    }

    protected function updateUserStorageUsed($user, $delta)
    {
        $user->storage_used = max(0, ($user->storage_used ?? 0) + $delta);
        $user->save();
    }

    protected function deleteFolderRecursively(File $folder)
    {
        $children = $folder->children;
        foreach ($children as $child) {
            if ($child->is_folder) {
                $this->deleteFolderRecursively($child);
            } else {
                $this->storage->delete($child->storage_path);
            }
            $child->delete();
        }
    }
}
