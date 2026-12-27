#include <arpa/inet.h>
#include <unistd.h>
#include <stdio.h>
#include <string.h>
int main(){
 int s=socket(AF_INET,SOCK_STREAM,0),reuse=1;
 setsockopt(s,SOL_SOCKET,SO_REUSEADDR,&reuse,sizeof reuse);
 struct sockaddr_in local={.sin_family=AF_INET,.sin_port=htons(8123),.sin_addr.s_addr=htonl(INADDR_LOOPBACK)};
 if(bind(s,(void*)&local,sizeof(local))||listen(s,5)) return 1;
 for(;;){
 int c=accept(s,NULL,NULL); char buf[8192]={0}; int n=0,r;
 while(n<8191&&(r=read(c,buf+n,8191-n))>0){n+=r;if(strstr(buf,"&privacy="))break;}
 int ok=strstr(buf,"&privacy=1") && strstr(buf,"destination=%2B201000000000");
 dprintf(c,"HTTP/1.1 200 OK\r\nConnection: close\r\n\r\n%s",ok?"NX-ADMIT:30:+12025550100":"NX-DENY:identity");
 close(c);puts(ok?"admitted":"denied");fflush(stdout);
 }}
