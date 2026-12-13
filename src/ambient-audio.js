// Recorded ambience plus the original locally generated brown noise.
export const ambientSounds=[
  {id:'storm',label:'Rain with thunder',file:'rain-thunder',credit:'RHumphries',source:'https://commons.wikimedia.org/wiki/File:Rhumphries_-_rbh-thunder-storm.ogg',license:'CC BY 3.0',licenseUrl:'https://creativecommons.org/licenses/by/3.0/'},
  {id:'rain',label:'Rain',file:'rain-long',format:'mp3',credit:'Iwan Gabovitch (qubodup)',source:'https://freesound.org/people/qubodup/sounds/212580/',license:'CC BY 4.0',licenseUrl:'https://creativecommons.org/licenses/by/4.0/'},
  {id:'white',label:'White noise',file:'white-long',format:'mp3',credit:'vrlmrtnz',source:'https://freesound.org/people/vrlmrtnz/sounds/361849/',license:'CC0',licenseUrl:'https://creativecommons.org/publicdomain/zero/1.0/'},
  {id:'brown',label:'Brown noise'},
  {id:'lake',label:'Wild lake',file:'lake-birds',format:'mp3',credit:'soundofsong',source:'https://freesound.org/people/soundofsong/sounds/640782/',license:'CC0',licenseUrl:'https://creativecommons.org/publicdomain/zero/1.0/'},
  {"id":"creek","label":"Creek & frogs","file":"creek","format":"mp3","credit":"soundofsong","source":"https://freesound.org/people/soundofsong/sounds/841987/","license":"CC0","licenseUrl":"https://creativecommons.org/publicdomain/zero/1.0/"},
  {"id":"indoor-storm","label":"Indoor thunderstorm","file":"indoor-storm","format":"mp3","credit":"soundofsong","source":"https://freesound.org/people/soundofsong/sounds/738092/","license":"CC0","licenseUrl":"https://creativecommons.org/publicdomain/zero/1.0/"},
  {"id":"cat-purring","label":"Cat purring","file":"cat-purring","format":"mp3","credit":"soundofsong","source":"https://freesound.org/people/soundofsong/sounds/650575/","license":"CC0","licenseUrl":"https://creativecommons.org/publicdomain/zero/1.0/"},
  {"id":"river","label":"Rushing river","file":"river","format":"mp3","credit":"soundofsong","source":"https://freesound.org/people/soundofsong/sounds/641340/","license":"CC0","licenseUrl":"https://creativecommons.org/publicdomain/zero/1.0/"},
  {"id":"bush-birds","label":"Bush birds","file":"bush-birds","format":"mp3","credit":"soundofsong","source":"https://freesound.org/people/soundofsong/sounds/640783/","license":"CC0","licenseUrl":"https://creativecommons.org/publicdomain/zero/1.0/"},
]
export class AmbientAudio {
  constructor(){this.media=null;this.disposed=false;this.playing=false;this.preset='storm';this.volume=.35;this.context=null;this.brownNodes=[];this.brownBuffer=null}
  async start(preset,volume){
    if(this.disposed)return
    const track=ambientSounds.find(sound=>sound.id===preset)
    if(!track||!this.media)throw Error('The audio player is not ready. Try Play again.')
    this.media.pause();this.clearBrown();this.playing=false;this.preset=preset
    if(preset==='brown'){await this.startBrown(volume);return}
    if(this.context?.state==='running')void this.context.suspend()
    const extension=track.format||(this.media.canPlayType('audio/ogg; codecs="vorbis"')?'ogg':'mp3')
    const url=`${import.meta.env.DEV?'/audio/':'/dist/audio/'}${track.file}.${extension}`
    if(this.media.getAttribute('src')!==url)this.media.src=url
    this.media.loop=true;this.setVolume(volume)
    await this.media.play()
    if(this.disposed){this.media.pause();return}
    this.playing=true
  }
  clearBrown(){for(const node of this.brownNodes){try{node.stop?.()}catch{}node.disconnect()}this.brownNodes=[]}
  async startBrown(volume){
    const Audio=window.AudioContext||window.webkitAudioContext
    if(!Audio)throw Error('This browser does not support ambient audio.')
    if(!this.context){this.context=new Audio();this.master=this.context.createGain();this.master.gain.value=0;this.limiter=this.context.createDynamicsCompressor();this.limiter.threshold.value=-10;this.limiter.knee.value=12;this.limiter.ratio.value=5;this.master.connect(this.limiter);this.limiter.connect(this.context.destination)}
    let timeout
    try{await Promise.race([this.context.resume(),new Promise((_,reject)=>{timeout=setTimeout(()=>reject(new DOMException('Audio needs a browser interaction.','NotAllowedError')),1500)})])}finally{clearTimeout(timeout)}
    if(this.disposed)return
    if(!this.brownBuffer){
      const length=this.context.sampleRate*24;this.brownBuffer=this.context.createBuffer(2,length,this.context.sampleRate)
      for(let channel=0;channel<2;channel++){const data=this.brownBuffer.getChannelData(channel);let brown=0;for(let i=0;i<length;i++){brown=(brown+.02*(Math.random()*2-1))/1.02;data[i]=brown*3.5}const fade=Math.floor(this.context.sampleRate*.1);for(let i=0;i<fade;i++){const mix=i/fade;data[length-fade+i]=data[length-fade+i]*(1-mix)+data[i]*mix}}
    }
    const source=this.context.createBufferSource(),filter=this.context.createBiquadFilter(),gain=this.context.createGain()
    source.buffer=this.brownBuffer;source.loop=true;filter.type='lowpass';filter.frequency.value=900;filter.Q.value=.5;gain.gain.value=.8
    source.connect(filter);filter.connect(gain);gain.connect(this.master);this.brownNodes=[source,filter,gain];source.start(0,Math.random()*12);this.setVolume(volume);this.playing=true
  }
  setVolume(volume){this.volume=Math.max(0,Math.min(1,volume));if(this.media)this.media.volume=this.volume*(ambientSounds.find(sound=>sound.id===this.preset)?.gain??1);if(this.master){const time=this.context.currentTime;this.master.gain.cancelScheduledValues(time);this.master.gain.setTargetAtTime(this.volume,time,.06)}}
  async pause(){this.playing=false;this.media?.pause();this.clearBrown();if(this.context?.state==='running')await this.context.suspend()}
  async dispose(){this.disposed=true;this.playing=false;this.media?.pause();this.media?.removeAttribute('src');this.media?.load();this.clearBrown();this.brownBuffer=null;if(this.context&&this.context.state!=='closed')await this.context.close()}
}
