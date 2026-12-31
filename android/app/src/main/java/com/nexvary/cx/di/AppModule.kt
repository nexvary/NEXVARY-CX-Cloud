package com.nexvary.cx.di

import com.jakewharton.retrofit2.converter.kotlinx.serialization.asConverterFactory
import com.nexvary.cx.data.BillingApiService
import com.nexvary.cx.data.BalanceDeliveryApi
import com.nexvary.cx.data.CallFlowApiService
import com.nexvary.cx.data.CredentialRepository
import com.nexvary.cx.data.CrmContactsApiService
import com.nexvary.cx.data.CredentialStore
import com.nexvary.cx.data.DeviceApiService
import com.nexvary.cx.data.OwnerApiService
import com.nexvary.cx.data.IvrApiService
import com.nexvary.cx.data.MobileApiService
import com.nexvary.cx.data.OperatorApiService
import com.nexvary.cx.data.RecordingsApiService
import com.nexvary.cx.data.OrganizationApiService
import com.nexvary.cx.data.PhoneProvisionApiService
import com.nexvary.cx.data.GatewayApiService
import com.nexvary.cx.data.RingGroupApiService
import com.nexvary.cx.data.SipProfileApiService
import com.nexvary.cx.data.SmsInboxApiService
import com.nexvary.cx.data.QueuesApiService
import com.nexvary.cx.data.FaxApiService
import com.nexvary.cx.data.VoicemailApiService
import com.nexvary.cx.sip.LinphoneSipEngine
import com.nexvary.cx.sip.SipEngine
import dagger.Binds
import dagger.Module
import dagger.Provides
import dagger.hilt.InstallIn
import dagger.hilt.components.SingletonComponent
import kotlinx.serialization.json.Json
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import javax.inject.Singleton

@Module
@InstallIn(SingletonComponent::class)
abstract class EngineModule {
    @Binds
    @Singleton
    abstract fun bindSipEngine(impl: LinphoneSipEngine): SipEngine

    @Binds
    @Singleton
    abstract fun bindCredentialRepository(impl: CredentialStore): CredentialRepository
}

@Module
@InstallIn(SingletonComponent::class)
object NetworkModule {
    @Provides @Singleton
    fun providePhoneApi(): com.nexvary.cx.phone.PhoneApi = com.nexvary.cx.phone.phoneApi()


    @Provides
    @Singleton
    fun provideOrganizationApiService(retrofit: Retrofit): OrganizationApiService =
        retrofit.create(OrganizationApiService::class.java)

    @Provides
    @Singleton
    fun provideOwnerApiService(retrofit: Retrofit, client: OkHttpClient): OwnerApiService {
        val restricted = client.newBuilder()
            .followRedirects(false)
            .followSslRedirects(false)
            .retryOnConnectionFailure(false)
            .addInterceptor { chain ->
                val request = chain.request()
                if (!request.url.isHttps || request.header("Authorization") == null) {
                    throw java.io.IOException("Owner connection unavailable")
                }
                chain.proceed(request)
            }
            .build()
        return retrofit.newBuilder().client(restricted).build().create(OwnerApiService::class.java)
    }

    @Provides
    @Singleton
    fun provideDeviceApiService(retrofit: Retrofit): DeviceApiService =
        retrofit.create(DeviceApiService::class.java)

    @Provides
    @Singleton
    fun provideRingGroupApiService(retrofit: Retrofit): RingGroupApiService =
        retrofit.create(RingGroupApiService::class.java)

    @Provides
    @Singleton
    fun provideIvrApiService(retrofit: Retrofit): IvrApiService =
        retrofit.create(IvrApiService::class.java)

    @Provides
    @Singleton
    fun provideSipProfileApiService(retrofit: Retrofit): SipProfileApiService =
        retrofit.create(SipProfileApiService::class.java)

    @Provides
    @Singleton
    fun providePhoneProvisionApiService(retrofit: Retrofit): PhoneProvisionApiService =
        retrofit.create(PhoneProvisionApiService::class.java)

    @Provides
    @Singleton
    fun provideOperatorApiService(retrofit: Retrofit): OperatorApiService =
        retrofit.create(OperatorApiService::class.java)

    @Provides
    @Singleton
    fun provideRecordingsApiService(retrofit: Retrofit): RecordingsApiService =
        retrofit.create(RecordingsApiService::class.java)

    @Provides
    @Singleton
    fun provideSmsInboxApiService(retrofit: Retrofit): SmsInboxApiService =
        retrofit.create(SmsInboxApiService::class.java)

    @Provides
    @Singleton
    fun provideCrmContactsApiService(retrofit: Retrofit): CrmContactsApiService =
        retrofit.create(CrmContactsApiService::class.java)

    @Provides
    @Singleton
    fun provideBalanceDeliveryApi(retrofit: Retrofit, client: OkHttpClient): BalanceDeliveryApi =
        retrofit.newBuilder().client(client.newBuilder().followRedirects(false).followSslRedirects(false)
            .retryOnConnectionFailure(false).build()).build().create(BalanceDeliveryApi::class.java)

    @Provides
    @Singleton
    fun provideBillingApiService(retrofit: Retrofit, client: OkHttpClient): BillingApiService =
        retrofit.newBuilder().client(client.newBuilder().followRedirects(false).followSslRedirects(false).build())
            .build().create(BillingApiService::class.java)

    @Provides
    @Singleton
    fun provideCallFlowApiService(retrofit: Retrofit): CallFlowApiService =
        retrofit.create(CallFlowApiService::class.java)

    @Provides
    @Singleton
    fun provideQueuesApiService(retrofit: Retrofit): QueuesApiService =
        retrofit.create(QueuesApiService::class.java)
    @Provides
    @Singleton
    fun provideFaxApiService(retrofit: Retrofit): FaxApiService =
        retrofit.create(FaxApiService::class.java)
    @Provides
    @Singleton
    fun provideVoicemailApiService(retrofit: Retrofit): VoicemailApiService =
        retrofit.create(VoicemailApiService::class.java)

    @Provides
    @Singleton
    fun provideJson(): Json = Json { ignoreUnknownKeys = true; isLenient = true }

    @Provides
    @Singleton
    fun provideOkHttp(credentialStore: CredentialRepository): OkHttpClient =
        OkHttpClient.Builder()
            .addInterceptor { chain ->
                val creds = credentialStore.credentials.value
                var request = chain.request()

                // Rewrite the host/scheme to the saved server URL on every request so
                // the singleton Retrofit instance works correctly after pairing.
                val serverUrl = creds?.serverUrl?.trimEnd('/')
                if (!serverUrl.isNullOrBlank()) {
                    val parsed = serverUrl.toHttpUrlOrNull()
                    if (parsed != null) {
                        val newUrl = request.url.newBuilder()
                            .scheme(parsed.scheme)
                            .host(parsed.host)
                            .port(parsed.port)
                            .build()
                        request = request.newBuilder().url(newUrl).build()
                    }
                }

                if (creds?.deviceToken != null) {
                    request = request.newBuilder()
                        .addHeader("Authorization", "Bearer ${creds.deviceToken}")
                        .addHeader("Accept", "application/json")
                        .apply {
                            creds.organizationContext?.let { header("X-CX-Organization", it) }
                        }
                        .build()
                }
                chain.proceed(request)
            }
            .addInterceptor(HttpLoggingInterceptor().apply {
                level = HttpLoggingInterceptor.Level.BASIC
            })
            .build()

    @Provides
    @Singleton
    fun provideRetrofit(okHttpClient: OkHttpClient, json: Json): Retrofit {
        // The base URL is a placeholder; the OkHttp interceptor above rewrites
        // the host to the current server URL from CredentialRepository on every
        // request. Using a static placeholder prevents the crash that occurred
        // when no server was configured: `null + "/"` produced "null/" which
        // Retrofit.Builder().baseUrl() rejects with IllegalArgumentException.
        return Retrofit.Builder()
            .baseUrl("https://localhost/")
            .client(okHttpClient)
            .addConverterFactory(json.asConverterFactory("application/json".toMediaType()))
            .build()
    }

    @Provides
    @Singleton
    fun provideMobileApiService(retrofit: Retrofit): MobileApiService =
        retrofit.create(MobileApiService::class.java)
    @Provides
    @Singleton
    fun provideGatewayApiService(retrofit: Retrofit): GatewayApiService =
        retrofit.create(GatewayApiService::class.java)
}
