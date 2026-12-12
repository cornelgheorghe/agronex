<?php
namespace App\Controller;
use App\Service\CatalogService;
use App\Service\CommunityService;
use App\Repository\EntryRepository;
use App\Repository\ArticleRepository;
use App\Repository\NewsRepository;
use App\Repository\FundingRepository;
use App\Repository\PostRepository;
use App\News\NewsFetcher;
use App\Events\EventCalendar;
use App\Apia\ApiaCampaign;
use App\Market\MarketData;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\HttpKernel\Exception\{HttpException,ServiceUnavailableHttpException};
use Symfony\Component\Routing\Attribute\Route;
class PortalController extends AbstractController {
 public function __construct(private CatalogService $catalog,private EntryRepository $repo,private CommunityService $community,private ?LoggerInterface $logger=null) {}
 #[Route('/',name:'home')] public function home(FundingRepository $funding,EventCalendar $calendar,ApiaCampaign $apia,MarketData $market,PostRepository $posts): Response {
  try { $ads=$posts->latest('anunt',4); $info=$posts->latest('info',4); }
  catch(\Doctrine\DBAL\Exception $e) { $this->logger?->error('Posts unavailable: {reason}',['reason'=>$e->getMessage()]); $ads=[]; $info=[]; }
  try { $open=$funding->calls(FundingRepository::OPEN,200); $upcoming=$funding->calls(FundingRepository::UPCOMING,10); }
  catch(\Doctrine\DBAL\Exception $e) { $this->logger?->error('Funding calls unavailable: {reason}',['reason'=>$e->getMessage()]); $open=null; $upcoming=[]; }
  $soonLimit=date('Y-m-d H:i:s',strtotime('+30 days'));
  $closingSoon=array_values(array_filter($open??[],static fn(array $c)=>$c['closes_at']!==null&&$c['closes_at']<=$soonLimit));
  $events=$calendar->page('');
  $fairs=array_values(array_filter($events['upcoming'],static fn(array $e)=>$e['kind']==='targ'));
  $prices=array_values(array_filter($market->prices(),static fn(array $p)=>\in_array($p['key'],['wheat','maize','sunflower','rapeseed'],true)));
  return $this->render('home.html.twig',[
   'apia'=>$apia->all(),'payments'=>$apia->payments(),'biss'=>$apia->scheme('BISS'),
   'open_count'=>$open===null?null:\count($open),'soon_count'=>\count($closingSoon),
   'calls'=>\array_slice([...($open??[]),...$upcoming],0,4),'calls_total'=>\count($open??[])+\count($upcoming),
   'wheat'=>$market->price('wheat'),'prices'=>$prices,'weather'=>$market->weather(),'rate'=>$market->rate(),
   'next_fair'=>$fairs[0]??($events['upcoming'][0]??null),
   'events'=>\array_slice($events['upcoming'],0,4),'events_total'=>$events['counts'][''],
   'latest_ads'=>$ads,'latest_info'=>$info,
  ]);
 }
 #[Route('/apia',name:'apia')] public function apia(ApiaCampaign $apia,NewsRepository $news,NewsFetcher $fetcher,ArticleRepository $articles): Response {
  $labels=$fetcher->labels();
  // Our articles in "Plăți & APIA"; before the articles migration, the news entries linking to the source.
  try { $items=$articles->latest(['category'=>'plati-apia'],12); }
  catch(\Doctrine\DBAL\Exception) {
   try { $items=$news->latest(isset($labels['apia'])?['apia']:array_keys($labels),12); }
   catch(\Doctrine\DBAL\Exception $e) { $this->logger?->error('News unavailable: {reason}',['reason'=>$e->getMessage()]); $items=null; }
  }
  return $this->render('apia.html.twig',['apia'=>$apia->all(),'payments'=>$apia->payments(),'news'=>$items,'labels'=>$labels]);
 }
 #[Route('/piata',name:'market')] public function market(MarketData $market): Response {
  return $this->render('market.html.twig',['prices'=>$market->prices(),'weather'=>$market->weather(),'rate'=>$market->rate(),'prices_saved'=>$market->savedAt('prices'),'weather_saved'=>$market->savedAt('weather')]);
 }
 #[Route('/organizatii',name:'organizations')] public function organizations(Request $r): Response { return $this->render('listing.html.twig',['heading'=>'Descoperă organizații','kind'=>'organizations','items'=>$this->catalog->list('organizations',$r->query->getString('q'),$r->query->getString('region')),'catalog_down'=>$this->catalog->isUnavailable()]); }
 #[Route('/finantari',name:'funding')] public function funding(Request $r,NewsRepository $news,NewsFetcher $fetcher,FundingRepository $funding,ArticleRepository $articles): Response {
  $labels=$fetcher->labels(); $source=$r->query->getString('sursa'); if(!isset($labels[$source]))$source='';
  $allNews=$r->query->getString('stiri')==='toate';
  try { $updated=$news->lastFetchedAt();
   try { $items=$articles->latest(['sources'=>$source!==''?[$source]:[...array_keys($labels),null]],$allNews?40:11); }
   catch(\Doctrine\DBAL\Exception) { $items=$news->latest($source!==''?[$source]:array_keys($labels),$allNews?40:11); }
  }
  catch(\Doctrine\DBAL\Exception $e) { $this->logger?->error('News unavailable: {reason}',['reason'=>$e->getMessage()]); $items=null; $updated=null; }
  $states=['deschise'=>FundingRepository::OPEN,'curand'=>FundingRepository::UPCOMING,'inchise'=>FundingRepository::CLOSED];
  $tab=$r->query->getString('stare',$r->query->getString('apeluri')); if(!isset($states[$tab]))$tab='deschise';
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
 #[Route('/inscriere/{id}',name:'enroll',methods:['POST'])] public function enroll(int $id,Request $r): Response { $this->denyAccessUnlessGranted('ROLE_USER'); if(!$this->isCsrfTokenValid('enroll'.$id,$r->request->getString('_token')))throw $this->createAccessDeniedException(); $item=$this->catalog->find('events',$id)??throw $this->missing(); $this->community->add('events',$this->getUser()->getUserIdentifier(),$item['name'],'Înscriere demonstrativă'); return $this->redirectToRoute('dashboard'); }
 #[Route('/api/v1/{kind}',name:'api_catalog',requirements:['kind'=>'organizations|funding|events'],methods:['GET'])] public function api(string $kind): Response { $data=$this->catalog->list($kind); return $this->catalog->isUnavailable() ? $this->json(['error'=>'catalog_unavailable'],503,['Retry-After'=>'120']) : $this->json(['data'=>$data]); }
 /** Not found, or the catalog could not be asked: then 503, so the page is not reported as gone. */
 private function missing(): HttpException { return $this->catalog->isUnavailable() ? new ServiceUnavailableHttpException(120,'Catalogul nu este disponibil momentan.') : $this->createNotFoundException(); }
 private function save(Request $r,string $kind): void { if(!$this->isCsrfTokenValid('entry',$r->request->getString('_token')))throw $this->createAccessDeniedException(); try { $this->community->add($kind,$this->getUser()->getUserIdentifier(),$r->request->getString('title'),$r->request->getString('body')); } catch(\InvalidArgumentException $e){$this->addFlash('error',$e->getMessage());} }
}
