# Dashboard and Android companion checks

[Source revision](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/9c1a7c9ab1d1841ff6ca343947c57d5a0bd0c112)

The two cropped dashboard captures use the built web application in Chromium
and synthetic Inertia data. The service indicators and counts are fixtures.
The Arabic header shows the selected time and the closing passage of 4:103.
On smaller screens the passage has a separate row to keep both controls legible.

- [Arabic desktop, 1440 pixels, day](dashboard-ar1440.png)
- [Arabic mobile web, 390 pixels, night](dashboard-ar390.png)

The desktop and mobile browser checks also verified the developer mail link,
selection of the combined console option, replacement of the standard QR
payload after simulated confirmation, and clearing the privileged payload
on changing the selector. The mobile capture is a browser view. Android
device tests are tracked in the [Android workflow](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49030637236).
