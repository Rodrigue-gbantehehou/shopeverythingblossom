<?php

namespace App\Controller\Api;

use App\Entity\CmsPage;
use App\Entity\CmsPageTranslation;
use App\Entity\FaqItem;
use App\Entity\FaqTranslation;
use App\Repository\CmsPageRepository;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin', name: 'api_v1_admin_content_')]
final class AdminContentController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('/pages', methods: ['GET'])]
    #[IsGranted('permission.content.read', statusCode: 403)]
    #[OA\Get(path: '/api/v1/admin/pages', operationId: 'listAdminPages', summary: 'List CMS pages and translations', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Paginated CMS pages')])]
    public function pages(Request $request, CmsPageRepository $pages, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $items = $pages->findAdminPage($page, $size);
        $total = $pages->countAll();

        return $this->private($responses->success(array_map(fn (CmsPage $item) => $this->pageData($item), $items), ['pagination' => [
            'page' => $page,
            'size' => $size,
            'totalItems' => $total,
            'totalPages' => (int) ceil($total / $size),
        ]]));
    }

    #[Route('/pages', methods: ['POST'])]
    #[IsGranted('permission.content.manage', statusCode: 403)]
    #[OA\Post(path: '/api/v1/admin/pages', operationId: 'createAdminPage', summary: 'Create a CMS page with English and optional French content', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')), responses: [new OA\Response(response: 201, description: 'Page created'), new OA\Response(response: 422, description: 'Invalid page payload')])]
    public function createPage(Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $d = $this->body($request);
        if (!is_string($d['key'] ?? null) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/', $d['key']) || !is_array($d['translations'] ?? null) || !isset($d['translations']['en'])) return $this->invalid($responses);
        if ($em->getRepository(CmsPage::class)->findOneBy(['key' => $d['key']])) return $this->error($responses, 409, 'page_key_exists');
        if (!$this->validLocales($d['translations']) || !$this->validPageTranslations($d['translations'])) return $this->invalid($responses);
        $page = new CmsPage($d['key']);
        $this->pageTranslations($page, $d['translations']);
        if (($d['published'] ?? false) === true) $page->publish();
        $em->persist($page); $em->flush();
        return $this->private($responses->success($this->pageData($page), [], 201));
    }

    #[Route('/pages/{id}', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['PUT'])]
    #[IsGranted('permission.content.manage', statusCode: 403)]
    #[OA\Put(path: '/api/v1/admin/pages/{id}', operationId: 'updateAdminPage', summary: 'Replace CMS page translations and publication state', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')), responses: [new OA\Response(response: 200, description: 'Page updated'), new OA\Response(response: 404, description: 'Page not found'), new OA\Response(response: 422, description: 'Invalid page payload')])]
    public function updatePage(string $id, Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $page = $em->find(CmsPage::class, strtolower($id)); if (!$page) return $this->error($responses, 404, 'not_found');
        $d = $this->body($request);
        if (!is_array($d['translations'] ?? null) || !isset($d['translations']['en']) || !is_bool($d['published'] ?? null) || !$this->validLocales($d['translations']) || !$this->validPageTranslations($d['translations'])) return $this->invalid($responses);
        $page->getTranslations()->clear(); $this->pageTranslations($page, $d['translations']);
        $d['published'] ? $page->publish() : $page->unpublish(); $em->flush();
        return $this->private($responses->success($this->pageData($page)));
    }

    #[Route('/faqs', methods: ['GET'])]
    #[IsGranted('permission.content.read', statusCode: 403)]
    #[OA\Get(path: '/api/v1/admin/faqs', operationId: 'listAdminFaqs', summary: 'List FAQ items and translations', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'FAQ items')])]
    public function faqs(EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $items = $em->getRepository(FaqItem::class)->findBy([], ['position' => 'ASC']);
        return $this->private($responses->success(array_map(fn (FaqItem $i) => $this->faqData($i), $items)));
    }

    #[Route('/faqs', methods: ['POST'])]
    #[IsGranted('permission.content.manage', statusCode: 403)]
    #[OA\Post(path: '/api/v1/admin/faqs', operationId: 'createAdminFaq', summary: 'Create an FAQ item with English and optional French content', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')), responses: [new OA\Response(response: 201, description: 'FAQ created'), new OA\Response(response: 422, description: 'Invalid FAQ payload')])]
    public function createFaq(Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $d=$this->body($request); if (!is_array($d['translations']??null) || !isset($d['translations']['en']) || !$this->validLocales($d['translations'])) return $this->invalid($responses);
        $item=new FaqItem((int)($d['position']??0)); $item->setPublished((bool)($d['published']??false));
        if (!$this->faqTranslations($item,$d['translations'])) return $this->invalid($responses);
        $em->persist($item); $em->flush(); return $this->private($responses->success($this->faqData($item),[],201));
    }

    #[Route('/faqs/{id}', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['PUT'])]
    #[IsGranted('permission.content.manage', statusCode: 403)]
    #[OA\Put(path: '/api/v1/admin/faqs/{id}', operationId: 'updateAdminFaq', summary: 'Replace FAQ translations, position and publication state', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')), responses: [new OA\Response(response: 200, description: 'FAQ updated'), new OA\Response(response: 404, description: 'FAQ not found'), new OA\Response(response: 422, description: 'Invalid FAQ payload')])]
    public function updateFaq(string $id, Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $item=$em->find(FaqItem::class,strtolower($id)); if(!$item)return $this->error($responses,404,'not_found');
        $d=$this->body($request); if(!is_array($d['translations']??null)||!isset($d['translations']['en'])||!is_numeric($d['position']??null)||!is_bool($d['published']??null)||!$this->validLocales($d['translations']))return $this->invalid($responses);
        $item->getTranslations()->clear(); if(!$this->faqTranslations($item,$d['translations']))return $this->invalid($responses);
        $item->setPosition((int)$d['position'])->setPublished($d['published']); $em->flush(); return $this->private($responses->success($this->faqData($item)));
    }

    private function pageTranslations(CmsPage $page,array $translations): void { foreach(['en','fr'] as $lang){$t=$translations[$lang]??null;if(!is_array($t)||!is_string($t['title']??null)||!is_string($t['body']??null))continue;$x=new CmsPageTranslation($lang,$t['title'],$t['body']);$x->setSlug($t['slug']??null)->setSeoTitle($t['seoTitle']??null)->setSeoDescription($t['seoDescription']??null);$page->addTranslation($x);} }
    private function validLocales(array $translations): bool { foreach(array_keys($translations) as $locale)if(!in_array($locale,['en','fr'],true))return false;return true; }
    private function validPageTranslations(array $translations): bool { foreach($translations as $t){if(!is_array($t)||!is_string($t['title']??null)||trim($t['title'])===''||mb_strlen($t['title'])>180||!is_string($t['body']??null))return false;foreach(['slug'=>180,'seoTitle'=>180,'seoDescription'=>320] as $field=>$max)if(isset($t[$field])&&(!is_string($t[$field])||mb_strlen($t[$field])>$max))return false;}return true; }
    private function faqTranslations(FaqItem $item,array $translations): bool { foreach(['en','fr'] as $lang){$t=$translations[$lang]??null;if($t===null)continue;if(!is_array($t)||!is_string($t['question']??null)||trim($t['question'])===''||mb_strlen($t['question'])>240||!is_string($t['answer']??null)||trim($t['answer'])===''||mb_strlen($t['answer'])>20000)return false;$item->addTranslation(new FaqTranslation($lang,$t['question'],$t['answer']));}return true; }
    private function pageData(CmsPage $p): array { $tr=[];foreach($p->getTranslations() as $t)$tr[$t->getLocale()]=['title'=>$t->getTitle(),'slug'=>$t->getSlug(),'body'=>$t->getBody(),'seoTitle'=>$t->getSeoTitle(),'seoDescription'=>$t->getSeoDescription()];return ['id'=>$p->getId(),'key'=>$p->getKey(),'published'=>$p->isPublished(),'translations'=>$tr]; }
    private function faqData(FaqItem $i): array { $tr=[];foreach($i->getTranslations() as $t)$tr[$t->getLocale()]=['question'=>$t->getQuestion(),'answer'=>$t->getAnswer()];return ['id'=>$i->getId(),'position'=>$i->getPosition(),'published'=>$i->isPublished(),'translations'=>$tr]; }
    private function body(Request $r): array { $v=json_decode($r->getContent(),true);return is_array($v)?$v:[]; }
    private function invalid(ApiResponseFactory $r): JsonResponse { return $this->error($r,422,'invalid_content_payload'); }
    private function error(ApiResponseFactory $r,int $s,string $c): JsonResponse { return $this->private($r->failure([['status'=>(string)$s,'code'=>$c,'message'=>'The request could not be processed.']],$s)); }
    private function private(JsonResponse $r): JsonResponse { $r->headers->set('Cache-Control','private, no-store');return $r; }
}
