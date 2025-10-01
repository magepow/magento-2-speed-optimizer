<?php
/**
 * @Author: nguyen
 * @Date:   2025-10-01 14:01:01
 * @Last Modified by:   Alex Dong
 * @Last Modified time: 2025-10-02 11:25:14
 */

namespace Magepow\SpeedOptimizer\Plugin;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\App\RequestInterface;

class BotBlocker
{
    protected $blockkAgents = [];

    protected $helper;
    protected $httpHeader;
    protected $logger;

    public function __construct(
        \Magento\Framework\HTTP\Header $httpHeader,
        \Magepow\SpeedOptimizer\Helper\Data $helper,
        \Psr\Log\LoggerInterface $logger,
        array $data = []
    ) 
    {    
        $this->httpHeader   = $httpHeader;
        $this->helper       = $helper;
        $this->logger       = $logger;
    }

    public function aroundDispatch(Action $subject, callable $next, ...$args)
    {
        // If the request comes from a known spider, block it with 403 status
        if ($this->isbAgentsBlackList()) {
            // Set 403 Forbidden response
            $response = $subject->getResponse();
            $response->setStatusCode(403);
            $response->setBody('Access Denied: Forbidden');
            return $response;
        }

        return $next(...$args);
    }

    public function isbAgentsBlackList()
    {
        $botBlocker = $this->helper->getConfigModule('botblocker/user_agents_blacklist');
        if(!$botBlocker) return;
        $botBlocker = trim($botBlocker);
        $botBlocker = explode("\n", (string) $botBlocker);
        $userAgent = $this->httpHeader->getHttpUserAgent();
        if(!$userAgent) return;
        $isBlock = false;
        foreach ($botBlocker as $bot) {
            if (stripos($userAgent, $bot) !== false) {
                $isBlock = true;
                break;
            }
        }

        if ($isBlock) {
            // Log spider access attempt (you can adjust this part to use Magento's logging system)
            // $logger = \Magento\Framework\App\ObjectManager::getInstance()->get(\Psr\Log\LoggerInterface::class);
            // $logger->info("Blocked Bot: " . $userAgent);
            $this->logger->info("Blocked Bot: " . $userAgent);
        }else if($this->helper->getConfigModule('botblocker/user_agents_log')){
            // $logger = \Magento\Framework\App\ObjectManager::getInstance()->get(\Psr\Log\LoggerInterface::class);
            // $logger->info("Allow User Agent: " . $userAgent);
            $this->logger->info("Alloq User Agent: " . $userAgent);
        }

        return $isBlock;
    }
}
