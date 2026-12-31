<?php

namespace App\Controller\Api;

use App\Activity\ActivityFields;
use App\Activity\ActivityRecorder;
use App\Entity\CampaignBanner;
use App\Entity\Category;
use App\Entity\ProductImage;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/media', name: 'api_v1_admin_media_')]
final class AdminMediaController
{
    private const MAX_BYTES = 5242880;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $projectDir, private readonly ActivityRecorder $activity) {}

    #[Route('', methods: ['GET'])]
    #[IsGranted('permission.media.read', statusCode: 403)]
    #[OA\Get(path: '/api/v1/admin/media', operationId: 'listAdminMedia', summary: 'List locally stored uploaded media', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Media references')])]
    public function list(ApiResponseFactory $responses): JsonResponse
    {
        $files=glob($this->directory().'/*')?:[]; $items=[];
        foreach($files as $file)if(is_file($file)&&preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/',basename($file)))$items[]=['path'=>'/media/'.basename($file),'size'=>filesize($file)?:0];
        return $this->private($responses->success($items));
    }

    #[Route('', methods: ['POST'])]
    #[IsGranted('permission.media.manage', statusCode: 403)]
    #[OA\Post(path: '/api/v1/admin/media', operationId: 'uploadAdminMedia', summary: 'Upload an image to local public media storage', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(type: 'object', required: ['file'], properties: [new OA\Property(property: 'file', type: 'string', format: 'binary')]))), responses: [new OA\Response(response: 201, description: 'Image stored'), new OA\Response(response: 422, description: 'Unsupported or invalid image')])]
    public function upload(Request $request, ApiResponseFactory $responses): JsonResponse
    {
        $file=$request->files->get('file');
        if(!$file instanceof UploadedFile||!$file->isValid()||$file->getSize()>self::MAX_BYTES)return $this->error($responses,422,'invalid_media_file');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        if(!isset(self::TYPES[$mime]))return $this->error($responses,422,'unsupported_media_type');
        $name=bin2hex(random_bytes(16)).'.'.self::TYPES[$mime];
        (new Filesystem())->mkdir($this->directory(),0755);
        try{$file->move($this->directory(),$name);}catch(\Throwable){return $this->error($responses,422,'media_storage_failed');}
        // The file is already stored and the shop would not show it anywhere: an unavailable log is reported, not hidden.
        try{$this->activity->record('content','created','media',null,$name,[ActivityFields::change('path','text',null,'/media/'.$name)]);}catch(\Throwable $e){(new Filesystem())->remove($this->directory().'/'.$name);throw $e;}
        return $this->private($responses->success(['path'=>'/media/'.$name,'size'=>filesize($this->directory().'/'.$name)?:0],[],201));
    }

    #[Route('/{name}', requirements: ['name' => '[a-f0-9]{32}\.(?:jpg|png|webp)'], methods: ['DELETE'])]
    #[IsGranted('permission.media.manage', statusCode: 403)]
    #[OA\Delete(path: '/api/v1/admin/media/{name}', operationId: 'deleteAdminMedia', summary: 'Delete an uploaded image not referenced by a product, banner or category', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'name', in: 'path', required: true, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 204, description: 'Image deleted'), new OA\Response(response: 409, description: 'Image is referenced by a product, banner or category'), new OA\Response(response: 404, description: 'Image not found')])]
    public function delete(string $name, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        if(!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/',$name))return $this->error($responses,404,'not_found');
        if($em->getRepository(CampaignBanner::class)->findOneBy(['imagePath'=>'/media/'.$name])||$em->getRepository(CampaignBanner::class)->findOneBy(['mobileImagePath'=>'/media/'.$name])||$em->getRepository(ProductImage::class)->findOneBy(['path'=>'/media/'.$name])||$em->getRepository(Category::class)->findOneBy(['imagePath'=>'/media/'.$name]))return $this->error($responses,409,'media_in_use');
        $path=$this->directory().'/'.$name;if(!is_file($path))return $this->error($responses,404,'not_found');
        $em->wrapInTransaction(function()use($path,$name):void{$this->activity->record('content','deleted','media',null,$name,[ActivityFields::change('path','text','/media/'.$name,null)]);if(!unlink($path))throw new \RuntimeException('The image could not be deleted.');});
        return $this->private(new JsonResponse(null,204));
    }

    private function directory(): string { return $this->projectDir.'/public/media'; }
    private function error(ApiResponseFactory $r,int $status,string $code): JsonResponse { return $this->private($r->failure([['status'=>(string)$status,'code'=>$code,'message'=>'The media request could not be processed.']],$status)); }
    private function private(JsonResponse $r): JsonResponse { $r->headers->set('Cache-Control','private, no-store');return $r; }
}
