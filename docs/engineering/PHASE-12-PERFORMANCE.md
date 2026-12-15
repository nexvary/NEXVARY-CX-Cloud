# Performance freeze

G43, G44, G45, G46 and G47 are DEFERRED BY OWNER. The 10/25/50/100/250 ladder is excluded from the active denominator only. The script remains in version control. Commit 8457ae9 removes the capacity copy and invocation from the disposable upgrade run. Media, phone and restore checks remain enabled. Do not infer any new concurrency limit.

[Historical run 49377827971](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49377827971) at 2a35da0 reported 100/100 at four starts per second. The 250 attempt at four starts per second produced 236 passes, 11 no_invite_a and 3 no_invite_b, with 250 matching quotes and FIFO 5523.45 ms. At eight starts per second 250 passed with FIFO 1117.15 ms. The second observation does not resolve the first failure. No new load run was performed.

## Reservation concurrency

ConcurrentAdmissionTest uses two PHP processes and PostgreSQL only. The test observes both lock waits and checks one reservation against a single funded minute. No SIP calls, rate benchmark or capacity claim. G43–47 remain deferred.
