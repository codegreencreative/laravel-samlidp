<?php

namespace CodeGreenCreative\SamlIdp\Traits;

use CodeGreenCreative\SamlIdp\Models\SamlServiceProvider;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Facades\Storage;
use LightSaml\Binding\BindingFactory;
use LightSaml\Context\Profile\MessageContext;
use LightSaml\Credential\KeyHelper;
use LightSaml\Credential\X509Certificate;
use Psr\Http\Message\ResponseInterface;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

trait PerformsSingleSignOn
{
    private $issuer;
    private $certificate;
    private $private_key;
    private $request;
    private $response;
    private $digest_algorithm;

    /**
     * [__construct description]
     */
    protected function init()
    {
        $this->issuer = url(config('samlidp.issuer_uri'));
        $this->certificate = $this->getCertificate();
        $this->private_key = $this->getKey();
        $this->digest_algorithm = config('samlidp.digest_algorithm', XMLSecurityDSig::SHA256);
    }

    /**
     * Send a SAML response/request
     *
     * @param  string $binding_type
     * @param  string $as
     * @return string Target URL
     */
    protected function send($binding_type)
    {
        return $this->sendSamlMessage($binding_type)->getHeaderLine('Location');
    }

    protected function sendSamlMessage(string $bindingType): ResponseInterface
    {
        $httpFactory = new HttpFactory;
        $bindingFactory = new BindingFactory(responseFactory: $httpFactory, streamFactory: $httpFactory);
        $messageContext = new MessageContext();
        $messageContext->setMessage($this->response);
        $relayState = request('RelayState');
        if (is_string($relayState)) {
            $this->response->setRelayState($relayState);
        }

        return $bindingFactory->create($bindingType)->send($messageContext);
    }

    /**
     * Get service provider from AuthNRequest
     *
     * @return string
     */
    public function getServiceProvider($request)
    {
        return base64_encode($request->getAssertionConsumerServiceURL());
    }

    /**
     * @return \LightSaml\Credential\X509Certificate
     */
    protected function getCertificate(): X509Certificate
    {
        $certificate = config('samlidp.cert') ?: Storage::disk('samlidp')->get(config('samlidp.certname', 'cert.pem'));

        return (strpos($certificate, 'file://') === 0)
            ? X509Certificate::fromFile($certificate)
            : (new X509Certificate)->loadPem($certificate);
    }

    /**
     * @return \RobRichards\XMLSecLibs\XMLSecurityKey
     */
    protected function getKey(): XMLSecurityKey
    {
        $key = config('samlidp.key') ?: Storage::disk('samlidp')->get(config('samlidp.keyname', 'key.pem'));

        return KeyHelper::createPrivateKey($key, '', strpos($key, 'file://') === 0, XMLSecurityKey::RSA_SHA256);
    }

    protected function getServiceProviderConfigValue($request, string $configKey): mixed
    {
        if (config('samlidp.sp') === SamlServiceProvider::class) {
            $serviceProvider = SamlServiceProvider::findOrFail($this->getServiceProvider($request));

            return $serviceProvider->$configKey;
        }

        return config(sprintf('samlidp.sp.%s.%s', $this->getServiceProvider($request), $configKey));
    }

    public function getAllServiceProviders(): array
    {
        if (config('samlidp.sp') === SamlServiceProvider::class) {
            return SamlServiceProvider::all()->toArray();
        }

        return config('samlidp.sp');
    }
}
