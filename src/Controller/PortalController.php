<?php
namespace App\Controller;
use App\Service\CatalogService;
use App\Service\CommunityService;
use App\Repository\EntryRepository;
use App\Repository\NewsRepository;
use App\Repository\FundingRepository;
use App\News\NewsFetcher;
use App\Events\EventCalendar;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\HttpKernel\Exception\{HttpException,ServiceUnavailableHttpException};
use Symfony\Component\Routing\Attribute\Route;
class PortalController extends AbstractController {
 public function __construct(private CatalogService $catalog,private EntryRepository $repo,private CommunityService $community,private ?LoggerInterface $logger=null) {}
 #[Route('/',name:'home')] public function home(NewsRepository $news,NewsFetcher $fetcher,FundingRepository $funding,EventCalendar $calendar): Response {
  $labels=$fetcher->labels();
  try { $latest=$news->latest(array_keys($labels),7); $newsWeek=$news->countSince(new \DateTimeImmutable('-7 days')); }
  catch(\Doctrine\DBAL\Exception $e) { $this->logger?->error('News unavailable: {reason}',['reason'=>$e->getMessage()]); $latest=[]; $newsWeek=null; }
  try { $open=$funding->calls(FundingRepository::OPEN,200); $programs=\array_slice($funding->programs(),0,4); }
  catch(\Doctrine\DBAL\Exception $e) { $this->logger?->error('Funding calls unavailable: {reason}',['reason'=>$e->getMessage()]); $open=null; $programs=[]; }
  // Deadlines within 30 days go in the farming calendar, next to the events.
  $soonLimit=date('Y-m-d H:i:s',strtotime('+30 days'));
  $closingSoon=array_values(array_filter($open??[],static fn(array $c)=>$c['closes_at']!==null&&$c['closes_at']<=$soonLimit));
  $events=$calendar->page('');
  $agenda=[];
  foreach($closingSoon as $c){ $agenda[]=['kind'=>'deadline','date'=>$c['closes_at'],'title'=>$c['title'],'note'=>$c['program'],'url'=>$this->generateUrl('funding').'#apeluri','external'=>false]; }
  foreach(\array_slice($events['upcoming'],0,6) as $e){ $agenda[]=['kind'=>'event','date'=>$e['starts_at'],'end'=>$e['ends_at'],'title'=>$e['title'],'note'=>$e['place'],'url'=>$e['url'],'external'=>true]; }
  usort($agenda,static fn(array $a,array $b)=>$a['date']<=>$b['date']);
  foreach(\array_slice($latest,0,3,true) as $i=>$item){ $latest[$i]['illustration']=\App\News\Illustration::forTitle($item['title']); }
  return $this->render('home.html.twig',[
   'news'=>$latest,'labels'=>$labels,'programs'=>$programs,
   'agenda'=>\array_slice($agenda,0,5),
   'open_calls'=>\array_slice($open??[],0,5),
   'stats'=>['open'=>$open===null?null:\count($open),'soon'=>$open===null?null:\count($closingSoon),'events'=>$events['counts'][''],'news'=>$newsWeek],
  ]);
 }
 #[Route('/organizatii',name:'organizations')] public function organizations(Request $r): Response { return $this->render('listing.html.twig',['heading'=>'Descoperă organizații','kind'=>'organizations','items'=>$this->catalog->list('organizations',$r->query->getString('q'),$r->query->getString('region')),'catalog_down'=>$this->catalog->isUnavailable()]); }
 #[Route('/finantari',name:'funding')] public function funding(Request $r,NewsRepository $news,NewsFetcher $fetcher,FundingRepository $funding): Response {
  $labels=$fetcher->labels(); $source=$r->query->getString('sursa'); if(!isset($labels[$source]))$source='';
  $allNews=$r->query->getString('stiri')==='toate';
  try { $items=$news->latest($source!==''?[$source]:array_keys($labels),$allNews?40:11); $updated=$news->lastFetchedAt(); }
  catch(\Doctrine\DBAL\Exception $e) { $this->logger?->error('News unavailable: {reason}',['reason'=>$e->getMessage()]); $items=null; $updated=null; }
  $states=['deschise'=>FundingRepository::OPEN,'curand'=>FundingRepository::UPCOMING,'inchise'=>FundingRepository::CLOSED];
  $tab=$r->query->getString('apeluri'); if(!isset($states[$tab]))$tab='deschise';
  try { $counts=$funding->counts(); $calls=$funding->calls($states[$tab]); $programs=$funding->programs(); $fundingUpdated=$funding->lastFetchedAt(); $open=$funding->calls(FundingRepository::OPEN,200); }
  catch(\Doctrine\DBAL\Exception $e) { $this->logger?->error('Funding calls unavailable: {reason}',['reason'=>$e->getMessage()]); $counts=null; $calls=null; $programs=[]; $fundingUpdated=null; $open=[]; }
  $soonLimit=date('Y-m-d H:i:s',strtotime('+30 days'));
  $deadlines=array_values(array_filter($open,static fn(array $c)=>$c['closes_at']!==null&&$c['closes_at']<=$soonLimit));
  return $this->render('funding.html.twig',['news'=>$items===null?null:array_slice($items,0,$allNews?40:10),'more_news'=>!$allNews&&$items!==null&&count($items)>10,'labels'=>$labels,'source'=>$source,'updated'=>$updated,'tab'=>$tab,'tabs'=>array_keys($states),'counts'=>$counts?array_combine(array_keys($states),array_values($counts)):null,'calls'=>$calls,'programs'=>$programs,'funding_updated'=>$fundingUpdated,'deadlines'=>\array_slice($deadlines,0,5),'soon_count'=>$counts===null?null:\count($deadlines)]);
 }
 #[Route('/evenimente',name:'events')] public function events(Request $r,EventCalendar $calendar): Response {
  $filter=$r->query->getString('tip'); if(!isset(EventCalendar::FILTERS[$filter]))$filter='';
  $page=$calendar->page($filter);
  return $this->render('events.html.twig',['filter'=>$filter,'months'=>EventCalendar::byMonth($page['upcoming']),'recent'=>\array_slice($page['recent'],0,12),'counts'=>$page['counts'],'portal_down'=>$calendar->isPortalUnavailable(),'updated'=>$calendar->lastFetchedAt()]);
 }
 #[Route('/detalii/{kind}/{id}',name:'detail',requirements:['kind'=>'organizations|funding|events','id'=>'\d+'])] public function detail(string $kind,int $id,Request $r): Response { $item=$this->catalog->find($kind,$id)??throw $this->missing(); if($kind==='organizations')$this->repo->view($id); return $this->render('detail.html.twig',compact('item','kind')); }
 #[Route('/forum',name:'forum',methods:['GET','POST'])] public function forum(Request $r): Response { if($r->isMethod('POST')) { $this->denyAccessUnlessGranted('ROLE_USER'); $this->save($r,'forum'); return $this->redirectToRoute('forum'); } $topic=$r->query->getString('topic'); $entries=$this->repo->all('forum'); if($topic!=='')$entries=array_filter($entries,fn($e)=>$e['title']===$topic); return $this->render('forum.html.twig',['topics'=>CommunityService::TOPICS,'entries'=>$entries]); }
 #[Route('/dashboard/{section}',name:'dashboard',defaults:['section'=>'profile'],requirements:['section'=>'profile|messages|projects|services|events|stats'],methods:['GET','POST'])] public function dashboard(string $section,Request $r): Response { $owner=$this->getUser()->getUserIdentifier(); if($r->isMethod('POST')&&$section!=='stats'){ $this->save($r,$section); return $this->redirectToRoute('dashboard',['section'=>$section]); } return $this->render('dashboard.html.twig',['section'=>$section,'entries'=>$this->repo->all($section,$owner),'views'=>$this->repo->views(1)]); }
 #[Route('/inscriere/{id}',name:'enroll',methods:['POST'])] public function enroll(int $id,Request $r): Response { $this->denyAccessUnlessGranted('ROLE_USER'); if(!$this->isCsrfTokenValid('enroll'.$id,$r->request->getString('_token')))throw $this->createAccessDeniedException(); $item=$this->catalog->find('events',$id)??throw $this->missing(); $this->community->add('events',$this->getUser()->getUserIdentifier(),$item['name'],'Înscriere demonstrativă'); return $this->redirectToRoute('dashboard',['section'=>'events']); }
 #[Route('/api/v1/{kind}',name:'api_catalog',requirements:['kind'=>'organizations|funding|events'],methods:['GET'])] public function api(string $kind): Response { $data=$this->catalog->list($kind); return $this->catalog->isUnavailable() ? $this->json(['error'=>'catalog_unavailable'],503,['Retry-After'=>'120']) : $this->json(['data'=>$data]); }
 /** Not found, or the catalog could not be asked: then 503, so the page is not reported as gone. */
 private function missing(): HttpException { return $this->catalog->isUnavailable() ? new ServiceUnavailableHttpException(120,'Catalogul nu este disponibil momentan.') : $this->createNotFoundException(); }
 private function save(Request $r,string $kind): void { if(!$this->isCsrfTokenValid('entry',$r->request->getString('_token')))throw $this->createAccessDeniedException(); try { $this->community->add($kind,$this->getUser()->getUserIdentifier(),$r->request->getString('title'),$r->request->getString('body')); } catch(\InvalidArgumentException $e){$this->addFlash('error',$e->getMessage());} }
}
