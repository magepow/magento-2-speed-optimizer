<?php
/**
 * @Author: nguyen
 * @Date:   2025-10-01 14:01:01
 * @Last Modified by:   Alex Dong
 * @Last Modified time: 2025-10-02 11:25:14
 */

namespace Magepow\SpeedOptimizer\Plugin;

use Magento\Framework\App\Action\Action;

class BotBlocker
{
    protected $blockkAgents = [];

    protected $helper;

    protected $httpHeader;

    protected $agentBlackList = [];

    protected $ipBlackList = [];

    /**
     * @var \Magento\Framework\HTTP\PhpEnvironment\RemoteAddress
     */
    protected $remoteAddress;
    
    protected $logger;

    public function __construct(
        \Magento\Framework\HTTP\Header $httpHeader,
        \Magento\Framework\HTTP\PhpEnvironment\RemoteAddress $remoteAddress,
        \Magepow\SpeedOptimizer\Helper\Data $helper,
        \Psr\Log\LoggerInterface $logger,
        array $data = []
    ) 
    {    
        $this->httpHeader    = $httpHeader;
        $this->remoteAddress = $remoteAddress;
        $this->helper        = $helper;
        $this->logger        = $logger;
    }

    public function _construct()
    {
        $this-getIPBlackList();
        $this-getAgentBlackList();
    }
    

    public function aroundDispatch(Action $subject, callable $next, ...$args)
    {

        $isBlock = ($this->isAgentsBlackList() || $this->isIpBlackList());
        if ($isBlock) {
            // Set 403 Forbidden response
            $response = $subject->getResponse();
            $response->setStatusCode(403);
            $response->setBody('Access Denied: Forbidden');
            return $response;
        }

        if ($isBlock) {
            // $logger = \Magento\Framework\App\ObjectManager::getInstance()->get(\Psr\Log\LoggerInterface::class);
            // $logger->info("Blocked Bot: " . $userAgent);
            $this->logger->info("Block IP with user Agent: " . $this->getVisitorIp() . ' -> : ' .$this->getUserAgent() );
        }else if($this->helper->getConfigModule('botblocker/user_visitor_log')){
            // $logger = \Magento\Framework\App\ObjectManager::getInstance()->get(\Psr\Log\LoggerInterface::class);
            // $logger->info("Allow User Agent: " . $userAgent);
            $this->logger->info("Allowed IP with user Agent: " . $this->getVisitorIp() . ' -> : ' .$this->getUserAgent() );
        }


        return $next(...$args);
    }

    public function getAgentBlackList()
    {
        $botBlocker = $this->helper->getConfigModule('botblocker/user_agents_blacklist');
        if(!$botBlocker) return;
        $botBlocker = trim($botBlocker);
        $this->agentBlackList = explode("\n", (string) $botBlocker);
        return $this->agentBlackList;
    }

    /**
     * Get the visitor's Browser.
     * @return string
     */
    public function getUserAgent()
    {
        return $this->httpHeader->getHttpUserAgent();
    }

    public function isAgentsBlackList()
    {
        $agentBlackList = $this->getAgentBlackList();
        if(empty($agentBlackList)) return;
        $userAgent = $this->getUserAgent();
        if(!$userAgent) return;
        $isBlock = false;
        foreach ($agentBlackList as $agent) {
            if (stripos($userAgent, $agent) !== false) {
                $isBlock = true;
                break;
            }
        }

        return $isBlock;
    }

    public function getIPBlackList()
    {
        $ipBlocker = $this->helper->getConfigModule('botblocker/ip_blacklist');
        if(!$ipBlocker) return;
        $ipBlocker = trim($ipBlocker);
        $this->ipBlackList = explode("\n", (string) $ipBlocker);
        return $this->ipBlackList;
    }

    /**
     * Get the visitor's IP address.
     * @return string
     */
    public function getVisitorIp()
    {
        return $this->remoteAddress->getRemoteAddress();
    }

    public function isIpBlackList()
    {
        $ipBlocker = $this->getIPBlackList();
        if(empty($ipBlocker)) return;
        $visitorIp = $this->getVisitorIp();
        if(!$visitorIp) return;
        return in_array($visitorIp, $ipBlocker);
    }

}
