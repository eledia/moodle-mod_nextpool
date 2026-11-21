scorm-again 3.4.7 (MIT), unchanged dist/scorm2004.min.js and dist/scorm12.min.js from the pinned npm package.
Upstream: https://github.com/jcputney/scorm-again/tree/v3.4.7
Reproduce: npm pack scorm-again@3.4.7, check the tarball against integrity/sha256 in provenance.json,
unpack it and copy package/dist/scorm2004.min.js and package/dist/scorm12.min.js. The original spike
setup (spikes/scorm2004, npm ci) is in the Git history up to commit bc6a1a0.
Integrity and source revision: provenance.json in this folder.
The activity endpoint and signed catalogue preview endpoint serve these bundles to isolated runtimes.
Node and npm are build/test dependencies, never runtime services.
