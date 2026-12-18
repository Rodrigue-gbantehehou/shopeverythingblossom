<?php

namespace App\Controller\Api;

use App\Entity\CampaignBanner;
use App\Entity\CampaignBannerTranslation;
use App\Entity\Category;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/banners', name: 'api_v1_admin_banners_')]
final class AdminBannerController
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $projectDir) {}

    #[Route('', methods: ['GET'])]
    #[IsGranted('permission.content.read', statusCode: 403)]
    #[OA\Get(path: '/api/v1/admin/banners', operationId: 'listAdminBanners', summary: 'List campaign banners', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Banners')])]
    public function list(EntityManagerInterface $em, ApiResponseFactory $r): JsonResponse { $items=$em->getRepository(CampaignBanner::class)->findBy([],['position'=>'ASC']);return $this->private($r->success(array_map($this->data(...),$items))); }

    #[Route('', methods: ['POST'])]
    #[IsGranted('permission.content.manage', statusCode: 403)]
    #[OA\Post(path: '/api/v1/admin/banners', operationId: 'createAdminBanner', summary: 'Create campaign banner using an uploaded local media path', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')), responses: [new OA\Response(response: 201, description: 'Banner created'), new OA\Response(response: 422, description: 'Invalid banner')])]
    public function create(Request $request,EntityManagerInterface $em,ApiResponseFactory $r): JsonResponse
    {
        $d=$this->body($request);if(!$this->valid($d,$em))return $this->error($r,422,'invalid_banner_payload');
        $b=new CampaignBanner($d['imagePath']??null,$d['kind']??'product');$this->apply($b,$d);$em->persist($b);$em->flush();return $this->private($r->success($this->data($b),[],201));
    }

    #[Route('/{id}',requirements:['id'=>'[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'],methods:['PUT'])]
    #[IsGranted('permission.content.manage', statusCode: 403)]
    #[OA\Put(path: '/api/v1/admin/banners/{id}', operationId: 'updateAdminBanner', summary: 'Replace banner fields and translations', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string',format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')), responses: [new OA\Response(response: 200, description: 'Banner updated'),new OA\Response(response: 404,description:'Banner not found'),new OA\Response(response:422,description:'Invalid banner')])]
    public function update(string $id,Request $request,EntityManagerInterface $em,ApiResponseFactory $r): JsonResponse
    {
        $b=$em->find(CampaignBanner::class,strtolower($id));if(!$b)return $this->error($r,404,'not_found');$d=$this->body($request);if(!$this->valid($d,$em))return $this->error($r,422,'invalid_banner_payload');
        $b->getTranslations()->clear();$this->apply($b,$d);$em->flush();return $this->private($r->success($this->data($b)));
    }

    #[Route('/{id}',requirements:['id'=>'[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'],methods:['DELETE'])]
    #[IsGranted('permission.content.manage', statusCode: 403)]
    #[OA\Delete(path: '/api/v1/admin/banners/{id}', operationId: 'deleteAdminBanner', summary: 'Delete a campaign banner', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string',format: 'uuid'))], responses: [new OA\Response(response: 204,description:'Banner deleted'),new OA\Response(response:404,description:'Banner not found')])]
    public function delete(string $id,EntityManagerInterface $em,ApiResponseFactory $r): JsonResponse { $b=$em->find(CampaignBanner::class,strtolower($id));if(!$b)return $this->error($r,404,'not_found');$em->remove($b);$em->flush();return $this->private(new JsonResponse(null,204)); }

    private function valid(array $d, EntityManagerInterface $em): bool
    {
        $kind=$d['kind']??'product';
        if(!in_array($kind,['product','message'],true)||!is_array($d['translations']??null)||!isset($d['translations']['en']))return false;
        $imagePath=$d['imagePath']??null;
        if($kind==='product'&&(!is_string($imagePath)||!preg_match('#^/media/[a-f0-9]{32}\.(?:jpg|png|webp)$#',$imagePath)||!is_file($this->projectDir.'/public'.$imagePath)))return false;
        if($kind==='message'&&($imagePath!==null||($d['mobileImagePath']??null)!==null))return false;
        if(array_diff(array_keys($d['translations']),['en','fr']))return false;
        foreach($d['translations'] as $t){
            if(!is_array($t)||!is_string($t['heading']??null)||trim($t['heading'])===''||mb_strlen($t['heading'])>180||(isset($t['body'])&&(!is_string($t['body'])||mb_strlen($t['body'])>20000)))return false;
            if($kind==='message'){
                $label=$t['callToActionLabel']??null;$reference=$t['callToActionReference']??null;
                if(!is_string($label)||trim($label)===''||mb_strlen($label)>80||!is_string($reference))return false;
                if($reference!=='shop'){
                    if(!preg_match('/^category:([0-9a-f-]{36})$/i',$reference,$match))return false;
                    $category=$em->getRepository(Category::class)->find(strtolower($match[1]));
                    if(!$category||!$category->isActive())return false;
                }
            }
        }
        if(isset($d['mobileImagePath'])&&$d['mobileImagePath']!==null&&(!is_string($d['mobileImagePath'])||!preg_match('#^/media/[a-f0-9]{32}\.(?:jpg|png|webp)$#',$d['mobileImagePath'])||!is_file($this->projectDir.'/public'.$d['mobileImagePath'])))return false;
        if(!is_numeric($d['position']??0)||!is_bool($d['active']??true))return false;
        foreach(['startsAt','endsAt'] as $k)if(isset($d[$k])&&$d[$k]!==null){if(!is_string($d[$k]))return false;try{new \DateTimeImmutable($d[$k]);}catch(\Throwable){return false;}}
        if(isset($d['startsAt'],$d['endsAt'])&&$d['startsAt']!==null&&$d['endsAt']!==null&&new \DateTimeImmutable($d['startsAt'])>new \DateTimeImmutable($d['endsAt']))return false;
        return true;
    }
    private function apply(CampaignBanner $b,array $d): void { $b->setKind($d['kind']??'product')->setImagePath($d['imagePath']??null)->setMobileImagePath($d['mobileImagePath']??null)->setPosition((int)($d['position']??0))->setActive($d['active']??true);$start=isset($d['startsAt'])?new \DateTimeImmutable($d['startsAt']):null;$end=isset($d['endsAt'])?new \DateTimeImmutable($d['endsAt']):null;$b->setSchedule($start,$end);foreach($d['translations'] as $lang=>$v){$t=new CampaignBannerTranslation($lang,$v['heading']);$t->setBody($v['body']??null);$t->setCallToActionLabel($v['callToActionLabel']??null);$t->setCallToActionReference($v['callToActionReference']??null);$b->addTranslation($t);} }
    private function data(CampaignBanner $b): array { $translations=[];foreach($b->getTranslations() as $t)$translations[$t->getLocale()]=['heading'=>$t->getHeading(),'body'=>$t->getBody(),'callToActionLabel'=>$t->getCallToActionLabel(),'callToActionReference'=>$t->getCallToActionReference()];return ['id'=>$b->getId(),'kind'=>$b->getKind(),'imagePath'=>$b->getImagePath(),'mobileImagePath'=>$b->getMobileImagePath(),'position'=>$b->getPosition(),'active'=>$b->isActive(),'startsAt'=>$b->getStartsAt()?->format(DATE_ATOM),'endsAt'=>$b->getEndsAt()?->format(DATE_ATOM),'translations'=>$translations]; }
    private function body(Request $r): array { $d=json_decode($r->getContent(),true);return is_array($d)?$d:[]; }
    private function error(ApiResponseFactory $r,int $s,string $c): JsonResponse { return $this->private($r->failure([['status'=>(string)$s,'code'=>$c,'message'=>'The banner request could not be processed.']],$s)); }
    private function private(JsonResponse $r): JsonResponse { $r->headers->set('Cache-Control','private, no-store');return $r; }
}
